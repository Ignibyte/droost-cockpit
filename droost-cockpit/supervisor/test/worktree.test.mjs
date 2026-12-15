// A worktree for each ticket, over real git in a small checkout under the
// system's temporary folder: what git ends up holding is what is promised,
// so a git that is faked would prove nothing. No model and no socket.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fitness, look, work } from '../lib/dispatch.mjs';
import { SupervisedSession } from '../lib/session.mjs';
import { GateGuard } from '../lib/guard.mjs';
import { hold, letGo, place, setUp, shellFor, LOCK_FILE, SETUP_MINUTES } from '../lib/worktree.mjs';

function git(root, ...args) {
  return execFileSync('git', args, { cwd: root, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}

// A checkout with one commit: a README at the top and a site under web/.
function checkoutWith({ commit = true } = {}) {
  const root = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'supervisor-worktree-')));
  git(root, 'init', '-q', '-b', 'main');
  git(root, 'config', 'user.name', 'Pat Person');
  git(root, 'config', 'user.email', 'pat@example.test');
  fs.mkdirSync(path.join(root, 'web'));
  fs.writeFileSync(path.join(root, 'README.md'), 'The site.\n');
  fs.writeFileSync(path.join(root, 'web', 'footer.css'), 'footer { color: black; }\n');
  if (commit) {
    git(root, 'add', '-A');
    git(root, 'commit', '-q', '-m', 'the site');
  }
  return root;
}

// How the checkout stands: its branch, its commit, its files and its status.
function standing(root) {
  return {
    branch: git(root, 'branch', '--show-current'),
    head: git(root, 'rev-parse', 'HEAD'),
    readme: fs.readFileSync(path.join(root, 'README.md'), 'utf8'),
    footer: fs.readFileSync(path.join(root, 'web', 'footer.css'), 'utf8'),
    status: git(root, 'status', '--porcelain', '--untracked-files=all'),
  };
}

const gone = (root) => fs.rmSync(root, { recursive: true, force: true });

test('a ticket gets .worktrees/<id> on cockpit/<id>, from the checkout\'s commit, in the subfolder the supervisor was started in', (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  const before = standing(root);

  const placed = place(path.join(root, 'web'), 'TICKET-12');

  assert.equal(placed.ok, true, placed.reason);
  const wt = placed.worktree;
  assert.equal(wt.dir, path.join(root, '.worktrees', 'TICKET-12'));
  assert.equal(wt.cwd, path.join(root, '.worktrees', 'TICKET-12', 'web'), 'the same subfolder as --dir names');
  assert.equal(wt.branch, 'cockpit/TICKET-12');
  assert.equal(wt.checkout, root);
  assert.equal(wt.base, before.head);
  assert.equal(wt.made, true);
  assert.equal(git(wt.dir, 'branch', '--show-current'), 'cockpit/TICKET-12');
  assert.equal(git(wt.dir, 'rev-parse', 'HEAD'), before.head, 'the branch begins at the checkout\'s commit');
  assert.equal(git(root, 'rev-parse', 'cockpit/TICKET-12'), before.head);
  assert.ok(git(root, 'worktree', 'list', '--porcelain').includes(`worktree ${wt.dir}`), 'it is a worktree of the checkout');

  // From the top of the checkout, the session works at the worktree's top.
  const fromTop = place(root, 'TICKET-13');
  assert.equal(fromTop.worktree.cwd, path.join(root, '.worktrees', 'TICKET-13'));

  assert.deepEqual(standing(root), before, 'the checkout\'s branch, commit, files and status are as they were');
  assert.doesNotMatch(git(root, 'status', '--porcelain', '--untracked-files=all', '--ignored=no'), /\.worktrees/);
  assert.match(fs.readFileSync(path.join(git(root, 'rev-parse', '--path-format=absolute', '--git-common-dir'), 'info', 'exclude'), 'utf8'), /^\/\.worktrees\/$/m);
});

test('uncommitted changes in the checkout do not hold a ticket back with --worktrees, and are not in its worktree', (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  fs.writeFileSync(path.join(root, 'web', 'footer.css'), 'footer { color: red; }\n');
  fs.writeFileSync(path.join(root, 'notes.md'), 'lying about\n');
  const before = standing(root);

  const fit = fitness({ dir: root, worktrees: true });
  assert.deepEqual(fit(), { ok: true, reason: '' });
  assert.equal(fit.held(), null, 'a supervisor with worktrees holds no checkout');

  const wt = place(root, 'TICKET-4').worktree;
  assert.equal(fs.readFileSync(path.join(wt.dir, 'web', 'footer.css'), 'utf8'), 'footer { color: black; }\n', 'the committed file, not the change');
  assert.equal(fs.existsSync(path.join(wt.dir, 'notes.md')), false);
  assert.equal(git(wt.dir, 'status', '--porcelain'), '');
  assert.deepEqual(standing(root), before);
});

test('without --worktrees a checkout with uncommitted changes starts no ticket, as before', (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  fs.writeFileSync(path.join(root, 'web', 'footer.css'), 'footer { color: red; }\n');
  const lock = path.join(root, '.git', LOCK_FILE);

  const fit = fitness({ dir: root, seat: 'agent' });
  const found = fit();
  assert.equal(found.ok, false);
  assert.match(found.reason, /1 file with changes that are not committed \(web\/footer\.css\)/);
  assert.equal(fs.existsSync(lock), false, 'an unfit checkout is not held');

  git(root, 'checkout', '-q', '--', 'web/footer.css');
  assert.deepEqual(fit(), { ok: true, reason: '' });
  assert.equal(fit.held(), lock);
  assert.equal(fs.existsSync(path.join(root, '.worktrees')), false, 'no worktree');
  assert.equal(git(root, 'branch', '--list', 'cockpit/*'), '', 'and no branch');
  letGo(fit.held());
  assert.equal(fs.existsSync(lock), false);
});

test('a worktree and its branch stay, and a ticket given again goes on in what it has', async (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  const first = place(root, 'TICKET-7').worktree;

  // The session ends, however it ends: the supervisor removes nothing.
  for (const status of ['error', 'stopped', 'done']) {
    const desk = new Desk();
    await work({
      cockpit: desk, given: { ticket: { id: 'TICKET-7' }, session: { id: 3 } }, seat: { name: 'agent' }, dir: root, worktrees: true,
      makeSession: () => ({ run: async () => ({ status }) }),
    });
    assert.equal(fs.existsSync(first.dir), true, `the worktree stays when the session ended ${status}`);
    assert.equal(git(root, 'branch', '--list', '--format=%(refname:short)', 'cockpit/TICKET-7'), 'cockpit/TICKET-7');
  }

  fs.writeFileSync(path.join(first.dir, 'web', 'footer.css'), 'footer { color: green; }\n');
  git(first.dir, 'commit', '-q', '-am', 'a green footer');
  const committed = git(first.dir, 'rev-parse', 'HEAD');
  fs.writeFileSync(path.join(first.dir, 'README.md'), 'Not yet committed.\n');

  const again = place(root, 'TICKET-7');
  assert.equal(again.ok, true, again.reason);
  assert.equal(again.worktree.dir, first.dir);
  assert.equal(again.worktree.made, false);
  assert.equal(again.worktree.base, first.base, 'the base is where the branch began, not where it is');
  assert.equal(git(first.dir, 'rev-parse', 'HEAD'), committed);
  assert.equal(fs.readFileSync(path.join(first.dir, 'README.md'), 'utf8'), 'Not yet committed.\n', 'the uncommitted change is left there');

  // A person removed the worktree and kept the branch: a new worktree is
  // made on that branch, with its commits.
  git(first.dir, 'checkout', '-q', '--', 'README.md');
  git(root, 'worktree', 'remove', first.dir);
  const back = place(root, 'TICKET-7');
  assert.equal(back.ok, true, back.reason);
  assert.equal(back.worktree.made, true);
  assert.equal(git(back.worktree.dir, 'branch', '--show-current'), 'cockpit/TICKET-7');
  assert.equal(git(back.worktree.dir, 'rev-parse', 'HEAD'), committed);
  assert.equal(back.worktree.base, first.base);
});

test('a worktree that cannot be made is refused, and says why', (t) => {
  const root = checkoutWith();
  const bare = checkoutWith({ commit: false });
  t.after(() => {
    gone(root);
    gone(bare);
  });
  fs.mkdirSync(path.join(root, '.worktrees', 'TICKET-3'), { recursive: true });
  fs.writeFileSync(path.join(root, '.worktrees', 'TICKET-3', 'mine.txt'), 'a person\'s\n');

  const plain = place(root, 'TICKET-3');
  assert.equal(plain.ok, false);
  assert.match(plain.reason, /^No worktree for TICKET-3: \.worktrees\/TICKET-3 is there and is not a worktree of this checkout/);
  assert.equal(fs.readFileSync(path.join(root, '.worktrees', 'TICKET-3', 'mine.txt'), 'utf8'), 'a person\'s\n', 'what was there is left alone');

  for (const id of ['TICKET/3', '../TICKET-3', 'TICKET 3', 'TICKET-3;rm', '']) {
    const odd = place(root, id);
    assert.equal(odd.ok, false, id);
    assert.match(odd.reason, /may hold only letters, digits, dots, dashes and underscores/, id);
  }
  assert.equal(git(root, 'branch', '--list', 'cockpit/*'), '', 'no branch was made for any of them');

  const none = place(bare, 'TICKET-1');
  assert.equal(none.ok, false);
  assert.match(none.reason, /no commit yet/);

  // git's own refusal: the branch is already out in another worktree.
  git(root, 'branch', 'cockpit/TICKET-9');
  git(root, 'worktree', 'add', '-q', path.join(root, '.elsewhere'), 'cockpit/TICKET-9');
  const taken = place(root, 'TICKET-9');
  assert.equal(taken.ok, false);
  assert.match(taken.reason, /^No worktree for TICKET-9: git refused: /);
});

// A cockpit that keeps the syncs, the releases and what the queue says of a
// ticket.
class Desk {
  constructor() {
    this.syncs = [];
    this.released = [];
  }

  async sync(id, body) {
    this.syncs.push({ id, ...body });
    return { commands: [], answers: [] };
  }

  async item(id) {
    return { id, status: 'ready', assignee: 'agent' };
  }

  async release(id, reason) {
    this.released.push([id, reason]);
  }
}

test('a worktree that cannot be made starts no agent: the queue\'s session ends as an error and the seat lets go', async (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  fs.mkdirSync(path.join(root, '.worktrees', 'TICKET-3'), { recursive: true });
  const desk = new Desk();
  let started = 0;

  const ended = await work({
    cockpit: desk, given: { ticket: { id: 'TICKET-3' }, session: { id: 31 } }, seat: { name: 'agent' }, dir: root, worktrees: true,
    makeSession: () => { started++; },
  });

  assert.equal(started, 0, 'no agent session');
  assert.equal(ended.status, 'error');
  assert.equal(desk.syncs.length, 1);
  assert.equal(desk.syncs[0].id, 31);
  assert.equal(desk.syncs[0].status, 'error');
  assert.equal(desk.syncs[0].events[0].type, 'error');
  assert.match(desk.syncs[0].events[0].summary, /\.worktrees\/TICKET-3 is there and is not a worktree of this checkout/);
  assert.equal(desk.released.length, 1);
  assert.equal(desk.released[0][0], 'TICKET-3');
});

test('the person\'s setup runs in a new worktree with three variables, and again only until it has succeeded once', async (t) => {
  const root = checkoutWith();
  const out = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'supervisor-setup-')));
  t.after(() => {
    gone(root);
    gone(out);
  });
  const told = path.join(out, 'told.txt');
  const wt = place(path.join(root, 'web'), 'TICKET-5').worktree;
  const command = `pwd >> "${told}"; printf '%s|%s|%s\\n' "$COCKPIT_TICKET" "$COCKPIT_WORKTREE" "$COCKPIT_CHECKOUT" >> "${told}"`;

  const first = await setUp(wt, command, 'TICKET-5');
  assert.deepEqual(first, { ok: true, ran: true, reason: '' });
  const lines = fs.readFileSync(told, 'utf8').trim().split('\n');
  assert.equal(fs.realpathSync(lines[0]), wt.cwd, 'it runs in the worktree, where the session will');
  assert.equal(lines[1], `TICKET-5|${wt.dir}|${root}`);

  assert.deepEqual(await setUp(wt, command, 'TICKET-5'), { ok: true, ran: false, reason: '' }, 'not again once it has succeeded');
  assert.equal(fs.readFileSync(told, 'utf8').trim().split('\n').length, 2);

  // One that fails says its last line, and is run again the next time.
  const other = place(root, 'TICKET-6').worktree;
  const failing = `echo installing; echo "${told}" > /dev/null; echo 'composer: lock file out of date' >&2; exit 3`;
  const failed = await setUp(other, failing, 'TICKET-6');
  assert.equal(failed.ok, false);
  assert.equal(failed.reason, `The worktree's setup (${failing}) failed: composer: lock file out of date`);
  const fixed = `echo again >> "${told}"`;
  assert.equal((await setUp(other, fixed, 'TICKET-6')).ran, true, 'a setup that failed is run again');
  assert.equal((await setUp(other, fixed, 'TICKET-6')).ran, false);

  // A worktree made anew is set up anew.
  git(root, 'worktree', 'remove', other.dir);
  const anew = place(root, 'TICKET-6').worktree;
  assert.equal((await setUp(anew, fixed, 'TICKET-6')).ran, true);
});

test('a setup that does not end in fifteen minutes is stopped, and says so', async (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  const wt = place(root, 'TICKET-8').worktree;

  let limit;
  const slow = await setUp(wt, 'ddev composer install', 'TICKET-8', {
    shell: async (command, { timeoutMs }) => {
      limit = timeoutMs;
      return { status: null, output: 'Installing dependencies\n', timedOut: true };
    },
  });
  assert.equal(limit, SETUP_MINUTES * 60_000);
  assert.equal(SETUP_MINUTES, 15);
  assert.deepEqual(slow, { ok: false, ran: true, reason: 'The worktree\'s setup (ddev composer install) did not end in fifteen minutes: Installing dependencies' });

  // The real shell stops a command at its limit.
  const started = Date.now();
  const ran = await shellFor('echo waiting; sleep 20', { cwd: wt.cwd, env: process.env, timeoutMs: 300 });
  assert.equal(ran.timedOut, true);
  assert.ok(Date.now() - started < 10_000);
  assert.match(ran.output, /waiting/);
});

test('a setup that fails starts no agent: the queue\'s session ends as an error with its last line', async (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  const desk = new Desk();
  let started = 0;

  await work({
    cockpit: desk, given: { ticket: { id: 'TICKET-2' }, session: { id: 40 } }, seat: { name: 'agent' }, dir: root, worktrees: true,
    setup: 'echo one; echo the database is not there; false',
    makeSession: () => { started++; },
  });

  assert.equal(started, 0);
  assert.equal(desk.syncs[0].status, 'error');
  assert.match(desk.syncs[0].events[0].summary, /failed: the database is not there$/);
  assert.equal(desk.released[0][0], 'TICKET-2');
});

test('the diff of a ticket in a worktree is everything since its branch began, committed or not, against that commit', async (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  const wt = place(root, 'TICKET-10').worktree;
  fs.writeFileSync(path.join(wt.dir, 'web', 'footer.css'), 'footer { color: green; }\n');
  git(wt.dir, 'commit', '-q', '-am', 'a green footer');
  fs.writeFileSync(path.join(wt.dir, 'README.md'), 'The site, greener.\n');
  // A file the work added in the worktree and never added to git, and one
  // lying about in the checkout itself.
  fs.writeFileSync(path.join(wt.dir, 'web', 'banner.css'), '.banner { color: green; }\n');
  fs.writeFileSync(path.join(root, 'stray.txt'), 'in the checkout\n');

  const sent = [];
  const cockpit = { putDiff: async (ticket, diff, base, head) => sent.push({ ticket, diff, base, head }) };
  const common = { cockpit, queryFn: () => {}, ticket: 'TICKET-10', prompt: '', narrator: false, guard: new GateGuard(root, { fingerprint: () => 'x' }) };

  await new SupervisedSession({ ...common, cwd: root, worktree: wt }).sendDiff();
  assert.equal(sent.length, 1);
  assert.equal(sent[0].base, wt.base);
  assert.match(sent[0].diff, /\+footer \{ color: green; \}/, 'what was committed');
  assert.match(sent[0].diff, /\+The site, greener\./, 'and what was not');
  const banner = sent[0].diff.indexOf('diff --git a/web/banner.css b/web/banner.css\nnew file mode 100644\n');
  assert.ok(banner > sent[0].diff.indexOf('diff --git a/README.md'), 'and the new file, after the tracked changes');
  assert.ok(banner > sent[0].diff.indexOf('diff --git a/web/footer.css'));
  assert.match(sent[0].diff.slice(banner), /\+\.banner \{ color: green; \}\n$/, 'with its whole text');
  assert.doesNotMatch(sent[0].diff, /stray/, 'a file added in the checkout is not in the worktree\'s diff');
  assert.equal(sent[0].head, git(wt.dir, 'rev-parse', '--short', 'HEAD'));

  // Without a worktree: the checkout's change against HEAD, as before.
  fs.writeFileSync(path.join(root, 'README.md'), 'The site, in the checkout.\n');
  await new SupervisedSession({ ...common, cwd: root }).sendDiff();
  assert.equal(sent[1].base, 'HEAD');
  assert.match(sent[1].diff, /\+The site, in the checkout\./);
  assert.match(sent[1].diff, /diff --git a\/stray\.txt b\/stray\.txt\nnew file mode 100644\n[\s\S]*\+in the checkout\n$/);
  assert.doesNotMatch(sent[1].diff, /green/, 'nothing of the worktree\'s, under .worktrees/');
});

test('a second supervisor without worktrees in one checkout is blocked, names the first one\'s seat, and starts once that one is gone', async (t) => {
  const root = checkoutWith();
  t.after(() => gone(root));
  let firstAlive = true;
  const alive = (pid) => (pid === 1001 ? firstAlive : false);
  const as = (pid) => (dir, options) => hold(dir, { ...options, pid, alive });

  const first = fitness({ dir: root, seat: 'agent', holdFn: as(1001) });
  const second = fitness({ dir: root, seat: 'agent-2', holdFn: as(1002) });
  assert.deepEqual(first(), { ok: true, reason: '' });

  const desk = { beats: [], asked: [], heartbeat: async (state, note) => desk.beats.push([state, note]), queueNext: async (d) => { desk.asked.push(d); return { ticket: null }; } };
  const looked = await look({ cockpit: desk, fit: second });
  assert.equal(looked.blocked, true);
  assert.equal(desk.beats[0][0], 'blocked', 'the second seat shows as blocked');
  assert.match(desk.beats[0][1], /The supervisor in the seat agent works in this checkout/);
  assert.match(desk.beats[0][1], /Start both with --worktrees/);
  assert.match(desk.beats[0][1], new RegExp(LOCK_FILE.replace('.', '\\.')));
  assert.deepEqual(desk.asked, [], 'and takes nothing from the queue');

  // Started with --worktrees, a supervisor is not held back.
  assert.deepEqual(fitness({ dir: root, worktrees: true, holdFn: as(1003) })(), { ok: true, reason: '' });

  // The first stops and lets go: the second takes the checkout by itself.
  letGo(first.held(), { pid: 1001 });
  assert.deepEqual(second(), { ok: true, reason: '' });
  letGo(second.held(), { pid: 1002 });

  // A first that was killed and left its file behind is replaced.
  const killed = fitness({ dir: root, seat: 'agent', holdFn: as(1001) });
  assert.equal(killed().ok, true);
  firstAlive = false;
  const after = fitness({ dir: root, seat: 'agent-2', holdFn: as(1002) });
  assert.equal(after().ok, true, 'a file whose process is gone is replaced');
  assert.equal(JSON.parse(fs.readFileSync(after.held(), 'utf8')).seat, 'agent-2');
});
