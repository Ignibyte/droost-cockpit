// A run: one ticket taken through the phases, each closed by its gates.
//
// State is workflow/state/run.json, so a run can be resumed, read and
// described from a plain checkout. One run per checkout.

import { spawnSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { checks, readSpec } from './checks.mjs';
import { LEVERS } from './config.mjs';
import { changedFiles, head, uncommitted, userName } from './git.mjs';
import { criteria } from './spec.mjs';
import { findTicket, listTickets, moveTicket } from './tickets.mjs';
import { now, Refusal, under, writeAtomic } from './util.mjs';

const BLOCKS = ['failed', 'did_not_run'];

function files(ctx) {
  const dir = path.join(ctx.root, ctx.config.state);
  return {
    run: path.join(dir, 'run.json'),
    events: path.join(dir, 'events.jsonl'),
    history: path.join(dir, 'history'),
  };
}

/**
 * The open run, or null. A state file that does not parse is never
 * replaced: it is still evidence of what a run was doing.
 */
export function loadRun(ctx) {
  const file = files(ctx).run;
  if (!fs.existsSync(file)) {
    return null;
  }
  try {
    return JSON.parse(fs.readFileSync(file, 'utf8'));
  }
  catch {
    throw new Refusal(`${path.relative(ctx.root, file)} does not parse. It is left as it is; read it, then move it aside by hand.`);
  }
}

function save(ctx, run) {
  writeAtomic(files(ctx).run, `${JSON.stringify(run, null, 2)}\n`);
}

/**
 * The schema of every event the workflow writes: droost's own run events,
 * which a cockpit reads as it reads droost's.
 */
export const SCHEMA = 'droost.run-event/1';

/**
 * Appends one event to events.jsonl, the log the relay carries to a cockpit.
 *
 * An event's `seq` is its line's number in the log, so a line written before
 * the schema changed still holds its place.
 */
function emit(ctx, run, type, payload = {}) {
  const file = files(ctx).events;
  fs.mkdirSync(path.dirname(file), { recursive: true });
  const seq = fs.existsSync(file) ? fs.readFileSync(file, 'utf8').split('\n').filter((line) => line !== '').length + 1 : 1;
  fs.appendFileSync(file, `${JSON.stringify({
    schema: SCHEMA,
    event_id: `evt-${crypto.randomBytes(8).toString('hex')}`,
    seq,
    run_id: run.run_id,
    work_item_id: run.ticket,
    at: now(),
    type,
    payload,
  })}\n`);
}

function mustBeOpen(ctx) {
  const run = loadRun(ctx);
  if (!run) {
    throw new Refusal('No run is open. Start one: workflow run --ticket=<id> (workflow next says which).');
  }
  if (run.levers !== ctx.config.hash) {
    throw new Refusal(`${LEVERS} changed since this run began. The levers are the rules a run is held to: put the file back (git checkout -- ${LEVERS}), or give the run up (workflow reset --force) and start again under the new ones.`);
  }
  return run;
}

/**
 * Begins a run on a ready ticket.
 */
export function begin(ctx, ticketId, { allowDirty = false } = {}) {
  const open = loadRun(ctx);
  if (open) {
    throw new Refusal(`A run is open: ${open.ticket} at ${open.current_phase}. Go on with it (workflow advance), or give it up (workflow reset --force).`);
  }
  if (!ticketId) {
    throw new Refusal('Name the ticket: workflow run --ticket=<id> (workflow next says which).');
  }
  const ticket = findTicket(ctx, ticketId);
  if (ticket.status !== 'ready') {
    const why = {
      backlog: `is in the backlog. Ready is the person's word to build it: workflow ticket move ${ticket.id} ready`,
      in_progress: `is in progress and no run is open. Put it back first: workflow ticket move ${ticket.id} ready`,
      review: 'is in review: its run is over, and what is left is a person\'s to decide',
      done: 'is done',
    }[ticket.status];
    throw new Refusal(`${ticket.id} ${why}.`);
  }
  const done = new Set(listTickets(ctx).filter((one) => one.status === 'done').map((one) => one.id));
  const waits = ticket.waitsOn.filter((id) => !done.has(id));
  if (waits.length > 0) {
    throw new Refusal(`${ticket.id} waits on ${waits.join(', ')}, not done yet.`);
  }
  const dirty = uncommitted(ctx.root, [`${ctx.config.tickets.dir}/`, `${ctx.config.state}/`]);
  if (dirty.length > 0 && !allowDirty) {
    throw new Refusal(`There is uncommitted work (${dirty.slice(0, 5).join(', ')}${dirty.length > 5 ? ', …' : ''}). Commit or stash it, so what the run changed is the run's own; or say --allow-dirty.`);
  }
  const phases = Object.keys(ctx.config.phases);
  const run = {
    v: 1,
    run_id: `run-${crypto.randomBytes(6).toString('hex')}`,
    ticket: ticket.id,
    title: ticket.title,
    spec: `${ctx.config.specs}/${ticket.id}.md`,
    base_commit: head(ctx.root),
    levers: ctx.config.hash,
    mode: ctx.config.mode,
    holds: ctx.config.mode === 'interactive' ? [...(ctx.config.holds ?? [])] : [],
    phase_gates: structuredClone(ctx.config.phases),
    started_at: now(),
    current_phase: phases[0],
    phases: Object.fromEntries(phases.map((phase, at) => [phase, at === 0 ? 'active' : 'pending'])),
    awaiting: null,
    approvals: [],
    approved_criteria: null,
    attempts: [],
  };
  moveTicket(ctx, ticket.id, 'in_progress');
  save(ctx, run);
  // preset tells these runs from droost's on a cockpit's pages; enforcement
  // off is droost's word for a run no hook holds.
  emit(ctx, run, 'run.started', {
    preset: 'cockpit-workflow',
    mode: run.mode,
    enforcement: 'off',
    phases,
    spec: run.spec,
    base_commit: run.base_commit,
  });
  emit(ctx, run, 'phase.began', { phase: run.current_phase });
  return run;
}

/**
 * Runs one gate's command. `detail` is the last 25 lines of what it
 * printed, or all of it when `whole` is said.
 */
function runCommand(ctx, gate, { whole = false } = {}) {
  if (gate.when && !ctx.changed.some((file) => under(file, gate.when))) {
    return { verdict: 'skipped', why: `nothing under ${gate.when.join(', ')} changed` };
  }
  const started = Date.now();
  const seconds = gate.timeout ?? 900;
  const result = spawnSync(gate.run, {
    cwd: ctx.root,
    shell: true,
    encoding: 'utf8',
    timeout: seconds * 1000,
    maxBuffer: 64 * 1024 * 1024,
  });
  const took = `${Math.round((Date.now() - started) / 1000)}s`;
  // eslint-disable-next-line no-control-regex
  const output = `${result.stdout ?? ''}${result.stderr ?? ''}`.replace(/\u001b\[[0-9;]*[A-Za-z]/g, '');
  const lines = output.split('\n').map((line) => line.trimEnd());
  const detail = whole ? trimBlank(lines) : lines.filter((line) => line !== '').slice(-25);
  if (result.error?.code === 'ETIMEDOUT') {
    return { verdict: 'did_not_run', why: `timed out after ${seconds}s`, detail };
  }
  if (result.error) {
    return { verdict: 'did_not_run', why: result.error.message, detail };
  }
  if (result.status === 126 || result.status === 127) {
    return { verdict: 'did_not_run', why: `the command could not be run (exit ${result.status})`, detail };
  }
  if (result.status !== 0) {
    return { verdict: 'failed', why: `exit ${result.status ?? result.signal} in ${took}`, detail };
  }
  return { verdict: 'passed', why: `exit 0 in ${took}` };
}

/**
 * Lines without the blank ones at either end.
 */
function trimBlank(lines) {
  let first = 0;
  let last = lines.length;
  while (first < last && lines[first] === '') {
    first++;
  }
  while (last > first && lines[last - 1] === '') {
    last--;
  }
  return lines.slice(first, last);
}

/**
 * The check a push gets: every command the levers name under `gates`, then
 * versions_agree. It needs no run and records nothing.
 *
 * `when` is set aside, since it is measured from the commit a run began at
 * and a push has none: every gate runs, and none is skipped. A gate that
 * blocks does not stop the ones after it, and keeps all of what its command
 * printed. The workflow's other checks read a run's spec and diff, so they
 * are not run here. `tag` is the tag the push is of, which versions_agree
 * holds to the version; null when the push is not of a tag.
 */
export function ci(ctx, { say = () => {}, tag = null } = {}) {
  const judged = { ...ctx, changed: [], tag };
  const gates = [];
  for (const [name, gate] of Object.entries(ctx.config.gates)) {
    say(`  ${name} …`);
    let answer;
    try {
      answer = runCommand(judged, { ...gate, when: undefined }, { whole: true });
    }
    catch (error) {
      answer = { verdict: 'did_not_run', why: error.message };
    }
    gates.push({ gate: name, detail: [], ...answer });
  }
  say('  versions_agree …');
  gates.push({ gate: 'versions_agree', detail: [], ...checks.versions_agree(judged) });
  return { advance: !gates.some((one) => BLOCKS.includes(one.verdict)), gates };
}

/**
 * Runs a phase's gates now and records the attempt. What is taken is always
 * the workflow's own run of a gate, never an account of one.
 */
function attempt(ctx, run, { say = () => {} } = {}) {
  const phase = run.current_phase;
  const judged = { ...ctx, run, changed: changedFiles(ctx.root, run.base_commit), phase };
  const gates = [];
  for (const name of run.phase_gates[phase]) {
    say(`  ${name} …`);
    let answer;
    try {
      answer = name in checks ? checks[name](judged) : runCommand(judged, ctx.config.gates[name]);
    }
    catch (error) {
      answer = { verdict: 'did_not_run', why: error.message };
    }
    gates.push({ gate: name, detail: [], ...answer });
  }
  const report = {
    phase,
    attempt: run.attempts.filter((one) => one.phase === phase).length + 1,
    at: now(),
    advance: !gates.some((gate) => BLOCKS.includes(gate.verdict)),
    gates,
  };
  run.attempts.push(report);
  save(ctx, run);
  emit(ctx, run, 'phase.attempted', { phase, attempt: report.attempt, report: phaseReport(report) });
  return report;
}

/**
 * An attempt as droost's phase report: each verdict is the gate's status
 * and its reason the summary, and the tally counts the gates by status.
 */
function phaseReport(report) {
  const tally = {};
  for (const one of report.gates) {
    tally[one.verdict] = (tally[one.verdict] ?? 0) + 1;
  }
  return {
    phase: report.phase,
    advance: report.advance,
    tally,
    gates: report.gates.map(({ gate, verdict, why }) => ({ gate, status: verdict, summary: why ?? '' })),
  };
}

/**
 * Runs the current phase's gates and goes nowhere.
 */
export function gate(ctx, options = {}) {
  const run = mustBeOpen(ctx);
  if (run.phases[run.current_phase] === 'held') {
    throw new Refusal(held(run));
  }
  return attempt(ctx, run, options);
}

function held(run) {
  return `${run.current_phase} passed its gates and is held for the person's yes. On their word: workflow approve`;
}

/**
 * Leaves the current phase as passed and begins the next, or ends the run.
 */
function leave(ctx, run) {
  const phases = Object.keys(run.phases);
  const phase = run.current_phase;
  if (run.approved_criteria === null) {
    // The criteria as they stand when the first phase closes are what the
    // rest of the run is held to (criteria_as_approved).
    const spec = readSpec({ ...ctx, run });
    run.approved_criteria = Object.fromEntries(
      (spec ? criteria(spec) : []).map((row) => [row.id, row.text.replace(/\s+/g, ' ').trim()]),
    );
  }
  run.phases[phase] = 'passed';
  run.awaiting = null;
  emit(ctx, run, 'phase.ended', { phase });
  const next = phases[phases.indexOf(phase) + 1] ?? null;
  if (next !== null) {
    run.current_phase = next;
    run.phases[next] = 'active';
    save(ctx, run);
    emit(ctx, run, 'phase.began', { phase: next });
    return { outcome: 'advanced', phase, next, run };
  }
  return { ...finish(ctx, run, 'completed'), phase, next: null };
}

/**
 * Ends a run: it goes to history, and its ticket to where the outcome says.
 * A completed run's ticket goes to review, never to done: done is only ever
 * a person's move.
 */
function finish(ctx, run, outcome) {
  run.outcome = outcome;
  run.ended_at = now();
  run.current_phase = null;
  const notes = [];
  try {
    const ticket = findTicket(ctx, run.ticket);
    if (ticket.status === 'in_progress') {
      moveTicket(ctx, run.ticket, outcome === 'completed' ? 'review' : 'ready');
    }
  }
  catch (error) {
    notes.push(error.message);
  }
  const paths = files(ctx);
  writeAtomic(path.join(paths.history, `${run.run_id}.json`), `${JSON.stringify(run, null, 2)}\n`);
  fs.rmSync(paths.run, { force: true });
  if (outcome === 'completed') {
    emit(ctx, run, 'run.completed', { outcome: { outcome, notes } });
  }
  else {
    emit(ctx, run, 'run.reset', { archived_run_id: run.run_id, notes });
  }
  return { outcome, run, notes };
}

/**
 * Runs the current phase's gates, and moves on when none blocks: to the
 * next phase, to a hold where the levers ask for the person's yes, or to
 * the end of the run.
 */
export function advance(ctx, options = {}) {
  const run = mustBeOpen(ctx);
  if (run.phases[run.current_phase] === 'held') {
    throw new Refusal(held(run));
  }
  const report = attempt(ctx, run, options);
  if (!report.advance) {
    return { outcome: 'blocked', phase: report.phase, report, run };
  }
  if (run.holds.includes(report.phase)) {
    run.phases[report.phase] = 'held';
    run.awaiting = { phase: report.phase, since: now() };
    save(ctx, run);
    emit(ctx, run, 'phase.held', { phase: report.phase });
    return { outcome: 'held', phase: report.phase, report, run };
  }
  return { ...leave(ctx, run), report };
}

/**
 * Records the person's yes to a held phase and moves on.
 *
 * The gates run once more first: what the person was shown may have been
 * edited at their word since the phase was held, and their yes is to what
 * stands now. If a gate blocks, nothing is approved and the phase is at work
 * again.
 */
export function approve(ctx, by = null, options = {}) {
  const run = mustBeOpen(ctx);
  if (run.phases[run.current_phase] !== 'held') {
    throw new Refusal(`${run.current_phase} is not held: nothing waits on a yes. Its gates run with workflow advance.`);
  }
  const report = attempt(ctx, run, options);
  if (!report.advance) {
    run.phases[report.phase] = 'active';
    run.awaiting = null;
    save(ctx, run);
    return { outcome: 'blocked', phase: report.phase, report, run, approval: null };
  }
  const approval = { phase: run.current_phase, by: by || userName(ctx.root), at: now() };
  run.approvals.push(approval);
  emit(ctx, run, 'phase.approved', approval);
  return { ...leave(ctx, run), report, approval };
}

/**
 * Gives a run up: it is kept in history and its ticket goes back to ready.
 * Nothing the run wrote is undone; that is git's to do.
 */
export function reset(ctx, { force = false } = {}) {
  const run = loadRun(ctx);
  if (!run) {
    throw new Refusal('No run is open, so there is nothing to give up.');
  }
  if (!force) {
    throw new Refusal(`${run.ticket} is at ${run.current_phase}. Giving a run up is deliberate: workflow reset --force`);
  }
  return finish(ctx, run, 'reset');
}

/**
 * Where things stand, changing nothing.
 */
export function status(ctx) {
  const run = loadRun(ctx);
  if (!run) {
    return { open: false };
  }
  const leversChanged = run.levers !== ctx.config.hash;
  const phase = run.current_phase;
  const last = run.attempts.filter((one) => one.phase === phase).pop() ?? null;
  return {
    open: true,
    run,
    phase,
    held: run.phases[phase] === 'held',
    leversChanged,
    changed: changedFiles(ctx.root, run.base_commit),
    blocking: last && !last.advance ? last.gates.filter((one) => BLOCKS.includes(one.verdict)) : [],
  };
}

/**
 * The open run, or the last one that ended, for the report.
 */
export function reportable(ctx) {
  const open = loadRun(ctx);
  if (open) {
    return open;
  }
  const dir = files(ctx).history;
  if (!fs.existsSync(dir)) {
    return null;
  }
  const runs = fs.readdirSync(dir).filter((name) => name.endsWith('.json'))
    .map((name) => JSON.parse(fs.readFileSync(path.join(dir, name), 'utf8')))
    .sort((a, b) => String(a.ended_at).localeCompare(String(b.ended_at)));
  return runs.pop() ?? null;
}
