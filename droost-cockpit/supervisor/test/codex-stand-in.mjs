#!/usr/bin/env node
// A stand-in for `codex app-server`: JSON-RPC over stdio, one JSON object per
// line, as the protocol codex-cli 0.154.0 writes (`codex app-server
// generate-ts`) says. It answers initialize, the thread and the turn as Codex
// does, plays one of the scripts in codex-plays.mjs in each turn, and writes
// everything the supervisor sent it to a record the test reads. No network,
// no model.
//
//   node codex-stand-in.mjs <play> <the test folder's name> [<JSON arguments>] app-server
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { createInterface } from 'node:readline';
import { PLAYS } from './codex-plays.mjs';

const [playName, folderName, given = '{}'] = process.argv.slice(2);
const play = PLAYS[playName];
const args = given === 'app-server' ? {} : JSON.parse(given);
// The record is `record.jsonl` in the test's own folder under the system's
// temporary folder, named by that folder's name alone.
const record = path.join(fs.realpathSync(os.tmpdir()), path.basename(String(folderName)), 'record.jsonl');
const keep = (line) => fs.appendFileSync(record, `${JSON.stringify(line)}\n`);
keep({ start: { argv: process.argv.slice(2), cwd: process.cwd(), pid: process.pid } });

let nextId = 1;
const asked = new Map();
const write = (message) => process.stdout.write(`${JSON.stringify(message)}\n`);
let threadId = null;
let turns = 0;
let turn = null; // { id, over }

const server = {
  args,
  get threadId() { return threadId; },
  get turnId() { return turn?.id ?? null; },
  // A notification; an item of a turn that is over is not sent.
  notify(method, params) {
    if ((method.startsWith('item/') || method.startsWith('thread/tokenUsage')) && turn?.over) return;
    write({ method, params });
  },
  // A request of the supervisor's: answers its result.
  ask(method, params) {
    const id = `srv-${nextId++}`;
    return new Promise((resolve) => {
      asked.set(id, { method, resolve });
      write({ id, method, params });
    });
  },
  // An item started and completed, in two notifications.
  item(item, done = {}) {
    const ids = { threadId, turnId: turn?.id };
    server.notify('item/started', { ...ids, item, startedAtMs: Date.now() });
    server.notify('item/completed', { ...ids, item: { ...item, ...done }, completedAtMs: Date.now() });
  },
  tokens(total) {
    server.notify('thread/tokenUsage/updated', {
      threadId,
      turnId: turn?.id,
      tokenUsage: { total: { totalTokens: total, inputTokens: total, cachedInputTokens: 0, cacheWriteInputTokens: 0, outputTokens: 0, reasoningOutputTokens: 0 }, last: null, modelContextWindow: null },
    });
  },
  get over() { return turn?.over ?? true; },
};

function endTurn(status, error = null) {
  if (!turn || turn.over) return;
  turn.over = true;
  write({ method: 'turn/completed', params: { threadId, turn: { id: turn.id, items: [], itemsView: 'none', status, error, startedAt: null, completedAt: null, durationMs: null } } });
}

const thread = (id, params) => ({
  thread: { id, sessionId: id, preview: '', ephemeral: false },
  model: params.model ?? 'gpt-stand-in',
  modelProvider: 'openai',
  serviceTier: null,
  cwd: params.cwd ?? process.cwd(),
  runtimeWorkspaceRoots: [],
  instructionSources: [],
  approvalPolicy: params.approvalPolicy ?? 'on-request',
  approvalsReviewer: params.approvalsReviewer ?? 'user',
  sandbox: { type: 'workspaceWrite' },
  activePermissionProfile: null,
  reasoningEffort: null,
  multiAgentMode: 'explicitRequestOnly',
});

async function handle(message) {
  const { id, method, params = {} } = message;
  if (method === 'initialize') return write({ id, result: { userAgent: 'codex-stand-in/0.154.0', codexHome: '/nowhere', platformFamily: 'unix', platformOs: 'macos' } });
  if (method === 'thread/start') {
    threadId = args.thread ?? 'thr-1';
    return write({ id, result: thread(threadId, params) });
  }
  if (method === 'thread/resume') {
    threadId = params.threadId;
    return write({ id, result: thread(threadId, params) });
  }
  if (method === 'turn/start') {
    turns++;
    turn = { id: `turn-${process.pid}-${turns}`, over: false };
    const mine = turn;
    write({ id, result: { turn: { id: mine.id, items: [], itemsView: 'none', status: 'inProgress', error: null, startedAt: null, completedAt: null, durationMs: null } } });
    write({ method: 'turn/started', params: { threadId, turn: { id: mine.id, items: [], status: 'inProgress' } } });
    const ended = await play.turn(server, params, turns);
    if (turn === mine) endTurn(ended?.status ?? 'completed', ended?.error ?? null);
    return undefined;
  }
  if (method === 'turn/interrupt') {
    write({ id, result: {} });
    // The requests the turn waited on are withdrawn with it.
    for (const [askedId] of asked) write({ method: 'serverRequest/resolved', params: { threadId, requestId: askedId } });
    return endTurn('interrupted');
  }
  if (method === 'turn/steer') return write({ id, result: { turnId: params.expectedTurnId } });
  return write({ id, error: { code: -32601, message: `the stand-in does not answer ${method}` } });
}

createInterface({ input: process.stdin }).on('line', (line) => {
  const message = JSON.parse(line);
  keep({ got: message });
  if (message.method && message.id !== undefined) {
    handle(message).catch((err) => keep({ failed: err.message }));
  } else if (message.id !== undefined) {
    const waiting = asked.get(message.id);
    asked.delete(message.id);
    keep({ answered: { method: waiting?.method, result: message.result, error: message.error } });
    waiting?.resolve(message.result ?? null);
  }
}).on('close', () => {
  keep({ end: 'its input was closed' });
  process.exit(0);
});
process.on('SIGTERM', () => {
  keep({ end: 'SIGTERM' });
  process.exit(0);
});
