// Tickets as Markdown files, in droost's own shape:
// <dir>/open/<PREFIX>-<n>-<slug>.md, or under closed/ once done, with a
// frontmatter of `key: value` lines. `ddev cockpit ticket:import` reads the
// same folder.

import fs from 'node:fs';
import path from 'node:path';
import { Refusal, today, writeAtomic } from './util.mjs';

export const STATES = ['backlog', 'ready', 'in_progress', 'review', 'done'];

function folder(ctx) {
  return path.join(ctx.root, ctx.config.tickets.dir);
}

function read(ctx, file) {
  const prefix = ctx.config.tickets.prefix;
  const name = /^([A-Z][A-Z0-9]*)-(\d+)-(.+)\.md$/.exec(path.basename(file));
  if (!name || name[1] !== prefix) {
    return null;
  }
  const text = fs.readFileSync(file, 'utf8');
  const front = /^---\n([\s\S]*?)\n---\n?/.exec(text);
  const meta = {};
  for (const line of (front ? front[1] : '').split('\n')) {
    const pair = /^([A-Za-z_][\w-]*):\s*(.*)$/.exec(line);
    if (pair) {
      meta[pair[1]] = pair[2].trim().replace(/^(['"])(.*)\1$/, '$2');
    }
  }
  const priority = Number.parseInt(meta.priority ?? '', 10);
  return {
    id: `${prefix}-${name[2]}`,
    number: Number.parseInt(name[2], 10),
    file: path.relative(ctx.root, file),
    title: meta.title ?? name[3],
    status: STATES.includes(meta.status) ? meta.status : 'backlog',
    type: meta.type ?? 'feature',
    priority: Number.isNaN(priority) ? 100 : priority,
    waitsOn: (meta.waits_on ?? '').replace(/[[\]]/g, '').split(/[\s,]+/).filter((id) => id !== ''),
    body: front ? text.slice(front[0].length) : text,
  };
}

export function listTickets(ctx) {
  const tickets = [];
  for (const part of ['open', 'closed']) {
    const dir = path.join(folder(ctx), part);
    if (!fs.existsSync(dir)) {
      continue;
    }
    for (const name of fs.readdirSync(dir).filter((one) => one.endsWith('.md'))) {
      const ticket = read(ctx, path.join(dir, name));
      if (ticket) {
        tickets.push(ticket);
      }
    }
  }
  return tickets.sort((a, b) => a.number - b.number);
}

export function findTicket(ctx, id) {
  const wanted = String(id).toUpperCase();
  const ticket = listTickets(ctx).find((one) => one.id === wanted);
  if (!ticket) {
    throw new Refusal(`There is no ticket ${wanted} in ${ctx.config.tickets.dir}.`);
  }
  return ticket;
}

/**
 * Moves a ticket: its `status:` line and nothing else, and the file to
 * closed/ as it becomes done (and back to open/ if it leaves done).
 */
export function moveTicket(ctx, id, status) {
  if (!STATES.includes(status)) {
    throw new Refusal(`A ticket is ${STATES.join(', ')}; "${status}" is none of them.`);
  }
  const ticket = findTicket(ctx, id);
  const from = path.join(ctx.root, ticket.file);
  const text = fs.readFileSync(from, 'utf8');
  const moved = /^status:.*$/m.test(text)
    ? text.replace(/^status:.*$/m, `status: ${status}`)
    : text.replace(/^---\n/, `---\nstatus: ${status}\n`);
  const to = path.join(folder(ctx), status === 'done' ? 'closed' : 'open', path.basename(from));
  writeAtomic(to, moved);
  if (to !== from) {
    fs.rmSync(from);
  }
  return { ...ticket, status, file: path.relative(ctx.root, to), was: ticket.status };
}

/**
 * Files a ticket in the backlog, with the next number.
 */
export function newTicket(ctx, title, { type = 'feature', priority = null } = {}) {
  const words = String(title ?? '').trim();
  if (words === '') {
    throw new Refusal('A ticket needs a title: workflow ticket new "What is wanted"');
  }
  const number = Math.max(0, ...listTickets(ctx).map((one) => one.number)) + 1;
  const slug = words.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60).replace(/-$/, '');
  const id = `${ctx.config.tickets.prefix}-${number}`;
  const file = path.join(folder(ctx), 'open', `${id}-${slug || 'ticket'}.md`);
  const front = [
    '---',
    `title: ${words}`,
    'status: backlog',
    `ticket_number: ${number}`,
    `type: ${type}`,
    ...(priority === null ? [] : [`priority: ${priority}`]),
    `created: ${today()}`,
    '---',
  ];
  writeAtomic(file, `${front.join('\n')}\n\n# ${id}: ${words}\n\n## Summary\n\n\n## Why\n\n\n## Done when\n\n- \n`);
  return findTicket(ctx, id);
}

/**
 * The tickets as a queue: what starts next and why, or why nothing does.
 *
 * Ready is the person's word to build a ticket. The ready tickets are in
 * the order of their `priority:` (lower first), then their number. One that
 * waits on a ticket not yet done is passed over, and does not hold up those
 * behind it.
 */
export function queue(ctx) {
  const tickets = listTickets(ctx);
  const inOrder = (a, b) => a.priority - b.priority || a.number - b.number;
  const done = new Set(tickets.filter((one) => one.status === 'done').map((one) => one.id));
  const ready = tickets.filter((one) => one.status === 'ready').sort(inOrder)
    .map((ticket) => ({ ticket, waits: ticket.waitsOn.filter((id) => !done.has(id)) }));
  return {
    next: ready.find((one) => one.waits.length === 0)?.ticket ?? null,
    ready,
    backlog: tickets.filter((one) => one.status === 'backlog').sort(inOrder),
    inProgress: tickets.filter((one) => one.status === 'in_progress'),
    review: tickets.filter((one) => one.status === 'review'),
    done: tickets.filter((one) => one.status === 'done'),
  };
}
