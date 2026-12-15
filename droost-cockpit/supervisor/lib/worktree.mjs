// A worktree for each ticket, when the supervisor is started with
// --worktrees: the folder .worktrees/<ticket id> at the top of the checkout,
// on the branch cockpit/<ticket id>. It is the project's tracked files and a
// branch, nothing of a site. The supervisor makes it and never removes,
// merges or forces anything: landing a ticket's branch is a person's.
//
// Every git and shell call here passes its words as separate arguments; the
// one command run through a shell is the person's own --worktree-setup.
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { execFileSync, spawn } from 'node:child_process';

export const FOLDER = '.worktrees';
export const BRANCH_PREFIX = 'cockpit/';
export const LOCK_FILE = 'cockpit-supervisor.lock';
export const SETUP_MARK = 'cockpit-setup-done';
export const SETUP_MINUTES = 15;

// git, answered as { ok, out, err }: the output on success, git's own words
// when it refuses.
export function gitRun(cwd, ...args) {
  try {
    const out = execFileSync('git', args, { cwd, stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 16 * 1024 * 1024 }).toString();
    return { ok: true, out, err: '' };
  } catch (err) {
    return { ok: false, out: String(err.stdout ?? ''), err: String(err.stderr ?? err.message ?? '') };
  }
}

const lastLine = (text) => String(text ?? '').split('\n').map((line) => line.trim()).filter(Boolean).at(-1) ?? '';

// The same folder however it is spelled (macOS's /var is /private/var).
function same(a, b) {
  const real = (p) => {
    try {
      return fs.realpathSync(p);
    } catch {
      return path.resolve(p);
    }
  };
  return real(a) === real(b);
}

// Whether a ticket's id may name a folder and a branch: letters, digits,
// dots, dashes and underscores, and not beginning with a dot or a dash.
export function fitId(id) {
  return typeof id === 'string' && /^[A-Za-z0-9_][A-Za-z0-9._-]*$/.test(id) && !id.includes('..') && !id.endsWith('.lock');
}

// The checkout's own facts: its top folder, the subfolder the supervisor was
// pointed at, git's common folder and the commit it is at. Answers
// { ok, top, prefix, common, head } or { ok: false, reason }.
export function checkoutOf(dir, { git = gitRun } = {}) {
  const top = git(dir, 'rev-parse', '--show-toplevel');
  if (!top.ok) return { ok: false, reason: `${dir} is not a git checkout.` };
  const prefix = git(dir, 'rev-parse', '--show-prefix');
  const common = git(dir, 'rev-parse', '--path-format=absolute', '--git-common-dir');
  const head = git(dir, 'rev-parse', '--verify', '--quiet', 'HEAD^{commit}');
  if (!head.ok || head.out.trim() === '') {
    return { ok: false, reason: 'the checkout has no commit yet, and a worktree begins at one.' };
  }
  return { ok: true, top: top.out.trim(), prefix: prefix.out.trim(), common: common.out.trim(), head: head.out.trim() };
}

// The worktrees git knows of in this checkout, as { dir, branch }.
function worktreesOf(top, git) {
  const listed = git(top, 'worktree', 'list', '--porcelain');
  if (!listed.ok) return [];
  const found = [];
  for (const line of listed.out.split('\n')) {
    if (line.startsWith('worktree ')) found.push({ dir: line.slice(9), branch: '' });
    else if (line.startsWith('branch ') && found.length) found.at(-1).branch = line.slice(7).replace(/^refs\/heads\//, '');
  }
  return found;
}

// .worktrees/ is left out of the checkout's git status through
// .git/info/exclude, so no tracked file changes.
function exclude(common) {
  const file = path.join(common, 'info', 'exclude');
  const line = `/${FOLDER}/`;
  let text = '';
  try {
    text = fs.readFileSync(file, 'utf8');
  } catch {
    // No exclude file yet.
  }
  if (text.split('\n').some((l) => l.trim() === line)) return;
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.appendFileSync(file, `${text === '' || text.endsWith('\n') ? '' : '\n'}${line}\n`);
}

// The commit a ticket's branch began at: kept in the checkout's git config,
// where it outlives the worktree; where there is none, where the branch and
// the checkout part.
function baseOf(top, branch, head, git) {
  const kept = git(top, 'config', '--get', `branch.${branch}.cockpit-base`);
  if (kept.ok && kept.out.trim() !== '') return kept.out.trim();
  const parted = git(top, 'merge-base', `refs/heads/${branch}`, head);
  return parted.ok ? parted.out.trim() : head;
}

// Places a ticket in its worktree, making it when it is not there. Answers
// { ok: true, worktree: { dir, cwd, branch, base, checkout, made } }, or
// { ok: false, reason } with one line that says why it could not be made.
export function place(dir, ticketId, { git = gitRun } = {}) {
  const refused = (why) => ({ ok: false, reason: `No worktree for ${ticketId}: ${why}` });
  if (!fitId(ticketId)) {
    return refused('a ticket\'s id names its folder and branch, and may hold only letters, digits, dots, dashes and underscores.');
  }
  const at = checkoutOf(dir, { git });
  if (!at.ok) return refused(at.reason);
  const folder = path.join(at.top, FOLDER, ticketId);
  const branch = `${BRANCH_PREFIX}${ticketId}`;
  const cwdIn = (wt) => (at.prefix ? path.resolve(wt, at.prefix) : wt);

  const known = worktreesOf(at.top, git).find((wt) => same(wt.dir, folder));
  let made = false;
  if (fs.existsSync(folder)) {
    if (!known) return refused(`${path.join(FOLDER, ticketId)} is there and is not a worktree of this checkout. Move it away and the ticket can start.`);
  } else {
    exclude(at.common);
    const has = git(at.top, 'rev-parse', '--verify', '--quiet', `refs/heads/${branch}`);
    const added = has.ok
      ? git(at.top, 'worktree', 'add', '--quiet', folder, branch)
      : git(at.top, 'worktree', 'add', '--quiet', '-b', branch, folder, at.head);
    if (!added.ok) return refused(`git refused: ${lastLine(added.err) || 'git worktree add failed'}`);
    if (!has.ok) git(at.top, 'config', `branch.${branch}.cockpit-base`, at.head);
    made = true;
  }
  const cwd = cwdIn(folder);
  if (!fs.existsSync(cwd)) return refused(`the worktree has no folder ${at.prefix}, where the supervisor was started: it is not one git tracks.`);
  return {
    ok: true,
    worktree: { dir: folder, cwd, branch: known?.branch || branch, base: baseOf(at.top, known?.branch || branch, at.head, git), checkout: at.top, made },
  };
}

// The person's own command, run through a shell with a time limit. Answers
// { status, output, timedOut }.
export function shellFor(command, { cwd, env, timeoutMs }) {
  return new Promise((resolve) => {
    let output = '';
    let timedOut = false;
    const child = spawn('/bin/sh', ['-lc', command], { cwd, env, detached: true, stdio: ['ignore', 'pipe', 'pipe'] });
    const keep = (chunk) => {
      output = (output + chunk.toString()).slice(-65_536);
    };
    child.stdout.on('data', keep);
    child.stderr.on('data', keep);
    const timer = setTimeout(() => {
      timedOut = true;
      try {
        process.kill(-child.pid, 'SIGKILL');
      } catch {
        child.kill('SIGKILL');
      }
    }, timeoutMs);
    child.on('error', (err) => {
      clearTimeout(timer);
      resolve({ status: null, output: err.message, timedOut });
    });
    child.on('close', (status) => {
      clearTimeout(timer);
      resolve({ status, output, timedOut });
    });
  });
}

// Makes a new worktree fit to work in with the person's own command
// (--worktree-setup). It runs in the session's folder of the worktree, and
// again for that worktree only until it has succeeded once: the mark is kept
// in the worktree's own git folder, so a worktree made anew is set up anew.
// Answers { ok, ran, reason }.
export async function setUp(worktree, command, ticketId, { git = gitRun, shell = shellFor, timeoutMs = SETUP_MINUTES * 60_000 } = {}) {
  if (!command) return { ok: true, ran: false, reason: '' };
  const own = git(worktree.dir, 'rev-parse', '--path-format=absolute', '--git-dir');
  const mark = own.ok && own.out.trim() !== '' ? path.join(own.out.trim(), SETUP_MARK) : null;
  if (mark && fs.existsSync(mark)) return { ok: true, ran: false, reason: '' };
  const ran = await shell(command, {
    cwd: worktree.cwd,
    env: { ...process.env, COCKPIT_TICKET: ticketId, COCKPIT_WORKTREE: worktree.dir, COCKPIT_CHECKOUT: worktree.checkout },
    timeoutMs,
  });
  const last = lastLine(ran.output);
  if (ran.timedOut) {
    return { ok: false, ran: true, reason: `The worktree's setup (${command}) did not end in fifteen minutes${last ? `: ${last}` : '.'}` };
  }
  if (ran.status !== 0) {
    return { ok: false, ran: true, reason: `The worktree's setup (${command}) failed: ${last || `it ended ${ran.status}`}` };
  }
  if (mark) fs.writeFileSync(mark, `${new Date().toISOString()} ${command}\n`);
  return { ok: true, ran: true, reason: '' };
}

const aliveProcess = (pid) => {
  try {
    process.kill(pid, 0);
    return true;
  } catch (err) {
    return err.code === 'EPERM';
  }
};

// One checkout, one supervisor, unless both use worktrees. The supervisor
// started without --worktrees holds the checkout with a file in its git
// folder, made with the wx flag so two cannot both make it. A file left by a
// process of this host that is gone is replaced. Answers { ok, reason,
// file }; with ok, the caller lets go of it as it exits (letGo).
export function hold(dir, { seat, pid = process.pid, host = os.hostname(), alive = aliveProcess, git = gitRun } = {}) {
  const common = git(dir, 'rev-parse', '--path-format=absolute', '--git-common-dir');
  if (!common.ok) return { ok: true, reason: '', file: null };
  const file = path.join(common.out.trim(), LOCK_FILE);
  const mine = JSON.stringify({ pid, host, seat, at: new Date().toISOString() });
  for (let attempt = 0; attempt < 2; attempt++) {
    try {
      fs.writeFileSync(file, `${mine}\n`, { flag: 'wx' });
      return { ok: true, reason: '', file };
    } catch (err) {
      if (err.code !== 'EEXIST') return { ok: true, reason: '', file: null };
    }
    let held = {};
    try {
      held = JSON.parse(fs.readFileSync(file, 'utf8'));
    } catch {
      // A file that says nothing is one nobody holds.
    }
    if (held.pid === pid && held.host === host) return { ok: true, reason: '', file };
    const gone = !Number.isInteger(held.pid) || (held.host === host && !alive(held.pid));
    if (!gone) {
      return {
        ok: false,
        file,
        reason: `The supervisor in the seat ${held.seat || 'of another seat'} works in this checkout (process ${held.pid} on ${held.host}; ${file}): two would mix their work. Start both with --worktrees to work two tickets at once here; this one starts by itself once that one stops.`,
      };
    }
    try {
      fs.unlinkSync(file);
    } catch {
      // Another took it away first.
    }
  }
  return { ok: false, file, reason: `Another supervisor took this checkout just now (${file}).` };
}

// Lets go of the checkout, if the file is still this process's own.
export function letGo(file, { pid = process.pid, host = os.hostname() } = {}) {
  if (!file) return;
  try {
    const held = JSON.parse(fs.readFileSync(file, 'utf8'));
    if (held.pid === pid && held.host === host) fs.unlinkSync(file);
  } catch {
    // Nothing to let go of.
  }
}

// What a session in a worktree is told, whatever its first words are.
export function worktreeNote(worktree) {
  return [
    `You work in a git worktree of its own: the folder ${worktree.dir}, on the branch ${worktree.branch}.`,
    `It belongs to the checkout at ${worktree.checkout}.`,
    `Commit your work on the branch ${worktree.branch}.`,
    `Leave the checkout's own files and its branch alone: change no file of the checkout outside this worktree, and do not switch, reset or commit on the checkout's branch.`,
  ].join(' ');
}
