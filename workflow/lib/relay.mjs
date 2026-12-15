// Carries the run-event log to a cockpit, from a cursor: droost/workflow's
// CockpitEventRelay, in Node.
//
// The log is the outbox: nothing is copied. A cursor file (`relay-cursor`,
// the last line of the log dealt with, which is the last `seq`) is the whole
// state, and an event never delivered is one past the cursor. Batches hold
// at most 100 events and 256 KiB. The cursor moves only when the cockpit
// answers 2xx with `accepted` and `duplicates`; it keeps each event once by
// its `event_id`, so a batch sent again after a lost answer counts once.
//
// It never fails or blocks a run. The first failure stops the relay for the
// rest of the command, says so in one line, and is kept in `relay-error`
// until a delivery. The token is read from cockpit.env and written nowhere.

import fs from 'node:fs';
import path from 'node:path';
import { SCHEMA } from './engine.mjs';
import { writeAtomic } from './util.mjs';

export const ENV = 'cockpit.env';
export const CURSOR = 'relay-cursor';
export const LAST_ERROR = 'relay-error';
export const MAX_EVENTS = 100;
export const MAX_BYTES = 262144;

/**
 * How long a request may take before the cockpit counts as not answering.
 */
export const TIMEOUT_MS = 5000;

function files(ctx) {
  const dir = path.join(ctx.root, ctx.config.state);
  return {
    dir,
    env: path.join(dir, ENV),
    events: path.join(dir, 'events.jsonl'),
    cursor: path.join(dir, CURSOR),
    error: path.join(dir, LAST_ERROR),
  };
}

/**
 * The cockpit cockpit.env names, or null when it names none.
 *
 * `NAME=value` lines, as the cockpit's `setup --env-file` writes them. Both
 * DROOST_COCKPIT_URL and DROOST_COCKPIT_TOKEN are wanted.
 */
export function cockpit(ctx) {
  const file = files(ctx).env;
  if (!fs.existsSync(file)) {
    return null;
  }
  const vars = {};
  for (const line of fs.readFileSync(file, 'utf8').split(/\r?\n/)) {
    const pair = /^\s*(?:export\s+)?([A-Z_][A-Z0-9_]*)=(.*)$/.exec(line);
    if (pair) {
      vars[pair[1]] = pair[2].trim().replace(/^(['"])(.*)\1$/, '$2');
    }
  }
  const url = (vars.DROOST_COCKPIT_URL ?? '').replace(/\/+$/, '');
  const token = vars.DROOST_COCKPIT_TOKEN ?? '';
  if (url === '' || token === '') {
    return null;
  }
  let origin;
  try {
    origin = new URL(url).origin;
  }
  catch {
    return null;
  }
  return { url, token, origin };
}

/**
 * The log's lines past a place: each line's number, and the event when it
 * is one of droost's run events, else null.
 */
function linesAfter(file, place) {
  if (!fs.existsSync(file)) {
    return [];
  }
  const lines = fs.readFileSync(file, 'utf8').split('\n').filter((line) => line !== '');
  const after = [];
  lines.forEach((line, at) => {
    if (at + 1 <= place) {
      return;
    }
    let event = null;
    try {
      const parsed = JSON.parse(line);
      if (parsed !== null && typeof parsed === 'object' && parsed.schema === SCHEMA && typeof parsed.event_id === 'string') {
        event = parsed;
      }
    }
    catch {
      // A line that does not parse is passed over, never sent.
    }
    after.push({ place: at + 1, line, event });
  });
  return after;
}

function readCursor(file) {
  const raw = fs.existsSync(file) ? fs.readFileSync(file, 'utf8').trim() : '';
  return /^\d+$/.test(raw) ? Number.parseInt(raw, 10) : 0;
}

/**
 * An event too large for any request, as the cockpit receives it: the same
 * envelope, its payload only the size of what was left out.
 */
function standIn(line, event) {
  return JSON.stringify({ ...event, payload: { omitted_bytes: Buffer.byteLength(line) } });
}

/**
 * Where the relay stands, changing nothing.
 */
export function relayStatus(ctx) {
  const paths = files(ctx);
  const after = linesAfter(paths.events, readCursor(paths.cursor));
  return {
    cockpit: cockpit(ctx),
    waiting: after.filter((one) => one.event !== null).length,
    passedOver: after.filter((one) => one.event === null).length,
  };
}

/**
 * Sends every event past the cursor, in batches, until one is not taken.
 *
 * `all` sends the log again from its first line. `timeout` is the time a
 * request is allowed, in milliseconds. `warn` takes the one line said when
 * the cockpit does not take them.
 *
 * Answers null when no cockpit is named (and touches no file), else what
 * happened: how many events the cockpit took, how many still wait, how many
 * lines were passed over, and the one line, if it stopped.
 */
export async function relay(ctx, { all = false, timeout = TIMEOUT_MS, warn = () => {} } = {}) {
  const target = cockpit(ctx);
  if (target === null) {
    return null;
  }
  const paths = files(ctx);
  const start = all ? 0 : readCursor(paths.cursor);
  const after = linesAfter(paths.events, start);
  let taken = 0;
  let passedOver = 0;
  let batch = [];
  let bytes = 0;
  let last = start;
  let error = null;

  const send = async () => {
    const answer = await post(target, batch, timeout);
    if (answer !== null) {
      error = answer;
      return false;
    }
    writeAtomic(paths.cursor, `${last}\n`);
    fs.rmSync(paths.error, { force: true });
    taken += batch.length;
    batch = [];
    bytes = 0;
    return true;
  };

  // `last` is the last line looked at: a batch taken moves the cursor to it,
  // so the lines passed over within and after a batch are dealt with too.
  for (const one of after) {
    if (one.event === null) {
      passedOver++;
      last = one.place;
      continue;
    }
    let text = one.line;
    if (Buffer.byteLength(text) + 1 > MAX_BYTES) {
      text = standIn(one.line, one.event);
    }
    const size = Buffer.byteLength(text) + 1;
    if (batch.length > 0 && (batch.length >= MAX_EVENTS || bytes + size > MAX_BYTES) && !(await send())) {
      break;
    }
    batch.push(text);
    bytes += size;
    last = one.place;
  }
  if (error === null && batch.length > 0) {
    await send();
  }
  else if (error === null && last > start) {
    // Only lines passed over were left: they are dealt with.
    writeAtomic(paths.cursor, `${last}\n`);
  }

  const waiting = linesAfter(paths.events, readCursor(paths.cursor)).filter((one) => one.event !== null).length;
  let line = null;
  if (error !== null) {
    line = `workflow: the cockpit at ${target.origin} did not take the run's events (${error}); ${waiting} event(s) wait in events.jsonl and go with the next command, or workflow relay.`;
    writeAtomic(paths.error, `${line}\n`);
    warn(line);
  }
  return { origin: target.origin, taken, waiting, passedOver, error: line };
}

/**
 * Posts one batch. Answers null when the cockpit took it, else why not, in
 * a few words that never carry the token.
 */
async function post(target, batch, timeout) {
  let response;
  try {
    response = await fetch(`${target.url}/work-items/v1/events`, {
      method: 'POST',
      headers: {
        'accept': 'application/json',
        'authorization': `Bearer ${target.token}`,
        'content-type': 'application/json',
      },
      body: `{"events":[${batch.join(',')}]}`,
      redirect: 'manual',
      signal: AbortSignal.timeout(timeout),
    });
  }
  catch (failure) {
    if (failure?.name === 'TimeoutError' || failure?.name === 'AbortError') {
      return `no answer within ${Math.round(timeout / 100) / 10}s`;
    }
    const code = failure?.cause?.code ?? failure?.code;
    return code ? `could not connect: ${code}` : 'could not connect';
  }
  let body = null;
  try {
    body = await response.json();
  }
  catch {
    // Not JSON: not the cockpit taking them.
  }
  const taken = response.status >= 200 && response.status < 300
    && Number.isInteger(body?.accepted) && Number.isInteger(body?.duplicates);
  if (taken) {
    return null;
  }
  if (response.status >= 300 && response.status < 400) {
    return `answered ${response.status}, a redirect, which is not followed`;
  }
  return response.status >= 200 && response.status < 300
    ? `answered ${response.status} without accepted and duplicates`
    : `answered ${response.status}`;
}
