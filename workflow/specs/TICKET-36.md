# TICKET-36: A ticket's diff names the files the work added that git does not yet know of

## Summary

The diff the supervisor sends when a turn ends is `git diff <base>`, which
leaves out every file git does not track. In attempts 1 and 2 of the live run
of 2026-12-15 the agent's new module was never added to git, and the ticket's
Diff tab named only `composer.json` and `composer.lock`. After this run the
supervisor's diff also holds each file the work added and nobody has added to
git: as a new file with its whole text, after the changes to tracked files,
in a checkout and in a ticket's worktree alike. Files git ignores stay out. A
binary new file, or one over 256 KiB, is named as a binary file with none of
its contents. Sending the diff leaves the person's checkout as it was: nothing
is added to its index, not even with `--intent-to-add`.

Left out: the runner (`cockpit-runner`, `Runner::sendDiff`) and the cockpit's
own read of a checkout (`cockpit ticket:diff` and the Diff tab's form, both
`Checkout::diff`) keep sending `git diff` as they do. The builder files that
as a follow-up ticket: "The runner's diff and cockpit ticket:diff name the
files the work added that git does not yet know of". Nothing in the cockpit
changes: it already reads a new file and a binary file in a diff. A nested git
repository the work cloned into the tree is not in the diff.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where does the supervisor make a ticket's diff? | `sendDiff()`, at the end of each turn, with `git diff` against `HEAD` or the worktree's base | `droost-cockpit/supervisor/lib/session.mjs::const diff = this.git(this.cwd, 'diff', '--no-color', '--no-ext-diff', base, '--');` |
| is a diff sent when only new files were made? | no: an empty tracked diff returns before anything is sent | `droost-cockpit/supervisor/lib/session.mjs::if (!diff) return;` |
| how does the supervisor run git? | `execFileSync`, and any exit other than 0 is `null`; `git diff --no-index` exits 1 when the files differ, so it cannot go through this helper as it is | `droost-cockpit/supervisor/lib/session.mjs::maxBuffer: 64 * 1024 * 1024` |
| what limit does the supervisor put on a diff? | 1 MiB, and one byte over tells the cockpit it was cut | `droost-cockpit/supervisor/lib/session.mjs::const MAX_DIFF = 1_048_576;` |
| what does the cockpit do with a diff past its limit? | keeps the first 1 MiB and marks it truncated; the tab says so | `droost-cockpit/src/Domain/Tickets.php::$truncated = strlen($diff) > TicketDiff::MAX_BYTES;` |
| does the cockpit read a new file in a diff? | yes: `new file mode` makes it added | `droost-cockpit/src/Domain/Diff.php::str_starts_with($line, 'new file mode')` |
| does the cockpit read a binary file in a diff? | yes: the line git writes for one marks it binary, and the tab shows that line's place as a binary file | `droost-cockpit/templates/_ui.html.twig::A binary file.` |
| what is the diff in a worktree? | everything on the ticket's branch against the commit it began at, tested over real git | `droost-cockpit/supervisor/test/worktree.test.mjs::the diff of a ticket in a worktree is everything since its branch began` |
| is a checkout's `.worktrees/` ignored? | yes, through `.git/info/exclude`, so listing untracked files that honour git's excludes leaves worktrees out | `droost-cockpit/supervisor/lib/worktree.mjs::.git/info/exclude, so no tracked file changes.` |
| which session test fakes git for the diff? | one that answers every git call that is not `diff` with `abc123`, which a list of untracked files would read as a file | `droost-cockpit/supervisor/test/session.test.mjs::change is sent when a turn ends, and a session over its cost is paused` |
| what did the live run see? | the module's new files were not in the diff | `docs/live-run.md::module's files, new and never added to git, were not in it` |
| what do the documents promise today? | untracked files are in neither diff, and a new file shows once git knows of it | `docs/supervisor-api.md::track are in neither.` |
| the same, in the README | a new file shows once `git add` | `README.md::a new file shows once git knows of it` |
| does the runner have the same gap? | yes: `git diff HEAD` | `droost-cockpit/src/Runner/Runner.php::$diff = ($this->git)(['diff', '--no-color', 'HEAD']);` |
| does the cockpit's own read have the same gap? | yes: `git diff <base>` | `droost-cockpit/src/Domain/Checkout.php::$diff = self::git($dir, 'diff', '--no-color', '--no-ext-diff', $base, '--');` |
| does anything use intent-to-add or a size threshold today? | nothing | `none: intent-to-add` |
| is there a list of untracked files anywhere? | nothing | `none: ls-files --others` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A file the work added in the checkout and did not add to git is in the diff the supervisor sends for the ticket, as a new file with its whole text, after the changes to tracked files; the diff's base is still `HEAD` | `droost-cockpit/supervisor/test/diff.test.mjs::the files the work added and git does not know of are in the diff, whole, after the tracked change, named from the top; ignored ones are not; the checkout is left as it was` |
| AC-2 | In a ticket's worktree (`--worktrees`), a file the work added there and did not add to git is in the diff against the commit the ticket's branch began at, beside what was committed and what was changed; a file added in the checkout itself is not in that diff | `droost-cockpit/supervisor/test/worktree.test.mjs::the diff of a ticket in a worktree is everything since its branch began, committed or not, against that commit` |
| AC-3 | Work that added new files and changed no tracked file still sends a diff; work that changed nothing and added nothing sends none, as today | `droost-cockpit/supervisor/test/diff.test.mjs::work that only added files sends a diff of them; work that changed nothing, or added only what git ignores, sends none` |
| AC-4 | A file git ignores (by `.gitignore` or `.git/info/exclude`) is not in the diff, and neither is anything under a checkout's `.worktrees/` | `droost-cockpit/supervisor/test/diff.test.mjs::the files the work added and git does not know of are in the diff, whole, after the tracked change, named from the top; ignored ones are not; the checkout is left as it was`, `droost-cockpit/supervisor/test/worktree.test.mjs::the diff of a ticket in a worktree is everything since its branch began, committed or not, against that commit` |
| AC-5 | A new binary file is named in the diff with git's line for a binary file and none of its bytes; a new text file over 256 KiB is named the same way, with none of its text, and one under 256 KiB has its whole text | `droost-cockpit/supervisor/test/diff.test.mjs::the files the work added and git does not know of are in the diff, whole, after the tracked change, named from the top; ignored ones are not; the checkout is left as it was` |
| AC-6 | Each new file is named from the top of the checkout, as tracked files are, also when the supervisor works in a subfolder of it (`--dir`) and the file is in another folder; a file whose name begins with a dash or holds a space is named as it is and is never read as an option | `droost-cockpit/supervisor/test/diff.test.mjs::the files the work added and git does not know of are in the diff, whole, after the tracked change, named from the top; ignored ones are not; the checkout is left as it was` |
| AC-7 | When the new files take the diff past 1 MiB, the diff sent is one byte over 1 MiB, so the cockpit keeps its first part and marks it cut, and the changes to tracked files are at its start | `droost-cockpit/supervisor/test/diff.test.mjs::new files that take the diff past 1 MiB are cut one byte over it, the tracked change at its start` |
| AC-8 | Sending the diff leaves the checkout as it was: its index (`git ls-files --stage`), its `git status --porcelain --untracked-files=all` and its files are the same before and after | `droost-cockpit/supervisor/test/diff.test.mjs::the files the work added and git does not know of are in the diff, whole, after the tracked change, named from the top; ignored ones are not; the checkout is left as it was`, `droost-cockpit/supervisor/test/diff.test.mjs::new files that take the diff past 1 MiB are cut one byte over it, the tracked change at its start` |

## Test plan

All in `droost-cockpit/supervisor/test/` (`npm test --prefix
droost-cockpit/supervisor`), over real git in a small checkout under the
system's temporary folder, as `worktree.test.mjs` does (its `checkoutWith`,
`standing` and `place` show how); a faked git would prove nothing here:

- AC-1, AC-3, AC-4, AC-5, AC-6, AC-8: a checkout with a `.gitignore`, new
  files (one under a new folder, one binary, one of 300 KiB, one of about
  100 KiB, one named `-x.txt`, one with a space), an ignored file, an entry in
  `.git/info/exclude`, and a `.worktrees/` folder; `sendDiff()` with a
  session whose `cwd` is a subfolder; the diff sent is read for each file, and
  `standing()` before and after (with `git ls-files --stage` added) is equal.
- AC-3: a checkout with only new files sends one diff; a clean one sends none.
- AC-2: extends the worktree diff test: a new file in the worktree is in its
  diff, a new file in the checkout is not.
- AC-7: new files that total over 1 MiB; the diff sent is 1,048,577 bytes and
  starts with the tracked change.
- The session test that fakes git (`the working tree's change is sent when a
  turn ends`) answers the new calls (the list of untracked files is empty) so
  it goes on proving what it proves.

By hand: in TICKET-1's next live attempt, the Diff tab of a ticket whose
module was never added to git names the module's files as added.

## Documentation

- `README.md`: in "Specs, and diffs", the diff from the supervisor holds the files the work added that git does not know of, ignored files left out, binary and large ones named only; the runner and `ticket:diff` still show a new file once git knows of it. In the worktrees list, the ticket's diff also holds new files. In "What is not built", the runner and `ticket:diff` leave out files git does not track, and the follow-up ticket that does it.
- `docs/supervisor-api.md`: the paragraph on the diff says the files the work added and git does not track are in it, how they are read, and the 256 KiB limit.
- `docs/design.md`: under "The supervisor", why new files are read one by one against `/dev/null` and not through the index, why ignored files stay out, and why a large new file is named as binary.

## Decisions

- **New files are read with `git diff --no-index -- /dev/null <file>`, one by
  one, from the top of the checkout.** Git writes each as a new file, in the
  same form as the rest of the diff, with its mode, a symlink's target and
  git's own test for binary. Nothing is written to the checkout's index or
  object store. Turned down: `git add --intent-to-add`, which changes the
  person's index (their next `git commit -a` and `git status` would differ);
  and a copy of the index in a temporary file with `GIT_INDEX_FILE`, which
  leaves the index alone and is one process, but needs a temporary file, an
  environment for git and a second way to handle large files, for no gain the
  person sees.
- **Which files: `git ls-files --others --exclude-standard`.** Untracked and
  not ignored by `.gitignore`, `.git/info/exclude` or the person's global
  excludes, which is what `git status` shows. A checkout's `.worktrees/` is in
  `.git/info/exclude` already, so another ticket's worktree never leaks in. An
  entry git lists with a trailing `/` is a nested repository and is left out.
- **A new file over 256 KiB is named as binary, with none of its text.** It
  is what git itself does with a file over `core.bigFileThreshold`, and the
  cockpit already shows such a file by its name. 256 KiB is a quarter of what
  the cockpit keeps, so one generated file or dump cannot push every other new
  file out of the diff. The supervisor looks at the file's size before it
  reads it, so a file of gigabytes is never read. Turned down: the first part
  of a large file, which is not a valid diff without a cockpit change to say
  it was cut.
- **New files come after the tracked diff, in path order, and reading stops
  once the diff is past 1 MiB.** What a person most needs (the changes to
  existing files) survives the cut; and many small untracked files (a
  dependency folder nobody ignored) cost at most what fits in 1 MiB.
- **The supervisor only.** The ticket and the live run are the supervisor's;
  the runner is PHP with its own git and tests, and so is `Checkout`. See the
  question below.

## Questions for the owner

1. Should the runner and `cockpit ticket:diff` (with the Diff tab's form)
   also send new files in this run? Recommended: no. This run is the
   supervisor's, which is what a live droost run uses; the builder files the
   follow-up ticket named in the Summary, and the README says until then that
   those two show a new file once git knows of it.

## Approach

- All in `droost-cockpit/supervisor/lib/session.mjs::sendDiff()`; perhaps a
  small function beside it, `untracked(top, room)`, that returns the new
  files' diff text.
- Find the top with `git rev-parse --show-toplevel` in `this.cwd` (in a
  worktree that is the worktree's folder). Run `ls-files --others
  --exclude-standard -z` and every `--no-index` diff with that top as `cwd`,
  so paths match the tracked diff's. A list from a subfolder holds only that
  subfolder, relative to it.
- `git diff --no-index` exits 1 when the files differ. The existing `gitIn`
  turns that into `null`; the per-file call needs its own runner that takes
  exit 1 as success and keeps stdout. Prefer `execFile` (async) for it, so the
  session's sync goes on while many files are read; give it `--no-color
  --no-ext-diff` and `--` before `/dev/null`.
- Before each file, `fs.lstatSync`: over 262,144 bytes (and not a symlink),
  write the three lines `diff --git a/<p> b/<p>`, `new file mode 100644` (or
  `100755` when executable) and `Binary files /dev/null and b/<p> differ`
  yourself, without calling git.
- Drop the early `if (!diff) return;` in favour of: nothing sent when both the
  tracked diff and the new files are empty. Keep `head` and `base` as they
  are, and the slice to `MAX_DIFF + 1`.
- `this.git` is injected in tests; the fake in `session.test.mjs` answers
  every call that is not `diff` with `abc123\n`, so make it answer `ls-files`
  with an empty string. The new tests use real git, like `worktree.test.mjs`.
- It relies on TICKET-11's worktrees (`this.worktree.base`, `.worktrees/` in
  `.git/info/exclude`), which exist.

## Realized

### Why

- The change is in the session's `sendDiff()`, which both drivers reach
  through `turnEnded()`, so a Codex session sends the new files as a Claude
  Code session does; neither driver changed.
- "Path order" is git's own: the list `ls-files -z` gives, in the byte
  order the tracked diff also uses, not sorted again in JavaScript.
- Only a regular file or a symbolic link is read. Anything else git lists
  (a named pipe, a socket) is left out, since `git diff --no-index` reads a
  named pipe and could wait on it for ever. A file that is gone between the
  list and its read, or whose read fails, is left out too.
- The lines for a file over 256 KiB say `100755` when the owner may run
  it, as git does, and `100644` otherwise.
- The room is counted in the diff's characters, as the slice to
  `MAX_DIFF + 1` already was; for the ASCII that most diffs are, that is
  bytes.
- `top` comes from the injected `git` (`rev-parse --show-toplevel`), and so
  does the list; only the per-file read is the real `git`, through
  `execFile`, so the sync goes on while files are read. The fake git in
  `session.test.mjs` answers `ls-files` with nothing.

### What

- `droost-cockpit/supervisor/lib/session.mjs`: `untracked(top, git, room)`
  lists the untracked, not ignored files from the top of the checkout or
  worktree, leaves out a nested repository (listed with a trailing `/`),
  names a file over `MAX_NEW_FILE` (262,144 bytes) as binary after an
  `lstat`, and reads the rest one by one with `newFileDiff()`
  (`git diff --no-index --no-color --no-ext-diff -- /dev/null <file>`, exit
  1 taken as success), until the text passes the room left under 1 MiB.
  `sendDiff()` sends the tracked diff followed by that text, and nothing
  when both are empty.
- Tests: `droost-cockpit/supervisor/test/diff.test.mjs` (new), over real
  git in temporary checkouts: the files a session in `web/` sends (a new
  folder, the top, `-x.txt`, `--output=written.txt`, a space, a binary
  file, 100 KiB, exactly 256 KiB, 300 KiB), what stays out (`.gitignore`,
  `.git/info/exclude`, a loose file under `.worktrees/`, another ticket's
  worktree, a nested repository), the checkout's index, status, objects and
  files before and after; only new files, nothing, only ignored files; and
  the cut at 1 MiB. `test/worktree.test.mjs`'s worktree diff test adds a
  new file in the worktree and one in the checkout. `test/session.test.mjs`'s
  fake git answers `ls-files`.
- `README.md`, `docs/supervisor-api.md` and `docs/design.md` ("New files in
  a ticket's diff") say what the diff holds and why. TICKET-55 is the
  runner's diff and `ticket:diff`.

### How to check it

- `npm test --prefix droost-cockpit/supervisor`; the new tests are
  `node --test droost-cockpit/supervisor/test/diff.test.mjs`.
- By hand: in a checkout under the supervisor, make a file and do not add
  it to git; when the turn ends the ticket's Diff tab names it as added,
  and `git status` in the checkout is as it was.
