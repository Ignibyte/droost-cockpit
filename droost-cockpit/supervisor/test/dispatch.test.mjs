// What a supervisor does between sessions: its look at its own checkout,
// what it asks of the queue, and what a session it starts knows of both.
// Nothing here calls a real model or runs git; the supervisor's own command
// is started against a stand-in cockpit on 127.0.0.1, and a stand-in codex.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { randomBytes } from 'node:crypto';
import { spawn, spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { budget, checkout, firstWords, FIRST_WORDS, look, NO_MAX_COST, work } from '../lib/dispatch.mjs';
import { SupervisedSession } from '../lib/session.mjs';
import { GateGuard } from '../lib/guard.mjs';

// A git that answers what a test says the checkout is like.
const gitThat = ({ inside = 'true\n', status = '' } = {}) => (cwd, ...args) => {
  if (args[0] === 'rev-parse') return inside;
  if (args[0] === 'status') return status;
  return null;
};

test('a checkout with work in it that is not committed starts no ticket, and says what to do', () => {
  const dirty = checkout('/work/site', { git: gitThat({ status: ' M web/themes/site/footer.css\n M composer.lock\nA  notes.md\n M a.php\n' }) });
  assert.equal(dirty.ok, false);
  assert.match(dirty.reason, /4 files with changes that are not committed \(web\/themes\/site\/footer\.css, composer\.lock, notes\.md, …\)/);
  assert.match(dirty.reason, /Commit or stash them/);

  assert.deepEqual(checkout('/work/site', { git: gitThat() }), { ok: true, reason: '' });
  assert.equal(checkout('/work/site', { allowDirty: true, git: gitThat({ status: ' M a.php\n' }) }).ok, true, 'unless the person said a dirty checkout is fine');
});

test('a folder that is no git checkout starts no ticket', () => {
  const none = checkout('/tmp/elsewhere', { git: () => null });
  assert.equal(none.ok, false);
  assert.match(none.reason, /is not a git checkout/);
  assert.equal(checkout('/tmp/elsewhere', { allowDirty: true, git: () => null }).ok, false, 'whatever else is allowed');
});

test('the person\'s own check has to succeed, and its last line is the reason when it does not', () => {
  const ran = [];
  const shell = (status, output, timedOut = false) => (cwd, command) => {
    ran.push([cwd, command]);
    return { status, output, timedOut };
  };
  const failed = checkout('/work/site', { git: gitThat(), command: 'ddev drush status', shell: shell(1, 'Starting…\n\n  Drupal is not installed.  \n') });
  assert.deepEqual(ran, [['/work/site', 'ddev drush status']]);
  assert.deepEqual(failed, { ok: false, reason: 'The supervisor\'s own check failed (ddev drush status): Drupal is not installed.' });

  assert.equal(checkout('/work/site', { git: gitThat(), command: 'true', shell: shell(0, '') }).ok, true);
  assert.match(checkout('/work/site', { git: gitThat(), command: 'sleep 999', shell: shell(null, '', true) }).reason, /did not end in two minutes/);
  ran.length = 0;
  checkout('/work/site', { git: gitThat({ status: ' M a.php\n' }), command: 'true', shell: shell(0, '') });
  assert.deepEqual(ran, [], 'it is not run in a checkout that is already unfit');
});

// A cockpit that keeps what it was asked and answers what a test set.
class FakeDesk {
  constructor(given) {
    this.given = given;
    this.asked = [];
    this.beats = [];
  }

  async queueNext(data) {
    this.asked.push(data);
    return this.given;
  }

  async heartbeat(state, note) {
    this.beats.push([state, note]);
  }
}

test('an unfit checkout is said at the cockpit, and the queue is not asked', async () => {
  const desk = new FakeDesk({ ticket: { id: 'TICKET-1' } });
  const found = await look({ cockpit: desk, fit: () => ({ ok: false, reason: 'The checkout has 1 file with changes.' }) });

  assert.deepEqual(found, { ticket: null, why: 'The checkout has 1 file with changes.', blocked: true });
  assert.deepEqual(desk.beats, [['blocked', 'The checkout has 1 file with changes.']]);
  assert.deepEqual(desk.asked, [], 'a ticket it could not start is not taken from the queue');
});

test('the queue is asked for the ticket and the session in one step, and why there is none is said', async () => {
  const session = { cwd: '/work/site', host: 'studio.local', permission_mode: 'auto' };
  const given = { ticket: { id: 'TICKET-4', title: 'News page' }, why: '', session: { id: 31 }, session_budget_usd: 3 };
  const desk = new FakeDesk(given);
  assert.equal(await look({ cockpit: desk, fit: () => ({ ok: true, reason: '' }), wanted: 'TICKET-4', session }), given);
  assert.deepEqual(desk.asked, [{ ticket: 'TICKET-4', session }]);
  assert.deepEqual(desk.beats, [], 'the session it starts says the rest');

  const held = new FakeDesk({ ticket: null, why: 'the queue is held by Chad: nothing starts until it is released.' });
  const none = await look({ cockpit: held, fit: () => ({ ok: true, reason: '' }), session });
  assert.deepEqual(none, { ticket: null, why: 'the queue is held by Chad: nothing starts until it is released.', blocked: false });
  assert.deepEqual(held.beats, [['idle', 'the queue is held by Chad: nothing starts until it is released.']]);
  assert.deepEqual(held.asked, [{ ticket: undefined, session }]);
});

test('a session may cost what its seat\'s setting says in the queue\'s answer, and with none there is no limit', () => {
  assert.equal(budget({ session_budget_usd: 3 }.session_budget_usd), 3);
  assert.equal(budget(2.5), 2.5);
  for (const none of [null, undefined, 0, -1, Number.NaN, Number.POSITIVE_INFINITY, '3']) {
    assert.equal(budget(none), undefined, `${String(none)} is no limit`);
  }
  assert.equal(budget({ ticket: {}, run_budget_usd: 3 }.session_budget_usd), undefined, 'the project\'s old limit is not read');
  // The supervisor reads the queue's answer, and nothing a person typed.
  const script = fs.readFileSync(fileURLToPath(new URL('../bin/supervisor.mjs', import.meta.url)), 'utf8');
  assert.match(script, /budget\(given\.session_budget_usd\)/);
  assert.doesNotMatch(script, /run_budget_usd/);
});

test('the agent is first told the project\'s words, unless the person who started the supervisor said their own', () => {
  const ticket = { id: 'TICKET-4', title: 'News page', body: 'List the news, newest first.' };
  const given = 'Build TICKET-4 the way this project does.';

  assert.equal(firstWords({ given, ticket }), given, 'the queue gives them filled in, and they are passed on as they are');
  assert.equal(
    firstWords({ own: 'Do {ticket} ("{title}"): {body}', given, ticket }),
    'Do TICKET-4 ("News page"): List the news, newest first.',
    '--prompt comes first, filled in here',
  );

  // A cockpit older than the setting gives none: never nothing, and no
  // command or path that only some projects have.
  for (const none of [undefined, null, '', '   ']) {
    const told = firstWords({ given: none, ticket });
    assert.match(told, /^Work on ticket TICKET-4: News page\n\nList the news, newest first\.\n\nBefore you change anything/);
    assert.match(told, /the run is tied to TICKET-4/);
    assert.doesNotMatch(told, /[{}]/);
  }
  assert.doesNotMatch(FIRST_WORDS, /workflow:run|vendor\/bin/);
  assert.match(firstWords({ ticket: { id: 'TICKET-5', title: 'Bare' } }), /Bare\n\nThe ticket has no text of its own: what is to be built is in its spec\.\n\nBefore/);
});

// The session's own stand-ins, as in session.test.mjs.
class FakeCockpit {
  constructor() {
    this.syncs = [];
    this.requests = [];
    this.opened = 0;
    this.toAnswer = [];
    this.toCommand = [];
    this.acked = { commands: new Set(), answers: new Set() };
  }

  async openSession() {
    this.opened++;
    return { id: 7 };
  }

  async request(id, payload) {
    this.requests.push({ id, payload });
    return { id: 100 + this.requests.length };
  }

  async sync(id, body) {
    this.syncs.push({ id, ...body });
    for (const taken of body.ack_commands || []) this.acked.commands.add(taken);
    for (const taken of body.ack_answers || []) this.acked.answers.add(taken);
    return {
      session: { id },
      commands: this.toCommand.filter((c) => !this.acked.commands.has(c.id)),
      answers: this.toAnswer.filter((a) => !this.acked.answers.has(a.request)),
    };
  }

  async putDiff() {}

  last() {
    return this.syncs.at(-1);
  }
}

function fakeQuery(script, calls = []) {
  return ({ prompt, options }) => {
    calls.push(options);
    const run = script({ prompt, options });
    return {
      [Symbol.asyncIterator]: () => run,
      interrupt: async () => {},
      setPermissionMode: async () => {},
      setModel: async () => {},
      close: () => {},
    };
  };
}

const init = { type: 'system', subtype: 'init', session_id: 'sess-1', model: 'model-x' };
const result = (cost) => ({ type: 'result', subtype: 'success', num_turns: 2, total_cost_usd: cost, result: 'done' });

function session(cockpit, script, extra = {}) {
  return new SupervisedSession({
    cockpit,
    queryFn: fakeQuery(script),
    cwd: '/work/site',
    ticket: 'TICKET-1',
    title: 'TICKET-1 Fix the footer',
    prompt: 'Build TICKET-1.',
    narrator: false,
    syncMs: 5,
    idleMs: 60_000,
    git: () => null,
    guard: new GateGuard('/work/site', { fingerprint: () => 'tree-a' }),
    ...extra,
  });
}

test('a session the queue opened is not opened a second time', async () => {
  const cockpit = new FakeCockpit();
  const supervised = session(cockpit, async function* () {
    yield init;
    yield result(0.1);
  }, { opened: { id: 31 } });

  await supervised.run({ once: true });

  assert.equal(cockpit.opened, 0);
  assert.ok(cockpit.syncs.length > 0 && cockpit.syncs.every((s) => s.id === 31), 'it syncs the one the queue opened');
});

test('an answer from the record is told as the record\'s, not as a person stepping in', async () => {
  const cockpit = new FakeCockpit();
  let got;
  const supervised = session(cockpit, async function* ({ options }) {
    yield init;
    cockpit.toAnswer.push({ request: 101, kind: 'question', answers: ['The site\'s own'], by: 'the record', by_person: false, from_record: true });
    got = await options.canUseTool('AskUserQuestion', { questions: [{ question: 'Which theme?', options: [{ label: 'Olivero' }, { label: 'The site\'s own' }] }] }, {});
    yield result(0.1);
  });

  await supervised.run({ once: true });

  assert.deepEqual(got.updatedInput.answers, { 'Which theme?': 'The site\'s own' }, 'the agent gets it as any answer');
  assert.match(cockpit.last().report.markdown, /The cockpit answered "Which theme\?" from the record with "The site's own"/);
  assert.doesNotMatch(cockpit.last().report.markdown, /the record answered/);
});

test('a pause by the cockpit says so, with why', async () => {
  const cockpit = new FakeCockpit();
  let stretches = 0;
  const supervised = session(cockpit, async function* () {
    stretches++;
    if (stretches === 1) {
      yield init;
      cockpit.toCommand.push({ id: 1, type: 'pause', by: 'the cockpit', reason: 'It ran one command 5 times in a row: ddev drush cr' });
      await new Promise((resolve) => setTimeout(resolve, 40));
      return;
    }
    yield result(0.2);
  });
  const handBack = setInterval(() => {
    if (cockpit.last()?.status === 'paused' && !cockpit.toCommand.some((c) => c.id === 2)) {
      cockpit.toCommand.push({ id: 2, type: 'resume', text: 'Clear the cache once.' });
    }
  }, 5);

  await supervised.run({ once: true });
  clearInterval(handBack);

  assert.match(cockpit.last().report.markdown, /The cockpit paused the session: It ran one command 5 times in a row: ddev drush cr/);
  assert.doesNotMatch(cockpit.last().report.markdown, /A person paused/);
});

test('handed back over its cost, a session goes on with the same amount again, not a pause each turn', async () => {
  const cockpit = new FakeCockpit();
  let stretches = 0;
  const supervised = session(cockpit, async function* () {
    stretches++;
    if (stretches === 1) {
      yield init;
      yield result(2.4);
      return;
    }
    // Handed back: two more turns in the session that was resumed.
    yield result(3.1);
    yield result(4.6);
  }, { maxCostUsd: 2 });
  // Counted by what the session says of itself: two pauses can fall between
  // two syncs, and the status alone would show one.
  const pauses = () => cockpit.syncs.flatMap((s) => s.events || []).filter((e) => e.summary === 'paused: released to a person').length;
  let handed = 0;
  const handBack = setInterval(() => {
    if (cockpit.last()?.status === 'paused' && handed < pauses()) {
      handed++;
      cockpit.toCommand.push(handed === 1 ? { id: handed, type: 'resume', text: 'Go on.' } : { id: handed, type: 'stop' });
    }
  }, 5);

  const ended = await supervised.run();
  clearInterval(handBack);

  // $2.40 is over $2: paused. Handed back, it may cost $4.40: $3.10 goes on,
  // $4.60 pauses it again.
  const over = cockpit.syncs.flatMap((s) => s.events || []).filter((e) => e.type === 'error').map((e) => e.summary.slice(0, 27));
  assert.deepEqual(over, ['the work has cost $2.40, ov', 'the work has cost $4.60, ov'], 'the turn that cost $3.10 did not pause it');
  assert.equal(stretches, 2);
  assert.equal(pauses(), 2);
  assert.ok(cockpit.syncs.flatMap((s) => s.events || []).some((e) => e.summary.includes('it may now cost $4.40 in all')));
  assert.equal(ended.status, 'stopped');
});

// A ticket's worktree, as lib/worktree.mjs places one.
const worktree = {
  dir: '/work/site/.worktrees/TICKET-1',
  cwd: '/work/site/.worktrees/TICKET-1/web',
  branch: 'cockpit/TICKET-1',
  base: '3f9a1c2d4e5b6a7980c1d2e3f4a5b6c7d8e9f001',
  checkout: '/work/site',
  made: true,
};

test('the agent works in the ticket\'s worktree with --worktrees, and in the checkout without', async () => {
  for (const [given, where] of [[worktree, worktree.cwd], [null, '/work/site']]) {
    const calls = [];
    const cockpit = new FakeCockpit();
    await new SupervisedSession({
      cockpit,
      queryFn: fakeQuery(async function* () {
        yield init;
        yield result(0.1);
      }, calls),
      cwd: '/work/site',
      worktree: given,
      ticket: 'TICKET-1',
      prompt: 'Build TICKET-1.',
      narrator: false,
      syncMs: 5,
      git: () => null,
      guard: new GateGuard('/work/site', { fingerprint: () => 'tree-a' }),
    }).run({ once: true });
    assert.equal(calls[0].cwd, where);
  }
});

test('a session in a worktree says where it works in each sync, in a line of its own and in the command for working by hand', async () => {
  const cockpit = new FakeCockpit();
  let stretches = 0;
  const supervised = session(cockpit, async function* () {
    stretches++;
    if (stretches === 1) {
      yield init;
      cockpit.toCommand.push({ id: 1, type: 'pause', by: 'Chad' });
      await new Promise((resolve) => setTimeout(resolve, 40));
      return;
    }
    yield result(0.2);
  }, { worktree });
  let seen = '';
  const handBack = setInterval(() => {
    if (cockpit.last()?.status === 'paused' && !cockpit.toCommand.some((c) => c.id === 2)) {
      seen = cockpit.last().break_glass;
      cockpit.toCommand.push({ id: 2, type: 'resume', text: 'Go on.' });
    }
  }, 5);

  await supervised.run({ once: true });
  clearInterval(handBack);

  assert.ok(cockpit.syncs.length > 2);
  assert.ok(cockpit.syncs.every((s) => s.cwd === worktree.cwd), 'every sync carries the worktree\'s folder');
  const lines = cockpit.syncs.flatMap((s) => s.events || []).map((e) => `${e.type}: ${e.summary}`);
  assert.ok(lines.includes(`result: works in the git worktree ${worktree.cwd}, on the branch cockpit/TICKET-1, which began at ${worktree.base}`), lines.join('\n'));
  assert.equal(seen, `cd "${worktree.cwd}" && claude --resume sess-1`);

  // Without a worktree, nothing of the kind.
  const plain = new FakeCockpit();
  await session(plain, async function* () {
    yield init;
    yield result(0.1);
  }).run({ once: true });
  assert.ok(plain.syncs.every((s) => !('cwd' in s)), 'a sync without a worktree carries no cwd');
  assert.ok(!plain.syncs.flatMap((s) => s.events || []).some((e) => /worktree/.test(e.summary)));
});

test('a session in a worktree is told where it works and what to leave alone, whatever its first words', async () => {
  for (const prompt of ['Build TICKET-1 the way this project does.', firstWords({ own: 'Do {ticket} now.', ticket: { id: 'TICKET-1', title: 'Footer' } })]) {
    const calls = [];
    await session(new FakeCockpit(), async function* () {
      yield init;
      yield result(0.1);
    }, { worktree, prompt, queryFn: fakeQuery(async function* () {
      yield init;
      yield result(0.1);
    }, calls) }).run({ once: true });
    const told = calls[0].systemPrompt.append;
    assert.match(told, /^You are running under a supervisor/, 'the supervisor\'s own note stays');
    assert.ok(told.includes('You work in a git worktree of its own: the folder /work/site/.worktrees/TICKET-1, on the branch cockpit/TICKET-1.'), told);
    assert.ok(told.includes('It belongs to the checkout at /work/site.'));
    assert.ok(told.includes('Commit your work on the branch cockpit/TICKET-1.'));
    assert.match(told, /Leave the checkout's own files and its branch alone/);
  }

  const calls = [];
  await session(new FakeCockpit(), null, { queryFn: fakeQuery(async function* () {
    yield init;
    yield result(0.1);
  }, calls) }).run({ once: true });
  assert.doesNotMatch(calls[0].systemPrompt.append, /worktree|checkout's own files/, 'a session without a worktree is told none of it');
});

// A cockpit for one ticket's work: the syncs, what the queue says of the
// ticket and the releases.
class WorkDesk extends FakeCockpit {
  constructor(item) {
    super();
    this.state = item;
    this.released = [];
  }

  async item() {
    return this.state;
  }

  async release(id, reason) {
    this.released.push([id, reason]);
  }
}

test('when the worktree cannot be made or set up, no agent starts, the queue\'s session ends as an error that says why, and the seat lets go', async () => {
  const given = { ticket: { id: 'TICKET-1', title: 'Fix the footer' }, session: { id: 31 } };
  const cases = [
    { placeFn: () => ({ ok: false, reason: 'No worktree for TICKET-1: git refused: fatal: invalid reference: HEAD' }), why: /git refused: fatal: invalid reference: HEAD$/ },
    { placeFn: () => ({ ok: true, worktree }), setUpFn: async () => ({ ok: false, reason: 'The worktree\'s setup (composer install) failed: Your lock file is out of date' }), why: /failed: Your lock file is out of date$/ },
  ];
  for (const { placeFn, setUpFn, why } of cases) {
    const desk = new WorkDesk({ status: 'ready', assignee: 'agent' });
    const calls = [];
    let made = 0;
    const ended = await work({
      cockpit: desk, given, seat: { name: 'agent' }, dir: '/work/site', worktrees: true, setup: 'composer install', placeFn, setUpFn,
      makeSession: (wt) => {
        made++;
        return session(desk, null, { worktree: wt, queryFn: fakeQuery(async function* () {}, calls) });
      },
    });
    assert.equal(made, 0);
    assert.equal(calls.length, 0, 'the query is never called');
    assert.equal(ended.status, 'error');
    assert.equal(desk.syncs.length, 1);
    assert.deepEqual([desk.syncs[0].id, desk.syncs[0].status, desk.syncs[0].events[0].type], [31, 'error', 'error']);
    assert.match(desk.syncs[0].events[0].summary, why);
    assert.equal(desk.released.length, 1);
    assert.equal(desk.released[0][0], 'TICKET-1');
  }

  // Set up, the session is made in the worktree; a ticket a run has taken
  // is not let go of.
  const desk = new WorkDesk({ status: 'in_progress', assignee: 'agent' });
  let into = null;
  await work({
    cockpit: desk, given, seat: { name: 'agent' }, dir: '/work/site', worktrees: true,
    placeFn: () => ({ ok: true, worktree }), setUpFn: async () => ({ ok: true, ran: true, reason: '' }),
    makeSession: (wt) => {
      into = wt;
      return { run: async () => ({ status: 'done' }) };
    },
  });
  assert.equal(into, worktree);
  assert.deepEqual(desk.released, []);

  // Without --worktrees nothing is placed: the session is made in the checkout.
  let placed = 0;
  await work({
    cockpit: desk, given, seat: { name: 'agent' }, dir: '/work/site',
    placeFn: () => { placed++; return { ok: true, worktree }; },
    makeSession: (wt) => {
      into = wt;
      return { run: async () => ({ status: 'done' }) };
    },
  });
  assert.equal(placed, 0);
  assert.equal(into, null);
});

test('--worktree-setup without --worktrees is refused as the supervisor starts, before it looks for claude or the cockpit', () => {
  const script = fileURLToPath(new URL('../bin/supervisor.mjs', import.meta.url));
  const ran = spawnSync(process.execPath, [script, '--url=http://127.0.0.1:9', '--worktree-setup=composer install'], {
    env: { PATH: '/nowhere', HOME: process.env.HOME ?? '/' },
    timeout: 10_000,
  });
  assert.equal(ran.status, 2);
  assert.equal(ran.stderr.toString().trim(), 'cockpit-supervisor: --worktree-setup makes a ticket\'s worktree fit to work in, and there is none without --worktrees: give both, or neither.');

  const help = spawnSync(process.execPath, [script, '--help'], { timeout: 10_000 });
  assert.match(help.stdout.toString(), /--worktrees/);
  assert.match(help.stdout.toString(), /--worktree-setup=/);
});

test('when the seat\'s agent cannot be started here, no agent starts, the queue\'s session ends as an error that says why, and the seat lets go', async () => {
  const given = { ticket: { id: 'TICKET-1', title: 'Fix the footer' }, session: { id: 31 }, agent: 'codex' };
  const desk = new WorkDesk({ status: 'ready', assignee: 'agent' });
  let made = 0;
  let placed = 0;
  const ended = await work({
    cockpit: desk, given, seat: { name: 'agent' }, dir: '/work/site', worktrees: true,
    cannot: 'the seat now starts Codex, and `codex --version` did not succeed on this machine: install Codex.',
    placeFn: () => { placed++; return { ok: true, worktree }; },
    makeSession: () => { made++; return { run: async () => ({ status: 'done' }) }; },
  });
  assert.deepEqual([made, placed, ended.status], [0, 0, 'error'], 'no worktree is made and no agent starts');
  assert.deepEqual([desk.syncs[0].id, desk.syncs[0].status], [31, 'error']);
  assert.match(desk.syncs[0].events[0].summary, /^the seat now starts Codex, and `codex --version` did not succeed/);
  assert.equal(desk.released.length, 1);
  assert.match(desk.released[0][1], /^the supervisor cannot start its agent: the seat now starts Codex/);
});

// The stand-in cockpit a supervisor started as its own process is given
// (`node --import`): it answers in-process, and no socket is opened.
const COCKPIT_STAND_IN = fileURLToPath(new URL('./cockpit-stand-in.mjs', import.meta.url));

// A folder of commands for the PATH: a codex that works, one that does not,
// or none, and a home with no profile of its own.
function machine(codex) {
  const root = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'supervisor-start-')));
  for (const dir of ['bin', 'home', 'site']) fs.mkdirSync(path.join(root, dir));
  const scripts = {
    works: '#!/bin/sh\necho "codex-cli 0.154.0-stand-in"\n',
    broken: '#!/bin/sh\necho "Error: the codex binary is missing" >&2\nexit 1\n',
  };
  if (codex) fs.writeFileSync(path.join(root, 'bin', 'codex'), scripts[codex], { mode: 0o755 });
  return { bin: path.join(root, 'bin'), home: path.join(root, 'home'), site: path.join(root, 'site') };
}

// The supervisor started as a person would, in a seat the stand-in cockpit
// answers for. Answers its exit status and what it printed.
async function start(seat, codex, flags = []) {
  const where = machine(codex);
  const script = fileURLToPath(new URL('../bin/supervisor.mjs', import.meta.url));
  return await new Promise((resolve) => {
      const child = spawn(process.execPath, ['--import', COCKPIT_STAND_IN, script, '--url=https://cockpit.test', `--dir=${where.site}`, '--once', '--interval=2', ...flags], {
        env: { PATH: where.bin, HOME: where.home, DROOST_COCKPIT_TOKEN: randomBytes(16).toString('hex'), STAND_IN_SEAT: JSON.stringify(seat) },
      });
      let out = '';
      let err = '';
      child.stdout.on('data', (chunk) => { out += chunk; });
      child.stderr.on('data', (chunk) => { err += chunk; });
      const timer = setTimeout(() => child.kill('SIGKILL'), 15_000);
      child.on('exit', (status) => {
        clearTimeout(timer);
        resolve({ status, out, err: err.trim(), where });
      });
    });
}

const codexSeat = { name: 'site-agent', role: 'agent', project: 'demo', agent: 'codex' };

test('a Codex seat needs only codex: missing or broken, the supervisor refuses to start in one line, and does not ask for claude', async () => {
  const missing = await start(codexSeat, null);
  assert.equal(missing.status, 2);
  assert.equal(missing.err, 'cockpit-supervisor: the seat site-agent starts Codex, and `codex --version` did not succeed on this machine: install Codex, put it on the PATH and sign in to it (codex login).');

  const broken = await start(codexSeat, 'broken');
  assert.equal(broken.status, 2);
  assert.equal(broken.err.split('\n').length, 1, 'one line');
  assert.match(broken.err, /starts Codex, and `codex --version` did not succeed on this machine \(.*\/bin\/codex\)/);
  assert.doesNotMatch(missing.err + broken.err, /claude/);

  const works = await start(codexSeat, 'works');
  assert.equal(works.status, 1, 'it started, and found no ticket with --once');
  assert.equal(works.err, '');
  assert.match(works.out, /In the seat site-agent at .*, with Codex\./);
  assert.match(works.out, /Codex is codex-cli 0\.154\.0-stand-in; without the claude command, the journal is the agent's own words\./);
});

test('a Codex seat refuses --mode=acceptEdits as the supervisor starts, saying why', async () => {
  const edits = await start(codexSeat, 'works', ['--mode=acceptEdits']);
  assert.equal(edits.status, 2);
  assert.equal(edits.err, 'cockpit-supervisor: the seat site-agent starts Codex, and a Codex session runs in auto or default: acceptEdits has no match in Codex, whose sandbox already lets it change files in its folder without asking.');
});

test('--max-cost is refused as the supervisor starts, in any seat, with where the limit is set now, and --help does not offer it', async () => {
  const words = 'cockpit-supervisor: --max-cost is gone: what one session may cost is a setting of the seat. An admin sets it on the seat\'s page in the cockpit, or with `cockpit seat:limit <seat> <dollars>`; a seat with none has no limit.';
  for (const seat of [codexSeat, { ...codexSeat, agent: 'claude-code' }]) {
    const cost = await start(seat, 'works', ['--max-cost=5']);
    assert.equal(cost.status, 2, seat.agent);
    assert.equal(cost.err, words, seat.agent);
    assert.equal(cost.out, '', 'it did not start');
  }
  assert.equal(`cockpit-supervisor: ${NO_MAX_COST}`, words);

  const help = await start(codexSeat, 'works', ['--help']);
  assert.equal(help.status, 0);
  assert.match(help.out, /--idle-minutes=240/);
  assert.doesNotMatch(help.out, /max-cost/);
});

test('a Claude Code seat still needs claude, and a codex on the machine does not stand in for it', async (t) => {
  const where = machine('works');
  const login = spawnSync('/bin/sh', ['-lc', 'command -v claude'], { env: { PATH: where.bin, HOME: where.home } });
  if (login.status === 0) {
    t.skip(`this machine's login shell finds claude at ${login.stdout.toString().trim()} whatever the PATH`);
    return;
  }
  const seat = { name: 'site-agent', role: 'agent', project: 'demo', agent: 'claude-code' };
  const refused = await start(seat, 'works');
  assert.equal(refused.status, 2);
  assert.equal(refused.err, 'cockpit-supervisor: the claude command is not on this machine\'s PATH. The supervisor runs sessions with it, signed in as you.');

  // A cockpit older than the setting names no agent: Claude Code.
  const older = await start({ name: 'site-agent', role: 'agent', project: 'demo' }, 'works');
  assert.equal(older.err, refused.err);
});
