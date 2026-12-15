// The events a run writes are droost's own run events, and the cockpit's
// tests post the same ones.

import assert from 'node:assert/strict';
import fs from 'node:fs';
import { test } from 'node:test';
import { constant, events, RUN_FIXTURE, twoRuns } from './support.mjs';

const ENVELOPE = ['schema', 'event_id', 'seq', 'run_id', 'work_item_id', 'at', 'type', 'payload'];

test('every event the workflow writes is a droost.run-event/1, with droost\'s payloads', async () => {
  const log = events(await twoRuns());
  assert.ok(log.length > 0);
  for (const event of log) {
    assert.deepEqual(Object.keys(event), ENVELOPE, `${event.type} has droost's envelope`);
    assert.equal(event.schema, 'droost.run-event/1');
    assert.match(event.event_id, /^evt-[0-9a-f]{16}$/);
  }
  assert.deepEqual(log.map((event) => event.seq), log.map((_, at) => at + 1));

  const of = (type) => log.filter((event) => event.type === type);
  const [started] = of('run.started');
  assert.deepEqual(Object.keys(started.payload), ['preset', 'mode', 'enforcement', 'phases', 'spec', 'base_commit']);
  assert.equal(started.payload.preset, 'cockpit-workflow');
  assert.equal(started.payload.enforcement, 'off');
  assert.equal(started.payload.mode, 'interactive');
  assert.deepEqual(started.payload.phases, ['plan', 'code', 'test', 'document']);
  assert.equal(started.payload.spec, 'workflow/specs/TICKET-1.md');
  assert.match(started.payload.base_commit, /^[0-9a-f]{40}$/);

  for (const attempted of of('phase.attempted')) {
    assert.deepEqual(Object.keys(attempted.payload), ['phase', 'attempt', 'report']);
    assert.deepEqual(Object.keys(attempted.payload.report), ['phase', 'advance', 'tally', 'gates']);
    for (const gate of attempted.payload.report.gates) {
      assert.deepEqual(Object.keys(gate), ['gate', 'status', 'summary']);
    }
    const counted = {};
    for (const gate of attempted.payload.report.gates) {
      counted[gate.status] = (counted[gate.status] ?? 0) + 1;
    }
    assert.deepEqual(attempted.payload.report.tally, counted, 'the tally counts the gates by status');
  }
  const failed = of('phase.attempted').find((event) => event.payload.phase === 'code' && event.payload.attempt === 1).payload.report;
  assert.equal(failed.advance, false);
  assert.deepEqual(failed.gates.map(({ gate, status }) => [gate, status]), [
    ['criteria_as_approved', 'passed'],
    ['lint', 'failed'],
    ['tool', 'did_not_run'],
    ['docs_lint', 'skipped'],
  ]);
  assert.match(failed.gates[2].summary, /could not be run \(exit 127\)/, 'the summary is the workflow\'s reason');

  const [completed] = of('run.completed');
  assert.equal(typeof completed.payload.outcome, 'object');
  assert.deepEqual(completed.payload.outcome, { outcome: 'completed', notes: [] });

  const [given] = of('run.reset');
  assert.equal(given.payload.archived_run_id, given.run_id, 'the run given up names itself');
  assert.equal(given.work_item_id, 'TICKET-2');

  assert.deepEqual(of('phase.held').map((event) => event.payload), [{ phase: 'plan' }]);
  assert.deepEqual(of('phase.approved').map((event) => [event.payload.phase, event.payload.by]), [['plan', 'Pat Person']]);
});

test("the events the cockpit's tests post are the ones the engine writes", async () => {
  const written = constant(events(await twoRuns()));
  const posted = fs.readFileSync(RUN_FIXTURE, 'utf8').split('\n').filter((line) => line !== '').map((line) => JSON.parse(line));
  assert.deepEqual(written, posted, 'droost-cockpit/tests/fixtures/workflow-run.jsonl is what twoRuns() writes, ids, times and the commit aside');
});
