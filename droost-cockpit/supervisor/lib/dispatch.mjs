// What a supervisor does between sessions: it looks at its own checkout, and
// when that is fit to start in, asks the cockpit's queue for the ticket to
// start. The queue decides the order, the limits and whether a ticket is
// ready; the checkout is the one thing only this machine can see.
import { execFileSync, spawnSync } from 'node:child_process';
import { hold, place, setUp } from './worktree.mjs';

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

// The loop's look at the checkout, as a function it calls before each look
// for work. With worktrees, changes that are not committed do not count: a
// worktree begins at the checkout's commit and holds none of them. Without,
// the supervisor holds the checkout from the first time it is found fit,
// so a second one there without worktrees is blocked; fit.held() is the
// file to let go of as it exits.
export function fitness({ dir, worktrees = false, allowDirty = false, command = '', seat = '', holdFn = hold, git, shell }) {
  let held = null;
  const fit = () => {
    const found = checkout(dir, { allowDirty: worktrees || allowDirty, command, ...(git ? { git } : {}), ...(shell ? { shell } : {}) });
    if (!found.ok || worktrees || held) return found;
    const taken = holdFn(dir, { seat });
    if (!taken.ok) return { ok: false, reason: taken.reason };
    held = taken.file;
    return found;
  };
  fit.held = () => held;
  return fit;
}

// One look for work. Answers what the queue gave: { ticket, session,
// session_budget_usd } with a ticket to start, or { ticket: null, why } with the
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

// One ticket the queue gave, worked from start to end: with worktrees it is
// placed in its own and set up there first; then a session works it, or,
// when the agent the seat names cannot be started here (cannot says why) or
// the worktree could not be made or set up, the session the queue opened
// ends as an error that says why, and no agent starts. Either way a ticket
// that is still ready afterwards started no run, and the seat lets go of it,
// so it is not started again and again. Answers { status, headline }.
export async function work({
  cockpit, given, seat, dir, worktrees = false, setup = '', makeSession, log = () => {}, once = false,
  placeFn = place, setUpFn = setUp, cannot = '',
}) {
  const ticket = given.ticket;
  let ended = { status: 'error' };
  let worktree = null;
  let why = cannot;
  if (worktrees && !why) {
    const placed = placeFn(dir, ticket.id);
    if (placed.ok) {
      worktree = placed.worktree;
      log(`${ticket.id}: ${worktree.made ? 'made' : 'in'} the worktree ${worktree.dir} on ${worktree.branch}.`);
      const fit = await setUpFn(worktree, setup, ticket.id);
      if (!fit.ok) why = fit.reason;
    } else {
      why = placed.reason;
    }
  }
  if (why) {
    log(`${ticket.id}: ${why}`);
    if (given.session?.id) {
      const line = { type: 'error', at: new Date().toISOString(), summary: why.slice(0, 500) };
      await cockpit.sync(given.session.id, { status: 'error', events: [line] }).catch(() => {});
    }
  } else {
    const session = makeSession(worktree);
    try {
      ended = await session.run({ once });
    } catch (err) {
      log(`${ticket.id}: the session failed: ${err.message}`);
    }
  }
  log(`${ticket.id}: the session ended ${ended.status}${ended.headline ? `. ${ended.headline}` : ''}`);
  try {
    const now = await cockpit.item(ticket.id);
    if (now.status === 'ready' && now.assignee === seat.name) {
      await cockpit.release(ticket.id, why
        ? (cannot ? `the supervisor cannot start its agent: ${why}` : `no worktree to work it in: ${why}`).slice(0, 500)
        : `the agent's session ended ${ended.status} and no run started`);
      log(`${ticket.id}: no run started, so the seat let go of it.`);
    }
  } catch {
    // The cockpit will show how it stands.
  }
  return ended;
}

// What a session may cost: what its seat's setting says, as the queue gave
// it (session_budget_usd); undefined for no limit, which is what a seat
// has until a person sets one.
export function budget(seats) {
  return typeof seats === 'number' && Number.isFinite(seats) && seats > 0 ? seats : undefined;
}

// What a supervisor started with --max-cost is told as it refuses to start.
export const NO_MAX_COST = '--max-cost is gone: what one session may cost is a setting of the seat. An admin sets it on the seat\'s page in the cockpit, or with `cockpit seat:limit <seat> <dollars>`; a seat with none has no limit.';
