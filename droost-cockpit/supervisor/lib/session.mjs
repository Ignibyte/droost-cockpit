// One supervised agent session: a Claude Code or a Codex session this
// process hosts, synced with the cockpit every second or two.
//
// What the agent asks its human, and each step that needs approval, is raised
// in the cockpit as a request. The answer a person gives there comes back in a
// sync and is handed to the agent as the result of its own question, which is
// where droost takes a human's answer from. What talks to the agent is a
// driver, Claude Code's (lib/claude.mjs) or Codex's (lib/codex.mjs); the
// cockpit's side is this one class for both.
import { execFile, execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { ClaudeDriver } from './claude.mjs';
import { CodexDriver, NO_ACCEPT_EDITS, POLICY } from './codex.mjs';
import { GateGuard } from './guard.mjs';
import { narrate, report } from './narrator.mjs';
import { runSpec } from './spec.mjs';
import { SUPERVISED_NOTE, clip, now, summarise } from './words.mjs';
import { worktreeNote } from './worktree.mjs';

export { SUPERVISED_NOTE, summarise };

export const MODES = ['default', 'acceptEdits', 'auto'];
export const AGENTS = ['claude-code', 'codex'];
const MAX_DIFF = 1_048_576;
// A new file larger than this is named in the diff as binary, and not read.
export const MAX_NEW_FILE = 262_144;

function gitIn(cwd, ...args) {
  try {
    return execFileSync('git', args, { cwd, stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 64 * 1024 * 1024 }).toString();
  } catch {
    return null;
  }
}

// One new file, as git writes it against /dev/null: its mode, its whole text
// or git's line for a binary file. git diff --no-index exits 1 when the two
// differ, which a new file always does. Nothing goes to the index or the
// object store.
function newFileDiff(top, file) {
  return new Promise((resolve) => {
    execFile('git', ['diff', '--no-index', '--no-color', '--no-ext-diff', '--', '/dev/null', file], { cwd: top, maxBuffer: 64 * 1024 * 1024 }, (err, stdout) => {
      resolve(!err || err.code === 1 ? String(stdout) : '');
    });
  });
}

// The files the work added that git does not track and does not ignore, as a
// diff of new files, from the top of the checkout (top) so that each is named
// as the tracked diff names its files. They are read in git's order until the
// text passes room; a nested repository (listed with a trailing slash) is
// left out, and a file over MAX_NEW_FILE is named as binary without being
// read.
export async function untracked(top, git, room) {
  const listed = git(top, 'ls-files', '--others', '--exclude-standard', '-z');
  if (!listed) return '';
  let out = '';
  for (const file of listed.split('\0')) {
    if (out.length > room) break;
    if (file === '' || file.endsWith('/')) continue;
    let stat;
    try {
      stat = fs.lstatSync(path.join(top, file));
    } catch {
      continue; // gone since it was listed
    }
    if (stat.isFile() && stat.size > MAX_NEW_FILE) {
      const mode = stat.mode & 0o100 ? '100755' : '100644';
      out += `diff --git a/${file} b/${file}\nnew file mode ${mode}\nBinary files /dev/null and b/${file} differ\n`;
    } else if (stat.isFile() || stat.isSymbolicLink()) {
      out += await newFileDiff(top, file);
    }
  }
  return out;
}

export class SupervisedSession {
  constructor({
    cockpit, queryFn, cwd, ticket = null, title = '', prompt, mode = 'auto', model, host = '',
    narrator = true, narratorModel = 'haiku', narratorEvery = 60_000, idleMs = 240 * 60_000, syncMs = 1500,
    claudePath, maxCostUsd, log = () => {}, guard, git = gitIn, sleep = (ms) => new Promise((r) => setTimeout(r, ms)), opened = null,
    worktree = null, agent = 'claude-code', codex = {}, seatBudgetUsd = null,
  }) {
    if (!MODES.includes(mode)) throw new Error(`a session runs in ${MODES.join(', ')}, not "${mode}": none of them skips permissions.`);
    if (!AGENTS.includes(agent)) throw new Error(`a session runs ${AGENTS.join(' or ')}, not "${agent}".`);
    if (agent === 'codex' && !POLICY[mode]) throw new Error(NO_ACCEPT_EDITS);
    Object.assign(this, { cockpit, queryFn, cwd, ticket, title, prompt, mode, model, host, narratorModel, narratorEvery, idleMs, syncMs, claudePath, log, git, sleep, agent });
    // Codex reports tokens, not dollars: no limit in dollars holds for it.
    this.maxCostUsd = agent === 'codex' ? undefined : maxCostUsd;
    this.seatBudgetUsd = seatBudgetUsd;
    this.narratorOn = narrator;
    // With --worktrees: { dir, cwd, branch, base, checkout } of the ticket's
    // own worktree, which cwd is in; null when it works in the checkout.
    this.worktree = worktree;
    if (worktree) this.cwd = worktree.cwd;
    this.budgetStep = this.maxCostUsd; // what one allotment is, when a person hands back a session over its cost
    this.overBudget = false;
    this.guard = guard ?? new GateGuard(this.cwd);
    this.id = opened?.id ?? null; // the cockpit's id for this session; set when the queue opened it with the ticket
    this.status = 'starting';
    this.sessionId = null; // the agent session's own id
    this.lastText = '';
    this.costUsd = 0;
    this.tokens = null; // what a Codex session has used, in tokens
    this.narratorCostUsd = 0;
    this.turns = 0;
    this.breakGlass = '';
    this.events = []; // waiting to be synced
    this.journal = []; // waiting to be synced
    this.journalKept = []; // everything written, for the report
    this.people = []; // what people did, for the report
    this.toNarrate = [];
    this.narrating = Promise.resolve();
    this.lastNarrated = Date.now();
    this.pending = new Map(); // request id -> { resolve, questions }
    this.ackCommands = [];
    this.ackAnswers = [];
    this.seenCommands = new Set();
    this.seenAnswers = new Set();
    this.queue = [];
    this.wake = null;
    this.closed = false;
    this.ending = null; // 'pause' | 'stop' | 'done' | 'error'
    this.resumeText = null;
    this.idle = null;
    this.report = null;
    this.specSent = null; // the spec's text the cockpit last took
    this.specTooLargeSaid = false;
    this.gone = false; // the cockpit said the session or the seat is over
    this.syncFailing = false; // a sync got an answer that was not the cockpit's, and none has got through since
    this.driver = agent === 'codex' ? new CodexDriver(this, codex) : new ClaudeDriver(this);
  }

  // What the agent is told beside its first words: that it is supervised,
  // and, in a ticket's worktree, where it works.
  instructions() {
    return this.worktree ? `${SUPERVISED_NOTE} ${worktreeNote(this.worktree)}` : SUPERVISED_NOTE;
  }

  // ---- what happened, for the cockpit and the narrator ----------------------
  event(type, summary) {
    const line = { type, at: now(), summary: clip(summary, 500) };
    this.events.push(line);
    this.toNarrate.push(line);
    this.log(`${type}: ${line.summary}`);
  }

  flushNarrator() {
    if (!this.toNarrate.length) return this.narrating;
    const batch = this.toNarrate.splice(0).slice(-60);
    this.lastNarrated = Date.now();
    this.narrating = this.narrating.then(async () => {
      const written = this.narratorOn
        ? await narrate(batch, { queryFn: this.queryFn, model: this.narratorModel, claudePath: this.claudePath, title: this.title, recent: this.journalKept.slice(-3) })
        : { entries: [], costUsd: 0 };
      this.narratorCostUsd += written.costUsd;
      for (const entry of written.entries) {
        const kept = { kind: entry.kind, plain: clip(entry.plain, 1900), at: now() };
        this.journal.push(kept);
        this.journalKept.push(kept);
        this.log(`[${kept.kind}] ${kept.plain}`);
      }
    });
    return this.narrating;
  }

  // ---- the agent's input: one message after another, the session kept open ---
  push(text) {
    this.queue.push({ type: 'user', message: { role: 'user', content: text }, parent_tool_use_id: null });
    this.status = 'running';
    this.wake?.();
  }

  closeInput() {
    this.closed = true;
    this.wake?.();
  }

  async* input() {
    while (true) {
      while (this.queue.length) yield this.queue.shift();
      if (this.closed) return;
      await new Promise((resolve) => { this.wake = resolve; });
      this.wake = null;
    }
  }

  // ---- a question or an approval: raised in the cockpit, answered there ------
  async ask(payload, summary, signal) {
    let raised;
    let told = false;
    // The cockpit may be out of reach for a moment, or something in front of
    // it (ddev's router while the project restarts) may answer for it. The
    // agent waits; the request is not dropped. Only the cockpit's own refusal
    // refuses it.
    for (;;) {
      if (this.ending || signal?.aborted) return null;
      try {
        raised = await this.cockpit.request(this.id, payload);
        break;
      } catch (err) {
        if (err.status > 0 && err.status < 500 && err.fromCockpit) {
          this.event('error', `the cockpit refused a request: ${err.message}`);
          return null;
        }
        if (err.status > 0 && !told) {
          told = true;
          this.log(`raising a request got ${err.status} from something other than the cockpit; it will try again`);
        }
        await this.sleep(this.syncMs);
      }
    }
    this.status = 'waiting';
    this.toNarrate.push({ type: 'request', at: now(), summary });
    this.flushNarrator();
    return new Promise((resolve) => {
      const finish = (answer) => {
        this.pending.delete(raised.id);
        if (!this.ending) this.status = 'running';
        resolve(answer);
      };
      this.pending.set(raised.id, { resolve: finish });
      signal?.addEventListener('abort', () => finish(null), { once: true });
    });
  }

  // The agent's questions, raised in the cockpit word for word. Answers the
  // person's answers keyed by each question as asked, or null when nobody
  // answered before a pause or a stop.
  async questions(asked, signal) {
    const questions = Array.isArray(asked) ? asked : [];
    const answer = await this.ask(
      { kind: 'question', questions: questions.map((q) => ({ question: q.question, header: q.header, options: q.options, multiSelect: q.multiSelect === true })) },
      questions.map((q) => `${q.question} [${(q.options || []).map((o) => o.label).join(' / ')}]`).join(' | '),
      signal,
    );
    if (!answer || !Array.isArray(answer.answers)) return null;
    // The answer is a person's words, handed on as data and nothing else.
    const answers = {};
    questions.forEach((q, i) => { answers[q.question] = String(answer.answers[i] ?? ''); });
    const said = clip(questions.map((q) => q.question).join(' / '), 160);
    // An answer from the record is one a person gave before and asked the
    // cockpit to keep: nobody stepped in this time, and the report says so.
    this.people.push(answer.from_record
      ? `The cockpit answered "${said}" from the record with "${clip(answer.answers.join(' / '), 160)}"`
      : `${answer.by || 'A person'} answered "${said}" with "${clip(answer.answers.join(' / '), 160)}"`);
    this.toNarrate.push({ type: 'answered', at: now(), summary: clip(answer.answers.join(' / '), 300) });
    return answers;
  }

  // ---- the sync: this session's heartbeat, both ways --------------------------
  async sync(extra = {}) {
    const events = this.events.splice(0);
    const journal = this.journal.splice(0);
    const ackCommands = this.ackCommands.splice(0);
    const ackAnswers = this.ackAnswers.splice(0);
    let answer;
    try {
      answer = await this.cockpit.sync(this.id, {
        status: this.status,
        session_id: this.sessionId ?? undefined,
        model: this.model,
        permission_mode: this.mode,
        last_text: this.lastText,
        // Codex reports tokens, not dollars: a Codex session sends no cost.
        ...(this.agent === 'codex' ? {} : { cost_usd: this.costUsd }),
        narrator_cost_usd: this.narratorCostUsd,
        turns: this.turns,
        break_glass: this.breakGlass,
        events,
        journal,
        ack_commands: ackCommands,
        ack_answers: ackAnswers,
        // Where it works: the queue opened it with the checkout, before the
        // ticket was known.
        ...(this.worktree ? { cwd: this.cwd } : {}),
        ...extra,
      });
    } catch (err) {
      // Nothing is lost: what was not taken goes with the next sync.
      this.events.unshift(...events);
      this.journal.unshift(...journal);
      this.ackCommands.unshift(...ackCommands);
      this.ackAnswers.unshift(...ackAnswers);
      // Only the cockpit's own refusal ends the session. The same status
      // from something in front of it is a sync that failed, as when the
      // cockpit cannot be reached, said once for each stretch of failures.
      if ([401, 403, 404, 409].includes(err.status) && err.fromCockpit) {
        this.gone = true;
        this.log(`the cockpit ended this session: ${err.message}`);
        this.end('stop');
      } else if (err.status > 0 && !err.fromCockpit && !this.syncFailing) {
        this.syncFailing = true;
        this.log(`a sync got ${err.status} from something other than the cockpit; it will try again`);
      }
      return false;
    }
    this.syncFailing = false;
    for (const given of answer.answers || []) {
      this.ackAnswers.push(given.request);
      if (this.seenAnswers.has(given.request)) continue;
      this.seenAnswers.add(given.request);
      this.pending.get(given.request)?.resolve(given);
    }
    for (const command of answer.commands || []) {
      this.ackCommands.push(command.id);
      if (this.seenCommands.has(command.id)) continue;
      this.seenCommands.add(command.id);
      await this.command(command);
    }
    return true;
  }

  async command(command) {
    if (command.type === 'message' && typeof command.text === 'string' && command.text.trim() !== '') {
      this.people.push(`A person sent a message: ${clip(command.text, 160)}`);
      this.event('message_in', command.text);
      if (this.status !== 'paused') this.push(command.text);
    } else if (command.type === 'pause') {
      // The cockpit pauses a session it finds going round in a circle.
      this.people.push(command.by === 'the cockpit'
        ? `The cockpit paused the session: ${clip(command.reason || 'it looked stuck', 200)}`
        : 'A person paused the session, to work in it by hand');
      await this.end('pause');
    } else if (command.type === 'stop') {
      this.people.push('A person stopped the session');
      await this.end('stop');
    } else if (command.type === 'resume') {
      this.resumeText = typeof command.text === 'string' ? command.text : '';
    } else if (command.type === 'mode' && MODES.includes(command.mode)) {
      try {
        await this.driver.setMode(command.mode);
        this.mode = command.mode;
        this.event('mode', `approvals are now ${command.mode}`);
      } catch (err) {
        this.event('error', `could not switch approvals to ${command.mode}: ${err.message}`);
      }
    } else if (command.type === 'model' && typeof command.model === 'string') {
      try {
        await this.driver.setModel(command.model);
        this.model = command.model;
        this.event('model', `the model is now ${command.model}`);
      } catch (err) {
        this.event('error', `could not switch the model to ${command.model}: ${err.message}`);
      }
    }
  }

  // Ends the turn under way: a pause releases the session to a person, a stop
  // ends it. What the agent was waiting on is withdrawn.
  async end(kind) {
    if (this.ending) return;
    this.ending = kind;
    for (const { resolve } of [...this.pending.values()]) resolve(null);
    try {
      await this.driver.interrupt();
    } catch {
      // Nothing was running.
    }
    this.closeInput();
  }

  // The change the work has made, sent when a turn ends.
  async sendDiff() {
    if (!this.ticket) return;
    // In a worktree the change is everything on the ticket's branch, what is
    // committed and what is not, against the commit the branch began at.
    const base = this.worktree ? this.worktree.base : 'HEAD';
    const tracked = this.git(this.cwd, 'diff', '--no-color', '--no-ext-diff', base, '--') || '';
    // Then the files the work added and nobody has added to git, from the top
    // of the checkout (in a worktree, the worktree's), after the changes to
    // tracked files so that those survive a cut.
    const top = (this.git(this.cwd, 'rev-parse', '--show-toplevel') || '').trim();
    const diff = tracked + (top ? await untracked(top, this.git, MAX_DIFF - tracked.length) : '');
    if (!diff) return;
    const head = (this.git(this.cwd, 'rev-parse', '--short', 'HEAD') || '').trim();
    try {
      // One byte over the limit tells the cockpit the diff was cut.
      await this.cockpit.putDiff(this.ticket, diff.length > MAX_DIFF ? diff.slice(0, MAX_DIFF + 1) : diff, base, head);
    } catch {
      // The diff is a courtesy: the session does not depend on it.
    }
  }

  // The spec droost's run of the session's ticket wrote, sent when a turn
  // ends: the open run's file, or the archived copy once the run is over.
  // The cockpit keeps it under the ticket's key, each change a revision.
  async sendSpec() {
    if (!this.ticket) return;
    const top = (this.git(this.cwd, 'rev-parse', '--show-toplevel') || '').trim();
    const found = runSpec([this.cwd, ...(top && top !== this.cwd ? [top] : [])], this.ticket);
    if (!found) return;
    if (found.tooLarge) {
      // Said once: the file stays too large at the end of every turn.
      if (!this.specTooLargeSaid) this.event('error', `the spec ${found.tooLarge} is over 1 MiB: it is not sent to the cockpit`);
      this.specTooLargeSaid = true;
      return;
    }
    if (found.text === this.specSent) return;
    try {
      await this.cockpit.putSpec(this.ticket, found.text, found.run);
      this.specSent = found.text;
    } catch {
      // The spec is a courtesy, as the diff is: the session does not depend
      // on it, and the next turn's end sends it again.
    }
  }

  // The agent is at work again: a session idle since its last turn is not
  // ended for it.
  stillWorking() {
    clearTimeout(this.idle);
    this.idle = null;
  }

  // A turn has ended, however it ended: its change and its run's spec are
  // sent, and a session that is not ending waits, idle, for what a person
  // says next.
  async turnEnded() {
    await this.sendDiff();
    await this.sendSpec();
    if (this.ending) return;
    this.status = 'idle';
    this.flushNarrator();
    clearTimeout(this.idle);
    this.idle = setTimeout(() => {
      this.ending = 'done';
      this.closeInput();
    }, this.idleMs);
    this.idle.unref?.();
    if (this.once) {
      this.ending = 'done';
      this.closeInput();
    }
  }

  // One stretch of the agent working, from a first message to the end of the
  // input: until it is done, stopped, paused or it fails.
  async stretch(firstPrompt) {
    this.closed = false;
    this.ending = null;
    this.queue = [];
    this.push(firstPrompt);
    await this.driver.stretch();
    return this.ending || 'done';
  }

  // The whole session: opened at the cockpit, synced while it lives, handed
  // to a person and back as often as they ask, and closed with a report.
  async run({ once = false } = {}) {
    this.once = once;
    if (this.id === null) {
      const opened = await this.cockpit.openSession({
        ticket: this.ticket ?? undefined, title: this.title, cwd: this.cwd, host: this.host, model: this.model, permission_mode: this.mode,
      });
      this.id = opened.id;
    }
    if (this.worktree) {
      const { branch, base } = this.worktree;
      this.event('result', `works in the git worktree ${this.cwd}, on the branch ${branch}, which began at ${base}`);
    }
    if (this.agent === 'codex' && this.seatBudgetUsd > 0) {
      this.event('result', `the seat's limit of $${Number(this.seatBudgetUsd).toFixed(2)} on one session's cost does not hold for a Codex session: Codex reports tokens, not dollars, so its cost is not known`);
    }
    let alive = true;
    const syncing = (async () => {
      while (alive) {
        if (Date.now() - this.lastNarrated > this.narratorEvery || this.toNarrate.length >= 25) this.flushNarrator();
        await this.sync();
        await this.sleep(this.syncMs);
      }
    })();

    let prompt = this.prompt;
    let ended;
    for (;;) {
      this.status = 'running';
      ended = await this.stretch(prompt);
      if (ended !== 'pause' || this.gone) break;
      // Paused: the session is the person's until they hand it back.
      this.status = 'paused';
      this.breakGlass = this.driver.breakGlass();
      this.event('result', 'paused: released to a person');
      await this.flushNarrator();
      this.resumeText = null;
      this.ending = null;
      while (this.resumeText === null && !this.ending && !this.gone) await this.sleep(this.syncMs);
      if (this.ending || this.gone) {
        ended = 'stop';
        break;
      }
      this.people.push(`A person handed the session back${this.resumeText ? `: ${clip(this.resumeText, 160)}` : ''}`);
      this.breakGlass = '';
      if (this.overBudget) {
        // Handing back a session that was over its cost is the person's word
        // that it may go on: it gets the same amount again, not a pause at
        // the end of every turn.
        this.overBudget = false;
        this.maxCostUsd = this.costUsd + this.budgetStep;
        this.event('result', `handed back over its cost: it may now cost $${this.maxCostUsd.toFixed(2)} in all`);
      }
      prompt = this.resumeText
        || 'You are resumed after a pause. A person may have worked in this session by hand. Look at how things stand now (git status, the ticket, where the workflow is) and go on from there.';
    }

    this.status = { stop: 'stopped', error: 'error' }[ended] || 'done';
    await this.flushNarrator();
    const written = await report(this.journalKept, {
      title: this.title, status: this.status, turns: this.turns, costUsd: this.agent === 'codex' ? null : this.costUsd, tokens: this.tokens, people: this.people,
    }, {
      queryFn: this.narratorOn ? this.queryFn : null, model: this.narratorModel, claudePath: this.claudePath,
    });
    this.narratorCostUsd += written.costUsd;
    alive = false;
    await syncing;
    if (!this.gone) {
      // The last word may need more than one try to arrive.
      for (let attempt = 0; attempt < 5; attempt++) {
        if (await this.sync({ report: { headline: written.headline, markdown: written.markdown } })) break;
        if (this.gone) break;
        await this.sleep(this.syncMs);
      }
    }
    return { status: this.status, headline: written.headline, costUsd: this.costUsd, turns: this.turns };
  }
}
