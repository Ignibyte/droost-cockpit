// A run from a ready ticket to review, and each way a phase holds it.

import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';
import { advance, approve, begin, gate, loadRun, reportable, reset, status } from '../lib/engine.mjs';
import { findTicket } from '../lib/tickets.mjs';
import { Refusal } from '../lib/util.mjs';
import { context, git, project, read, SPEC, verify, write } from './support.mjs';

const verdicts = (report) => Object.fromEntries(report.gates.map((one) => [one.gate, one.verdict]));

/**
 * A run on TICKET-1 with its plan approved: at code.
 */
async function atCode() {
  const root = project();
  const ctx = await context(root);
  begin(ctx, 'TICKET-1');
  write(root, 'workflow/specs/TICKET-1.md', SPEC);
  assert.equal(advance(ctx).outcome, 'held');
  assert.equal(approve(ctx).next, 'code');
  return { root, ctx };
}

test('a run begins only on a ticket a person made ready, and takes it in progress', async () => {
  const root = project();
  const ctx = await context(root);
  assert.throws(() => begin(ctx, 'TICKET-2'), /backlog. Ready is the person's word/);
  assert.throws(() => begin(ctx, 'TICKET-9'), Refusal);

  const run = begin(ctx, 'ticket-1');
  assert.equal(run.current_phase, 'plan');
  assert.equal(run.base_commit, git(root, 'rev-parse', 'HEAD'));
  assert.equal(findTicket(ctx, 'TICKET-1').status, 'in_progress');
  assert.throws(() => begin(ctx, 'TICKET-1'), /A run is open/);
});

test('a run does not begin over uncommitted work, unless told to', async () => {
  const root = project();
  const ctx = await context(root);
  write(root, 'src/app.txt', 'VERSION=1.2.3\nhalf done\n');
  assert.throws(() => begin(ctx, 'TICKET-1'), /uncommitted work \(src\/app.txt\)/);
  assert.equal(findTicket(ctx, 'TICKET-1').status, 'ready');
  assert.equal(begin(ctx, 'TICKET-1', { allowDirty: true }).ticket, 'TICKET-1');
});

test('plan waits for a spec, then for one that looked, then for the person', async () => {
  const root = project();
  const ctx = await context(root);
  begin(ctx, 'TICKET-1');

  let result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.match(result.report.gates[0].why, /no spec at workflow\/specs\/TICKET-1.md/);

  // A citation that names nothing, and a claim of absence that is false.
  write(root, 'workflow/specs/TICKET-1.md', SPEC.replace('src/app.txt::VERSION', 'src/nowhere.txt').replace('none: widgetry', 'none: VERSION'));
  result = advance(ctx);
  assert.equal(verdicts(result.report).plan_grounded, 'failed');
  const grounded = result.report.gates.find((one) => one.gate === 'plan_grounded');
  assert.match(grounded.detail.join('\n'), /no file src\/nowhere.txt/);
  assert.match(grounded.detail.join('\n'), /"VERSION" is in /);

  // Claims of absence alone are true of any project.
  write(root, 'workflow/specs/TICKET-1.md', SPEC.replace('`src/app.txt::VERSION`', '`none: gizmo`'));
  assert.match(advance(ctx).report.gates.find((one) => one.gate === 'plan_grounded').why, /no citation names a file/);

  write(root, 'workflow/specs/TICKET-1.md', SPEC);
  result = advance(ctx);
  assert.equal(result.outcome, 'held');
  assert.deepEqual(Object.values(verdicts(result.report)), ['passed', 'passed', 'passed', 'passed']);

  assert.throws(() => advance(ctx), /held for the person's yes/);
  assert.throws(() => gate(ctx), /held for the person's yes/);
  const approved = approve(ctx);
  assert.equal(approved.approval.by, 'Pat Person');
  assert.equal(approved.next, 'code');
  assert.deepEqual(loadRun(ctx).phases, { plan: 'passed', code: 'active', test: 'pending', document: 'pending' });
  assert.throws(() => approve(ctx), /code is not held/);
});

test('a yes is to the spec as it stands: one edited since the hold is gated again', async () => {
  const root = project();
  const ctx = await context(root);
  begin(ctx, 'TICKET-1');
  write(root, 'workflow/specs/TICKET-1.md', SPEC);
  assert.equal(advance(ctx).outcome, 'held');

  // The person asked for a change, and the edit broke the grounding.
  write(root, 'workflow/specs/TICKET-1.md', SPEC.replace('The app says hello', 'The app says hello, twice').replace('src/app.txt::VERSION', 'src/gone.txt'));
  let result = approve(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.equal(result.approval, null);
  assert.equal(loadRun(ctx).phases.plan, 'active');
  assert.deepEqual(loadRun(ctx).approvals, []);

  write(root, 'workflow/specs/TICKET-1.md', SPEC.replace('The app says hello', 'The app says hello, twice'));
  assert.equal(advance(ctx).outcome, 'held');
  result = approve(ctx, 'Chad');
  assert.equal(result.approval.by, 'Chad');
  assert.equal(loadRun(ctx).approved_criteria['AC-1'], 'The app says hello, twice');
});

test('plan is held when code was written before the plan was approved', async () => {
  const root = project();
  const ctx = await context(root);
  begin(ctx, 'TICKET-1');
  write(root, 'workflow/specs/TICKET-1.md', SPEC);
  write(root, 'src/early.txt', 'written before anyone said yes\n');
  const result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.deepEqual(result.report.gates.find((one) => one.gate === 'plan_wrote_no_code').detail, ['src/early.txt']);
});

test('an agentic run does not stop at plan', async () => {
  const root = project({ levers: (text) => text.replace("mode: 'interactive'", "mode: 'agentic'") });
  const ctx = await context(root);
  begin(ctx, 'TICKET-1');
  write(root, 'workflow/specs/TICKET-1.md', SPEC);
  const result = advance(ctx);
  assert.equal(result.outcome, 'advanced');
  assert.equal(result.next, 'code');
});

test('code is held by a failing gate, and a gate with nothing to judge is skipped, never passed', async () => {
  const { root, ctx } = await atCode();

  // Nothing under src/ changed yet: lint has nothing to judge.
  assert.equal(verdicts(gate(ctx)).lint, 'skipped');

  write(root, 'src/broken', 'x\n');
  let result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.equal(verdicts(result.report).lint, 'failed');
  assert.equal(status(ctx).blocking[0].gate, 'lint');

  fs.rmSync(path.join(root, 'src/broken'));
  write(root, 'src/hello.txt', 'hello\n');
  result = advance(ctx);
  assert.equal(result.outcome, 'advanced');
  assert.equal(result.next, 'test');
  assert.equal(loadRun(ctx).attempts.filter((one) => one.phase === 'code').length, 3);
});

test('what is built is what was approved: a criterion reworded after the yes holds the run', async () => {
  const { root, ctx } = await atCode();
  write(root, 'workflow/specs/TICKET-1.md', SPEC.replace('The app says hello', 'The app says something').replace('| AC-2 |', '| AC-3 |'));
  const result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  const detail = result.report.gates.find((one) => one.gate === 'criteria_as_approved').detail.join('\n');
  assert.match(detail, /AC-1 was approved as "The app says hello" and now reads "The app says something"/);
  assert.match(detail, /AC-2 was approved and is gone/);
  assert.match(detail, /AC-3 was added after the plan was approved/);
});

test('test wants a changed test for changed code, and each criterion tied to a test or an honest manual', async () => {
  const { root, ctx } = await atCode();
  write(root, 'src/hello.txt', 'hello\n');
  assert.equal(advance(ctx).next, 'test');

  let result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.equal(verdicts(result.report).tests_changed, 'failed');
  assert.equal(verdicts(result.report).criteria_verified, 'failed');

  write(root, 'tests/app.test', 'testHello\ntestSaysHello\n');
  verify(root, 'AC-1', '`src/hello.txt`');
  verify(root, 'AC-2', 'manual');
  result = advance(ctx);
  const detail = result.report.gates.find((one) => one.gate === 'criteria_verified').detail.join('\n');
  assert.match(detail, /AC-1: `src\/hello.txt` is not among the tests/);
  assert.match(detail, /AC-2: manual needs its reason/);

  verify(root, 'AC-1', '`tests/app.test::testSaysHello`');
  verify(root, 'AC-2', 'manual — not seen: the page did not load, TICKET-9');
  result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.equal(result.phase, 'test');
  assert.deepEqual(result.report.gates.find((one) => one.gate === 'criteria_verified').detail,
    ['AC-2: manual says it was not seen ("not seen"): a criterion not seen is not met']);

  for (const [cell, words] of [
    ['manual — the browser was down, so Not Looked At', 'Not Looked At'],
    ['manual: UNVERIFIED until the next run', 'UNVERIFIED'],
    ['manual — a person must look, and it was not verified', 'not verified'],
    ['manual — unseen: no run got that far', 'unseen'],
    ['manual - never seen on a live cockpit', 'never seen'],
  ]) {
    verify(root, 'AC-2', cell);
    result = advance(ctx);
    assert.equal(result.outcome, 'blocked', cell);
    assert.match(result.report.gates.find((one) => one.gate === 'criteria_verified').detail.join('\n'),
      new RegExp(`^AC-2: manual says it was not seen \\("${words}"\\)`), cell);
  }

  verify(root, 'AC-1', '`tests/app.test::testNotThere`');
  verify(root, 'AC-2', 'manual — how it looks is for a person: seen on 2026-12-15 by Chad, the page says hello');
  result = advance(ctx);
  assert.match(result.report.gates.find((one) => one.gate === 'criteria_verified').detail[0], /does not hold "testNotThere"/);

  verify(root, 'AC-1', '`tests/app.test::testSaysHello`');
  result = advance(ctx);
  assert.equal(result.outcome, 'advanced');
  assert.equal(result.report.gates.find((one) => one.gate === 'criteria_verified').why, '1 by a test, 1 manual');
});

test('document does not end a run whose Verified by was changed after test to say it was not seen', async () => {
  const { root, ctx } = await atCode();
  write(root, 'src/hello.txt', 'hello\n');
  write(root, 'tests/app.test', 'testHello\ntestSaysHello\n');
  verify(root, 'AC-1', '`tests/app.test::testSaysHello`');
  verify(root, 'AC-2', 'manual — how it looks is for a person: seen on 2026-12-15 by Chad');
  assert.equal(advance(ctx).next, 'test');
  assert.equal(advance(ctx).next, 'document');

  verify(root, 'AC-2', 'manual — not looked at: there was no time');
  const result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.equal(result.phase, 'document');
  assert.equal(verdicts(result.report).criteria_verified, 'failed');
  assert.match(result.report.gates.find((one) => one.gate === 'criteria_verified').detail.join('\n'),
    /AC-2: manual says it was not seen \("not looked at"\)/);
});

test('document wants the named documents changed and what was built written down, then the run ends in review', async () => {
  const { root, ctx } = await atCode();
  write(root, 'src/hello.txt', 'hello\n');
  write(root, 'tests/app.test', 'testHello\ntestSaysHello\n');
  verify(root, 'AC-1', '`tests/app.test::testSaysHello`');
  verify(root, 'AC-2', 'manual — how it looks is for a person');
  assert.equal(advance(ctx).next, 'test');
  assert.equal(advance(ctx).next, 'document');

  let result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.equal(verdicts(result.report).docs_changed, 'failed');
  assert.equal(verdicts(result.report).realized, 'failed');
  assert.equal(verdicts(result.report).versions_agree, 'passed');

  // The document changes, but the version is now two numbers.
  write(root, 'README.md', 'The app, version 1.3.0. It says hello.\n');
  write(root, 'workflow/specs/TICKET-1.md', `${read(root, 'workflow/specs/TICKET-1.md')}\n## Realized\n\nIt says hello, from src/hello.txt.\n`);
  result = advance(ctx);
  assert.equal(result.outcome, 'blocked');
  assert.deepEqual(result.report.gates.filter((one) => one.verdict === 'failed').map((one) => one.gate), ['versions_agree']);

  write(root, 'src/app.txt', 'VERSION=1.3.0\n');
  result = advance(ctx);
  assert.equal(result.outcome, 'completed');
  assert.equal(findTicket(ctx, 'TICKET-1').status, 'review');
  assert.equal(loadRun(ctx), null);
  assert.equal(status(ctx).open, false);

  const ended = reportable(ctx);
  assert.equal(ended.outcome, 'completed');
  assert.deepEqual(Object.values(ended.phases), ['passed', 'passed', 'passed', 'passed']);
  const events = read(root, 'workflow/state/events.jsonl').trim().split('\n').map((line) => JSON.parse(line));
  assert.deepEqual(events.map((event) => event.seq), events.map((_, at) => at + 1));
  assert.equal(events[0].type, 'run.started');
  assert.equal(events.at(-1).type, 'run.completed');
  assert.ok(events.every((event) => event.work_item_id === 'TICKET-1'));
});

test('a spec that changes no document says so, and that is recorded skipped', async () => {
  const root = project();
  const ctx = await context(root);
  begin(ctx, 'TICKET-1');
  write(root, 'workflow/specs/TICKET-1.md', SPEC.replace('- `README.md`: says the app says hello', '- none'));
  assert.equal(verdicts(advance(ctx).report).docs_declared, 'failed');
  write(root, 'workflow/specs/TICKET-1.md', SPEC.replace('- `README.md`: says the app says hello', '- none: nothing a reader sees changes'));
  assert.equal(advance(ctx).outcome, 'held');
});

test('the levers do not change under a run', async () => {
  const { root, ctx } = await atCode();
  write(root, 'workflow/workflow.config.mjs', read(root, 'workflow/workflow.config.mjs').replace("code: ['criteria_as_approved', 'lint']", 'code: []'));
  const loosened = await context(root);
  assert.throws(() => advance(loosened), /changed since this run began/);
  assert.throws(() => gate(loosened), /changed since this run began/);
  assert.equal(status(loosened).leversChanged, true);

  git(root, 'checkout', '--', 'workflow/workflow.config.mjs');
  assert.equal(gate(await context(root)).phase, 'code');
  assert.deepEqual(ctx.config.hash, (await context(root)).config.hash);
});

test('a run given up is kept, and its ticket is ready again', async () => {
  const { ctx } = await atCode();
  assert.throws(() => reset(ctx), /deliberate: workflow reset --force/);
  const result = reset(ctx, { force: true });
  assert.equal(result.outcome, 'reset');
  assert.equal(findTicket(ctx, 'TICKET-1').status, 'ready');
  assert.equal(loadRun(ctx), null);
  assert.equal(reportable(ctx).outcome, 'reset');
  assert.throws(() => reset(ctx, { force: true }), /No run is open/);
});

test('a state file that does not parse is left as it is', async () => {
  const root = project();
  const ctx = await context(root);
  write(root, 'workflow/state/run.json', '{ half a file');
  assert.throws(() => status(ctx), /does not parse/);
  assert.equal(read(root, 'workflow/state/run.json'), '{ half a file');
});
