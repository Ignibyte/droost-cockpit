# TICKET-11: Worktrees, snapshots and the design upload of the Drupal cockpit

## Summary

The ticket asks for a decision on three things the Drupal cockpit had, and
then for the ones that are wanted. The plan recommends all three, in a
smaller shape than the Drupal cockpit gave them, and builds one in this run.

- **A worktree per ticket: wanted, and built in this run.** The queue's
  "Tickets at once" lets two agents work at the same time, and today both
  would work in one checkout: the second starts whenever the first has not
  yet changed a tracked file, and from then on their work is mixed. With
  `--worktrees` the supervisor gives each ticket a folder and a branch of
  its own.
- **A snapshot of the site's database: wanted, in a ticket of its own.** A
  run writes to the site's database, and git cannot take that back. The
  supervisor runs on the host, where `ddev snapshot` is, so it is a small
  step there.
- **The design upload: wanted, as files on a ticket, in a ticket of its
  own.** A picture or a mock-up a person has cannot reach the agent that
  builds, except by committing it to the project by hand.

**What this run builds.** A supervisor started with `--worktrees` works each
ticket in `.worktrees/<ticket id>` inside the checkout, on the branch
`cockpit/<ticket id>`. A command of the person's own (`--worktree-setup`)
makes a new worktree fit to work in. The cockpit shows where each session
works, and the ticket's diff is everything on its branch. Without
`--worktrees` nothing changes, except that a second supervisor in the same
checkout now waits instead of starting a ticket there.

**What a worktree is, and is not, under ddev.** It is the project's tracked
files and a branch. It is not a site. ddev's web container serves the
checkout, there is one database, and `ddev exec` runs in `/var/www/html`
wherever it is typed. A new worktree has no `vendor/`, no `node_modules/`
and no file git ignores. git inside the container cannot read a worktree the
host made, so droost, which runs in the web container and asks git, cannot
work a Drupal site's ticket from a worktree yet. `--worktrees` is therefore
off unless asked for, and the criteria promise files and a branch, nothing
of the site.

**Left out**, by name:

- a site for each worktree (its own address, database and settings);
- merging a ticket's branch and removing its worktree: a person does both
  with git;
- worktrees for the runner (`ddev cockpit-runner`);
- worktrees in a folder outside the checkout;
- one supervisor hosting several sessions at once;
- snapshots, and files on a ticket;
- the Drupal cockpit's intake flow, which this ticket does not name.

**Follow-up tickets** the builder files in the backlog as the run ends:

1. A snapshot of the site's database as a ticket starts: a command of the
   person's own, its name on the session's page, and going back is a
   person's.
2. Files on a ticket: a person attaches a design to a ticket, and the agent
   that works it is given the files.
3. A site for each worktree under ddev: its own address, database and
   settings, so that a droost run can be worked in one.
4. Landing a ticket's worktree: its branch merged and the worktree removed,
   on a person's word.

## Decisions

**The worktree is the supervisor's, not the cockpit's.** The cockpit's
container has the project read-only and may be on another machine. The
supervisor runs on the host, in the checkout. The Drupal cockpit made
worktrees from inside its own container, as the seat user, in a detached
tmux job (`druplit/app/src/Worktree/`, about 1,850 lines); none of that
carries over.

**Asked for with a flag, off by default.** Under ddev a worktree has no site
of its own, so a person who knows the project chooses. Turned down: on by
default (a droost run in a Drupal site would fail in it); a setting of the
project on the Queue page (a column, a migration and a page for something
only the machine with the checkout can do).

**`.worktrees/<ticket id>` inside the checkout, on `cockpit/<ticket id>`.**
The Drupal cockpit's names. Inside, because ddev mounts the project's folder
into the web container, so a command there can be pointed at the worktree's
files (`ddev exec -d /var/www/html/.worktrees/TICKET-12 …`), and the
follow-up that gives a worktree a site needs them there. `.worktrees/` goes
into the checkout's `.git/info/exclude`, so no tracked file changes. Turned
down: a folder beside the project (no container would have it); a path of
the person's choosing (one more thing to get wrong, for no case yet).

**Per ticket, and kept.** A ticket taken again goes on in its worktree. The
supervisor removes and merges nothing: the Drupal cockpit's `land` took a
database dump, merged, ran the gates and undid all three on failure, which
is a ticket of its own. Until then a person types
`git merge cockpit/TICKET-12` and `git worktree remove .worktrees/TICKET-12`.

**Uncommitted work in the checkout does not block a worktree.** The rule is
there so a ticket's work is not mixed with what was lying about. A worktree
begins at the checkout's commit and holds none of it.

**A person's own command makes a worktree fit.** `--worktree-setup='composer
install'`, in the manner of `--preflight`. The supervisor knows nothing of
composer, npm or a settings file. It runs until it has succeeded once for
that worktree. Turned down: the supervisor installing dependencies itself.

**A worktree that cannot be made ends the session, and the seat lets go.**
The queue opens the session with the ticket in one step, before the
supervisor knows which ticket it is. So a failure is said on that session,
and the queue's own rule then keeps the ticket back until a manager has
looked. Nothing is tried again and again.

**Where a session works is sent with each call to `sync`.** For the same reason the
session is opened with the checkout as its folder. Turned down: asking the
queue without a session and opening one afterwards, which gives up the one
step that makes "Tickets at once" hold.

**The diff is against the commit the branch began at.** `git diff HEAD`
shows nothing once the agent has committed, and on a branch of its own it
should commit.

**One checkout, one supervisor, unless both use worktrees.** A file in the
checkout's git folder says which supervisor has the checkout. Turned down:
the cockpit refusing by host and folder, which makes a queue rule out of a
path the cockpit cannot see.

**No relative-path worktrees.** git 2.48 can write a worktree's links
relative, which would let git in the container read it, but it marks the
repository with an extension that an older git refuses to open at all.

## Questions for the owner

1. **Worktrees: files and a branch for each ticket, asked for with
   `--worktrees`, and no site of its own yet?** Recommended: yes. It makes
   "Tickets at once" true for work that is judged from files, and it is
   what a site per worktree would be built on.
2. **Snapshots: a step of the supervisor's as a ticket starts, with going
   back always a person's command?** Recommended: yes, as follow-up 1.
   Restoring destroys what came after, so no agent and no page does it.
3. **The design upload: as files on a ticket, with no zip unpacked into the
   site and no repository cloned?** Recommended: yes, as follow-up 2, after
   the other two.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where does a session's working directory come from? | `--dir`, or where the supervisor was started. One value for every ticket, given to the session and to the Agent SDK. | `droost-cockpit/supervisor/bin/supervisor.mjs::const cwd = path.resolve(options.dir ?? process.cwd());` `droost-cockpit/supervisor/lib/session.mjs::cwd: this.cwd,` |
| What is the supervisor's half of readiness? | The folder is a git checkout, tracked files have no uncommitted change (untracked files do not count), and the person's own command succeeds. | `droost-cockpit/supervisor/lib/dispatch.mjs::'status', '--porcelain', '--untracked-files=no'` |
| Does anything here make a worktree or a branch? | Nothing. | `none: worktree add` `none: --worktrees` |
| What does "Tickets at once" count? | Seats at work. A seat never works two, so two at once is two seats and two supervisors. | `droost-cockpit/src/Domain/Queue.php::count($working) >= $project->atOnce` `droost-cockpit/src/Domain/Queue.php::this seat hosts session %d%s already: one at a time.` |
| What stops two supervisors working in one checkout? | Only the check for uncommitted changes, which passes until the first agent changes a tracked file. The contract says one session for a checkout at a time, and that holds within one supervisor only. | `docs/supervisor-api.md::It works one session for a checkout at a time` `none: cockpit-supervisor.lock` |
| When is the session opened, and with which folder? | By the queue, in the same step that gives the ticket, with the folder the supervisor sent before it knew the ticket. | `droost-cockpit/src/Domain/Queue.php::$this->sessions->open($seat, ['ticket' => $ticket->key] + $session` |
| Can a call to `sync` change where a session is said to work? | No. It takes the session's id, model, last words and break-glass command, not its folder. The session's page shows the folder it was opened with. | `droost-cockpit/src/Domain/Sessions.php::'break_glass' => 'breakGlass',` `droost-cockpit/templates/session/show.html.twig::Works in` |
| Which diff does the supervisor send? | The working tree against `HEAD`: uncommitted changes only. | `droost-cockpit/supervisor/lib/session.mjs::'diff', '--no-color', '--no-ext-diff', 'HEAD', '--'` |
| Can the cockpit's container write to the project? | No. The add-on mounts the project read-only. | `docker-compose.droost-cockpit.yaml::"${DDEV_APPROOT}:/project:ro"` |
| Does the cockpit read a checkout itself? | Yes, the project's, for `ticket:diff`. A cockpit that stands alone has none. | `droost-cockpit/src/Domain/Checkout.php::A cockpit that stands alone has none, and is sent diffs` |
| How did the Drupal cockpit give a ticket a worktree? | `druplit/app/src/Worktree/WorktreeJob.php`, beside this repository: `git worktree add` on `cockpit/<name>` under `.worktrees/`, a database `wt_<name>` copied from the site's, a `settings.php` of its own, `composer install`, and an address `<name>.<project>-wt.ddev.site` served by nginx configuration the add-on wrote. Removing one never forced. | `docs/design.md::worktrees, snapshots, a design upload and an intake` |
| How did it snapshot the database? | `druplit/app/src/Workflow/Snapshot.php`: before it built anything it ran the command in `DROOST_COCKPIT_SNAPSHOT_CMD`, checked the dump was a gzip of at least 1,024 bytes, and refused to build without one. Going back was by hand, except when a landing failed and was undone. | `README.md::the tickets must not go back with it` |
| How did it take a design? | `druplit/app/src/Http/Controller/SourceController.php`: a zip of up to 50 MiB uploaded in the chat, unpacked into `droost/sources/<slug>/` of the site, and a line added to the manager's conversation. This cockpit has no chat and cannot write to the project. | `README.md::There is no chat in` |
| Where does `ddev exec` run? | In `/var/www/html`, wherever it is typed: `ddev exec pwd` from `droost-cockpit/supervisor` printed `/var/www/html` (ddev 1.25.1). A command for a worktree's files needs `-d`. | `AGENTS.md::ddev exec 'cd droost-cockpit && vendor/bin/phpunit'` |
| Is a ddev project's name fixed in a tracked file? | Yes, so a worktree carries a second `.ddev/config.yaml` with the project's name. What ddev answers when typed inside such a worktree was not tried at plan. | `.ddev/config.yaml::name: droost-cockpit` |
| What does a new worktree lack? | Everything git ignores: here `vendor/` and the workflow's own state. | `.gitignore::vendor/` |
| Can a ticket's id name a folder and a branch? | Yes: a prefix of capitals and digits, a dash and a number. | `droost-cockpit/src/Domain/Projects.php::/^[A-Z][A-Z0-9]{0,31}$/` |
| Which kinds of event may the supervisor send? | A fixed list; `result` already carries the lines for a session that was paused or handed back. | `droost-cockpit/src/Entity/SessionEntry.php::EVENT_KINDS` |
| Do the supervisor's flags reach it through ddev? | Yes, and a later `--token-file` replaces the add-on's own, which is how a second seat is started. | `commands/host/cockpit-supervisor::"$@"` |
| How do the supervisor's tests fake a session, a cockpit and git? | A scripted `query`, a cockpit that keeps what it was sent, and a `git` function handed in. | `droost-cockpit/supervisor/test/session.test.mjs::function fakeQuery(script, calls = [])` `droost-cockpit/supervisor/test/dispatch.test.mjs::const gitThat` |
| How do tests here run real git? | In a small checkout under the system's temporary folder, with a name and an email set. | `workflow/test/support.mjs::git(root, 'init', '-q', '-b', 'main');` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | Started with `--worktrees`, a supervisor works each ticket the queue gives it in a git worktree of the checkout: the folder `.worktrees/<ticket id>` at the top of the checkout, on a branch `cockpit/<ticket id>` that begins at the commit the checkout is at. The agent's session runs in that folder, or in the same subfolder of it when `--dir` names a subfolder of the checkout. | `droost-cockpit/supervisor/test/worktree.test.mjs::a ticket gets .worktrees/<id> on cockpit/<id>`, `droost-cockpit/supervisor/test/dispatch.test.mjs::worktree with --worktrees, and in the checkout without` |
| AC-2 | The checkout is left as it was: making a worktree changes none of its tracked files, its branch or its commit, and `git status` in the checkout does not list `.worktrees/`. Changes in the checkout that are not committed do not stop a ticket from starting with `--worktrees`, and they are not in the worktree. | `droost-cockpit/supervisor/test/worktree.test.mjs::a ticket gets .worktrees/<id> on cockpit/<id>`, `droost-cockpit/supervisor/test/worktree.test.mjs::uncommitted changes in the checkout do not hold a ticket back with --worktrees` |
| AC-3 | Without `--worktrees` a supervisor makes no worktree and no branch: the session runs in the checkout itself, and a checkout with changes that are not committed starts no ticket, as before. | `droost-cockpit/supervisor/test/worktree.test.mjs::without --worktrees a checkout with uncommitted changes starts no ticket, as before`, `droost-cockpit/supervisor/test/dispatch.test.mjs::worktree with --worktrees, and in the checkout without` |
| AC-4 | A worktree and its branch stay when a session ends, however it ended: the supervisor removes neither. A ticket given again is worked in the worktree it has, with the commits and the uncommitted changes left there. A ticket whose branch `cockpit/<ticket id>` is there without a worktree gets a worktree on that branch. | `droost-cockpit/supervisor/test/worktree.test.mjs::a worktree and its branch stay, and a ticket given again goes on in what it has` |
| AC-5 | When the worktree cannot be made (git refuses, `.worktrees/<ticket id>` is there and is not a worktree of the checkout, or the ticket's id holds anything but letters, digits, dots, dashes and underscores), no agent session is started: the session the queue opened ends as `error` with an event that says why, and the seat lets go of the ticket. | `droost-cockpit/supervisor/test/worktree.test.mjs::a worktree that cannot be made is refused, and says why`, `droost-cockpit/supervisor/test/worktree.test.mjs::a worktree that cannot be made starts no agent`, `droost-cockpit/supervisor/test/dispatch.test.mjs::when the worktree cannot be made or set up, no agent starts` |
| AC-6 | A command given as `--worktree-setup='…'` runs in a ticket's worktree before the agent's session starts, with `COCKPIT_TICKET`, `COCKPIT_WORKTREE` and `COCKPIT_CHECKOUT` in its environment, and runs for that worktree again only until it has succeeded once. When it fails, or does not end in fifteen minutes, no agent session is started: the session the queue opened ends as `error` with an event that holds the command's last line, and the seat lets go of the ticket. `--worktree-setup` without `--worktrees` is refused as the supervisor starts, and says why. | `droost-cockpit/supervisor/test/worktree.test.mjs::setup runs in a new worktree with three variables, and again only until it has succeeded once`, `droost-cockpit/supervisor/test/worktree.test.mjs::a setup that does not end in fifteen minutes is stopped`, `droost-cockpit/supervisor/test/worktree.test.mjs::a setup that fails starts no agent`, `droost-cockpit/supervisor/test/dispatch.test.mjs::--worktree-setup without --worktrees is refused as the supervisor starts` |
| AC-7 | For a session in a worktree the supervisor tells the cockpit where it is: each call to `sync` carries the worktree's folder as `cwd`, the session's events hold a line that names the folder, the branch and the commit the branch began at, and the command given for working in a paused session by hand changes into the worktree's folder. | `droost-cockpit/supervisor/test/dispatch.test.mjs::a session in a worktree says where it works in each sync` |
| AC-8 | A call to `sync` that carries a `cwd` changes where the cockpit says the session works: on the session's page (Works in), in `session_get` and in `GET /sessions`. A call without one leaves it as it was. | `droost-cockpit/tests/SessionsTest.php::testSyncSaysWhereSessionWorks` |
| AC-9 | The diff sent for a ticket worked in a worktree is the whole change since the commit its branch began at, what the agent has committed and what it has not, and names that commit as its base. Without `--worktrees` the diff is, as before, the checkout's change against `HEAD`. | `droost-cockpit/supervisor/test/worktree.test.mjs::the diff of a ticket in a worktree is everything since its branch began` |
| AC-10 | A session in a worktree is told, whatever its first words are, that it works in a git worktree, the worktree's folder and branch and the checkout it belongs to, that it commits its work on that branch, and that it leaves the checkout's own files and branch alone. A session without a worktree is told none of this. | `droost-cockpit/supervisor/test/dispatch.test.mjs::a session in a worktree is told where it works and what to leave alone` |
| AC-11 | While a supervisor started without `--worktrees` runs in a checkout, a second one started there without `--worktrees` takes no ticket from the queue: its seat shows as blocked, with a reason that names the first one's seat and says to start both with `--worktrees`. Once the first has stopped, the second takes a ticket by itself. A supervisor started with `--worktrees` is not held back this way. | `droost-cockpit/supervisor/test/worktree.test.mjs::a second supervisor without worktrees in one checkout is blocked` |

## Test plan

**`droost-cockpit/supervisor/test/worktree.test.mjs`** (new), over real git
in a small checkout under the system's temporary folder, as
`workflow/test/support.mjs` makes one. What git ends up holding is the
criterion, so a faked git would prove nothing.

- AC-1, AC-2, AC-4: the folder, the branch and where it begins; the
  checkout's branch, commit, tracked files and `git status` before and
  after; a ticket started a second time in the same worktree; a branch without a worktree.
- AC-5: a plain folder at `.worktrees/<id>`, an id with a slash, and a
  checkout with no commit.
- AC-6: a command that writes its three variables to a file; `false`; the
  ticket started again after the command succeeded and after it failed. The fifteen minutes are
  tested with a shell handed in, as `dispatch.test.mjs` does for
  `--preflight`.
- AC-9: one committed change and one uncommitted change, read back from the
  diff the fake cockpit was sent, with its base.
- AC-11: two holders of one checkout, the first's process said to be alive
  and then gone.

**`droost-cockpit/supervisor/test/dispatch.test.mjs`**, with the scripted
`query` and the fake cockpit that are there:

- AC-1, AC-3: the `cwd` the Agent SDK is given, with and without worktrees.
- AC-5, AC-6: the call to `sync` that ends the session as `error`, its event, and the
  release of the ticket; the `query` is never called.
- AC-7: `cwd` in each call to `sync`, the event's line, and `break_glass`
  once the session is paused.
- AC-10: what is appended to the system prompt, with the project's first
  words and with `--prompt`.
- AC-6, refused as it starts: the script run with `--worktree-setup` and no
  `--worktrees` exits 2 before it looks for `claude` or the cockpit.

**`droost-cockpit/tests/SessionsTest.php`**, through the API and the page:

- AC-8: a session opened with one folder, a call to `sync` with another, then the
  session's page, `session_get` and `GET /sessions`; a call without `cwd`.

**By hand**, none of it a criterion. In a ddev project with the add-on and
two agent seats: "Tickets at once" set to 2, two ready tickets, and
`ddev cockpit-supervisor --worktrees` in two terminals, the second with
`--token-file` for the second seat. Two sessions, two worktrees, and each
session's page says its folder. Then, inside one worktree, `ddev describe`
and `ddev exec ls /var/www/html/.worktrees`: the README says what ddev
answers. This needs a signed-in `claude`; where there is none, the README's
words on ddev stay with what the Grounding found.

## Documentation

- `README.md`: under "Host an agent's session", `--worktrees` and `--worktree-setup`, what a worktree has and lacks, what holds and does not under ddev, how a second seat's supervisor is started, and how a person merges and removes a worktree; the "Tickets at once" row of the limits; the line in "What is not built", which becomes the four things left.
- `docs/design.md`: the decision on the three, why the worktree is the supervisor's and is files and a branch only; the row in "Dropped"; item 6 of "The owner's to decide" as decided.
- `docs/supervisor-api.md`: `cwd` in the body of `POST /sessions/{id}/sync`; under "What the supervisor does besides", the worktree, the base of the diff, and one supervisor for a checkout.

## Approach

Advice, not criteria.

- **`droost-cockpit/supervisor/lib/worktree.mjs`** (new) holds the git work.
  Placing a ticket: `git rev-parse --show-toplevel` and `--show-prefix` for
  the top and the subfolder; `git worktree list --porcelain` to know a
  worktree of this checkout; `git worktree add -b cockpit/<id> <dir> HEAD`,
  or `git worktree add <dir> cockpit/<id>` when the branch is there. It
  appends `/.worktrees/` to `<git-common-dir>/info/exclude` once. It never
  passes `--force`, `--relative-paths` or `lock`.
- **The commit a branch began at** is kept where it outlives the worktree:
  `git config branch.cockpit/<id>.cockpit-base <sha>`. Where there is none,
  `git merge-base HEAD <the checkout's HEAD>`.
- **That setup succeeded** is kept with the worktree, in its own git folder
  (`git rev-parse --git-dir` inside it), so a worktree made anew is set up
  anew.
- **Holding a checkout** is a file in `<git-common-dir>`,
  `cockpit-supervisor.lock`, with the process id, the host and the seat,
  made with the `wx` flag. One from this host whose process is gone is
  replaced. It is taken the first time the checkout is found fit, kept for the supervisor's
  life and removed as it exits. Keep it out of `checkout()`, whose tests
  hand in a git that answers `true` to every `rev-parse`: the loop's `fit`
  asks both. The reason names the file, for the day a killed supervisor's
  process id is in use again.
- **`lib/dispatch.mjs`** takes what the loop in `bin/supervisor.mjs` does
  for one ticket: place it, set it up, and either end the queue's session
  (`cockpit.sync(id, {status: 'error', events: […]})`, as the supervisor
  does with `stopped` for sessions an earlier one left open) or run a `SupervisedSession`; then the letting go
  that is at the loop's end today. That is what lets the tests drive it.
- **`lib/session.mjs`**: the constructor takes the worktree (folder, branch,
  base, checkout). `sync()` sends `cwd`. `sendDiff()` measures against the
  base. `stretch()` appends the worktree's note to `SUPERVISED_NOTE`. The
  line of AC-7 is an event of kind `result`. `break_glass` and the gate
  guard follow `cwd` already.
- **`bin/supervisor.mjs`**: the two options, checked beside `--mode` so the
  refusal comes before it looks for `claude`; the help. The request to the
  queue still sends the checkout as `session.cwd`. `--preflight` still runs
  in the checkout. `commands/host/cockpit-supervisor` lists the two options
  in its usage line.
- **`droost-cockpit/src/Domain/Sessions.php::sync`** takes `cwd`, cut to 500
  characters as `open()` does. The column is there: no migration.
- Nothing is relied on from an earlier ticket. TICKET-3 makes the session's
  page a member's: the test signs in as one.
- The version stays 0.4.0.

## Realized

**Why, beyond the diff.**

- The Approach's places held: nothing the seven tickets built since the plan
  touched the supervisor's loop, and `Sessions::sync` had no `cwd`. TICKET-3
  only meant the page test signs in as a member, as the Approach said.
- A `cwd` in a sync raises no event of its own. `SessionChanged` says a
  state changed, and where a session works is not a state in
  `docs/extending.md`'s sense. The supervisor's line that names the folder
  comes in the same sync and raises `lines`, which refreshes the session's
  page; the lists of sessions refresh as they did. A `cwd` that is empty or
  only spaces is ignored, as one that is missing.
- A ticket's id is refused also when it begins with a dot or a dash, holds
  `..` or ends `.lock`: git would refuse each as a branch, and `..` would put
  the folder outside `.worktrees/`. The criterion's refusal (anything but
  letters, digits, dots, dashes and underscores) holds as worded.
- `--worktree-setup` runs in the session's folder of the worktree (the
  subfolder `--dir` names), where `--preflight` runs in the checkout, so a
  `composer install` lands where the session works. `COCKPIT_WORKTREE` is the
  worktree's top folder. It runs asynchronously, in a process group of its
  own that is killed at fifteen minutes.
- The line of AC-7 is sent at the start of `run()`, so it is in the first
  sync with the first `cwd`. Its commit is the full hash.
- The checkout's lock is taken in `fitness()` in `lib/dispatch.mjs`, not in
  `checkout()`, so the tests that hand `checkout()` a git answering `true`
  are untouched, and the lock is let go of on `exit`. A supervisor killed
  with SIGKILL leaves its file; the next one on the same host replaces it
  because the process is gone, and one on another host is told the file's
  path.
- The diff in a worktree is `git diff <base>`: tracked files, committed and
  not. A new file the agent has not added is in neither diff, as before.
- The by-hand trial of the Test plan (two seats, two worktrees, `ddev
  describe` inside one) was not run: it needs a signed-in agent working two
  tickets. The README's words on ddev are what the Grounding found.

**What was built, and where.**

- `droost-cockpit/supervisor/lib/worktree.mjs` (new): `place()` makes or
  finds `.worktrees/<id>` on `cockpit/<id>` (`git worktree add`, never
  `--force`, `--relative-paths` or `lock`), writes `/.worktrees/` to
  `info/exclude` once, keeps the base as `branch.cockpit/<id>.cockpit-base`;
  `setUp()` runs `--worktree-setup` and keeps `cockpit-setup-done` in the
  worktree's git folder; `hold()` and `letGo()` keep
  `cockpit-supervisor.lock` in the checkout's git folder; `worktreeNote()` is
  what the session is told.
- `lib/dispatch.mjs`: `work()` is one ticket from placing to letting go;
  `fitness()` is the loop's look at the checkout, uncommitted changes not
  counting with worktrees, and the lock without.
- `lib/session.mjs`: a `worktree` option sets the session's folder, sends
  `cwd` in each sync, the `result` line, the diff against the base and the
  note appended to the system prompt.
- `bin/supervisor.mjs`: `--worktrees`, `--worktree-setup` (refused without
  `--worktrees` before `claude` or the cockpit is looked for), the help;
  `commands/host/cockpit-supervisor`'s usage line.
- `droost-cockpit/src/Domain/Sessions.php::sync` takes `cwd`, cut to 500
  characters. No migration.
- Tests: `supervisor/test/worktree.test.mjs` (new, real git in a temporary
  checkout), `supervisor/test/dispatch.test.mjs`,
  `tests/SessionsTest.php::testSyncSaysWhereSessionWorks`.
- Documents: `README.md` (*A worktree for each ticket*, the queue's look at
  the checkout, the "Tickets at once" row, four lines in "What is not
  built"), `docs/design.md` (the decision, the Dropped row, item 6),
  `docs/supervisor-api.md` (`cwd` in the sync, the worktree, the diff's base,
  one supervisor for a checkout).
- Follow-ups filed: TICKET-28 (a snapshot as a ticket starts), TICKET-29
  (files on a ticket), TICKET-30 (a site for each worktree under ddev),
  TICKET-31 (landing a ticket's worktree).

**How to check it.**

```bash
npm test --prefix droost-cockpit/supervisor
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter testSyncSaysWhereSessionWorks'
node droost-cockpit/supervisor/bin/supervisor.mjs --url=http://localhost --worktree-setup=true   # exits 2, says why
```

By hand: with "Tickets at once" at 2 and two agent seats, start
`ddev cockpit-supervisor --worktrees` twice, the second with
`--token-file=` for the second seat. Each session's page says *Works in*
`.worktrees/<ticket id>`, and `git worktree list` in the checkout shows both.
Without `--worktrees`, the second shows as blocked under Agents, naming the
first one's seat.
