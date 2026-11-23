// What a supervisor does between sessions: it looks at its own checkout, and
// when that is fit to start in, asks the cockpit's queue for the ticket to
// start. The queue decides the order, the limits and whether a ticket is
// ready; the checkout is the one thing only this machine can see.
import { execFileSync, spawnSync } from 'node:child_process';

function gitIn(cwd, ...args) {
  try {
    return execFileSync('git', args, { cwd, stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 16 * 1024 * 1024 }).toString();
  } catch {
    return null;
  }
}

function shellIn(cwd, command) {
  const ran = spawnSync('/bin/sh', ['-lc', command], { cwd, timeout: 120_000, maxBuffer: 16 * 1024 * 1024 });
  const output = `${ran.stdout ?? ''}${ran.stderr ?? ''}`.trim();
  return { status: ran.status, output, timedOut: ran.error?.code === 'ETIMEDOUT' };
}

const lastLine = (text) => String(text ?? '').split('\n').map((line) => line.trim()).filter(Boolean).at(-1) ?? '';

// Whether the checkout is fit to start a ticket in. Answers { ok, reason }:
// the reason is one line a person reads on the cockpit's Agents page, and
// says what to do.
export function checkout(cwd, { allowDirty = false, command = '', git = gitIn, shell = shellIn } = {}) {
  const inside = git(cwd, 'rev-parse', '--is-inside-work-tree');
  if (inside === null || inside.trim() !== 'true') {
    return { ok: false, reason: `${cwd} is not a git checkout: the agent's work could not be told from what was there. Run the supervisor in the project's checkout.` };
  }
  if (!allowDirty) {
    const changed = (git(cwd, 'status', '--porcelain', '--untracked-files=no') ?? '').split('\n').filter((line) => line.trim() !== '');
    if (changed.length > 0) {
      return {
        ok: false,
        reason: `The checkout has ${changed.length} file${changed.length === 1 ? '' : 's'} with changes that are not committed (${changed.slice(0, 3).map((line) => line.slice(3)).join(', ')}${changed.length > 3 ? ', …' : ''}): a ticket started here would be mixed with them. Commit or stash them; the next ticket starts by itself.`,
      };
    }
  }
  if (command) {
    const ran = shell(cwd, command);
    if (ran.timedOut) {
      return { ok: false, reason: `The supervisor's own check (${command}) did not end in two minutes.` };
    }
    if (ran.status !== 0) {
      return { ok: false, reason: `The supervisor's own check failed (${command}): ${lastLine(ran.output) || `it ended ${ran.status}`}` };
    }
  }
  return { ok: true, reason: '' };
}

// One look for work. Answers what the queue gave: { ticket, session,
// run_budget_usd } with a ticket to start, or { ticket: null, why } with the
// reason there is none. The seat's state at the cockpit says the same.
export async function look({ cockpit, fit, wanted, session, about = {} }) {
  const found = fit();
  if (!found.ok) {
    await cockpit.heartbeat('blocked', found.reason, about);
    return { ticket: null, why: found.reason, blocked: true };
  }
  const given = await cockpit.queueNext({ ticket: wanted || undefined, session });
  if (!given.ticket) {
    await cockpit.heartbeat('idle', given.why || '', about);
    return { ticket: null, why: given.why || 'nothing is ready for this seat.', blocked: false };
  }
  return given;
}

// What the agent is first told, when neither the person who started the
// supervisor nor the cockpit said: for a cockpit older than the setting. It
// names no command and no path, as the cockpit's own words do not.
export const FIRST_WORDS = 'Work on ticket {ticket}: {title}\n\n{body}\n\nBefore you change anything, read what this project says about how work is done here (AGENTS.md or CLAUDE.md in the checkout) and follow it. If the project uses droost, start its workflow for this ticket, so that the run is tied to {ticket}, and follow it through its phases. When you need a decision from a person, ask with AskUserQuestion.';

// The first words for a ticket. The supervisor's own (--prompt) come before
// the project's, which the queue gives already filled in with the ticket.
export function firstWords({ own, given, ticket }) {
  if (!own && typeof given === 'string' && given.trim() !== '') return given;
  const body = String(ticket.body ?? '').trim() || 'The ticket has no text of its own: what is to be built is in its spec.';
  return (own || FIRST_WORDS)
    .replaceAll('{ticket}', ticket.id)
    .replaceAll('{title}', ticket.title ?? '')
    .replaceAll('{body}', body)
    .replace(/\n{3,}/g, '\n\n')
    .trim();
}

// What a session may cost: the smaller of what the person who started the
// supervisor said and what the project's queue says; undefined for no limit.
export function budget(own, queues) {
  const limits = [own, queues].filter((n) => typeof n === 'number' && Number.isFinite(n) && n > 0);
  return limits.length ? Math.min(...limits) : undefined;
}
