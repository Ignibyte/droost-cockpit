// The relay: a run's events go to the cockpit cockpit.env names, and a
// cockpit that does not take them never holds a run.

import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';
import { main } from '../lib/cli.mjs';
import { cockpitEnv, events, nobodyThere, project, read, SPEC, standIn, write } from './support.mjs';

/**
 * Runs the workflow's command as a person would, and answers its exit code
 * and what it printed on each stream.
 */
async function workflow(root, argv, { relayTimeout = 2000 } = {}) {
  const out = [];
  const err = [];
  const code = await main(argv, { root, out: (text) => out.push(text), err: (text) => err.push(text), progress: () => {}, relayTimeout });
  return { code, out: out.join('\n'), err };
}

function secret() {
  return randomBytes(16).toString('hex');
}

/**
 * Lines in the log as another writer might have left them.
 */
function append(root, lines) {
  const file = path.join(root, 'workflow/state/events.jsonl');
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.appendFileSync(file, lines.map((line) => `${line}\n`).join(''));
}

/**
 * Droost run events, numbered on from the log's last line.
 */
function droostLines(root, count, payload = () => ({})) {
  const file = path.join(root, 'workflow/state/events.jsonl');
  const start = fs.existsSync(file) ? fs.readFileSync(file, 'utf8').split('\n').filter((line) => line !== '').length : 0;
  return Array.from({ length: count }, (_, at) => JSON.stringify({
    schema: 'droost.run-event/1',
    event_id: `evt-${(start + at + 1).toString(16).padStart(16, '0')}`,
    seq: start + at + 1,
    run_id: 'run-000000000009',
    work_item_id: 'TICKET-1',
    at: '2026-12-15T09:00:00+00:00',
    type: 'phase.began',
    payload: payload(at),
  }));
}

const sent = (cockpit) => cockpit.requests.flatMap((request) => request.json.events);

/**
 * Every file the workflow wrote in its state folder but cockpit.env, and
 * the folder's history.
 */
function stateFiles(root) {
  const dir = path.join(root, 'workflow/state');
  return fs.readdirSync(dir, { recursive: true })
    .map((name) => path.join(dir, name))
    .filter((file) => fs.statSync(file).isFile() && path.basename(file) !== 'cockpit.env');
}

test('each of run, gate, advance, approve and reset ends by posting the events the cockpit has not taken', async () => {
  const cockpit = await standIn();
  const token = secret();
  try {
    const root = project();
    cockpitEnv(root, { DROOST_COCKPIT_URL: cockpit.url, DROOST_COCKPIT_TOKEN: token });

    assert.equal((await workflow(root, ['run', '--ticket=TICKET-1'])).code, 0);
    assert.equal(cockpit.requests.length, 1);
    const [first] = cockpit.requests;
    assert.equal(first.method, 'POST');
    assert.equal(first.url, '/work-items/v1/events');
    assert.equal(first.headers.authorization, `Bearer ${token}`);
    assert.equal(first.headers['content-type'], 'application/json');
    assert.deepEqual(Object.keys(first.json), ['events']);
    assert.deepEqual(first.json.events.map((event) => [event.seq, event.type]), [[1, 'run.started'], [2, 'phase.began']]);
    assert.deepEqual(first.json.events, events(root), 'the events as the log has them');

    // A gate blocks: the command's own exit code stands, and only what is
    // new is sent.
    assert.equal((await workflow(root, ['advance'])).code, 1);
    assert.equal((await workflow(root, ['gate'])).code, 1);
    write(root, 'workflow/specs/TICKET-1.md', SPEC);
    assert.equal((await workflow(root, ['advance'])).code, 0);
    assert.equal((await workflow(root, ['approve', '--by=Pat Person'])).code, 0);
    assert.equal((await workflow(root, ['reset', '--force'])).code, 0);
    assert.deepEqual(cockpit.requests.map((request) => request.json.events.map((event) => event.type)), [
      ['run.started', 'phase.began'],
      ['phase.attempted'],
      ['phase.attempted'],
      ['phase.attempted', 'phase.held'],
      ['phase.attempted', 'phase.approved', 'phase.ended', 'phase.began'],
      ['run.reset'],
    ]);
    assert.deepEqual(sent(cockpit).map((event) => event.seq), events(root).map((event) => event.seq), 'each once, in seq order');
    assert.equal(read(root, 'workflow/state/relay-cursor').trim(), String(events(root).length));
  }
  finally {
    await cockpit.close();
  }
});

test('a request carries at most 100 events and 256 KiB of them', async () => {
  const cockpit = await standIn();
  try {
    const root = project();
    cockpitEnv(root, { DROOST_COCKPIT_URL: cockpit.url, DROOST_COCKPIT_TOKEN: secret() });
    append(root, droostLines(root, 250));
    const result = await workflow(root, ['relay']);
    assert.equal(result.code, 0);
    assert.deepEqual(cockpit.requests.map((request) => request.json.events.length), [100, 100, 50]);
    assert.match(result.out, /took 250 event\(s\); 0 wait/);

    // Events of about 100 KiB each: two to a request.
    append(root, droostLines(root, 5, () => ({ words: 'x'.repeat(100 * 1024) })));
    assert.equal((await workflow(root, ['relay'])).code, 0);
    const big = cockpit.requests.slice(3);
    assert.deepEqual(big.map((request) => request.json.events.length), [2, 2, 1]);
    for (const request of big) {
      const bytes = request.json.events.reduce((sum, event) => sum + Buffer.byteLength(JSON.stringify(event)) + 1, 0);
      assert.ok(bytes <= 256 * 1024, `${bytes} bytes of events`);
    }
    assert.deepEqual(sent(cockpit).map((event) => event.seq), events(root).map((event) => event.seq));
  }
  finally {
    await cockpit.close();
  }
});

test('a cockpit that does not take the events never fails or blocks a run', async () => {
  const elsewhere = await standIn();
  const answers = {
    'a 401': () => ({ status: 401, body: { error: 'unauthorized' } }),
    'a 500': () => ({ status: 500, body: { error: 'boom' } }),
    'a redirect': () => ({ status: 302, headers: { location: `${elsewhere.url}/work-items/v1/events` } }),
    'a 200 without accepted': () => ({ status: 200, body: { duplicates: 0 } }),
    'no answer': () => 'hold',
  };
  try {
    for (const [what, answer] of [...Object.entries(answers), ['a refused connection', null]]) {
      const cockpit = answer === null ? null : await standIn(answer);
      try {
        const url = cockpit === null ? await nobodyThere() : cockpit.url;
        const root = project();
        const twin = project();
        const token = secret();
        cockpitEnv(root, { DROOST_COCKPIT_URL: url, DROOST_COCKPIT_TOKEN: token });
        // More than one request's worth waits: one refusal sends no more.
        append(root, droostLines(root, 150));
        append(twin, droostLines(twin, 150));

        const steps = [['run', '--ticket=TICKET-1'], ['advance'], ['gate']];
        for (const argv of steps) {
          const named = await workflow(root, argv, { relayTimeout: 300 });
          const none = await workflow(twin, argv, { relayTimeout: 300 });
          assert.equal(named.code, none.code, `${what}: ${argv[0]} exits as it would with no cockpit`);
          // Two projects: their run ids and first commits are their own.
          const runIds = (text) => text.replace(/run-[0-9a-f]{12}/g, 'run-…').replace(/from [0-9a-f]{7}\./g, 'from ….');
          assert.equal(runIds(named.out), runIds(none.out), `${what}: ${argv[0]} says what it would with no cockpit`);
          assert.equal(named.err.length, 1, `${what}: one line on stderr`);
          assert.match(named.err[0], new RegExp(`the cockpit at ${new URL(url).origin.replace(/\./g, '\\.')} did not take`));
          assert.match(named.err[0], new RegExp(`; ${events(root).length} event\\(s\\) wait`));
          assert.doesNotMatch(named.err[0], new RegExp(token));
          assert.deepEqual(none.err, []);
        }
        assert.deepEqual(read(root, 'workflow/state/run.json').replace(/"(run_id|base_commit|started_at|at|since)": "[^"]*"/g, ''),
          read(twin, 'workflow/state/run.json').replace(/"(run_id|base_commit|started_at|at|since)": "[^"]*"/g, ''), `${what}: the run is where it would be`);
        if (cockpit !== null) {
          assert.equal(cockpit.requests.length, steps.length, `${what}: one request a command, and no more`);
        }
        assert.ok(fs.existsSync(path.join(root, 'workflow/state/relay-error')));
        assert.ok(!fs.existsSync(path.join(root, 'workflow/state/relay-cursor')));

        // The next command that relays sends them, to a cockpit that takes them.
        const taking = await standIn();
        try {
          cockpitEnv(root, { DROOST_COCKPIT_URL: taking.url, DROOST_COCKPIT_TOKEN: token });
          assert.equal((await workflow(root, ['gate'])).code, 1);
          assert.deepEqual(sent(taking).map((event) => event.seq), events(root).map((event) => event.seq), `${what}: what waited went with the next command`);
          assert.ok(!fs.existsSync(path.join(root, 'workflow/state/relay-error')), 'the last failure is gone after a delivery');
        }
        finally {
          await taking.close();
        }
      }
      finally {
        await cockpit?.close();
      }
    }
    assert.deepEqual(elsewhere.requests, [], 'a redirect is not followed');
  }
  finally {
    await elsewhere.close();
  }
});

test('the token is written nowhere but cockpit.env, and with no cockpit named nothing is sent', async () => {
  const cockpit = await standIn();
  const refusing = await standIn(() => ({ status: 401, body: {} }));
  try {
    const token = secret();
    for (const target of [cockpit, refusing]) {
      const root = project();
      cockpitEnv(root, { DROOST_COCKPIT_URL: target.url, DROOST_COCKPIT_TOKEN: token });
      const said = [];
      for (const argv of [['run', '--ticket=TICKET-1'], ['advance'], ['relay'], ['status'], ['report']]) {
        const result = await workflow(root, argv);
        said.push(result.out, ...result.err);
      }
      write(root, 'workflow/specs/TICKET-1.md', SPEC);
      for (const argv of [['advance'], ['approve'], ['reset', '--force']]) {
        const result = await workflow(root, argv);
        said.push(result.out, ...result.err);
      }
      assert.ok(said.join('\n').includes(new URL(target.url).origin) || target === cockpit);
      assert.doesNotMatch(said.join('\n'), new RegExp(token), 'not in what a command prints');
      const files = stateFiles(root);
      assert.ok(files.some((file) => file.endsWith('events.jsonl')));
      assert.ok(files.some((file) => file.includes(`${path.sep}history${path.sep}`)));
      assert.ok(files.some((file) => /relay-(cursor|error)$/.test(file)));
      for (const file of files) {
        assert.doesNotMatch(fs.readFileSync(file, 'utf8'), new RegExp(token), `not in ${path.relative(root, file)}`);
      }
    }
    assert.ok(cockpit.requests.length > 0);

    // No cockpit.env, or one that lacks the address or the token.
    const before = cockpit.requests.length;
    for (const vars of [null, { DROOST_COCKPIT_TOKEN: token }, { DROOST_COCKPIT_URL: cockpit.url }, { DROOST_COCKPIT_URL: cockpit.url, DROOST_COCKPIT_TOKEN: '' }]) {
      const root = project();
      if (vars !== null) {
        cockpitEnv(root, vars);
      }
      const said = [];
      for (const argv of [['run', '--ticket=TICKET-1'], ['gate'], ['advance']]) {
        const result = await workflow(root, argv);
        said.push(result.out, ...result.err);
      }
      write(root, 'workflow/specs/TICKET-1.md', SPEC);
      for (const argv of [['advance'], ['approve'], ['reset', '--force']]) {
        const result = await workflow(root, argv);
        said.push(result.out, ...result.err);
      }
      assert.doesNotMatch(said.join('\n'), /cockpit/i, 'the five commands say nothing of a cockpit');
      assert.ok(!fs.existsSync(path.join(root, 'workflow/state/relay-cursor')));
      assert.ok(!fs.existsSync(path.join(root, 'workflow/state/relay-error')));
    }
    assert.equal(cockpit.requests.length, before, 'nothing is sent');
  }
  finally {
    await cockpit.close();
    await refusing.close();
  }
});

test('workflow relay says what the cockpit took and what waits, and its exit code says which', async () => {
  const cockpit = await standIn();
  try {
    const root = project();

    let result = await workflow(root, ['relay']);
    assert.equal(result.code, 2, 'no cockpit is named');
    assert.match(result.err.join('\n'), /workflow\/state\/cockpit\.env names one/);
    assert.match(result.err.join('\n'), /DROOST_COCKPIT_URL.*DROOST_COCKPIT_TOKEN/);

    cockpitEnv(root, { DROOST_COCKPIT_URL: cockpit.url, DROOST_COCKPIT_TOKEN: secret() });
    result = await workflow(root, ['relay']);
    assert.deepEqual([result.code, result.out], [0, `The cockpit at ${cockpit.url} took 0 event(s); 0 wait.`], 'none waits');

    append(root, droostLines(root, 3));
    cockpit.answer(() => ({ status: 500, body: {} }));
    result = await workflow(root, ['relay']);
    assert.deepEqual([result.code, result.out], [1, `The cockpit at ${cockpit.url} took 0 event(s); 3 wait.`], 'the cockpit did not take them');
    assert.equal(result.err.length, 1);

    cockpit.answer((request) => ({ status: 202, body: { accepted: request.json.events.length, duplicates: 0 } }));
    result = await workflow(root, ['relay']);
    assert.deepEqual([result.code, result.out], [0, `The cockpit at ${cockpit.url} took 3 event(s); 0 wait.`]);
    assert.equal(cockpit.requests.length, 2);

    result = await workflow(root, ['relay', '--all']);
    assert.equal(result.code, 0);
    assert.deepEqual(cockpit.requests.at(-1).json.events.map((event) => event.seq), [1, 2, 3], 'the log again from its first event');
  }
  finally {
    await cockpit.close();
  }
});

test('a line that is not a droost run event is passed over, and one too large goes as a stand-in', async () => {
  const cockpit = await standIn();
  try {
    const root = project();
    cockpitEnv(root, { DROOST_COCKPIT_URL: cockpit.url, DROOST_COCKPIT_TOKEN: secret() });
    // As the log on a checkout that ran before the change: the older schema.
    append(root, [JSON.stringify({ schema: 'droost-cockpit.workflow-event/1', event_id: 'evt-0000000000000001', seq: 1, run_id: 'run-old', work_item_id: 'TICKET-1', at: '2026-12-14T09:00:00+00:00', type: 'run.started', payload: { mode: 'interactive' } })]);
    append(root, droostLines(root, 1));
    append(root, ['{ half a line']);
    const huge = droostLines(root, 1, () => ({ words: 'x'.repeat(300 * 1024) }))[0];
    append(root, [huge]);
    append(root, droostLines(root, 1));

    const result = await workflow(root, ['relay']);
    assert.equal(result.code, 0);
    assert.match(result.out, /took 3 event\(s\); 0 wait\. 2 line\(s\) of the log are not droost\.run-event\/1 and were passed over\./);
    const got = sent(cockpit);
    assert.deepEqual(got.map((event) => event.seq), [2, 4, 5], 'never sent, and the events after them are not held back');
    const whole = JSON.parse(huge);
    assert.deepEqual(got[1], { ...whole, payload: { omitted_bytes: Buffer.byteLength(huge) } }, 'its envelope whole');
    assert.equal(read(root, 'workflow/state/events.jsonl').split('\n')[3], huge, 'whole in the log');

    // Dealt with: the next relay passes nothing over again.
    assert.match((await workflow(root, ['relay'])).out, /took 0 event\(s\); 0 wait\.$/);
  }
  finally {
    await cockpit.close();
  }
});
