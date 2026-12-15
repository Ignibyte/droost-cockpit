#!/usr/bin/env node
// The Droost Cockpit's supervisor: hosts an agent's session on this machine,
// Claude Code's or Codex's as its seat says, and dials in to the cockpit.
// Run it where the agent works, in a terminal you keep open.
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { Cockpit } from '../lib/cockpit.mjs';
import { NO_ACCEPT_EDITS } from '../lib/codex.mjs';
import { budget, firstWords, fitness, look, work } from '../lib/dispatch.mjs';
import { MODES, SupervisedSession } from '../lib/session.mjs';
import { letGo } from '../lib/worktree.mjs';

const HELP = `cockpit-supervisor --url=<the cockpit> --token-file=<file> [options]

Sits in an agent's seat and asks the cockpit's queue for work. The queue gives
it the next ready ticket that may start, as the project's limits allow; the
supervisor opens a session in the project's directory with the agent the seat
names, Claude Code or Codex, and works it. What the agent asks its human, and
each step that needs approval, appears on the cockpit's Questions page; the
answer given there goes back into the session.

  --url=…             the cockpit, e.g. https://cockpit.example or http://my-site.ddev.site:8786
  --token-file=…      a file holding DROOST_COCKPIT_TOKEN=<the seat's token>
  --dir=…             the project's checkout (default: here)
  --prompt='…'        what the agent is first told, in place of the project's own words
                      (set on its page in the cockpit); {ticket}, {title} and {body}
                      are filled in
  --ticket=ID         work this one ticket (it has to be handed to the seat)
  --mode=auto         approvals: auto (asks for what looks risky; for Codex, whenever
                      it asks to go beyond its sandbox), default (asks for everything
                      the project's settings do not allow; for Codex, every command
                      it does not count safe) or acceptEdits (Claude Code only).
                      There is no mode that skips permissions.
  --model=…           the agent's model (default: the agent's own default)
  --max-cost=USD      pause a session whose work has cost this much (the
                      project's own limit, set on the Queue page, also holds).
                      Not in a Codex seat: Codex reports tokens, not dollars.
  --allow-dirty       start a ticket though the checkout has uncommitted changes
  --preflight='…'     a command of your own that has to succeed in the checkout
                      before a ticket starts (the site is up, the branch is right)
  --worktrees         work each ticket in a git worktree of its own: the folder
                      .worktrees/<ticket id> of the checkout, on the branch
                      cockpit/<ticket id>, kept when the session ends. Files and
                      a branch, not a site: under ddev the site still serves the
                      checkout. Uncommitted changes in the checkout do not hold
                      a ticket back, and two supervisors may share the checkout.
  --worktree-setup='…'  a command of your own that makes a new worktree fit to
                      work in (e.g. composer install), run in it until it has
                      succeeded once; it has COCKPIT_TICKET, COCKPIT_WORKTREE and
                      COCKPIT_CHECKOUT. Only with --worktrees.
  --no-narrator       no plain-words journal (it is a small extra model call,
                      made with the claude command when it is on this machine)
  --narrator-model=…  default haiku
  --idle-minutes=240  end a session this long after its last turn
  --interval=20       seconds between looks for a ticket
  --once              work one ticket and exit (1 when there was none)
  --help

A Claude Code seat needs the claude command, signed in. A Codex seat needs the
codex command, signed in (codex login); \`codex --version\` has to succeed.
`;

const options = {};
for (const arg of process.argv.slice(2)) {
  const match = /^--([a-z][a-z-]*)(?:=([\s\S]*))?$/.exec(arg);
  if (!match) {
    console.error(`cockpit-supervisor does not take "${arg}".\n\n${HELP}`);
    process.exit(2);
  }
  options[match[1]] = match[2] ?? '1';
}
if (options.help) {
  process.stdout.write(HELP);
  process.exit(0);
}
const fail = (line) => {
  console.error(`cockpit-supervisor: ${line}`);
  process.exit(2);
};
if (!options.url) fail('name the cockpit: --url=…');
const mode = options.mode ?? 'auto';
if (!MODES.includes(mode)) fail(`--mode is ${MODES.join(', ')}. There is no mode that skips permissions.`);
const worktrees = Boolean(options.worktrees);
if (options['worktree-setup'] !== undefined && !worktrees) {
  fail('--worktree-setup makes a ticket\'s worktree fit to work in, and there is none without --worktrees: give both, or neither.');
}

let token = process.env.DROOST_COCKPIT_TOKEN ?? '';
if (options['token-file']) {
  let text = '';
  try {
    text = fs.readFileSync(options['token-file'], 'utf8');
  } catch {
    fail(`could not read ${options['token-file']}. Under ddev, run: ddev cockpit setup`);
  }
  token = (/^DROOST_COCKPIT_TOKEN=(.+)$/m.exec(text)?.[1] ?? text).trim();
}
if (!token) fail('no token: give --token-file=…, or set DROOST_COCKPIT_TOKEN.');

const cwd = path.resolve(options.dir ?? process.cwd());
if (!fs.existsSync(cwd)) fail(`${cwd} is not there.`);
const interval = Math.max(2, Number(options.interval ?? 20)) * 1000;
const say = (line) => process.stdout.write(`${new Date().toTimeString().slice(0, 8)} ${line}\n`);

const cockpit = new Cockpit(options.url, token);
let seat;
try {
  seat = await cockpit.seat();
} catch (err) {
  fail(err.status === 401 ? 'the cockpit does not know this token.' : err.message);
}
if (seat.role !== 'agent') fail(`the seat ${seat.name} is a ${seat.role}'s: a supervisor sits in an agent's seat.`);
// A cockpit older than the setting names no agent: Claude Code, as then.
const agent = seat.agent ?? 'claude-code';

// Each agent's command, as a login shell finds it.
const found = (name) => {
  const which = spawnSync('/bin/sh', ['-lc', `command -v ${name}`]);
  return which.status === 0 ? which.stdout.toString().trim() || undefined : undefined;
};
const claudePath = found('claude');
const codexPath = found('codex');
const ran = codexPath ? spawnSync(codexPath, ['--version'], { timeout: 20_000 }) : null;
const codexVersion = ran?.status === 0 ? ran.stdout.toString().trim().split('\n').at(-1) : '';
const noCodex = `\`codex --version\` did not succeed on this machine${codexPath ? ` (${codexPath})` : ''}: install Codex, put it on the PATH and sign in to it (codex login).`;
const noClaude = 'the claude command is not on this machine\'s PATH. The supervisor runs sessions with it, signed in as you.';

if (agent === 'codex') {
  if (mode === 'acceptEdits') fail(`the seat ${seat.name} starts Codex, and ${NO_ACCEPT_EDITS}`);
  if (options['max-cost'] !== undefined) fail(`the seat ${seat.name} starts Codex, and --max-cost is a limit in dollars it cannot keep: Codex reports tokens, not dollars.`);
  if (!codexVersion) fail(`the seat ${seat.name} starts Codex, and ${noCodex}`);
} else if (!claudePath) {
  fail(noClaude);
}

// The Agent SDK hosts Claude Code, and writes the journal with the claude
// command where there is one.
const sdk = await import('@anthropic-ai/claude-agent-sdk').catch(() => null);
if (!sdk && agent === 'claude-code') fail('the Agent SDK is not installed here: run `npm install --omit=dev` in the supervisor\'s folder.');
const query = sdk?.query ?? null;

say(`In the seat ${seat.name} at ${options.url}, working in ${cwd}, with ${agent === 'codex' ? 'Codex' : 'Claude Code'}.`);
if (codexVersion) say(`Codex is ${codexVersion}${agent === 'codex' && !claudePath ? '; without the claude command, the journal is the agent\'s own words' : ''}.`);

// Whether this machine can start the agent a ticket's session runs; '' when
// it can. The seat's agent may change between tickets.
const cannot = (wanted) => {
  if (wanted === 'codex') return codexVersion ? '' : `the seat now starts Codex, and ${noCodex}`;
  return claudePath && sdk ? '' : `the seat now starts Claude Code, and ${noClaude}`;
};

// A supervisor that restarts finds the sessions its last life left open, and
// closes them: nothing hosts them any more.
for (const left of await cockpit.openSessions().catch(() => [])) {
  const line = { type: 'error', at: new Date().toISOString(), summary: 'Its supervisor was restarted, so the session ended.' };
  await cockpit.sync(left.id, { status: 'stopped', events: [line] }).catch(() => {});
}

const about = { host: os.hostname(), supervisor: '0.4.0', ...(codexVersion ? { codex: codexVersion } : {}) };
let stopping = false;
let current = null;
process.on('SIGINT', () => {
  if (stopping) process.exit(130);
  stopping = true;
  say('Stopping: the session is being closed. Press Ctrl-C again to leave at once.');
  current?.end('stop');
});

const fit = fitness({ dir: cwd, worktrees, allowDirty: Boolean(options['allow-dirty']), command: options.preflight ?? '', seat: seat.name });
// The checkout a supervisor without worktrees held is let go of as it exits.
process.on('exit', () => letGo(fit.held()));
let lastWhy = '';

for (;;) {
  if (stopping) break;
  let given = { ticket: null, why: '' };
  try {
    // The queue opens the session with the ticket, in one step, so the
    // project's limit on how many are worked at once holds.
    given = await look({
      cockpit,
      fit,
      wanted: options.ticket,
      session: { cwd, host: os.hostname(), model: options.model, permission_mode: mode },
      about,
    });
  } catch (err) {
    if ([401, 403].includes(err.status)) fail('the seat has been ended.');
    given = { ticket: null, why: err.message };
  }
  const ticket = given.ticket;
  if (!ticket) {
    // Why there is no work is said once, not every time it is looked for.
    if (given.why !== lastWhy) say(`No ticket to start: ${given.why}`);
    lastWhy = given.why;
    if (options.once) process.exit(1);
    await new Promise((resolve) => setTimeout(resolve, interval));
    continue;
  }
  lastWhy = '';
  // The session runs the agent the seat names now, as the queue says.
  const runs = given.agent ?? agent;
  const maxCostUsd = runs === 'codex' ? undefined : budget(options['max-cost'] ? Number(options['max-cost']) : undefined, given.run_budget_usd);
  say(`${ticket.id}: opening a ${runs === 'codex' ? 'Codex' : 'Claude Code'} session for "${ticket.title}"${maxCostUsd ? `, to cost $${maxCostUsd.toFixed(2)} at most before it is paused` : ''}.`);
  const ended = await work({
    cockpit,
    given,
    seat,
    dir: cwd,
    worktrees,
    setup: options['worktree-setup'] ?? '',
    once: Boolean(options.once),
    log: say,
    cannot: cannot(runs),
    makeSession: (worktree) => {
      current = new SupervisedSession({
        cockpit,
        agent: runs,
        // The journal is a small model call with the claude command; without
        // it, the agent's own words.
        queryFn: claudePath ? query : null,
        codex: { command: [codexPath] },
        cwd,
        worktree,
        ticket: ticket.id,
        title: `${ticket.id} ${ticket.title}`,
        prompt: firstWords({ own: options.prompt, given: given.first_prompt, ticket }),
        mode,
        model: options.model,
        host: os.hostname(),
        claudePath,
        narrator: !options['no-narrator'],
        narratorModel: options['narrator-model'] ?? 'haiku',
        idleMs: Math.max(1, Number(options['idle-minutes'] ?? 240)) * 60_000,
        maxCostUsd,
        projectBudgetUsd: given.run_budget_usd ?? null,
        opened: given.session,
        log: say,
      });
      return current;
    },
  });
  current = null;
  if (options.once) process.exit(ended.status === 'error' ? 1 : 0);
}
process.exit(0);
