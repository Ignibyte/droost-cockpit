# TICKET-81: Version 0.5.0: the version's places say 0.5.0, ready for the owner to push and release

## Summary

The only release is 0.4.0, tagged on 2026-12-15, and `main` is 51 commits
past it and still says 0.4.0. The owner asked for the next one on
2026-12-23: "Cut 0.5.0". This run raises the version to 0.5.0 in every
place it is written, on the branch `release-0.5.0`, committed here and
pushed nowhere.

The places, seven lines in six files:

- the README's "This is version";
- `Cockpit::VERSION`, which `/health`, `cockpit status`, the MCP server
  and the runner all say;
- the supervisor's `package.json`;
- the two lines of its `package-lock.json` that repeat it;
- the line the supervisor says of itself in `bin/supervisor.mjs`;
- the version it gives Codex in `lib/codex.mjs`.

`versions_agree` reads four of them. The lock file and `codex.mjs` are read
by nothing, so each part gets a test that holds its places to one number:
one in the cockpit's suite, one in the supervisor's.

One thing in the README is wrong after the 51 commits and is put right:
its drawing says "57 tools", and the table below it and the code have 60.

Left out, by name:

- **Pushing the branch, the tag `0.5.0` and the release on GitHub.** They
  are the owner's. The run makes none of them.
- **The release's notes.** They are drafted outside the repository for the
  owner, as 0.4.0's were words given to `gh release create`.
- **The levers.** `versions` in `workflow/workflow.config.mjs` names four
  places and not the lock file or `codex.mjs`. The levers are not edited
  during a run; the two tests hold those places instead.
- **Lines that are history or an example.** `docs/live-run.md` (what ran
  on 2026-12-15), `docs/design.md` ("the first release is 0.4.0"), the
  README's and `workflow/README.md`'s "`0.4.0`, not `v0.4.0`", and the old
  specs and tickets keep their 0.4.0.
- **An install of 0.5.0 seen in a new ddev project.** `install.yml` does
  that on the push, from the checkout; from the release it can only be
  seen once the owner has made the release.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where does the cockpit hold its version? | one constant, 0.4.0 | `droost-cockpit/src/Cockpit.php::public const VERSION = '0.4.0';` |
| What says that constant to the outside? | `/health`, among others | `droost-cockpit/src/Controller/HealthController.php::'cockpit' => Cockpit::VERSION,` |
| Where does the README say the version? | one sentence | `README.md::This is version 0.4.0` |
| Where does the supervisor say it of itself? | a literal in the line it reports to the cockpit | `droost-cockpit/supervisor/bin/supervisor.mjs::supervisor: '0.4.0'` |
| Is it written anywhere `versions_agree` does not read? | in `codex.mjs`, given to Codex as the client's version | `droost-cockpit/supervisor/lib/codex.mjs::export const VERSION = '0.4.0';` |
| Does the supervisor's lock file repeat it? | twice, at its head and under `packages` | `droost-cockpit/supervisor/package-lock.json::"version": "0.4.0",` |
| Which places do the levers hold to one number? | four: the README, `Cockpit.php`, `package.json`, `supervisor.mjs` | `workflow/workflow.config.mjs::{ file: 'droost-cockpit/supervisor/bin/supervisor.mjs', match: /supervisor: '(\d+\.\d+\.\d+)'/ }` |
| How is a tag held to the version, and can one be checked before it exists? | `versions_agree` fails with "the tag is not the version"; `workflow ci --tag=<name>` names the tag | `workflow/lib/checks.mjs::return failed('the tag is not the version'` |
| Does a test of the cockpit name the version as a literal? | no: the tests compare with the constant | `droost-cockpit/tests/KernelTest.php::'cockpit' => Cockpit::VERSION` |
| Is there a test that holds the places to one number? | none in either suite | `none: VersionTest` |
| What does the install test expect of `/health`? | the version it reads from `Cockpit.php`, so it follows the constant | `tests/test.bats::health_checks "${version}"` |
| Which gates fail without a changed test? | `tests_changed`: the cockpit's and the supervisor's code each need a changed test | `workflow/workflow.config.mjs::name: 'the supervisor'` |
| How many tools does the README's drawing say, and how many are there? | 57 in the drawing; 60 names in the README's table, and 60 declared (51 in `CoreTools.php`, 1 for Jira, 4 for Pages, 4 for Research) | `README.md::57 tools, 5 prompts` |
| How does the README say an install is updated? | installing again, then `ddev restart` | `README.md::Installing it again updates the code and keeps the database` |
| Which lines say 0.4.0 as history or an example? | the first release in the design, and the tag example | `docs/design.md::the first release is 0.4.0` |
| Is a tag with a `v` written anywhere for 0.5.0? | no | `none: v0.5.0` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The README's "This is version", `Cockpit::VERSION`, the supervisor's `package.json` and the line `supervisor.mjs` says of itself all say 0.5.0, and `versions_agree` passes with "0.5.0 in 4 place(s)" | `droost-cockpit/tests/VersionTest.php::testTheReadmeAndTheSupervisorSayTheCockpitsVersion` |
| AC-2 | `workflow/bin/workflow ci --tag=0.5.0` reports `versions_agree` passed and names the tag 0.5.0; with `--tag=v0.5.0` it reports `versions_agree` failed, "the tag is not the version", with both numbers | manual — the tag is given on the command line, and no suite pushes one. Seen 2026-12-23 by Claude: `workflow/bin/workflow ci --tag=0.5.0` printed "passed versions_agree 0.5.0 in 4 place(s), and the tag 0.5.0"; `workflow/bin/workflow ci --tag=v0.5.0` printed "failed versions_agree the tag is not the version", "tag: v0.5.0", "version: 0.5.0" and exited 1 |
| AC-3 | The version `lib/codex.mjs` gives Codex and the two version lines at the head of the supervisor's `package-lock.json` say 0.5.0, and a test of the supervisor fails when `codex.mjs`, the lock file or `supervisor.mjs` says another number than `package.json` | `droost-cockpit/supervisor/test/version.test.mjs::the lock file says package.json's version in both its places` |
| AC-4 | A test of the cockpit fails when `Cockpit::VERSION` is not 0.5.0, or is not the number the README and the supervisor's `package.json` say; `/health` answers with that constant | `droost-cockpit/tests/VersionTest.php::testTheCockpitsVersionIsThisRelease` |
| AC-5 | The lines that are history or an example are as they were: `docs/live-run.md`, `docs/design.md`'s "the first release is 0.4.0", the README's "(`0.4.0`, not `v0.4.0`)" and `workflow/README.md` still say 0.4.0, and no spec or ticket but this one is changed | manual — that lines did not change is read in the diff. Read 2026-12-23 by Claude: `git diff main -- docs workflow/README.md` is empty; `README.md` line 1180 still says "(`0.4.0`, not `v0.4.0`)"; `git diff --name-only main` under `workflow/` names this spec and this ticket only |
| AC-6 | The README's drawing says 60 tools, the number of tools its table names | manual — a document's words are read. Read 2026-12-23 by Claude: the drawing at `README.md` line 31 says "60 tools, 5 prompts"; the table under "The MCP tools" names 60 tools, and the code declares 60 (51 in `CoreTools.php`, `jira_read`, four for Pages, four for Research) |
| AC-7 | The run pushes nothing and makes no tag and no release: `origin` has no branch `release-0.5.0`, and neither this checkout nor `origin` has a tag `0.5.0` | manual — what is on GitHub is not in the suites. Seen 2026-12-23 by Claude: `git ls-remote origin refs/heads/release-0.5.0 refs/tags/0.5.0` printed nothing, and `git tag` lists 0.4.0 only |

## Test plan

- The cockpit's suite: a new `droost-cockpit/tests/VersionTest.php`, with
  no database. `Cockpit::VERSION` is 0.5.0 and is the number the README's
  sentence and the supervisor's `package.json` say (AC-4, AC-1).
  `KernelTest` already holds `/health` to the constant.
- The supervisor's suite: a new `droost-cockpit/supervisor/test/version.test.mjs`.
  `package.json`'s version is the one `codex.mjs` exports, the one in the
  literal of `supervisor.mjs`, and both lines of the lock file (AC-3).
- By hand: `workflow ci --tag=0.5.0` and `--tag=v0.5.0`, reading the
  `versions_agree` line of each (AC-2); `git diff` for the lines that must
  not change (AC-5); the README's drawing against its table (AC-6);
  `git ls-remote origin` and `git tag` (AC-7).

## Documentation

- `README.md`: "This is version 0.5.0"; the drawing's count of tools, 60.

## Decisions

- **Each release edits its two tests.** The cockpit's test names 0.5.0 as
  a literal. A release that forgets a place fails a suite, and
  `tests_changed` is met by the change a release has to make anyway.
- **The supervisor's literal stays a literal.** `supervisor.mjs` could read
  `package.json`, but the levers find the version there by a pattern, and
  the levers are not this run's to change.
- **The tag is `0.5.0`, with no `v`**, as 0.4.0's is and as the check
  demands.

## Questions for the owner

1. **The gates after plan need this directory's ddev project, and it is
   paused.** phpcs, phpstan and PHPUnit run through `ddev exec`. The
   builder was told to start no ddev project, so after the plan is
   approved the run waits at code until the owner starts it (`ddev start`
   here) or says the builder may.
2. **Should `versions` in the levers name the lock file and `codex.mjs`
   too?** That is a change between runs, in a ticket of its own. This run
   holds them with tests.

## Approach

1. The seven lines to 0.5.0; the README's drawing to 60 tools.
2. `VersionTest.php` and `version.test.mjs`.
3. `workflow advance` through code, test and document; `workflow ci
   --tag=0.5.0` and `--tag=v0.5.0` read by hand.
4. Verified by, Realized. One commit on `release-0.5.0`. Nothing pushed.

## Realized

### Why

- **The cockpit's test reads the constant as a value.** Written as
  `assertSame('0.5.0', Cockpit::VERSION)`, PHPStan called the assertion
  always true and failed the check. It is true only until a release, so
  the test reads the constant through reflection.
- **The supervisor's tests are named in double quotes.** `criteria_verified`
  looks for a test's name as the file writes it, and a name with an
  escaped apostrophe is not the words the spec cites.
- **The two tests divide the places.** The cockpit's holds the number
  itself, the README and `package.json`; the supervisor's holds
  `codex.mjs`, the lock file and `supervisor.mjs` to `package.json`. A
  release changes one literal in a test, `VersionTest::RELEASE`, beside
  the seven lines.
- **The ddev project was started by the owner**, who also approved the
  plan (the spec's first question). The second question, whether the
  levers should name the lock file and `codex.mjs`, is still open.

### What

- 0.5.0 in `README.md`, `droost-cockpit/src/Cockpit.php`,
  `droost-cockpit/supervisor/package.json`, `package-lock.json` (two
  lines), `bin/supervisor.mjs` and `lib/codex.mjs`.
- `README.md`: the drawing says 60 tools.
- `droost-cockpit/tests/VersionTest.php` and
  `droost-cockpit/supervisor/test/version.test.mjs`, new.
- On the branch `release-0.5.0`, here only. Not pushed, not tagged, not
  released: those are the owner's.

### How to check it

```bash
workflow/bin/workflow ci --tag=0.5.0     # versions_agree: 0.5.0 in 4 place(s), and the tag 0.5.0
workflow/bin/workflow ci --tag=v0.5.0    # versions_agree: the tag is not the version
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter VersionTest'
npm test --prefix droost-cockpit/supervisor
```

Then, the owner's: push the branch and merge it, and on the commit of
`main` whose check passed, `gh release create 0.5.0 --target <commit>
--title 0.5.0 --notes-file <the notes>`.
