// One supervised agent session: a Claude Code session this process hosts
// through the Agent SDK, synced with the cockpit every second or two.
//
// What the agent asks its human, and each step that needs approval, is raised
// in the cockpit as a request. The answer a person gives there comes back in a
// sync and is handed to the agent as the result of its own question, which is
// where droost takes a human's answer from.
import { execFileSync } from 'node:child_process';
import { GateGuard } from './guard.mjs';
import { narrate, report } from './narrator.mjs';
import { worktreeNote } from './worktree.mjs';

export const MODES = ['default', 'acceptEdits', 'auto'];
const MAX_DIFF = 1_048_576;

export const SUPERVISED_NOTE = [
  'You are running under a supervisor, not in a terminal with a person at it.',
  'A person is reachable only through AskUserQuestion: use it whenever the work needs a decision, a credential or a step done by hand.',
  'When the workflow gives you a question to ask (a hold, a sign-off on a plan or on finished work, an approval of an operator step), ask it exactly as the workflow wrote it: the same question, the same option labels, nothing reworded, merged or added, because the workflow matches the answer word for word.',
  'An operator step (a waiver, a bypass, a reset) is approved by the person through that question, never by asking them to type a command.',
  'Report progress in short plain lines.',
  'A gate run (droost workflow:run) spends a limited number of attempts: read its whole output, fix every failure, and only then run it again.',
].join(' ');

const clip = (text, most = 500) => {
  const s = String(text ?? '').replace(/\s+/g, ' ').trim();
  return s.length > most ? `${s.slice(0, most - 1)}…` : s;
};
const now = () => new Date().toISOString();

// A tool call in one line: what it runs or the file it touches. Never the
// whole input: no file contents, no environment.
export function summarise(tool, input) {
  const what = input?.command ?? input?.file_path ?? input?.path ?? input?.pattern ?? input?.url ?? input?.description ?? input?.skill ?? '';
  return clip(`${tool} ${typeof what === 'string' ? what : ''}`, 500);
}

function gitIn(cwd, ...args) {
  try {
    return execFileSync('git', args, { cwd, stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 64 * 1024 * 1024 }).toString();
  } catch {
    return null;
  }
}

export class SupervisedSession {
  constructor({
    cockpit, queryFn, cwd, ticket = null, title = '', prompt, mode = 'auto', model, host = '',
    narrator = true, narratorModel = 'haiku', narratorEvery = 60_000, idleMs = 240 * 60_000, syncMs = 1500,
    claudePath, maxCostUsd, log = () => {}, guard, git = gitIn, sleep = (ms) => new Promise((r) => setTimeout(r, ms)), opened = null,
    worktree = null,
  }) {
    if (!MODES.includes(mode)) throw new Error(`a session runs in ${MODES.join(', ')}, not "${mode}": none of them skips permissions.`);
    Object.assign(this, { cockpit, queryFn, cwd, ticket, title, prompt, mode, model, host, narratorModel, narratorEvery, idleMs, syncMs, claudePath, maxCostUsd, log, git, sleep });
    this.narratorOn = narrator;
    // With --worktrees: { dir, cwd, branch, base, checkout } of the ticket's
    // own worktree, which cwd is in; null when it works in the checkout.
    this.worktree = worktree;
    if (worktree) this.cwd = worktree.cwd;
    this.budgetStep = maxCostUsd; // what one allotment is, when a person hands back a session over its cost
    this.overBudget = false;
    this.guard = guard ?? new GateGuard(this.cwd);
    this.id = opened?.id ?? null; // the cockpit's id for this session; set when the queue opened it with the ticket
    this.status = 'starting';
    this.sessionId = null; // the agent session's own id
    this.lastText = '';
    this.costUsd = 0;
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
    this.q = null;
    this.toolNames = new Map();
    this.report = null;
    this.gone = false; // the cockpit said the session or the seat is over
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
    // The cockpit may be out of reach for a moment. The agent waits; the
    // request is not dropped.
    for (;;) {
      if (this.ending || signal?.aborted) return null;
      try {
        raised = await this.cockpit.request(this.id, payload);
        break;
      } catch (err) {
        if (err.status && err.status !== 0 && err.status < 500) {
          this.event('error', `the cockpit refused a request: ${err.message}`);
          return null;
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

  canUseTool = async (tool, input, options = {}) => {
    if (tool === 'AskUserQuestion') {
      const questions = Array.isArray(input?.questions) ? input.questions : [];
      const answer = await this.ask(
        { kind: 'question', questions: questions.map((q) => ({ question: q.question, header: q.header, options: q.options, multiSelect: q.multiSelect === true })) },
        questions.map((q) => `${q.question} [${(q.options || []).map((o) => o.label).join(' / ')}]`).join(' | '),
        options.signal,
      );
      if (!answer || !Array.isArray(answer.answers)) {
        return { behavior: 'deny', message: 'The supervisor paused or stopped before a person answered.', interrupt: true };
      }
      // The answer is a person's words, handed on as data and nothing else.
      const answers = {};
      questions.forEach((q, i) => { answers[q.question] = String(answer.answers[i] ?? ''); });
      const asked = clip(questions.map((q) => q.question).join(' / '), 160);
      // An answer from the record is one a person gave before and asked the
      // cockpit to keep: nobody stepped in this time, and the report says so.
      this.people.push(answer.from_record
        ? `The cockpit answered "${asked}" from the record with "${clip(answer.answers.join(' / '), 160)}"`
        : `${answer.by || 'A person'} answered "${asked}" with "${clip(answer.answers.join(' / '), 160)}"`);
      this.toNarrate.push({ type: 'answered', at: now(), summary: clip(answer.answers.join(' / '), 300) });
      this.guard.note('AskUserQuestion', {});
      return { behavior: 'allow', updatedInput: { ...input, answers } };
    }
    const line = summarise(tool, input);
    const answer = await this.ask(
      { kind: 'approval', tool, title: clip(options.title || '', 250), reason: clip(options.decisionReason || '', 1900), summary: line },
      `approval for ${line}`,
      options.signal,
    );
    if (answer?.decision === 'allow') {
      this.people.push(`${answer.by || 'A person'} approved ${clip(line, 160)}`);
      return { behavior: 'allow', updatedInput: input };
    }
    if (answer) this.people.push(`${answer.by || 'A person'} denied ${clip(line, 160)}${answer.message ? ` (${clip(answer.message, 160)})` : ''}`);
    return { behavior: 'deny', message: answer?.message || (answer ? 'Denied by the person supervising.' : 'The supervisor paused or stopped before a person answered.'), interrupt: !answer };
  };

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
        cost_usd: this.costUsd,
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
      if ([401, 403, 404, 409].includes(err.status)) {
        this.gone = true;
        this.log(`the cockpit ended this session: ${err.message}`);
        this.end('stop');
      }
      return false;
    }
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
        await this.q?.setPermissionMode(command.mode);
        this.mode = command.mode;
        this.event('mode', `approvals are now ${command.mode}`);
      } catch (err) {
        this.event('error', `could not switch approvals to ${command.mode}: ${err.message}`);
      }
    } else if (command.type === 'model' && typeof command.model === 'string') {
      try {
        await this.q?.setModel(command.model);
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
      await this.q?.interrupt();
    } catch {
      // Nothing was running.
    }
    this.closeInput();
  }

  // ---- the agent's own messages -----------------------------------------------
  take(message) {
    if (message.type === 'system' && message.subtype === 'init') {
      this.sessionId = message.session_id;
      if (message.model) this.model = message.model;
    } else if (message.type === 'assistant') {
      for (const block of message.message?.content || []) {
        if (block.type === 'text' && block.text?.trim()) {
          this.lastText = clip(block.text, 3900);
          this.event('text', block.text);
        } else if (block.type === 'tool_use') {
          this.toolNames.set(block.id, block.name);
          this.event('tool', summarise(block.name, block.input));
        }
      }
    } else if (message.type === 'user' && Array.isArray(message.message?.content)) {
      for (const block of message.message.content) {
        if (block.type !== 'tool_result' || !block.is_error) continue;
        const text = typeof block.content === 'string' ? block.content : (block.content || []).map((c) => c.text || '').join(' ');
        this.event('tool_error', `${this.toolNames.get(block.tool_use_id) || 'a step'} failed: ${text}`);
      }
    } else if (message.type === 'result') {
      if (typeof message.total_cost_usd === 'number') this.costUsd = message.total_cost_usd;
      if (typeof message.num_turns === 'number') this.turns = message.num_turns;
      this.event('result', `a turn ended (${message.subtype})${message.result ? `: ${message.result}` : ''}`);
      if (this.maxCostUsd && this.costUsd >= this.maxCostUsd && !this.ending) {
        // Over what a person said it may cost: paused for them, never left
        // running and never quietly ended.
        this.event('error', `the work has cost $${this.costUsd.toFixed(2)}, over the $${this.maxCostUsd.toFixed(2)} it was given: paused for a person to decide`);
        this.overBudget = true;
        this.end('pause');
      }
      return true;
    }
    return false;
  }

  hooks() {
    return {
      PreToolUse: [{ hooks: [async (input) => {
        const reason = this.guard.check(input.tool_name, input.tool_input);
        if (!reason) return {};
        this.event('guard', `refused a gate run with nothing changed: ${summarise(input.tool_name, input.tool_input)}`);
        return { hookSpecificOutput: { hookEventName: 'PreToolUse', permissionDecision: 'deny', permissionDecisionReason: reason } };
      }] }],
      PostToolUse: [{ hooks: [async (input) => {
        this.guard.note(input.tool_name, input.tool_input);
        return {};
      }] }],
    };
  }

  // The change the work has made, sent when a turn ends.
  async sendDiff() {
    if (!this.ticket) return;
    // In a worktree the change is everything on the ticket's branch, what is
    // committed and what is not, against the commit the branch began at.
    const base = this.worktree ? this.worktree.base : 'HEAD';
    const diff = this.git(this.cwd, 'diff', '--no-color', '--no-ext-diff', base, '--');
    if (!diff) return;
    const head = (this.git(this.cwd, 'rev-parse', '--short', 'HEAD') || '').trim();
    try {
      // One byte over the limit tells the cockpit the diff was cut.
      await this.cockpit.putDiff(this.ticket, diff.length > MAX_DIFF ? diff.slice(0, MAX_DIFF + 1) : diff, base, head);
    } catch {
      // The diff is a courtesy: the session does not depend on it.
    }
  }

  // One stretch of the agent working, from a first message to the end of the
  // input: until it is done, stopped, paused or it fails.
  async stretch(firstPrompt) {
    this.closed = false;
    this.ending = null;
    this.queue = [];
    this.push(firstPrompt);
    let idle = null;
    this.q = this.queryFn({
      prompt: this.input(),
      options: {
        cwd: this.cwd,
        resume: this.sessionId || undefined,
        settingSources: ['user', 'project', 'local'],
        systemPrompt: { type: 'preset', preset: 'claude_code', append: this.worktree ? `${SUPERVISED_NOTE} ${worktreeNote(this.worktree)}` : SUPERVISED_NOTE },
        permissionMode: this.mode,
        model: this.model,
        canUseTool: this.canUseTool,
        hooks: this.hooks(),
        pathToClaudeCodeExecutable: this.claudePath,
      },
    });
    try {
      for await (const message of this.q) {
        clearTimeout(idle);
        const turnEnded = this.take(message);
        if (!turnEnded) continue;
        // The change is sent however the turn ended, a pause included.
        await this.sendDiff();
        if (this.ending) continue;
        this.status = 'idle';
        this.flushNarrator();
        idle = setTimeout(() => {
          this.ending = 'done';
          this.closeInput();
        }, this.idleMs);
        idle.unref?.();
        if (this.once) {
          this.ending = 'done';
          this.closeInput();
        }
      }
    } catch (err) {
      if (!this.ending) {
        this.ending = 'error';
        this.event('error', err?.message || String(err));
      }
    } finally {
      clearTimeout(idle);
      this.q = null;
    }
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
      this.breakGlass = this.sessionId ? `cd ${JSON.stringify(this.cwd)} && claude --resume ${this.sessionId}` : '';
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
    const written = await report(this.journalKept, { title: this.title, status: this.status, turns: this.turns, costUsd: this.costUsd, people: this.people }, {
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
