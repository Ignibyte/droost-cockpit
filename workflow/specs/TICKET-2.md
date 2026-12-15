# TICKET-2: The gates run on every push, and the add-on can be installed from where it is published

## Summary

The repository has no check: the gates run where someone remembers to run
them. This run builds the check and proves it on this machine. Nothing
leaves the machine.

**What is built.** A new command, `workflow/bin/workflow ci`, runs every
command the levers name under `gates` (today phpcs, phpstan, PHPUnit, the
supervisor's tests and the workflow's tests), whatever changed, and
`versions_agree`. It exits 1 when one of them does not pass.
`.github/workflows/ci.yml` starts this directory's own ddev project on
GitHub's runner, installs the packages, and runs that one command, on every
push and every pull request. The gates stay written once, in the levers:
the check and a run cannot drift apart, and no lever changes. A test keeps
what `install.yaml` copies tracked by git, since a published version will
carry only what git tracks.

**What is proven, and what is not.** Tests prove the command and the CI
file's shape. A clean clone on this machine, given only the CI file's
steps, proves that nothing the gates need is left untracked. That GitHub's
runner does the same is shown by the first push, which is not in this run.

**Publishing is left out, by the owner's decision of 2026-12-14** ("CI
only, don't publish yet"). The run adds no remote, pushes nothing, and
makes no tag and no release. The README keeps its install line and "until
it is published". The builder files one ticket for it, "The add-on is
published: a remote, a first push that is checked, a release, and the
README's install line". That ticket creates the repository, pushes `main`
and sees the check pass, pushes and deletes a branch that fails on purpose,
makes the release, and changes the README's install line. It holds the
three criteria taken out of this spec, word for word (under Approach), and
needs three answers from the owner before it is ready:

1. Where it is published, and whether anyone may read it. A public
   repository shows the whole history, with the author address the commits
   carry.
2. Whether the builder may publish, or the owner types the commands.
3. Which number the first release is.

Two things the ticket says are put right here. "A tagged version installs":
a tag is not enough, since `ddev add-on get <owner>/<repository>` takes the
latest GitHub *release* and says "no releases found" when there is none.
"Every gate the levers name": the levers name five commands and ten checks
of the workflow's own. The checks, apart from `versions_agree`, judge a
run's spec against its diff, and a runner has no run (`workflow/state` is
ignored by git). The check runs the five commands and `versions_agree`.

Left out, by name:

- Publishing: the remote, the push, the release, the README's install
  line, and seeing the check run on GitHub. The ticket above.
- The workflow's other checks on a push (the spec's shape, its grounding,
  criteria, documents).
- Installing the add-on into a new ddev project on every push (ddev's own
  way: bats, `ddev/github-action-add-on-test`).
- Holding a tag to the version the four places agree on.
- The `ddev-get` topic, which lists an add-on in ddev's registry.
- Branch protection, which is a setting of the owner's on GitHub.
- A matrix of PHP, MySQL, MariaDB or ddev versions; publishing the image to
  a registry; raising the version.

Follow-up tickets the builder files (`workflow/bin/workflow ticket new`),
the first being the one above:

- "The add-on is published: a remote, a first push that is checked, a
  release, and the README's install line."
- "The add-on is installed into a new ddev project on every push, from the
  checkout and from the latest release."
- "A tag that is not the version fails the check."
- "The contract test compares with droost/workflow under ddev too": it is
  skipped wherever PHPUnit runs in ddev's container, here and on a runner.

## Questions for the owner

None is open. Three were asked, and the owner answered on 2026-12-14:
"CI only, don't publish yet".

1. **Where is it published, and may anyone read it?** Not yet anywhere.
   The recommendation stands for the publishing ticket:
   `Ignibyte/droost-cockpit`, public. droost/workflow and droost/engine are
   public there. A private add-on asks every person who installs it for a
   GitHub token (`DDEV_GITHUB_TOKEN`, contents read), and a private
   repository's runner minutes are metered. Not `ddev-droost-cockpit`: that
   is the folder of the Drupal cockpit's add-on, which this one replaces,
   and this repository holds the application and the supervisor as well as
   the add-on. ddev's `ddev-` prefix is its template's advice;
   `ddev add-on get` takes any `<owner>/<repository>` with `install.yaml`
   at its root. Public shows the whole history, with the author address
   the commits carry.
2. **May the builder publish?** Not in this run. The question goes to the
   publishing ticket.
3. **Which number is the first release?** There is no release in this run.
   The question goes to the publishing ticket. No ticket raises the
   version, so the number then is the one the README names, unless the
   owner raises it first in a commit of their own.

## Decisions

- **Publishing is left out**, by the owner's decision of 2026-12-14. The
  run changes nothing outside this machine: no remote, no push, no tag, no
  release, and no `gh` call that changes anything.
- **ddev on the runner, and the levers' commands as they are written.**
  This directory is a ddev project, so a runner with ddev runs the same PHP
  8.4 image and the same MySQL 8.4 as a developer's machine, and the same
  `ddev exec …` lines. Turned down: PHP 8.4 and a MySQL service without
  ddev. It starts sooner, but the gates would be written a
  second time as plain commands, `.env.test` names the host `db`, and the
  PHP would be another build than the one the gates pass on here.
- **One command reads the levers; the CI file calls it.** `workflow ci` is
  the only place a push's gates are decided, and a test fails if the CI
  file writes a gate's command itself. Turned down: one step for each gate
  in the CI file (a gate added to the levers would not run on a push until
  someone remembered the file), and a shell script that both the levers and
  the CI file call (a person would have to change the levers between runs,
  and the levers would no longer say what a gate runs).
- **On a push, every command runs.** `when` is measured from the commit a
  run began at, and a push has none. A first push and a forced push have
  no earlier commit to compare with, and "skipped" on a push would read as
  green. The cost is the whole check for a push that changes only a
  document.
- **`versions_agree` runs on a push; the other checks do not.** It reads
  the checkout alone, and a version raised by hand in three places of four
  is exactly what no run sees.
- **Every push and every pull request.** The ticket says every push, so no
  branch is left out. A pull request from a branch of the repository is
  checked twice, once as a push; that is cheaper than a rule to explain.
- **The check asks for nothing.** Read access to the contents, no secret.
- **A failing gate does not stop the others.** One push shows everything
  that is wrong, and the log shows all of what a failing command printed
  (a run keeps the last 25 lines; a push has no terminal to scroll back
  in).
- **The clean clone stands in for the runner.** With no remote, the
  nearest proof that the CI file's steps are enough is a clone in another
  folder, started as a ddev project of its own, given those steps and
  nothing else. It finds a file the gates need and git does not track. It
  does not find what differs on GitHub's runner; the first push does.
- **The add-on is held by one test, not by an install on every push.**
  Installing from a release differs from installing from a folder in one
  way that can be tested here: a release holds only what git tracks. The
  test holds `install.yaml` to that, and to what the image's `Dockerfile`
  copies. A real install on every push builds the image each time, needs
  bats, which this machine does not have, and could name its test only as
  `manual` until a person adds its folder to the levers' `tests`. It is a
  ticket of its own.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Is there a check, a remote or a tag today? | None. `git remote -v` and `git tag` print nothing, there is no `.github` folder, and the README installs from a path | `none: runs-on` `README.md::until it is published` |
| Which gates do the levers name, and how are they written? | Five commands. Three are `ddev exec` lines for the web container; two run on the host with Node | `workflow/workflow.config.mjs::ddev exec 'cd droost-cockpit && vendor/bin/phpunit'` `workflow/workflow.config.mjs::npm test --prefix droost-cockpit/supervisor` |
| Can the gates be run today with no run open? | No. `gate` and `advance` are refused without a run, and there is no command that runs them all | `workflow/lib/engine.mjs::No run is open` `none: workflow/bin/workflow ci` |
| How does a gate decide it has nothing to judge? | From the files that differ from the commit the run began at. A push has no such commit | `workflow/lib/engine.mjs::nothing under` `workflow/lib/git.mjs::Every file that differs from the commit a run began at` |
| How much of a failing command's output is kept? | The last 25 lines | `workflow/lib/engine.mjs::slice(-25)` |
| Which check needs no run? | `versions_agree` reads the levers and the files alone. Every other check reads the run's spec or what the run changed | `workflow/lib/checks.mjs::versions_agree(ctx)` |
| Can a clean checkout start as a ddev project? | Yes. `.ddev/config.yaml` is tracked: PHP 8.4, MySQL 8.4, composer's root in `droost-cockpit` | `.ddev/config.yaml::composer_root: droost-cockpit` |
| What does PHPUnit need? | The database server at host `db` as root, which is ddev's. The suite makes `cockpit_test` itself and brings its schema up | `droost-cockpit/.env.test::mysql://root:root@db:3306/cockpit` `droost-cockpit/tests/CockpitTestCase.php::CREATE DATABASE IF NOT EXISTS` |
| What does PHPStan need beyond the packages? | The dev container's XML, which `composer install` writes through its `cache:clear` script | `droost-cockpit/phpstan.neon::var/cache/dev/Droost_Cockpit_KernelDevDebugContainer.xml` `droost-cockpit/composer.json::"cache:clear": "symfony-cmd"` |
| What do the supervisor's tests need? | Node 22 or later. Its lock file is tracked, and nothing installs its packages on a runner yet | `droost-cockpit/supervisor/package.json::"node": ">=22"` `droost-cockpit/supervisor/package-lock.json` `none: npm ci` |
| What do the workflow's tests need? | Node and git: each case makes a git checkout of its own in the temporary folder | `workflow/test/support.mjs::git(root, 'init', '-q', '-b', 'main')` |
| Does a PHPUnit test depend on something beside the checkout? | One compares the contract with a droost_workflow folder beside this one, and is skipped without it. In ddev's container that folder is never there, so it is skipped here and will be on the runner | `droost-cockpit/tests/ContractDocumentTest.php::droost_workflow is not checked out beside this project` |
| What does the add-on copy, and is all of it tracked? | 24 entries under `project_files`. `git ls-files` finds every one today. Nothing tests that | `install.yaml::project_files:` `none: bats` |
| What does the image need from what was copied? | The `Dockerfile` copies `.env`, `bin`, `config`, `docker`, `migrations`, `public`, `skills`, `src`, `templates` and three composer files. All are among `project_files` today | `droost-cockpit/Dockerfile::COPY skills skills` |
| What says an installed cockpit is up, and at which version? | `GET /health` answers `ok`, the cockpit's version and the migrations still pending | `droost-cockpit/src/Controller/HealthController.php::/health` |
| How does `ddev add-on get <owner>/<repository>` choose a version? | Read on 2026-12-14 in ddev's documentation (users/usage/commands, users/extend/using-add-ons) and its source (pkg/github/github.go): the release GitHub marks latest, "no releases found" when there is none; `--version` takes a tag, a branch or a commit; a private repository needs `DDEV_GITHUB_TOKEN` | `README.md::ddev add-on get /path/to/droost-cockpit` `install.yaml::ddev_version_constraint` |
| Where do the siblings live, and has the owner decided where this lives? | `git remote -v` in droost_workflow: `Ignibyte/droost-workflow`, public, its newest tags without `v`, no GitHub release, a `ci` workflow on pushes to main, tags and pull requests that runs without ddev. `gh` finds no `Ignibyte/droost-cockpit`. Where the cockpit lives is still on the owner's list | `docs/design.md::A repository of its own, as here, or beside` `none: Ignibyte/droost-cockpit` |
| Where is the version written? | Four places, which the levers name | `workflow/workflow.config.mjs::This is version` `droost-cockpit/src/Cockpit.php::const VERSION` |

## Acceptance criteria

AC-1 to AC-7 are proven by a test. AC-8 is done by hand on the builder's
machine. None needs a remote. Three more, which only a push to a published
repository can show, were taken out with the owner's decision and are kept
under Approach for the publishing ticket.

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | `workflow/bin/workflow ci` runs every command the levers name under `gates`, whatever has changed: a gate whose `when` paths saw no change is run, and none is recorded skipped | `workflow/test/ci.test.mjs::ci runs every gate whatever changed, and records none skipped` |
| AC-2 | `workflow ci` exits 0 when every gate passed. When a command fails or cannot be run it exits 1, names that gate with its verdict (`failed` or `did_not_run`), prints all of what the command printed, and still runs the gates after it | `workflow/test/ci.test.mjs::ci exits 1 on a gate that failed or did not run, prints all it printed, and runs the gates after it` |
| AC-3 | `workflow ci` holds the checkout to `versions_agree` as well: when the places the levers name do not say one version, it exits 1 and says which place says which number | `workflow/test/ci.test.mjs::ci exits 1 when the places the levers name do not say one version, and says which says which` |
| AC-4 | `workflow ci` needs no run and changes none: with no run open it runs and makes no state folder, and with a run open it leaves the run's state and the tickets exactly as they were | `workflow/test/ci.test.mjs::ci needs no run and makes no state folder` `workflow/test/ci.test.mjs::ci leaves an open run, its events, its relay and the tickets exactly as they were` |
| AC-5 | `.github/workflows/ci.yml` starts on a push to any branch or tag and on a pull request, and runs the gates by `workflow/bin/workflow ci` and nothing else: no command the levers name under `gates` is written in the file | `workflow/test/ci.test.mjs::the CI file starts on every push and pull request, and runs the gates by workflow ci alone` |
| AC-6 | The CI file asks GitHub for read access to the repository's contents and for no other permission, and names no secret | `workflow/test/ci.test.mjs::the CI file asks for read access to the contents alone, and names no secret` |
| AC-7 | A test fails when `install.yaml` lists a file or folder that git does not track, and when the cockpit's `Dockerfile` copies into the image something `install.yaml` does not bring to the project | `droost-cockpit/tests/AddOnTest.php::testAnEntryGitDoesNotTrackIsCaught` `droost-cockpit/tests/AddOnTest.php::testCopyingWhatTheAddOnDoesNotBringIsCaught` `droost-cockpit/tests/AddOnTest.php::testEveryEntryTheAddOnCopiesIsTrackedByGit` `droost-cockpit/tests/AddOnTest.php::testTheImageCopiesOnlyWhatTheAddOnBrings` |
| AC-8 | A fresh clone of the repository in another folder, given only the steps the CI file runs before the gates (ddev started, `ddev composer install`, `npm ci` for the supervisor), passes `workflow/bin/workflow ci`. This is done by hand on the builder's machine under another ddev project name, since no test can start a second ddev project | manual — no test can start a second ddev project. Done on 2026-12-15: a clone of this folder at f7e45bc in ~/tmp/droost-cockpit-clean with the run's files laid over it and committed there, `ddev config --project-name=droost-cockpit-clean`, `ddev start`, `ddev composer install --no-interaction`, `npm ci --prefix droost-cockpit/supervisor`, then `workflow/bin/workflow ci`: phpcs, phpstan, phpunit, supervisor_tests, workflow_tests and versions_agree (0.4.0 in 4 places) passed, "ci: no gate blocks (6 passed, 0 skipped)", exit 0, no workflow/state made. Run twice, at test and again with the documents and tickets laid over (phpunit 140s, then 109s); the project and the folder were then deleted |

## Test plan

- `workflow/test/ci.test.mjs` (new), over the small projects of
  `workflow/test/support.mjs`, whose two gates both have `when`:
  AC-1 (nothing changed, both gates run, neither skipped); AC-2 (a command
  that fails after printing forty lines, and one that does not exist: exit
  1, both named with their verdicts, all forty lines printed, the gate
  after them run; all passing: exit 0); AC-3 (two places that disagree);
  AC-4 (no run: no `workflow/state` afterwards; a run open at code:
  `run.json`, `events.jsonl` and the ticket files byte for byte the same).
- The same file, over the repository's real `.github/workflows/ci.yml` and
  real levers: AC-5 (the events it starts on, no filter of branches, tags
  or paths under `push`, the one command present, no gate's `run` text
  present) and AC-6 (`contents: read` is the whole of `permissions`, and
  the file holds no `secrets.`).
- No test calls the real `workflow ci`: it would start the suites from
  inside one of them.
- `droost-cockpit/tests/AddOnTest.php` (new): AC-7. It reads
  `install.yaml` and the `Dockerfile` from the checkout and asks git what
  it tracks; two more cases give it an entry git does not track and a
  `COPY` the add-on does not bring, and show that each is caught.
- By hand, AC-8: a clone under `~/tmp`, renamed as a ddev project, the CI
  file's steps typed in order, then the project and the folder deleted.
  Its Verified by is `manual`, with what `workflow ci` printed there.
- Nothing is checked on GitHub: the CI file has not run there when this
  run ends.

## Documentation

- `README.md`: under Develop, that `workflow/bin/workflow ci` runs every gate here and that `.github/workflows/ci.yml` runs it on every push once the repository is on GitHub. Under "What is not built", a line: the cockpit is not published, the add-on installs from a path, and the check has not run on GitHub. The install line and "until it is published" stay as they are.
- `workflow/README.md`: `workflow ci` under "Use it", and a part "On a push": what it runs, that `when` is not consulted, and which checks need a run and so do not run there.
- `docs/design.md`: why the gates on a push run under ddev through one command that reads the levers; and under "Where it lives" on the owner's list, that publishing was put off on 2026-12-14 and is a ticket.
- `AGENTS.md`: under "Running it", the one command that runs every gate.

## Approach

Nothing here rests on an earlier ticket's code. Tickets built before this
one may have added gates or tests; `workflow ci` reads whatever the levers
then say.

**Nothing leaves this machine.** The builder does not create a remote,
push, tag or make a release, and calls nothing of `gh` that changes
anything. The commands under "For the publishing ticket" below are that
ticket's: they are written here so that they are not looked up again, and
nobody types them in this run.

**The command.**

- `workflow/lib/engine.mjs`: a new exported function beside `gate`. It
  takes no run (not `mustBeOpen`) and calls neither `save` nor `emit`. It
  runs `runCommand` for each entry of `ctx.config.gates` with `when` set
  aside, then `checks.versions_agree({ root, config })`. `runCommand` keeps
  the last 25 lines as `detail`; this path needs the whole output.
- `workflow/lib/cli.mjs`: `case 'ci'`, a line in `HELP`, exit 0 or 1.
  Levers that do not load are already exit 2.
- The levers do not change. `versions_agree` is named in the code, not in
  the levers.

**The CI file.** Versions read on 2026-12-14: `actions/checkout` v7,
`actions/setup-node` v7, `ddev/github-action-setup-ddev` v1 (it installs
ddev, 1.25.6 today, and runs `ddev start` in the checkout).

```yaml
name: ci
on:
  push:
  pull_request:
permissions:
  contents: read
jobs:
  gates:
    runs-on: ubuntu-latest
    timeout-minutes: 30
    steps:
      - uses: actions/checkout@v7
      - uses: actions/setup-node@v7
        with:
          node-version: 22
      - uses: ddev/github-action-setup-ddev@v1
      - run: ddev composer install --no-interaction
      - run: npm ci --prefix droost-cockpit/supervisor
      - run: workflow/bin/workflow ci
```

- Node 22 is the floor the README and the supervisor promise; this machine
  has Node 26. Whether `node --test workflow/test/` and the supervisor's
  `node --test … test/` find their tests on Node 22 was not checked: Node
  22's documentation describes patterns and names no folder form. Nothing
  in this run shows it either, since the clone runs this machine's Node.
  The builder writes that into the publishing ticket: if the first push
  fails there, the runner takes the lowest Node on which both gates pass,
  and the floor the documents name is put right in a ticket of its own
  (the levers' commands are a person's to change between runs).
- No run is cancelled when a newer push arrives: every push is checked to
  its end.
- The supervisor's tests import no package today. `npm ci` is still a
  step, so that a test that does import one is not a surprise.

**The add-on's test.** `droost-cockpit/tests/AddOnTest.php`: the files
are at `dirname(__DIR__, 2)`; Symfony's Yaml reads `install.yaml`; git is
asked as `tests/Checkout.php` asks it. Only `COPY` lines without `--from`
count. phpcs, phpstan and PHPUnit then run on this run, as does PHPUnit
for `docs/`.

**The clone, AC-8.** Commit first (one sentence): a clone holds only what
is committed. The clone is of the folder on this machine; its `origin` is
that folder, and it is deleted when the check has been seen. Then:

```bash
mkdir -p ~/tmp && git clone . ~/tmp/droost-cockpit-clean && cd ~/tmp/droost-cockpit-clean
ddev config --project-name=droost-cockpit-clean && ddev start
ddev composer install --no-interaction
npm ci --prefix droost-cockpit/supervisor
workflow/bin/workflow ci
ddev delete -Oy droost-cockpit-clean && cd && rm -rf ~/tmp/droost-cockpit-clean
```

**For the publishing ticket.** The builder files it and writes this part
into it. None of it is typed in this run.

Its criteria, as they stood in this spec before the owner's decision:

- On GitHub, the push of `main` to the published repository starts the
  check, and the check passes with every gate `passed`. Only a real push
  shows this.
- On GitHub, a push of a commit that makes one gate fail, on a branch made
  for it and deleted afterwards, shows the check failed, and its log names
  the gate that failed. Only a real push shows this.
- In a new ddev project, the install command exactly as the README gives
  it, which names the published repository and no path, installs the
  release whose tag is the version the README names; after `ddev restart`,
  `/health` on the project's port 8787 answers ok with that version. Only
  the published release shows this.

Its commands, with the answers recommended under Questions:

```bash
gh repo create Ignibyte/droost-cockpit --public --source=. --remote=origin \
  --description "The Droost Cockpit: tickets, runs, specs and agents for the projects droost works on."
git push -u origin main
gh run watch                              # the check passes
git switch -c ci-proof                    # one commit that breaks one gate
git push origin ci-proof && gh run watch  # the check fails and names the gate
git push origin --delete ci-proof && git switch main && git branch -D ci-proof
gh release create <version> --target main --title <version> --notes "…"
```

- A release, not only a tag: the plain
  `ddev add-on get <owner>/<repository>` finds releases alone. The tag is
  the version with no `v`, as droost/workflow's newest tags are.
- The README's install line is written before the release is made, so the
  release holds the line it is installed by. "Until it is published" goes
  then, the path form stays as the way to install a checkout, and the `ci`
  badge heads the page as droost/workflow's does.
- The install, in a folder under `~/tmp`: `ddev config --project-type=php`,
  `ddev start`, the README's line, `ddev restart`, `ddev cockpit setup`,
  then `curl -s https://<project>.ddev.site:8787/health`. Afterwards
  `ddev delete -Oy <project>` and
  `docker volume rm droost-cockpit-db-<project> droost-cockpit-state-<project>`:
  the add-on's two volumes are its own, and `ddev delete` leaves them.

## Realized

**Why.** Publishing stays out, by the owner's decision of 2026-12-14:
nothing in this run left the machine, and the check has not run on
GitHub. `workflow ci` sets each gate's `when` aside rather than giving it
an empty list of changes, so a gate with no `when` and one with `when` run
alike. It keeps all of a failing command's lines, blank ones inside it
too, and drops only the blank ones at either end. It never relays, even
when `cockpit.env` names a cockpit: it writes no event, and a relay would
move the cursor of an open run, which AC-4 forbids; it says so in its last
line, which on GitHub's runner (no `cockpit.env`) reads that no cockpit is
named. The commit the spec asked for before the clone (AC-8) was not made,
since the builder does not commit: the clone was taken of this folder at
f7e45bc, the run's files were laid over it and committed in the clone, and
that is the tree the lead's commit will hold. The clone used this
machine's Node 26, not the CI file's Node 22.

**What.**

- `workflow/lib/engine.mjs`: `ci(ctx)`, beside `gate`. It takes no run,
  runs `runCommand` for every entry of `gates` with `when` set aside and
  the whole output kept, then `checks.versions_agree`. `runCommand` takes
  `{ whole }`; a run's gates still keep the last 25 lines.
- `workflow/lib/cli.mjs`: `workflow ci` and its line in `help`. It prints
  each gate's verdict, all of a failing command's output, one line naming
  the gates that block (or the count passed and skipped), and one line
  saying nothing is relayed; it exits 0 or 1.
- `.github/workflows/ci.yml`: on every push and pull request, read access
  to the contents alone, checkout, Node 22, ddev, `ddev composer install`,
  `npm ci` for the supervisor, then `workflow/bin/workflow ci`.
- `workflow/test/ci.test.mjs`: AC-1 to AC-6, over the small projects of
  `support.mjs` and over the real CI file and levers.
- `droost-cockpit/tests/AddOnTest.php`: AC-7, over the real `install.yaml`
  and `Dockerfile`, and over a checkout and a `Dockerfile` made to fail.
- `README.md`, `workflow/README.md` ("On a push"), `docs/design.md`,
  `AGENTS.md`.
- Tickets filed: TICKET-47 (publishing, with the three criteria taken out
  of this spec, the owner's three questions, the commands and the Node 22
  note), TICKET-48 (an install on every push), TICKET-49 (a tag that is
  not the version), TICKET-50 (the contract test under ddev).

**How to check it.**

```bash
workflow/bin/workflow ci                      # every gate, with no run; exit 0
node --test workflow/test/ci.test.mjs
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter AddOnTest'
```

AC-8 again: the commands under Approach, "The clone, AC-8", after the
commit.
