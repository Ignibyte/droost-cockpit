// A Codex session under the supervisor, against a stand-in for `codex
// app-server` (codex-stand-in.mjs, playing codex-plays.mjs) and a stand-in for
// the cockpit. Nothing here runs a real Codex, calls a model or opens a socket.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { CockpitError } from '../lib/cockpit.mjs';
import { SUPERVISED_NOTE, SupervisedSession } from '../lib/session.mjs';
import { GateGuard } from '../lib/guard.mjs';

const STAND_IN = fileURLToPath(new URL('./codex-stand-in.mjs', import.meta.url));

// A cockpit that keeps what it was sent and answers what a test queued.
class FakeCockpit {
  constructor() {
    this.answers = []; // given in turn, each as its request is raised
    this.requests = [];
    this.syncs = [];
    this.diffs = [];
    this.toAnswer = [];
    this.toCommand = [];
    this.acked = { commands: new Set(), answers: new Set() };
    this.onRequest = () => {};
  }

  async openSession(data) {
    this.opened = data;
    return { id: 7, status: 'starting' };
  }

  async request(id, payload) {
    this.requests.push(payload);
    const raised = { id: 100 + this.requests.length };
    const answer = this.answers.shift();
    if (answer) this.toAnswer.push({ request: raised.id, ...answer });
    this.onRequest(raised.id, payload);
    return raised;
  }

  async sync(id, body) {
    this.syncs.push(body);
    for (const taken of body.ack_commands || []) this.acked.commands.add(taken);
    for (const taken of body.ack_answers || []) this.acked.answers.add(taken);
    return {
      session: { id },
      commands: this.toCommand.filter((c) => !this.acked.commands.has(c.id)),
      answers: this.toAnswer.filter((a) => !this.acked.answers.has(a.request)),
    };
  }

  async putDiff(ticket, diff, base, head) {
    this.diffs.push({ ticket, diff, base, head });
  }

  events() {
    return this.syncs.flatMap((s) => s.events || []);
  }

  lines() {
    return this.events().map((e) => `${e.type}: ${e.summary}`);
  }

  last() {
    return this.syncs.at(-1);
  }
}

// A folder to work in, and one beside it for the stand-in's record.
function folders() {
  const root = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'supervisor-codex-')));
  fs.mkdirSync(path.join(root, 'site'));
  return { root, site: path.join(root, 'site'), record: path.join(root, 'record.jsonl') };
}

// What the stand-in heard and did, one entry a line.
function heard(file) {
  return fs.readFileSync(file, 'utf8').trim().split('\n').map((line) => JSON.parse(line));
}
const sent = (record, method) => record.filter((r) => r.got?.method === method).map((r) => r.got.params);
const answered = (record, method) => record.filter((r) => r.answered?.method === method).map((r) => r.answered.result);

function codexSession(cockpit, play, { args = {}, ...extra } = {}) {
  const where = folders();
  const supervised = new SupervisedSession({
    cockpit,
    agent: 'codex',
    codex: { command: [process.execPath, STAND_IN, play, path.basename(where.root), JSON.stringify(args)], settleMs: 3000 },
    queryFn: null,
    cwd: where.site,
    ticket: 'TICKET-1',
    title: 'TICKET-1 Fix the footer',
    prompt: 'Build TICKET-1.',
    narrator: false,
    syncMs: 5,
    idleMs: 60_000,
    git: () => null,
    guard: new GateGuard(where.site, { fingerprint: () => 'tree-a' }),
    ...extra,
  });
  return { supervised, where, record: () => heard(where.record) };
}

test('a Codex session runs codex app-server in its folder, with the first words as its first turn, a person as reviewer and the workspace-write sandbox', async () => {
  const cockpit = new FakeCockpit();
  const { supervised, where, record } = codexSession(cockpit, 'talk', { args: { echo: true } });

  const ended = await supervised.run({ once: true });

  assert.equal(ended.status, 'done');
  const heardIt = record();
  const start = heardIt[0].start;
  assert.equal(start.argv.at(-1), 'app-server', 'it is the app-server that runs');
  assert.equal(start.cwd, where.site, 'in the folder the session works in');
  const [init] = sent(heardIt, 'initialize');
  assert.equal(init.capabilities.experimentalApi, true);
  assert.equal(heardIt.filter((r) => r.got?.method === 'initialized').length, 1);
  const [thread] = sent(heardIt, 'thread/start');
  assert.equal(thread.cwd, where.site);
  assert.equal(thread.approvalsReviewer, 'user');
  assert.equal(thread.sandbox, 'workspace-write');
  assert.equal(thread.approvalPolicy, 'on-request', 'auto, the default, is on-request');
  assert.equal(thread.developerInstructions, SUPERVISED_NOTE);
  assert.deepEqual(thread.dynamicTools.map((t) => [t.type, t.name]), [['function', 'AskUserQuestion']]);
  assert.deepEqual(Object.keys(thread.dynamicTools[0].inputSchema.properties.questions.items.properties).sort(), ['header', 'multiSelect', 'options', 'question']);
  const [turn] = sent(heardIt, 'turn/start');
  assert.deepEqual(turn.input, [{ type: 'text', text: 'Build TICKET-1.', text_elements: [] }]);
  assert.equal(turn.threadId, 'thr-1');
  assert.ok(cockpit.syncs.some((s) => s.session_id === 'thr-1'), 'the cockpit keeps the thread\'s id as the session\'s');
  assert.ok(cockpit.lines().includes('text: heard: Build TICKET-1.'), cockpit.lines().join('\n'));
  assert.ok(heardIt.some((r) => r.end), 'the process was ended with the session');
});

test('in a ticket\'s worktree, Codex runs there and is told where it works', async () => {
  const cockpit = new FakeCockpit();
  const where = folders();
  const worktree = {
    dir: path.join(where.root, 'site', '.worktrees', 'TICKET-1'),
    cwd: path.join(where.root, 'site', '.worktrees', 'TICKET-1'),
    branch: 'cockpit/TICKET-1',
    base: '3f9a1c2d4e5b6a7980c1d2e3f4a5b6c7d8e9f001',
    checkout: where.site,
  };
  fs.mkdirSync(worktree.cwd, { recursive: true });
  const { supervised, record } = codexSession(cockpit, 'talk', { worktree, cwd: where.site });

  await supervised.run({ once: true });

  const heardIt = record();
  assert.equal(heardIt[0].start.cwd, worktree.cwd);
  const [thread] = sent(heardIt, 'thread/start');
  assert.equal(thread.cwd, worktree.cwd);
  assert.match(thread.developerInstructions, /^You are running under a supervisor/);
  assert.ok(thread.developerInstructions.includes(`You work in a git worktree of its own: the folder ${worktree.dir}, on the branch cockpit/TICKET-1.`), thread.developerInstructions);
});

test('the modes map onto Codex\'s policies, and nothing that turns approvals or the sandbox off is ever sent', async () => {
  // default is untrusted; a mode set from the page holds from the next turn.
  const cockpit = new FakeCockpit();
  const { supervised, record } = codexSession(cockpit, 'talk', { mode: 'default' });
  let turns = 0;
  const steer = setInterval(() => {
    const ended = cockpit.events().filter((e) => e.type === 'result' && e.summary.startsWith('a turn ended')).length;
    if (ended === 1 && turns === 0) {
      turns = 1;
      cockpit.toCommand.push({ id: 1, type: 'mode', mode: 'auto' }, { id: 2, type: 'mode', mode: 'acceptEdits' }, { id: 3, type: 'model', model: 'gpt-5.5-codex' }, { id: 4, type: 'message', text: 'Now the header.' });
    }
    if (ended === 2 && turns === 1) {
      turns = 2;
      cockpit.toCommand.push({ id: 5, type: 'stop' });
    }
  }, 5);

  const ended = await supervised.run();
  clearInterval(steer);

  assert.equal(ended.status, 'stopped');
  const heardIt = record();
  assert.equal(sent(heardIt, 'thread/start')[0].approvalPolicy, 'untrusted');
  const starts = sent(heardIt, 'turn/start');
  assert.deepEqual(starts.map((t) => t.approvalPolicy), ['untrusted', 'on-request']);
  assert.deepEqual(starts.map((t) => t.approvalsReviewer), ['user', 'user']);
  assert.equal(starts[1].model, 'gpt-5.5-codex');
  assert.equal(starts[1].input[0].text, 'Now the header.');
  assert.ok(cockpit.lines().some((l) => l.startsWith('error: could not switch approvals to acceptEdits: a Codex session runs in auto or default')), cockpit.lines().join('\n'));
  assert.equal(supervised.mode, 'auto');

  const everything = JSON.stringify(heardIt.filter((r) => r.got));
  for (const never of ['"never"', 'danger-full-access', 'auto_review', 'guardian_subagent', 'acceptForSession', 'execpolicy']) {
    assert.ok(!everything.includes(never), `${never} is never sent`);
  }

  assert.throws(() => codexSession(new FakeCockpit(), 'talk', { mode: 'acceptEdits' }), /a Codex session runs in auto or default: acceptEdits has no match in Codex/);
});

test('a question through the AskUserQuestion tool reaches the cockpit word for word, and the answer comes back as the tool\'s result', async () => {
  const cockpit = new FakeCockpit();
  const questions = [{ question: 'Approve this plan?  (2 files, no schema change)', header: 'Plan', options: [{ label: 'Approve', description: 'Build it as planned.' }, { label: 'Not yet' }], multiSelect: false }];
  const answer = 'Approve "as is" $(touch x) `x`\nsecond line';
  cockpit.answers.push({ kind: 'question', answers: [answer], by: 'Chad', by_person: true });
  const { supervised, record } = codexSession(cockpit, 'asks', { args: { questions } });

  await supervised.run({ once: true });

  assert.deepEqual(cockpit.requests[0], { kind: 'question', questions });
  const [result, unknown] = answered(record(), 'item/tool/call');
  assert.equal(result.success, true);
  assert.deepEqual(JSON.parse(result.contentItems[0].text), { answers: { [questions[0].question]: answer } }, 'the person\'s words, unchanged, under the question as asked');
  assert.equal(result.contentItems[0].type, 'inputText');
  assert.equal(unknown.success, false, 'a tool the supervisor did not give is no tool');
  assert.ok(cockpit.acked.answers.has(101));
  assert.match(cockpit.last().report.markdown, /Chad answered "Approve this plan\?/);
});

test('a Codex session goes on through syncs and a question answered 404 by something in front of the cockpit, and the answer still reaches Codex', async () => {
  const cockpit = new FakeCockpit();
  const inFront = { sync: 3, request: 2 };
  const { sync, request } = cockpit;
  // ddev's router answers for the cockpit while the project restarts: a 404
  // whose body is not the cockpit's JSON.
  cockpit.sync = async (id, body) => {
    if (inFront.sync-- > 0) throw new CockpitError(404, 'the cockpit answered 404', false);
    return sync.call(cockpit, id, body);
  };
  cockpit.request = async (id, payload) => {
    if (inFront.request-- > 0) throw new CockpitError(404, 'the cockpit answered 404', false);
    return request.call(cockpit, id, payload);
  };
  const questions = [{ question: 'Which theme?', options: [{ label: 'Olivero' }] }];
  cockpit.answers.push({ kind: 'question', answers: ['Olivero'], by: 'Chad', by_person: true });
  const logs = [];
  const { supervised, record } = codexSession(cockpit, 'asks', { args: { questions }, log: (line) => logs.push(line) });

  const ended = await supervised.run({ once: true });

  assert.equal(ended.status, 'done');
  assert.equal(cockpit.requests.length, 1, 'the question was raised again until the cockpit took it, and taken once');
  assert.deepEqual(JSON.parse(answered(record(), 'item/tool/call')[0].contentItems[0].text), { answers: { 'Which theme?': 'Olivero' } });
  assert.ok(!cockpit.lines().some((l) => l.includes('the cockpit refused a request')), cockpit.lines().join('\n'));
  assert.ok(logs.includes('a sync got 404 from something other than the cockpit; it will try again'), logs.join('\n'));
  assert.ok(!logs.some((l) => l.includes('the cockpit ended this session')), logs.join('\n'));
});

test('an answer from the record reaches a Codex session as any answer, and is told as the record\'s', async () => {
  const cockpit = new FakeCockpit();
  const questions = [{ question: 'Which theme?', options: [{ label: 'Olivero' }, { label: 'The site\'s own' }] }];
  cockpit.answers.push({ kind: 'question', answers: ['The site\'s own'], by: 'the record', by_person: false, from_record: true });
  const { supervised, record } = codexSession(cockpit, 'asks', { args: { questions } });

  await supervised.run({ once: true });

  assert.deepEqual(JSON.parse(answered(record(), 'item/tool/call')[0].contentItems[0].text), { answers: { 'Which theme?': 'The site\'s own' } });
  assert.match(cockpit.last().report.markdown, /The cockpit answered "Which theme\?" from the record with "The site's own"/);
});

test('a command and a file change that need approval name the command and the files, never their content; allowed is accept, denied is decline with the person\'s words', async () => {
  const cockpit = new FakeCockpit();
  const secret = randomBytes(8).toString('hex');
  cockpit.answers.push(
    { kind: 'approval', decision: 'allow', message: '', by: 'Chad' },
    { kind: 'approval', decision: 'deny', message: 'Not the shared settings.', by: 'Chad' },
  );
  const { supervised, record } = codexSession(cockpit, 'approvals', { args: { secret } });

  await supervised.run({ once: true });

  assert.deepEqual(cockpit.requests, [
    { kind: 'approval', tool: 'Shell', title: 'Run a command', reason: 'It needs the network.', summary: 'Shell ddev drush cr' },
    { kind: 'approval', tool: 'Edit', title: 'Change files', reason: 'It writes outside the folder.', summary: 'Edit ../shared/settings.php' },
  ]);
  const heardIt = record();
  assert.deepEqual(answered(heardIt, 'item/commandExecution/requestApproval'), [{ decision: 'accept' }]);
  assert.deepEqual(answered(heardIt, 'item/fileChange/requestApproval'), [{ decision: 'decline' }]);
  const [steer] = sent(heardIt, 'turn/steer');
  assert.ok(steer.input[0].text.endsWith(': Not the shared settings.'), 'the person\'s words reach the agent in its turn');
  assert.match(steer.expectedTurnId, /^turn-/);
  assert.ok(!JSON.stringify([cockpit.requests, cockpit.syncs]).includes(secret), 'no change\'s content is sent to the cockpit');
  assert.match(cockpit.last().report.markdown, /Chad approved Shell ddev drush cr/);
  assert.match(cockpit.last().report.markdown, /Chad denied Edit \.\.\/shared\/settings\.php \(Not the shared settings\.\)/);
});

test('pause interrupts the turn, cancels what waited, ends the process and says how to work in the thread; hand back resumes the same thread in a new process', async () => {
  const cockpit = new FakeCockpit();
  cockpit.onRequest = () => cockpit.toCommand.push({ id: 1, type: 'pause', by: 'Chad' });
  const { supervised, where, record } = codexSession(cockpit, 'waits');
  let breakGlass = '';
  const handBack = setInterval(() => {
    if (cockpit.last()?.status === 'paused' && !cockpit.toCommand.some((c) => c.id === 2)) {
      breakGlass = cockpit.last().break_glass;
      cockpit.toCommand.push({ id: 2, type: 'resume', text: 'Dropped nothing; cleared the cache by hand.' });
    }
  }, 5);

  const ended = await supervised.run({ once: true });
  clearInterval(handBack);

  assert.equal(ended.status, 'done');
  const heardIt = record();
  assert.deepEqual(answered(heardIt, 'item/commandExecution/requestApproval'), [{ decision: 'cancel' }], 'what waited on a person was cancelled in Codex');
  assert.equal(sent(heardIt, 'turn/interrupt').length, 1, 'the turn was interrupted');
  const starts = heardIt.filter((r) => r.start);
  assert.equal(starts.length, 2, 'a new process for the hand-back');
  assert.notEqual(starts[0].start.pid, starts[1].start.pid);
  assert.equal(heardIt.filter((r) => r.end).length, 2, 'each process was ended');
  const firstEnd = heardIt.findIndex((r) => r.end);
  assert.ok(firstEnd < heardIt.indexOf(starts[1]), 'the first process ended before the second began');
  assert.equal(breakGlass, `cd ${JSON.stringify(where.site)} && codex resume thr-1`);
  assert.deepEqual(sent(heardIt, 'thread/resume').map((p) => [p.threadId, p.sandbox, p.approvalsReviewer]), [['thr-1', 'workspace-write', 'user']]);
  assert.equal(sent(heardIt, 'thread/start').length, 1, 'the same thread, not a new one');
  assert.equal(sent(heardIt, 'turn/start').at(-1).input[0].text, 'Dropped nothing; cleared the cache by hand.');
  assert.ok(cockpit.lines().includes('text: resumed with: Dropped nothing; cleared the cache by hand.'));
  assert.match(cockpit.last().report.markdown, /handed the session back: Dropped nothing/);
});

test('stop ends the turn and the codex process, and cancels what waited', async () => {
  const cockpit = new FakeCockpit();
  cockpit.onRequest = () => cockpit.toCommand.push({ id: 1, type: 'stop' });
  const { supervised, record } = codexSession(cockpit, 'waits');

  const ended = await supervised.run();

  assert.equal(ended.status, 'stopped');
  const heardIt = record();
  assert.deepEqual(answered(heardIt, 'item/commandExecution/requestApproval'), [{ decision: 'cancel' }]);
  assert.equal(sent(heardIt, 'turn/interrupt').length, 1);
  assert.equal(heardIt.filter((r) => r.start).length, 1);
  assert.equal(heardIt.at(-1).end !== undefined, true, 'the process ended');
  assert.equal(cockpit.last().status, 'stopped');
});

test('a Codex session\'s steps are lines as a Claude Code session\'s are, with nothing of a command\'s output or a change\'s content; its turns are counted and its diff sent', async () => {
  const cockpit = new FakeCockpit();
  const secret = randomBytes(8).toString('hex');
  const { supervised } = codexSession(cockpit, 'work', {
    args: { secret },
    git: (cwd, ...args) => (args[0] === 'diff' ? 'diff --git a/src/Footer.php b/src/Footer.php\n+one\n' : 'abc123\n'),
  });

  const ended = await supervised.run({ once: true });

  const lines = cockpit.lines();
  for (const line of [
    'text: Running the tests.',
    'tool: Shell npm test',
    'tool_error: Shell npm test failed: it ended 1',
    'tool: Shell git status',
    'tool: Edit src/Footer.php, src/footer.css',
    'result: a turn ended (completed); 4,321 tokens used so far',
  ]) assert.ok(lines.includes(line), `${line}\n---\n${lines.join('\n')}`);
  assert.equal(lines.filter((l) => l === 'tool: Shell npm test').length, 1, 'a command is one line, started or done');
  assert.ok(!lines.some((l) => l.startsWith('tool_error: Shell git status')), 'a command that succeeded did not fail');
  assert.ok(!JSON.stringify([cockpit.syncs, cockpit.requests]).includes(secret), 'no command output and no file content is sent');
  assert.equal(ended.turns, 1);
  assert.equal(cockpit.last().turns, 1);
  assert.deepEqual(cockpit.diffs, [{ ticket: 'TICKET-1', diff: 'diff --git a/src/Footer.php b/src/Footer.php\n+one\n', base: 'HEAD', head: 'abc123' }], 'the diff is sent as the turn ends');
  assert.equal(cockpit.last().last_text, 'Running the tests.');
});

test('a Codex session\'s journal is the small model call with claude on the machine, and the agent\'s own words without', async () => {
  const asked = [];
  const narrator = ({ prompt, options }) => {
    asked.push({ prompt, options });
    return {
      [Symbol.asyncIterator]: async function* () {
        yield { type: 'result', subtype: 'success', total_cost_usd: 0.002, structured_output: { entries: [{ kind: 'progress', plain: 'The agent ran the tests and one failed.' }] } };
      },
    };
  };
  const withClaude = new FakeCockpit();
  await codexSession(withClaude, 'work', { args: { secret: 'x' }, narrator: true, queryFn: narrator, claudePath: '/usr/local/bin/claude' }).supervised.run({ once: true });
  const written = withClaude.syncs.flatMap((s) => s.journal || []);
  assert.ok(written.some((e) => e.plain === 'The agent ran the tests and one failed.'), JSON.stringify(written));
  assert.equal(asked[0].options.pathToClaudeCodeExecutable, '/usr/local/bin/claude');
  assert.match(asked[0].prompt, /Shell npm test/);
  assert.ok(withClaude.last().narrator_cost_usd > 0, 'the journal\'s cost is said');

  const without = new FakeCockpit();
  await codexSession(without, 'work', { args: { secret: 'x' }, narrator: true, queryFn: null }).supervised.run({ once: true });
  const fallback = without.syncs.flatMap((s) => s.journal || []);
  assert.deepEqual(fallback.map((e) => [e.kind, e.plain]), [['problem', 'Running the tests.']], 'the agent\'s own words, and a failure is a problem');
});

test('a Codex session sends no cost, says its tokens, and says once that the seat\'s limit on one session\'s cost does not hold', async () => {
  const cockpit = new FakeCockpit();
  const { supervised } = codexSession(cockpit, 'talk', { seatBudgetUsd: 3, maxCostUsd: 3 });
  const steer = setInterval(() => {
    const ended = cockpit.events().filter((e) => e.summary.startsWith('a turn ended')).length;
    if (ended === 1 && !cockpit.toCommand.length) cockpit.toCommand.push({ id: 1, type: 'message', text: 'Go on.' });
    if (ended === 2 && cockpit.toCommand.length === 1) cockpit.toCommand.push({ id: 2, type: 'stop' });
  }, 5);

  const ended = await supervised.run();
  clearInterval(steer);

  assert.ok(cockpit.syncs.every((s) => !('cost_usd' in s)), 'no cost in dollars is sent');
  const lines = cockpit.lines();
  assert.equal(lines.filter((l) => l === 'result: the seat\'s limit of $3.00 on one session\'s cost does not hold for a Codex session: Codex reports tokens, not dollars, so its cost is not known').length, 1, lines.join('\n'));
  assert.ok(lines.includes('result: a turn ended (completed); 1,200 tokens used so far'));
  assert.ok(lines.includes('result: a turn ended (completed); 2,400 tokens used so far'));
  assert.ok(!cockpit.syncs.some((s) => s.status === 'paused'), 'no limit in dollars pauses it');
  assert.equal(ended.costUsd, 0);
  assert.match(cockpit.last().report.markdown, /not known in dollars: Codex reports tokens, not dollars, and it used 2,400\./);
});

test('Codex\'s own question, a permission-profile request and an MCP elicitation are declined, each said on the session\'s page', async () => {
  const cockpit = new FakeCockpit();
  const { supervised, record } = codexSession(cockpit, 'declines');

  await supervised.run({ once: true });

  const heardIt = record();
  assert.deepEqual(answered(heardIt, 'item/tool/requestUserInput'), [{ answers: {} }]);
  assert.deepEqual(answered(heardIt, 'item/permissions/requestApproval'), [{ permissions: {}, scope: 'turn' }]);
  assert.deepEqual(answered(heardIt, 'mcpServer/elicitation/request'), [{ action: 'decline', content: null, _meta: null }]);
  assert.match(heardIt.find((r) => r.answered?.method === 'account/chatgptAuthTokens/refresh').answered.error.message, /does not answer/);
  const errors = cockpit.lines().filter((l) => l.startsWith('error: '));
  assert.ok(errors.some((l) => l.includes('request_user_input')), errors.join('\n'));
  assert.ok(errors.some((l) => l.includes('permission-profile request') && l.includes('It wants the network.')));
  assert.ok(errors.some((l) => l.includes('MCP elicitation') && l.includes('figma')));
  assert.deepEqual(cockpit.requests, [], 'none of them waits on a person');
});

test('a codex process that ends by itself ends the session as an error that says so', async () => {
  const cockpit = new FakeCockpit();
  const { supervised } = codexSession(cockpit, 'dies');

  const ended = await supervised.run();

  assert.equal(ended.status, 'error');
  assert.ok(cockpit.lines().some((l) => l.startsWith('error: codex app-server ended (exit 3, panicked: the stand-in fell over)')), cockpit.lines().join('\n'));
});
