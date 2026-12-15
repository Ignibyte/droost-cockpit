// The tickets as files, the queue they make, the levers, and the command.

import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';
import { main } from '../lib/cli.mjs';
import { loadConfig } from '../lib/config.mjs';
import { findTicket, listTickets, moveTicket, newTicket, queue } from '../lib/tickets.mjs';
import { context, project, read, ticket, write } from './support.mjs';

async function command(root, ...argv) {
  const lines = [];
  const code = await main(argv, { root, out: (line) => lines.push(line), progress: () => {} });
  return { code, text: lines.join('\n') };
}

test('a ticket is filed in the backlog with the next number', async () => {
  const ctx = await context(project());
  const filed = newTicket(ctx, 'Delete a ticket, and say who did!', { type: 'bug', priority: 3 });
  assert.equal(filed.id, 'TICKET-3');
  assert.equal(filed.status, 'backlog');
  assert.equal(filed.type, 'bug');
  assert.equal(filed.priority, 3);
  assert.equal(filed.file, 'workflow/tickets/open/TICKET-3-delete-a-ticket-and-say-who-did.md');
  assert.match(read(ctx.root, filed.file), /^---\ntitle: Delete a ticket, and say who did!\nstatus: backlog\nticket_number: 3\n/);
  assert.throws(() => newTicket(ctx, '  '), /needs a title/);
});

test('a move rewrites the status line and nothing else, and done is filed under closed', async () => {
  const ctx = await context(project());
  const before = read(ctx.root, 'workflow/tickets/open/TICKET-2-another-thing.md');
  const moved = moveTicket(ctx, 'TICKET-2', 'done');
  assert.equal(moved.file, 'workflow/tickets/closed/TICKET-2-another-thing.md');
  assert.equal(fs.existsSync(path.join(ctx.root, 'workflow/tickets/open/TICKET-2-another-thing.md')), false);
  assert.equal(read(ctx.root, moved.file), before.replace('status: backlog', 'status: done'));

  assert.equal(moveTicket(ctx, 'TICKET-2', 'ready').file, 'workflow/tickets/open/TICKET-2-another-thing.md');
  assert.throws(() => moveTicket(ctx, 'TICKET-2', 'shipped'), /"shipped" is none of them/);
  assert.equal(findTicket(ctx, 'TICKET-2').status, 'ready');
});

test('the queue is the ready tickets in order, and one that waits is passed over', async () => {
  const root = project();
  const ctx = await context(root);
  ticket(root, 3, 'Waits', 'ready', 'priority: 1\nwaits_on: TICKET-2\n');
  ticket(root, 4, 'Soon', 'ready', 'priority: 2\n');
  ticket(root, 5, 'Not a ticket of this project', 'ready');
  fs.renameSync(path.join(root, 'workflow/tickets/open/TICKET-5-not-a-ticket-of-this-project.md'), path.join(root, 'workflow/tickets/open/notes.md'));

  let q = queue(ctx);
  assert.deepEqual(q.ready.map((one) => one.ticket.id), ['TICKET-3', 'TICKET-4', 'TICKET-1']);
  assert.deepEqual(q.ready[0].waits, ['TICKET-2']);
  assert.equal(q.next.id, 'TICKET-4');
  assert.equal(listTickets(ctx).length, 4);

  moveTicket(ctx, 'TICKET-2', 'done');
  q = queue(ctx);
  assert.equal(q.next.id, 'TICKET-3');
  assert.equal(q.done.length, 1);
});

test('next says in one line what starts, or why nothing does', async () => {
  const root = project();
  let answer = await command(root, 'next');
  assert.equal(answer.code, 0);
  assert.match(answer.text, /^Next: TICKET-1 "A thing". It is ready and first in order: workflow run --ticket=TICKET-1/);
  assert.match(answer.text, /Backlog, in order \(1\)\n {2}TICKET-2/);

  await command(root, 'ticket', 'move', 'TICKET-1', 'backlog');
  answer = await command(root, 'next');
  assert.match(answer.text, /^Nothing starts: no ticket is ready. Ready is the person's word/);

  await command(root, 'ticket', 'move', 'TICKET-1', 'ready');
  assert.equal((await command(root, 'run', '--ticket=TICKET-1')).code, 0);
  answer = await command(root, 'next');
  assert.match(answer.text, /^A run is open: TICKET-1 "A thing", at plan/);
});

test('the command exits 1 when a gate blocks and 2 when it refuses', async () => {
  const root = project();
  assert.equal((await command(root, 'advance')).code, 2);
  assert.equal((await command(root, 'run', '--ticket=TICKET-2')).code, 2);
  assert.equal((await command(root, 'nonsense')).code, 2);
  assert.equal((await command(root, 'run', '--ticket=TICKET-1')).code, 0);

  const blocked = await command(root, 'advance');
  assert.equal(blocked.code, 1);
  assert.match(blocked.text, /failed {6}spec_shape {12}no spec at/);
  assert.match(blocked.text, /plan waits: a gate blocks/);

  const report = await command(root, 'report');
  assert.match(report.text, /plan: active, 1 attempt\(s\)/);
  assert.match((await command(root, 'status')).text, /plan waits on: spec_shape, docs_declared, plan_grounded/);
  assert.equal(JSON.parse((await command(root, 'status', '--json')).text).phase, 'plan');
});

test('levers that name a gate nobody defines are refused by name', async () => {
  const root = project({ levers: (text) => text.replace("'lint'],", "'lint', 'sorcery'],") });
  await assert.rejects(loadConfig(root), /phase code names the gate "sorcery"/);
  assert.equal((await command(root, 'status')).code, 2);

  write(root, 'workflow/workflow.config.mjs', 'export default {');
  await assert.rejects(loadConfig(root), /does not load/);
});
