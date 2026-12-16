// The workflow's command: reads the arguments, does the one thing, says
// what happened. Exit 0: done. Exit 1: a gate blocks. Exit 2: refused.

import fs from 'node:fs';
import path from 'node:path';
import { loadConfig } from './config.mjs';
import { advance, approve, begin, ci, gate, reportable, reset, SCHEMA, status } from './engine.mjs';
import { cockpit, ENV, relay, TIMEOUT_MS } from './relay.mjs';
import { findTicket, listTickets, moveTicket, newTicket, queue, STATES } from './tickets.mjs';
import { Refusal } from './util.mjs';

const HELP = `The workflow: every change is a ticket taken through plan → code → test → document.

  workflow next                         what starts next and why, or why nothing does
  workflow run --ticket=<id>            begin a run on a ready ticket (--allow-dirty: over uncommitted work)
  workflow status [--json]              where the run is, changing nothing
  workflow gate                         run the current phase's gates and go nowhere
  workflow advance                      run the gates, and move on when none blocks
  workflow approve [--by=<name>]        the person's yes to a held phase
  workflow report [--json]              each phase, each gate's verdict and why
  workflow reset --force                give the run up; its ticket goes back to ready
  workflow relay [--all]                send a cockpit the events it has not taken (--all: the whole log)
  workflow ci                           every gate the levers name, and versions_agree, with no run: a push's check
                                        (--tag=<name>: the tag must be the version; on GitHub, a tag's push names it)

  workflow ticket list [--status=<s>]   the tickets
  workflow ticket show <id>             one ticket
  workflow ticket new "<title>"         file one in the backlog (--type=, --priority=)
  workflow ticket move <id> <state>     ${STATES.join(' | ')}

When workflow/state/cockpit.env names a cockpit (DROOST_COCKPIT_URL and
DROOST_COCKPIT_TOKEN), run, gate, advance, approve and reset end by relaying
the run's events to it. A cockpit that does not take them never holds a run.

The levers are workflow/workflow.config.mjs. More: workflow/README.md
`;

// The commands that end by relaying the run's events to a cockpit.
const RELAYED = ['run', 'gate', 'advance', 'approve', 'reset'];

/**
 * The tag a push is of: `--tag=<name>`, or the one GitHub names when the
 * push is of a tag. Null for a branch, a pull request or a checkout here.
 */
function pushedTag(flags, env) {
  if (typeof flags.tag === 'string') {
    return flags.tag;
  }
  return env.GITHUB_REF_TYPE === 'tag' && env.GITHUB_REF_NAME ? env.GITHUB_REF_NAME : null;
}

function parse(argv) {
  const words = [];
  const flags = {};
  for (const arg of argv) {
    const flag = /^--([a-z-]+)(?:=(.*))?$/.exec(arg);
    if (flag) {
      flags[flag[1]] = flag[2] ?? true;
    }
    else {
      words.push(arg);
    }
  }
  return { words, flags };
}

function gateLines(report) {
  const lines = [];
  for (const one of report.gates) {
    lines.push(`  ${one.verdict.padEnd(12)}${one.gate.padEnd(22)}${one.why ?? ''}`);
    if (one.verdict !== 'passed' && one.verdict !== 'skipped') {
      for (const line of one.detail ?? []) {
        lines.push(`      | ${line}`);
      }
    }
  }
  return lines;
}

function ticketLine(ticket, note = '') {
  return `  ${ticket.id.padEnd(11)}${ticket.status.padEnd(13)}${ticket.title}${note}`;
}

function nextLines(ctx) {
  const q = queue(ctx);
  const st = status(ctx);
  const lines = [];
  if (st.open) {
    lines.push(`A run is open: ${st.run.ticket} "${st.run.title}", at ${st.phase}${st.held ? ' (held for the person\'s yes)' : ''}. It comes first: workflow status`);
  }
  else if (q.next) {
    lines.push(`Next: ${q.next.id} "${q.next.title}". It is ready and first in order: workflow run --ticket=${q.next.id}`);
  }
  else if (q.ready.length > 0) {
    lines.push('Nothing starts: every ready ticket waits on one that is not done.');
  }
  else if (q.backlog.length > 0) {
    lines.push(`Nothing starts: no ticket is ready. Ready is the person's word to build one: workflow ticket move <id> ready`);
  }
  else {
    lines.push('Nothing starts: there is no ticket. File one: workflow ticket new "What is wanted"');
  }
  const part = (title, tickets, note = () => '') => {
    if (tickets.length > 0) {
      lines.push('', `${title} (${tickets.length})`, ...tickets.map((ticket) => ticketLine(ticket, note(ticket))));
    }
  };
  part('In progress', q.inProgress);
  part('In review, a person\'s to finish', q.review);
  part('Ready, in order', q.ready.map((one) => one.ticket), (ticket) => {
    const waits = q.ready.find((one) => one.ticket.id === ticket.id).waits;
    return waits.length > 0 ? `   (waits on ${waits.join(', ')})` : '';
  });
  part('Backlog, in order', q.backlog);
  lines.push('', `Done: ${q.done.length}`);
  return lines;
}

function statusLines(st) {
  if (!st.open) {
    return ['No run is open. workflow next says what starts next.'];
  }
  const { run } = st;
  const lines = [
    `${run.ticket}  ${run.title}`,
    `run ${run.run_id}, begun ${run.started_at.slice(0, 10)} at ${run.base_commit.slice(0, 7)}, ${run.mode}; spec ${run.spec}`,
    '',
  ];
  for (const [phase, state] of Object.entries(run.phases)) {
    const attempts = run.attempts.filter((one) => one.phase === phase).length;
    const approval = run.approvals.find((one) => one.phase === phase);
    lines.push(`  ${phase.padEnd(10)}${state.padEnd(9)}${attempts > 0 ? `${attempts} attempt(s)` : ''}${approval ? `   approved by ${approval.by}` : ''}`);
  }
  lines.push('', `${st.changed.length} file(s) differ from where the run began.`);
  if (st.leversChanged) {
    lines.push('The levers changed since the run began: it is refused until the file is put back, or the run is given up.');
  }
  else if (st.held) {
    lines.push(`${st.phase} is held for the person's yes: workflow approve`);
  }
  else if (st.blocking.length > 0) {
    lines.push(`${st.phase} waits on: ${st.blocking.map((one) => one.gate).join(', ')} (workflow report)`);
  }
  else {
    lines.push(`Do ${st.phase}'s work, then: workflow advance`);
  }
  return lines;
}

function reportLines(run) {
  if (!run) {
    return ['There is no run to report: none is open and none has ended.'];
  }
  const ended = run.outcome ? `, ${run.outcome} ${run.ended_at.slice(0, 10)}` : '';
  const lines = [
    `${run.ticket}  ${run.title}`,
    `run ${run.run_id}, begun ${run.started_at.slice(0, 10)} at ${run.base_commit.slice(0, 7)}${ended}`,
  ];
  for (const [phase, state] of Object.entries(run.phases)) {
    const attempts = run.attempts.filter((one) => one.phase === phase);
    const approval = run.approvals.find((one) => one.phase === phase);
    lines.push('', `${phase}: ${state}${attempts.length > 0 ? `, ${attempts.length} attempt(s)` : ''}${approval ? `, approved by ${approval.by}` : ''}`);
    if (attempts.length > 0) {
      lines.push(...gateLines(attempts[attempts.length - 1]));
    }
  }
  return lines;
}

function movedLines(result) {
  const lines = [...gateLines(result.report ?? { gates: [] })];
  if (result.report) {
    lines.push('');
  }
  if (result.outcome === 'blocked') {
    lines.push(`${result.phase} waits: a gate blocks. Fix what it names, then: workflow advance`);
  }
  else if (result.outcome === 'held') {
    lines.push(`${result.phase} passed its gates and is held for the person's yes. Show them what it produced; on their word: workflow approve`);
  }
  else if (result.outcome === 'advanced') {
    lines.push(`${result.phase} passed. Now: ${result.next}.`);
  }
  else if (result.outcome === 'completed') {
    lines.push(`${result.phase} passed, and the run is complete. ${result.run.ticket} is in review: done is a person's move (workflow ticket move ${result.run.ticket} done).`);
    lines.push(...(result.notes ?? []));
  }
  return lines;
}

/**
 * Runs one command. Answers the exit code; `out` takes the lines, `err` the
 * refusals and the relay's one line, `progress` the gates as they run.
 *
 * After run, gate, advance, approve and reset, the events a cockpit has not
 * taken are relayed to it, whatever the command answered; the command's own
 * exit code stands. `relayTimeout` is the time each request to the cockpit
 * is allowed, in milliseconds. `env` is where `ci` finds the tag GitHub
 * names on a tag's push.
 */
export async function main(argv, {
  root,
  env = process.env,
  out = console.log,
  err = (line) => process.stderr.write(`${line}\n`),
  progress = (line) => process.stderr.write(`${line}\n`),
  relayTimeout = TIMEOUT_MS,
} = {}) {
  const { words, flags } = parse(argv);
  const [command = 'help', ...rest] = words;
  const code = await perform(command, rest, flags, { root, out, err, progress, relayTimeout, env });
  if (RELAYED.includes(command) && !flags.help) {
    try {
      const ctx = { root, config: await loadConfig(root) };
      await relay(ctx, { timeout: relayTimeout, warn: err });
    }
    catch {
      // The relay never fails a command: levers that do not load were said
      // already, and a log that cannot be read waits for workflow relay.
    }
  }
  return code;
}

async function perform(command, rest, flags, { root, out, err, progress, relayTimeout, env }) {
  try {
    if (command === 'help' || flags.help) {
      out(HELP);
      return 0;
    }
    const ctx = { root, config: await loadConfig(root) };
    const say = (lines) => out(lines.join('\n'));
    const json = (value) => out(JSON.stringify(value, null, 2));
    switch (command) {
      case 'next':
        say(nextLines(ctx));
        return 0;

      case 'run': {
        const run = begin(ctx, flags.ticket === true ? null : flags.ticket ?? rest[0], { allowDirty: flags['allow-dirty'] === true });
        say([
          `${run.ticket} is in progress: run ${run.run_id}, from ${run.base_commit.slice(0, 7)}.`,
          `Now: ${run.current_phase}. Write the spec at ${run.spec} (from workflow/templates/spec.md), then: workflow advance`,
        ]);
        return 0;
      }

      case 'status': {
        const st = status(ctx);
        if (flags.json) {
          json(st);
        }
        else {
          say(statusLines(st));
        }
        return 0;
      }

      case 'gate': {
        const report = gate(ctx, { say: progress });
        say([...gateLines(report), '', report.advance ? `${report.phase}: no gate blocks.` : `${report.phase}: a gate blocks.`]);
        return report.advance ? 0 : 1;
      }

      case 'advance': {
        const result = advance(ctx, { say: progress });
        say(movedLines(result));
        return result.outcome === 'blocked' ? 1 : 0;
      }

      case 'approve': {
        const result = approve(ctx, flags.by === true ? null : flags.by, { say: progress });
        if (result.outcome === 'blocked') {
          say([...movedLines(result), 'Nothing is approved: what stands now does not pass the gates it passed when it was held.']);
          return 1;
        }
        say([`${result.approval.phase} approved by ${result.approval.by}.`, ...movedLines({ ...result, report: null })]);
        return 0;
      }

      case 'report': {
        const run = reportable(ctx);
        if (flags.json) {
          json(run);
        }
        else {
          say(reportLines(run));
        }
        return 0;
      }

      case 'reset': {
        const result = reset(ctx, { force: flags.force === true });
        say([`The run on ${result.run.ticket} is given up and kept in history. The ticket is ready again. What the run wrote is still in the checkout: git has it.`, ...result.notes]);
        return 0;
      }

      case 'ci': {
        const report = ci(ctx, { say: progress, tag: pushedTag(flags, env) });
        const blocking = report.gates.filter((one) => one.verdict === 'failed' || one.verdict === 'did_not_run');
        const named = cockpit(ctx);
        say([
          ...gateLines(report),
          '',
          blocking.length > 0
            ? `ci: ${blocking.map((one) => `${one.gate} ${one.verdict}`).join(', ')}.`
            : `ci: no gate blocks (${['passed', 'skipped'].map((verdict) => `${report.gates.filter((one) => one.verdict === verdict).length} ${verdict}`).join(', ')}).`,
          named === null
            ? `No cockpit is named in ${ctx.config.state}/${ENV}, so nothing is relayed: workflow ci records no run.`
            : `workflow ci records no run, so nothing goes to the cockpit at ${named.origin}.`,
        ]);
        return report.advance ? 0 : 1;
      }

      case 'relay': {
        const result = await relay(ctx, { all: flags.all === true, timeout: relayTimeout, warn: err });
        if (result === null) {
          throw new Refusal(`No cockpit is named. ${ctx.config.state}/cockpit.env names one: a line DROOST_COCKPIT_URL=<the cockpit's address> and a line DROOST_COCKPIT_TOKEN=<an agent seat's token>.`);
        }
        say([
          `The cockpit at ${result.origin} took ${result.taken} event(s); ${result.waiting} wait.`
          + (result.passedOver > 0 ? ` ${result.passedOver} line(s) of the log are not ${SCHEMA} and were passed over.` : ''),
        ]);
        return result.waiting === 0 ? 0 : 1;
      }

      case 'ticket': {
        const [verb = 'list', ...args] = rest;
        if (verb === 'list') {
          const tickets = listTickets(ctx).filter((one) => flags.status === undefined || one.status === flags.status);
          say(tickets.length > 0 ? tickets.map((ticket) => ticketLine(ticket)) : ['No ticket.']);
          return 0;
        }
        if (verb === 'show') {
          const ticket = findTicket(ctx, args[0] ?? '');
          out(fs.readFileSync(path.join(root, ticket.file), 'utf8'));
          return 0;
        }
        if (verb === 'new') {
          const ticket = newTicket(ctx, args.join(' '), {
            type: flags.type === undefined || flags.type === true ? 'feature' : flags.type,
            priority: flags.priority === undefined || flags.priority === true ? null : flags.priority,
          });
          say([`${ticket.id} is filed in the backlog: ${ticket.file}`, 'Say what is wanted in it. It starts once a person moves it to ready.']);
          return 0;
        }
        if (verb === 'move') {
          const ticket = moveTicket(ctx, args[0] ?? '', args[1] ?? '');
          say([`${ticket.id}: ${ticket.was} to ${ticket.status} (${ticket.file})`]);
          return 0;
        }
        throw new Refusal(`workflow ticket ${verb}: not a command. list, show, new or move.`);
      }

      default:
        throw new Refusal(`workflow ${command}: not a command. workflow help lists them.`);
    }
  }
  catch (error) {
    if (error instanceof Refusal) {
      err(error.message);
      return 2;
    }
    throw error;
  }
}
