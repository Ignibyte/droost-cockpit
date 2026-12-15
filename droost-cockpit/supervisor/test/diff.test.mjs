// The diff a session sends when a turn ends, over real git in a small
// checkout under the system's temporary folder: which files are in it, and how
// git writes each, is what is promised, so a git that is faked would prove
// nothing. No model and no socket.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { MAX_NEW_FILE, SupervisedSession } from '../lib/session.mjs';
import { GateGuard } from '../lib/guard.mjs';
import { place } from '../lib/worktree.mjs';

function git(root, ...args) {
  return execFileSync('git', args, { cwd: root, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}

// A checkout with one commit: a README and a .gitignore at the top, and a
// site under web/.
function checkout() {
  const root = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'supervisor-diff-')));
  git(root, 'init', '-q', '-b', 'main');
  git(root, 'config', 'user.name', 'Pat Person');
  git(root, 'config', 'user.email', 'pat@example.test');
  fs.mkdirSync(path.join(root, 'web'));
  fs.writeFileSync(path.join(root, 'README.md'), 'The site.\n');
  fs.writeFileSync(path.join(root, '.gitignore'), '*.log\nbuild/\n');
  fs.writeFileSync(path.join(root, 'web', 'footer.css'), 'footer { color: black; }\n');
  git(root, 'add', '-A');
  git(root, 'commit', '-q', '-m', 'the site');
  return root;
}

const gone = (root) => fs.rmSync(root, { recursive: true, force: true });

// Writes a file, making its folder.
function write(root, file, content) {
  fs.mkdirSync(path.dirname(path.join(root, file)), { recursive: true });
  fs.writeFileSync(path.join(root, file), content);
}

// Text of numbered lines, each `${word} line <n>`, of exactly `bytes` bytes.
function lines(word, bytes) {
  let text = '';
  for (let n = 0; text.length < bytes; n++) text += `${word} line ${n}\n`;
  return text.slice(0, bytes - 1) + '\n';
}

// Text as a diff writes it for a new file: each line begun with a plus.
const added = (text) => text.replace(/^(?=.)/gm, '+').replace(/^\n/gm, '+\n');

// Every file under root but git's own folder, with its bytes.
function files(root, dir = root, found = {}) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (dir === root && entry.name === '.git') continue;
    if (entry.isDirectory()) files(root, full, found);
    else found[path.relative(root, full)] = fs.readFileSync(full).toString('base64');
  }
  return found;
}

// How the checkout stands: its index, its status, its object store and its
// files.
function standing(root) {
  return {
    index: git(root, 'ls-files', '--stage'),
    status: git(root, 'status', '--porcelain', '--untracked-files=all'),
    objects: git(root, 'count-objects', '-v'),
    files: files(root),
  };
}

// A session on a ticket in dir, and what it sent to the cockpit.
function session(root, dir, extra = {}) {
  const sent = [];
  const cockpit = { putDiff: async (ticket, diff, base, head) => sent.push({ ticket, diff, base, head }) };
  const supervised = new SupervisedSession({
    cockpit, queryFn: () => {}, ticket: 'TICKET-36', prompt: '', narrator: false, cwd: dir, guard: new GateGuard(root, { fingerprint: () => 'x' }), ...extra,
  });
  return { supervised, sent };
}

// The part of a diff that is about one file, from its `diff --git` line to
// the next one.
function part(diff, file) {
  const start = diff.indexOf(`diff --git a/${file} b/${file}\n`);
  if (start < 0) return null;
  const next = diff.indexOf('\ndiff --git ', start + 1);
  return diff.slice(start, next < 0 ? diff.length : next + 1);
}

test('the files the work added and git does not know of are in the diff, whole, after the tracked change, named from the top; ignored ones are not; the checkout is left as it was', async (t) => {
  const root = checkout();
  t.after(() => gone(root));
  // Another ticket's worktree, which puts .worktrees/ in .git/info/exclude.
  const other = place(root, 'TICKET-99').worktree;
  write(other.dir, 'theirs.txt', 'another ticket\'s new file\n');
  fs.appendFileSync(path.join(root, '.git', 'info', 'exclude'), 'scratch.txt\n');

  write(root, 'web/footer.css', 'footer { color: red; }\n');
  write(root, 'lib/new/Thing.php', '<?php\n\nclass Thing {}\n');
  write(root, 'NOTES.md', 'Notes at the top.\n');
  write(root, '-x.txt', 'a name with a dash\n');
  write(root, '--output=written.txt', 'a name that looks like an option\n');
  write(root, 'with space.txt', 'a name with a space\n');
  write(root, 'logo.png', Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x00, 0x00, 0x00, 0x0d, 0x49, 0x48, 0x44, 0x52]));
  const medium = lines('medium', 100 * 1024);
  write(root, 'medium.txt', medium);
  write(root, 'edge.txt', lines('edge', MAX_NEW_FILE));
  write(root, 'big.txt', lines('big', 300 * 1024));
  write(root, 'debug.log', 'ignored by .gitignore\n');
  write(root, 'build/app.js', 'ignored by .gitignore\n');
  write(root, 'scratch.txt', 'ignored by .git/info/exclude\n');
  write(root, '.worktrees/loose.txt', 'under .worktrees/\n');
  write(root, 'cloned/README.md', 'a repository the work cloned\n');
  git(path.join(root, 'cloned'), 'init', '-q');
  const before = standing(root);

  // The supervisor works in web/, a subfolder of the checkout.
  const { supervised, sent } = session(root, path.join(root, 'web'));
  await supervised.sendDiff();

  assert.equal(sent.length, 1);
  const { diff, base, head } = sent[0];
  assert.equal(base, 'HEAD', 'the base is still HEAD');
  assert.equal(head, git(root, 'rev-parse', '--short', 'HEAD'));
  assert.ok(diff.startsWith('diff --git a/web/footer.css b/web/footer.css\n'), 'the tracked change comes first');
  assert.match(part(diff, 'web/footer.css'), /\+footer \{ color: red; \}/);

  const tracked = diff.indexOf('diff --git a/web/footer.css');
  for (const [file, text] of [
    ['lib/new/Thing.php', '+<?php\n+\n+class Thing {}\n'],
    ['NOTES.md', '+Notes at the top.\n'],
    ['-x.txt', '+a name with a dash\n'],
    ['--output=written.txt', '+a name that looks like an option\n'],
    ['with space.txt', '+a name with a space\n'],
  ]) {
    const named = part(diff, file);
    assert.ok(named, `${file} is in the diff, named from the top of the checkout`);
    assert.ok(diff.indexOf(named) > tracked, `${file} comes after the tracked change`);
    assert.match(named, /^diff --git .*\nnew file mode 100644\n/, `${file} is a new file`);
    assert.ok(named.includes('--- /dev/null\n'), `${file} is against nothing`);
    assert.ok(named.endsWith(text), `${file} has its whole text`);
  }
  assert.equal(fs.existsSync(path.join(root, 'written.txt')), false, 'a name like an option was never read as one');

  // A binary file, and a text file over the limit, are named and not read.
  assert.match(part(diff, 'logo.png'), /\nBinary files \/dev\/null and b\/logo\.png differ\n$/);
  assert.doesNotMatch(part(diff, 'logo.png'), /PNG|IHDR/);
  assert.equal(part(diff, 'big.txt'), 'diff --git a/big.txt b/big.txt\nnew file mode 100644\nBinary files /dev/null and b/big.txt differ\n');
  assert.doesNotMatch(diff, /big line/);
  // Under the limit, and at it, a file's whole text is there.
  assert.ok(part(diff, 'medium.txt').endsWith(added(medium)), 'the 100 KiB file, whole');
  assert.ok(part(diff, 'edge.txt').endsWith(`@@ -0,0 +1,${lines('edge', MAX_NEW_FILE).split('\n').length - 1} @@\n${added(lines('edge', MAX_NEW_FILE))}`), 'a file of exactly 256 KiB, whole');

  // What git ignores, another worktree, and a nested repository are not.
  for (const file of ['debug.log', 'build/app.js', 'scratch.txt', '.worktrees', 'theirs.txt', 'cloned']) {
    assert.ok(!diff.includes(file), `${file} is not in the diff`);
  }

  assert.deepEqual(standing(root), before, 'the index, the status, the object store and the files are as they were');
});

test('work that only added files sends a diff of them; work that changed nothing, or added only what git ignores, sends none', async (t) => {
  const root = checkout();
  t.after(() => gone(root));

  const clean = session(root, root);
  await clean.supervised.sendDiff();
  assert.deepEqual(clean.sent, [], 'nothing changed, nothing added: no diff');

  write(root, 'debug.log', 'ignored\n');
  await clean.supervised.sendDiff();
  assert.deepEqual(clean.sent, [], 'an ignored file alone: no diff');

  write(root, 'web/header.css', 'header { color: blue; }\n');
  const adding = session(root, root);
  await adding.supervised.sendDiff();
  assert.equal(adding.sent.length, 1);
  assert.equal(adding.sent[0].diff, part(adding.sent[0].diff, 'web/header.css'), 'the diff is the new file and nothing else');
  assert.match(adding.sent[0].diff, /^diff --git a\/web\/header\.css b\/web\/header\.css\nnew file mode 100644\n[\s\S]*\+header \{ color: blue; \}\n$/);
  assert.equal(adding.sent[0].base, 'HEAD');
});

test('new files that take the diff past 1 MiB are cut one byte over it, the tracked change at its start', async (t) => {
  const root = checkout();
  t.after(() => gone(root));
  write(root, 'README.md', 'The site, changed.\n');
  for (let n = 0; n < 8; n++) write(root, `data/part-${n}.txt`, lines(`part${n}`, 200 * 1024));
  const before = standing(root);

  const { supervised, sent } = session(root, root);
  await supervised.sendDiff();

  assert.equal(sent.length, 1);
  assert.equal(sent[0].diff.length, 1_048_577);
  assert.equal(Buffer.byteLength(sent[0].diff), 1_048_577, 'one byte over 1 MiB, so the cockpit marks it cut');
  assert.ok(sent[0].diff.startsWith('diff --git a/README.md b/README.md\n'), 'the tracked change is at the start');
  assert.match(sent[0].diff, /\+The site, changed\./);
  assert.ok(sent[0].diff.includes('diff --git a/data/part-0.txt b/data/part-0.txt\nnew file mode 100644\n'));
  assert.ok(!sent[0].diff.includes('data/part-7.txt'), 'reading stopped once the diff was past 1 MiB');
  assert.deepEqual(standing(root), before);
});
