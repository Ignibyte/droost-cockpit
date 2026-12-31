// The spec a session sends when a turn ends, over a folder shaped as droost's
// under the system's temporary folder: the record of the run, the file it
// names, and the copies droost archives. The words are the test's own. No
// model and no socket.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { SupervisedSession } from '../lib/session.mjs';
import { GateGuard } from '../lib/guard.mjs';
import { CockpitError } from '../lib/cockpit.mjs';
import { MAX_SPEC, runSpec } from '../lib/spec.mjs';

const STATE = 'droost/droost-workflow';

function project() {
  return fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'supervisor-spec-')));
}

const gone = (root) => fs.rmSync(root, { recursive: true, force: true });

function write(root, file, content) {
  fs.mkdirSync(path.dirname(path.join(root, file)), { recursive: true });
  fs.writeFileSync(path.join(root, file), content);
}

// droost's record of a run, with the keys it writes.
function record(run, ticket, spec, began = '2026-12-06T09:00:00-06:00') {
  return JSON.stringify({
    v: 1,
    run_id: run,
    work_item: { id: ticket, source: 'declared', number: null, title: null, status: null, type: null, path: null },
    spec_path: spec,
    started_at: began,
    current_phase: 'plan',
  });
}

// A run that is open on a ticket, with its spec in droost's folder.
function open(root, { run = 'run-111111111111', ticket = 'TICKET-36', text = '# The footer\n\nWho built the site.\n', state = STATE } = {}) {
  write(root, `${state}/run.json`, record(run, ticket, `${state}/spec-${ticket}.md`));
  if (ticket) write(root, `${state}/spec-${ticket}.md`, text);
}

// A run that is over: its record and its spec in history.
function over(root, run, ticket, text, began) {
  write(root, `${STATE}/history/${run}.json`, record(run, ticket, `${STATE}/spec-${ticket}.md`, began));
  write(root, `${STATE}/history/${run}.tool-calls.jsonl`, '{}\n');
  if (text !== null) write(root, `${STATE}/history/${run}.spec.md`, text);
}

// Every file under root with its bytes.
function files(root, dir = root, found = {}) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) files(root, full, found);
    else if (entry.isSymbolicLink()) found[path.relative(root, full)] = `link ${fs.readlinkSync(full)}`;
    else found[path.relative(root, full)] = fs.readFileSync(full).toString('base64');
  }
  return found;
}

// A session on a ticket in dir, and what it sent to the cockpit. The folder
// is no git checkout: git answers nothing, as it does there.
function session(dir, { ticket = 'TICKET-36', putSpec } = {}) {
  const sent = [];
  const cockpit = {
    putDiff: async () => { throw new Error('there is no diff to send'); },
    putSpec: putSpec ?? (async (id, body, run) => { sent.push({ id, body, run }); return { spec: id.toLowerCase(), revision: sent.length, changed: true }; }),
  };
  const supervised = new SupervisedSession({
    cockpit, queryFn: () => {}, ticket, prompt: '', narrator: false, cwd: dir, guard: new GateGuard(dir, { fingerprint: () => 'x' }), git: () => null,
  });
  return { supervised, sent };
}

// A turn's end, and the session as it then stands.
async function turn(supervised) {
  await supervised.turnEnded();
  clearTimeout(supervised.idle);
  return { status: supervised.status, ending: supervised.ending };
}

const IDLE = { status: 'idle', ending: null };

test('when a turn ends, the spec of the open run of the session\'s ticket is sent with the run\'s id; the same text is not sent twice, a changed one is', async (t) => {
  const root = project();
  t.after(() => gone(root));
  open(root);
  const before = files(root);
  const { supervised, sent } = session(root);

  assert.deepEqual(await turn(supervised), IDLE);
  assert.deepEqual(sent, [{ id: 'TICKET-36', body: '# The footer\n\nWho built the site.\n', run: 'run-111111111111' }]);

  assert.deepEqual(await turn(supervised), IDLE);
  assert.equal(sent.length, 1, 'the same text is sent once');

  write(root, `${STATE}/spec-TICKET-36.md`, '# The footer\n\nWho built the site, and the year.\n');
  await turn(supervised);
  assert.deepEqual(sent[1], { id: 'TICKET-36', body: '# The footer\n\nWho built the site, and the year.\n', run: 'run-111111111111' });

  write(root, `${STATE}/spec-TICKET-36.md`, '# The footer\n\nWho built the site.\n');
  assert.deepEqual(files(root), before, 'nothing in the folder was written, moved or deleted');
});

test('the record is found in the folder as droost named it before, by a path given whole, and from a subfolder of a checkout', async (t) => {
  const root = project();
  t.after(() => gone(root));
  open(root, { state: '.droost-workflow', text: '# Under the old name\n' });
  const old = session(root);
  await turn(old.supervised);
  assert.deepEqual(old.sent, [{ id: 'TICKET-36', body: '# Under the old name\n', run: 'run-111111111111' }]);

  write(root, '.droost-workflow/run.json', record('run-222222222222', 'TICKET-36', path.join(root, 'docs/spec.md')));
  write(root, 'docs/spec.md', '# Kept under docs\n');
  const whole = session(root);
  await turn(whole.supervised);
  assert.deepEqual(whole.sent, [{ id: 'TICKET-36', body: '# Kept under docs\n', run: 'run-222222222222' }]);

  // The session works in web/, and git says where the checkout's top is.
  fs.mkdirSync(path.join(root, 'web'));
  const sent = [];
  const below = new SupervisedSession({
    cockpit: { putDiff: async () => {}, putSpec: async (id, body, run) => sent.push({ id, body, run }) },
    queryFn: () => {}, ticket: 'TICKET-36', prompt: '', narrator: false, cwd: path.join(root, 'web'), guard: new GateGuard(root, { fingerprint: () => 'x' }),
    git: (cwd, ...args) => (args.join(' ') === 'rev-parse --show-toplevel' ? `${root}\n` : null),
  });
  await turn(below);
  assert.deepEqual(sent, [{ id: 'TICKET-36', body: '# Kept under docs\n', run: 'run-222222222222' }]);
});

test('when the run is over, the archived copy of the latest run of the ticket is sent', async (t) => {
  const root = project();
  t.after(() => gone(root));
  // The older run has the name that sorts last; another ticket's run is the
  // newest of all.
  over(root, 'run-ffffffffffff', 'TICKET-36', '# The first plan\n', '2026-12-01T09:00:00-06:00');
  over(root, 'run-000000000000', 'TICKET-36', '# The second plan\n', '2026-12-02T09:00:00-06:00');
  over(root, 'run-999999999999', 'TICKET-40', '# Another ticket\'s\n', '2026-12-03T09:00:00-06:00');
  const before = files(root);
  const { supervised, sent } = session(root);

  assert.deepEqual(await turn(supervised), IDLE);
  assert.deepEqual(sent, [{ id: 'TICKET-36', body: '# The second plan\n', run: 'run-000000000000' }]);
  assert.deepEqual(files(root), before);

  // A ticket whose latest run left no spec has none to send.
  over(root, 'run-aaaaaaaaaaaa', 'TICKET-36', null, '2026-12-04T09:00:00-06:00');
  assert.equal(runSpec([root], 'TICKET-36'), null);
  assert.equal(runSpec([root], 'TICKET-41'), null, 'and a ticket that was never run');
});

test('no spec is sent, and the session goes on, where there is no record, another ticket\'s, none, a path that leads out, a link, or a file that is not text', async (t) => {
  const root = project();
  const outside = project();
  t.after(() => { gone(root); gone(outside); });
  write(outside, 'secret.md', '# Not the project\'s\n');

  const cases = {
    'no droost folder': () => {},
    'a record of another ticket': () => open(root, { ticket: 'TICKET-40' }),
    'a record of no ticket': () => write(root, `${STATE}/run.json`, record('run-111111111111', null, `${STATE}/spec.md`)),
    'a record that names no spec': () => write(root, `${STATE}/run.json`, record('run-111111111111', 'TICKET-36', null)),
    'a record that is not JSON': () => write(root, `${STATE}/run.json`, '{'),
    'a spec that is not there': () => write(root, `${STATE}/run.json`, record('run-111111111111', 'TICKET-36', `${STATE}/gone.md`)),
    'a path that leads outside the folder': () => write(root, `${STATE}/run.json`, record('run-111111111111', 'TICKET-36', `../${path.basename(outside)}/secret.md`)),
    'a whole path outside the folder': () => write(root, `${STATE}/run.json`, record('run-111111111111', 'TICKET-36', path.join(outside, 'secret.md'))),
    'a link': () => {
      write(root, `${STATE}/run.json`, record('run-111111111111', 'TICKET-36', `${STATE}/link.md`));
      fs.symlinkSync(path.join(outside, 'secret.md'), path.join(root, STATE, 'link.md'));
    },
    'a link to a file within the folder': () => {
      write(root, 'docs/real.md', '# Real\n');
      write(root, `${STATE}/run.json`, record('run-111111111111', 'TICKET-36', `${STATE}/within.md`));
      fs.symlinkSync(path.join(root, 'docs/real.md'), path.join(root, STATE, 'within.md'));
    },
    'a file that is not UTF-8 text': () => {
      open(root);
      fs.writeFileSync(path.join(root, STATE, 'spec-TICKET-36.md'), Buffer.from([0x23, 0x20, 0xff, 0xfe, 0x0a]));
    },
    'an empty file': () => open(root, { text: ' \n' }),
    // With a run open on another ticket, an archived run of this one is not sent.
    'another ticket\'s open run beside this one\'s archived run': () => {
      over(root, 'run-000000000000', 'TICKET-36', '# The plan\n');
      open(root, { ticket: 'TICKET-40' });
    },
  };
  for (const [what, make] of Object.entries(cases)) {
    fs.rmSync(path.join(root, 'droost'), { recursive: true, force: true });
    make();
    const { supervised, sent } = session(root);
    assert.deepEqual(await turn(supervised), IDLE, `${what}: the session goes on`);
    assert.deepEqual(sent, [], `${what}: nothing is sent`);
    assert.deepEqual(supervised.events, [], `${what}: and nothing is said`);
  }

  // A session on no ticket sends none, whatever the folder holds.
  fs.rmSync(path.join(root, 'droost'), { recursive: true, force: true });
  open(root);
  const loose = session(root, { ticket: null });
  assert.deepEqual(await turn(loose.supervised), IDLE);
  assert.deepEqual(loose.sent, []);
});

test('a spec over 1 MiB is not sent and is said once in the session\'s events; at 1 MiB it is sent', async (t) => {
  const root = project();
  t.after(() => gone(root));
  open(root, { text: `# Large\n${'a'.repeat(MAX_SPEC)}` });
  const { supervised, sent } = session(root);

  assert.deepEqual(await turn(supervised), IDLE);
  assert.deepEqual(await turn(supervised), IDLE);
  assert.deepEqual(await turn(supervised), IDLE);
  assert.deepEqual(sent, []);
  assert.deepEqual(supervised.events.map((e) => [e.type, e.summary]), [
    ['error', `the spec ${STATE}/spec-TICKET-36.md is over 1 MiB: it is not sent to the cockpit`],
  ]);

  const whole = `# Large\n${'a'.repeat(MAX_SPEC - 8)}`;
  write(root, `${STATE}/spec-TICKET-36.md`, whole);
  await turn(supervised);
  assert.equal(sent.length, 1);
  assert.equal(Buffer.byteLength(sent[0].body), MAX_SPEC);
});

test('a cockpit that refuses the spec, or does not answer, does not end the session; the spec is sent again at the next turn\'s end', async (t) => {
  const root = project();
  t.after(() => gone(root));
  open(root);
  const tries = [];
  const answers = [
    () => { throw new CockpitError(404, 'no ticket TICKET-36.', true); },
    () => { throw new CockpitError(413, 'a spec is at most 1 MiB.', true); },
    () => { throw new CockpitError(0, 'the cockpit did not answer'); },
    () => ({ spec: 'ticket-36', revision: 1, changed: true }),
  ];
  const { supervised } = session(root, { putSpec: async (id, body, run) => { tries.push({ id, run }); return answers[tries.length - 1](); } });

  for (let n = 0; n < 3; n++) {
    assert.deepEqual(await turn(supervised), IDLE, 'the session goes on');
    assert.equal(supervised.gone, false);
  }
  assert.equal(tries.length, 3, 'a spec the cockpit did not take is sent again');
  await turn(supervised);
  await turn(supervised);
  assert.equal(tries.length, 4, 'and once taken, not again');
  assert.deepEqual(supervised.events, []);
});
