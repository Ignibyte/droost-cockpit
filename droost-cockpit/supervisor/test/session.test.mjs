// The supervised session, with a stand-in for the model and for the cockpit.
// Nothing here calls a real model or opens a socket.
import test from 'node:test';
import assert from 'node:assert/strict';
import { SupervisedSession, summarise } from '../lib/session.mjs';
import { GateGuard } from '../lib/guard.mjs';
import { fallbackEntries, narrate } from '../lib/narrator.mjs';

// A cockpit that keeps what it was sent and answers what a test queued.
class FakeCockpit {
  constructor() {
    this.requests = [];
    this.syncs = [];
    this.diffs = [];
    this.toAnswer = []; // { request, kind, answers | decision, message }
    this.toCommand = []; // { id, type, … }
    this.acked = { commands: new Set(), answers: new Set() };
    this.resend = false; // send again what was already acked, as a retry would
    this.failSyncs = 0;
    this.status = null; // a status to throw on sync
  }

  async openSession(data) {
    this.opened = data;
    return { id: 7, status: 'starting' };
  }

  async request(id, payload) {
    this.requests.push(payload);
    return { id: 100 + this.requests.length };
  }

  async sync(id, body) {
    if (this.failSyncs > 0) {
      this.failSyncs--;
      throw Object.assign(new Error('the cockpit did not answer'), { status: 0 });
    }
    if (this.status) throw Object.assign(new Error('this session was stopped.'), { status: this.status });
    this.syncs.push(body);
    for (const taken of body.ack_commands || []) this.acked.commands.add(taken);
    for (const taken of body.ack_answers || []) this.acked.answers.add(taken);
    return {
      session: { id },
      commands: this.toCommand.filter((c) => this.resend || !this.acked.commands.has(c.id)),
      answers: this.toAnswer.filter((a) => this.resend || !this.acked.answers.has(a.request)),
    };
  }

  async putDiff(ticket, diff, base, head) {
    this.diffs.push({ ticket, diff, base, head });
  }

  sent(key) {
    return this.syncs.flatMap((s) => s[key] || []);
  }

  last() {
    return this.syncs.at(-1);
  }
}

// A stand-in for the SDK's query(): a script is an async generator given the
// options (canUseTool, hooks) and the input, and yields the SDK's messages.
function fakeQuery(script, calls = []) {
  return ({ prompt, options }) => {
    calls.push({ options });
    let interrupted = false;
    const control = { interrupted: () => interrupted, modes: [], models: [] };
    const run = script({ prompt, options, control });
    return {
      [Symbol.asyncIterator]: () => run,
      interrupt: async () => { interrupted = true; },
      setPermissionMode: async (mode) => { control.modes.push(mode); },
      setModel: async (model) => { control.models.push(model); },
      close: () => {},
    };
  };
}

const init = { type: 'system', subtype: 'init', session_id: 'sess-1', model: 'model-x' };
const said = (text) => ({ type: 'assistant', message: { content: [{ type: 'text', text }] } });
const used = (id, name, input) => ({ type: 'assistant', message: { content: [{ type: 'tool_use', id, name, input }] } });
const result = (cost = 0.5, turns = 3) => ({ type: 'result', subtype: 'success', num_turns: turns, total_cost_usd: cost, result: 'done' });

function session(cockpit, script, extra = {}) {
  const calls = [];
  const supervised = new SupervisedSession({
    cockpit,
    queryFn: fakeQuery(script, calls),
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
  return { supervised, calls };
}

test('a question goes to the cockpit word for word, and the person\'s answer comes back keyed by the question', async () => {
  const cockpit = new FakeCockpit();
  const asked = 'Approve this plan?  (2 files, no schema change)';
  const answer = 'Approve "as is" $(rm -rf /) `x`\nsecond line';
  let got;
  const { supervised } = session(cockpit, async function* ({ options }) {
    yield init;
    cockpit.toAnswer.push({ request: 101, kind: 'question', answers: [answer], by: 'Chad', by_person: true });
    got = await options.canUseTool('AskUserQuestion', { questions: [{ question: asked, header: 'Plan', options: [{ label: 'Approve' }, { label: 'Not yet' }], multiSelect: false }] }, {});
    yield result();
  });

  const ended = await supervised.run({ once: true });

  assert.equal(ended.status, 'done');
  assert.deepEqual(cockpit.requests[0], { kind: 'question', questions: [{ question: asked, header: 'Plan', options: [{ label: 'Approve' }, { label: 'Not yet' }], multiSelect: false }] });
  assert.equal(got.behavior, 'allow');
  assert.deepEqual(got.updatedInput.answers, { [asked]: answer }, 'the answer is the person\'s words, unchanged, under the question as asked');
  assert.ok(cockpit.acked.answers.has(101), 'the answer was said to be taken');
  assert.ok(cockpit.syncs.some((s) => s.status === 'waiting'), 'the cockpit saw it waiting');
});

test('an approval is allowed or denied by the person, with their words', async () => {
  const cockpit = new FakeCockpit();
  const results = [];
  const { supervised } = session(cockpit, async function* ({ options }) {
    yield init;
    cockpit.toAnswer.push({ request: 101, kind: 'approval', decision: 'allow', message: '', by: 'Chad' });
    results.push(await options.canUseTool('Bash', { command: 'ddev drush cr' }, { title: 'Clear the cache', decisionReason: 'Not allowed by the settings.' }));
    cockpit.toAnswer.push({ request: 102, kind: 'approval', decision: 'deny', message: 'Not on the shared database.', by: 'Chad' });
    results.push(await options.canUseTool('Bash', { command: 'ddev drush sql-drop -y' }, {}));
    yield result();
  });

  await supervised.run({ once: true });

  assert.deepEqual(results[0], { behavior: 'allow', updatedInput: { command: 'ddev drush cr' } });
  assert.deepEqual(results[1], { behavior: 'deny', message: 'Not on the shared database.', interrupt: false });
  assert.deepEqual(cockpit.requests[0], { kind: 'approval', tool: 'Bash', title: 'Clear the cache', reason: 'Not allowed by the settings.', summary: 'Bash ddev drush cr' });
});

test('nothing of a tool call leaves the process beyond the line that names it', async () => {
  const cockpit = new FakeCockpit();
  const secret = 'hunter2-do-not-send';
  const { supervised } = session(cockpit, async function* ({ options }) {
    yield init;
    yield used('t1', 'Write', { file_path: 'web/settings.php', content: `$databases['password'] = '${secret}';` });
    yield used('t2', 'Bash', { command: 'ddev drush status', env: { TOKEN: secret } });
    cockpit.toAnswer.push({ request: 101, kind: 'approval', decision: 'deny', message: '', by: 'Chad' });
    await options.canUseTool('Write', { file_path: 'web/settings.php', content: secret }, {});
    yield result();
  });

  await supervised.run({ once: true });

  const everything = JSON.stringify([cockpit.syncs, cockpit.requests]);
  assert.ok(!everything.includes(secret), 'no file content and no environment was sent');
  assert.ok(everything.includes('Write web/settings.php') && everything.includes('Bash ddev drush status'));
  assert.equal(summarise('Write', { file_path: 'a.php', content: 'x'.repeat(5000) }), 'Write a.php');
});

test('pause withdraws what was asked, releases the session, and resume goes on in it', async () => {
  const cockpit = new FakeCockpit();
  let first;
  let stretches = 0;
  const { supervised, calls } = session(cockpit, async function* ({ options, prompt, control }) {
    stretches++;
    if (stretches === 1) {
      yield init;
      cockpit.toCommand.push({ id: 1, type: 'pause', reason: 'I want to look' });
      first = await options.canUseTool('AskUserQuestion', { questions: [{ question: 'Go on?', options: [] }] }, {});
      assert.ok(control.interrupted(), 'the turn was interrupted');
      return;
    }
    const turn = await prompt[Symbol.asyncIterator]().next();
    yield said(`resumed with: ${turn.value.message.content}`);
    yield result(1.25, 9);
  });
  // Hand it back once the cockpit has seen it paused.
  const handBack = setInterval(() => {
    if (cockpit.last()?.status === 'paused' && !cockpit.toCommand.some((c) => c.id === 2)) {
      cockpit.toCommand.push({ id: 2, type: 'resume', text: 'Fixed the migration by hand.' });
    }
  }, 5);

  const ended = await supervised.run({ once: true });
  clearInterval(handBack);

  assert.deepEqual(first, { behavior: 'deny', message: 'The supervisor paused or stopped before a person answered.', interrupt: true });
  const paused = cockpit.syncs.find((s) => s.status === 'paused');
  assert.equal(paused.break_glass, 'cd "/work/site" && claude --resume sess-1');
  assert.equal(calls[1].options.resume, 'sess-1', 'the same session is opened again');
  assert.ok(cockpit.sent('events').some((e) => e.summary.includes('resumed with: Fixed the migration by hand.')));
  assert.deepEqual([ended.status, ended.turns], ['done', 9]);
  assert.match(cockpit.last().report.markdown, /handed the session back: Fixed the migration by hand\./);
});

test('a message becomes the agent\'s next turn, once, however often the cockpit sends it', async () => {
  const cockpit = new FakeCockpit();
  cockpit.resend = true;
  const heard = [];
  const { supervised } = session(cockpit, async function* ({ prompt, control }) {
    const input = prompt[Symbol.asyncIterator]();
    heard.push((await input.next()).value.message.content);
    yield init;
    yield result();
    cockpit.toCommand.push({ id: 5, type: 'message', text: 'Use the card component.' }, { id: 6, type: 'mode', mode: 'default' }, { id: 7, type: 'mode', mode: 'bypassPermissions' });
    heard.push((await input.next()).value.message.content);
    yield said('using the card component');
    yield result();
    await new Promise((resolve) => setTimeout(resolve, 40));
    assert.deepEqual(control.modes, ['default'], 'a mode that skips permissions is never set');
    cockpit.toCommand.push({ id: 8, type: 'stop' });
    await input.next();
  });

  const ended = await supervised.run();

  assert.deepEqual(heard, ['Build TICKET-1.', 'Use the card component.']);
  assert.equal(cockpit.sent('events').filter((e) => e.type === 'message_in').length, 1, 'applied once though it was sent many times');
  assert.equal(ended.status, 'stopped');
  assert.equal(supervised.mode, 'default');
});

test('what was not taken while the cockpit was out of reach goes with the next sync', async () => {
  const cockpit = new FakeCockpit();
  const { supervised } = session(cockpit, async function* () {
    yield init;
    cockpit.failSyncs = 3;
    yield said('the first thing');
    await new Promise((resolve) => setTimeout(resolve, 40));
    yield result();
  });

  await supervised.run({ once: true });

  assert.equal(cockpit.sent('events').filter((e) => e.summary === 'the first thing').length, 1, 'kept, and sent once');
});

test('a session the cockpit stopped ends here too', async () => {
  const cockpit = new FakeCockpit();
  const { supervised } = session(cockpit, async function* ({ prompt }) {
    yield init;
    cockpit.status = 409;
    await prompt[Symbol.asyncIterator]().next();
    await prompt[Symbol.asyncIterator]().next();
  });

  const ended = await supervised.run();

  assert.equal(ended.status, 'stopped');
});

test('the working tree\'s change is sent when a turn ends, and a session over its cost is paused', async () => {
  const cockpit = new FakeCockpit();
  const { supervised } = session(cockpit, async function* () {
    yield init;
    yield result(3.5, 4);
  }, { maxCostUsd: 2, git: (cwd, ...args) => (args[0] === 'diff' ? 'diff --git a/x b/x\n+one\n' : 'abc123\n') });
  setTimeout(() => cockpit.toCommand.push({ id: 9, type: 'stop' }), 60);

  const ended = await supervised.run();

  assert.deepEqual(cockpit.diffs, [{ ticket: 'TICKET-1', diff: 'diff --git a/x b/x\n+one\n', base: 'HEAD', head: 'abc123' }]);
  assert.ok(cockpit.syncs.some((s) => s.status === 'paused'), 'paused for a person, not left running');
  assert.ok(cockpit.sent('events').some((e) => e.type === 'error' && e.summary.includes('over the $2.00')));
  assert.equal(ended.status, 'stopped');
});

test('the guard refuses a gate run with nothing changed, and lets it through after a fix', () => {
  let tree = 'tree-a';
  const guard = new GateGuard('/work/site', { fingerprint: () => tree });
  const run = { command: 'ddev exec droost workflow:run' };

  assert.equal(guard.check('Bash', run), null, 'the first run is let through');
  guard.note('Bash', run);
  assert.match(guard.check('Bash', run), /nothing has changed since your last gate run/);
  guard.note('Read', { file_path: 'a.php' });
  assert.ok(guard.check('Bash', run), 'reading changes nothing');
  guard.note('Edit', { file_path: 'a.php' });
  assert.equal(guard.check('Bash', run), null, 'an edit may change the outcome');

  guard.note('Bash', run);
  tree = 'tree-b';
  assert.equal(guard.check('Bash', run), null, 'the files differ');
  tree = 'tree-a';
  guard.note('Bash', run);
  guard.note('Bash', { command: 'droost workflow:status' });
  assert.ok(guard.check('Bash', run), 'a verb that only reads changes nothing');
  guard.note('Bash', { command: 'droost workflow:answer "yes"' });
  assert.equal(guard.check('Bash', run), null, 'an answer may change the outcome');
  assert.equal(guard.check('Bash', { command: 'droost workflow:waive x && droost workflow:run' }), null, 'a step and a run in one command');
  assert.equal(new GateGuard('/nowhere', { fingerprint: () => null }).check('Bash', run), null, 'no git: the guard stays out of the way');
});

test('the guard\'s refusal reaches the agent through the hook, and is on the record', async () => {
  const cockpit = new FakeCockpit();
  let refused;
  const { supervised } = session(cockpit, async function* ({ options }) {
    yield init;
    const [before] = options.hooks.PreToolUse[0].hooks;
    const [after] = options.hooks.PostToolUse[0].hooks;
    const call = { tool_name: 'Bash', tool_input: { command: 'droost workflow:run' } };
    assert.deepEqual(await before(call), {});
    await after(call);
    refused = await before(call);
    yield result();
  });

  await supervised.run({ once: true });

  assert.equal(refused.hookSpecificOutput.permissionDecision, 'deny');
  assert.ok(cockpit.sent('events').some((e) => e.type === 'guard'));
});

test('a narrator that fails falls back to the agent\'s own words, and a waiting moment is never lost', async () => {
  const failing = () => ({ [Symbol.asyncIterator]: async function* () { throw new Error('the model did not answer'); } });
  const batch = [{ type: 'text', summary: 'Running the test gate.' }, { type: 'tool_error', summary: 'Bash failed: 2 tests' }];

  const written = await narrate(batch, { queryFn: failing });

  assert.deepEqual(written, { entries: [{ kind: 'problem', plain: 'Running the test gate.' }], costUsd: 0, fallback: true });
  assert.deepEqual(fallbackEntries([...batch, { type: 'request', summary: 'Approve this plan? [Approve / Not yet]' }]), [{ kind: 'needs-you', plain: 'Waiting on a person: Approve this plan? [Approve / Not yet]' }]);

  const answering = () => ({
    [Symbol.asyncIterator]: async function* () {
      yield { type: 'result', subtype: 'success', total_cost_usd: 0.001, structured_output: { entries: [{ kind: 'progress', plain: 'The agent is running the tests.' }, { kind: 'made-up', plain: 'x' }] } };
    },
  });
  const told = await narrate(batch, { queryFn: answering });
  assert.deepEqual(told, { entries: [{ kind: 'progress', plain: 'The agent is running the tests.' }], costUsd: 0.001, fallback: false });
});

test('a mode that skips permissions cannot be asked for', () => {
  assert.throws(() => new SupervisedSession({ cockpit: new FakeCockpit(), queryFn: () => {}, cwd: '/x', prompt: 'x', mode: 'bypassPermissions' }), /none of them skips permissions/);
});
