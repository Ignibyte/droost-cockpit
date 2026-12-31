# TICKET-92: Version 0.6.0: the version's places say 0.6.0, ready to push and release

## Summary

The last release is 0.5.0, tagged on 2026-12-23, and `main` is 18 commits
past it (TICKET-82 to TICKET-90) and still says 0.5.0. The owner asked for
the next one on 2026-12-30: "lets push another release 0.6.0 upstream".
This run raises the version to 0.6.0 in every place it is written, on the
branch `release-0.6.0`, committed here and pushed nowhere.

The places, seven lines in six files, and the literal in a test:

- the README's "This is version";
- `Cockpit::VERSION`, which `/health`, `cockpit status`, the MCP server
  and the runner all say;
- the supervisor's `package.json`;
- the two lines of its `package-lock.json` that repeat it;
- the line the supervisor says of itself in `bin/supervisor.mjs`;
- the version it gives Codex in `lib/codex.mjs`;
- `RELEASE` in `droost-cockpit/tests/VersionTest.php`, the number the
  cockpit's test holds the constant to.

The supervisor's test, `supervisor/test/version.test.mjs`, holds
`codex.mjs`, the lock file and `supervisor.mjs` to `package.json` and names
no number, so a release that raised all of them to a wrong number would
pass it. It gets what the cockpit's test has: this release's number as a
literal, and a test that `package.json` says it. A release then changes
one literal in each of the two tests.

One line of the README is untrue after the 18 commits and is put right:
under "What is not built" it says an extension "cannot add a section to a
project's About page", and since TICKET-90 that page is the Skills page.
What else the README says of the work since 0.5.0 was read and is true:
its drawing says 53 tools, its table names 53, and the code declares 53
(47 in `CoreTools.php`, five for Pages, `jira_read`); it says five
prompts; it describes Pages as the one kind of writing and says there are
no scratchpad or research tools now; Activity is the lower part of Agents;
a project's limits are on its Settings page.

Left out, by name:

- **Pushing the branch, the tag `0.6.0` and the release on GitHub.** They
  follow the run, on the owner's word, and are not the run's. The run
  makes none of them.
- **The release's notes.** They are drafted outside the repository, as
  0.5.0's were words given to `gh release create`.
- **The levers.** `versions` in `workflow/workflow.config.mjs` names four
  places and not the lock file or `codex.mjs`. The levers are not edited
  during a run; the two tests hold those places.
- **Lines that are history or an example.** `docs/live-run.md` (what ran
  on 2026-12-15), `docs/design.md` ("the first release is 0.4.0"), the
  README's and `workflow/README.md`'s "`0.4.0`, not `v0.4.0`", and the old
  specs and tickets keep their numbers.
- **A comment in a test that names an old count.** `KernelTest.php` says
  "The cockpit's 59" above an assertion of 53. It is not the README and
  not a version; it is named in the questions below.
- **An install of 0.6.0 seen in a new ddev project.** `install.yml` does
  that on the push, from the checkout; from the release it can only be
  seen once the release is made.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where does the cockpit hold its version? | one constant, 0.5.0 | `droost-cockpit/src/Cockpit.php::public const VERSION = '0.5.0';` |
| What says that constant to the outside? | `/health`, among others | `droost-cockpit/src/Controller/HealthController.php::'cockpit' => Cockpit::VERSION,` |
| Where does the README say the version? | one sentence | `README.md::This is version 0.5.0` |
| Where does the supervisor's package say it? | `package.json` | `droost-cockpit/supervisor/package.json::"version": "0.5.0",` |
| Does the supervisor's lock file repeat it? | twice, at its head and under `packages` | `droost-cockpit/supervisor/package-lock.json::"version": "0.5.0",` |
| Where does the supervisor say it of itself? | a literal in the line it reports to the cockpit | `droost-cockpit/supervisor/bin/supervisor.mjs::supervisor: '0.5.0'` |
| Where is it given to Codex? | a constant in `codex.mjs` | `droost-cockpit/supervisor/lib/codex.mjs::export const VERSION = '0.5.0';` |
| Does a test of the cockpit name the release as a literal? | yes, since TICKET-81 | `droost-cockpit/tests/VersionTest.php::private const RELEASE = '0.5.0';` |
| Does the supervisor's test name a number? | no: it reads `package.json` and holds the other places to it | `droost-cockpit/supervisor/test/version.test.mjs::const version = JSON.parse(read('package.json')).version;` |
| What does the supervisor's suite ask of the number itself? | only its shape, three numbers: no literal for the release | `droost-cockpit/supervisor/test/version.test.mjs::test('package.json says a version of three numbers', () => {` |
| Which places do the levers hold to one number? | four: the README, `Cockpit.php`, `package.json`, `supervisor.mjs` | `workflow/workflow.config.mjs::{ file: 'droost-cockpit/supervisor/bin/supervisor.mjs', match: /supervisor: '(\d+\.\d+\.\d+)'/ }` |
| How is a tag held to the version? | `versions_agree` fails with "the tag is not the version" | `workflow/lib/checks.mjs::return failed('the tag is not the version'` |
| Which code needs a changed test of its own? | the supervisor's `lib/` and `bin/`, with a test under `supervisor/test/` | `workflow/workflow.config.mjs::source: ['droost-cockpit/supervisor/lib/', 'droost-cockpit/supervisor/bin/'],` |
| How many tools does the README's drawing say? | 53, the number its table names and the code declares | `README.md::53 tools, 5 prompts` |
| How many tools do the cockpit's tests count? | 53, with the stand-in extension's one and without `jira_read` | `droost-cockpit/tests/WrittenPageTest.php::self::assertCount(53, self::service(Tools::class)->definitions($this->manager('desk-two')));` |
| Does the README still write of a project's About page as one there is? | once, under "What is not built" | `README.md::It cannot add a section to a project's About page or a tab to a` |
| What is that page now? | Skills, at `/p/<project>/skills` | `README.md::a project's own, where About was in its bar, at` |
| Is there still a route for a project's About page? | no: `/p/{project}/skills`, and `/p/{project}` leads there | `none: /p/{project}/about` |
| Does the README still name scratchpad or research tools as ones there are? | no: it says there are none now | `README.md::There are none of those now` |
| Where does the README put Activity? | below the agents, on the Agents page | `README.md::the agents and the activity below them` |
| Which lines say an old number as history or an example? | the first release in the design, and the tag example | `docs/design.md::the first release is 0.4.0` |
| Is a tag with a `v` written anywhere for 0.6.0? | no | `none: v0.6.0` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The README's "This is version", `Cockpit::VERSION`, the supervisor's `package.json` and the line `supervisor.mjs` says of itself all say 0.6.0, and `versions_agree` passes with "0.6.0 in 4 place(s)" | `droost-cockpit/tests/VersionTest.php::testTheReadmeAndTheSupervisorSayTheCockpitsVersion` |
| AC-2 | `workflow/bin/workflow ci --tag=0.6.0` reports `versions_agree` passed and names the tag 0.6.0; with `--tag=v0.6.0` it reports `versions_agree` failed, "the tag is not the version", with both numbers | manual — the tag is given on the command line, and no suite pushes one. Seen 2026-12-30 by Claude: `workflow/bin/workflow ci --tag=0.6.0` printed "passed versions_agree 0.6.0 in 4 place(s), and the tag 0.6.0"; `workflow/bin/workflow ci --tag=v0.6.0` printed "failed versions_agree the tag is not the version", "tag: v0.6.0" and exited 1 |
| AC-3 | The version `lib/codex.mjs` gives Codex and the two version lines at the head of the supervisor's `package-lock.json` say 0.6.0, and the supervisor's test still fails when `codex.mjs`, the lock file or `supervisor.mjs` says another number than `package.json` | `droost-cockpit/supervisor/test/version.test.mjs::the lock file says package.json's version in both its places` |
| AC-4 | The cockpit's test names 0.6.0 as this release and fails when `Cockpit::VERSION` is not 0.6.0, or is not the number the README and the supervisor's `package.json` say | `droost-cockpit/tests/VersionTest.php::testTheCockpitsVersionIsThisRelease` |
| AC-5 | The supervisor's test names 0.6.0 as this release and fails when `package.json` says another number | `droost-cockpit/supervisor/test/version.test.mjs::package.json says this release's version` |
| AC-6 | The README's line under "What is not built" says an extension cannot add a section to a project's Skills page, and the README names no About page of a project as a page there is; the line in its table of pages that says where About was is as it was | manual — a document's words are read. Read 2026-12-30 by Claude: `README.md` line 1598 says "It cannot add a section to a project's Skills page or a tab to a"; a search of the README for "About" finds line 118 only, the Skills row's "where About was in its bar", and `git diff` shows that line unchanged |
| AC-7 | The README's drawing still says 53 tools and 5 prompts, the numbers its table and the code have | manual — a document's words are read. Read 2026-12-30 by Claude: the drawing at `README.md` line 31 says "53 tools, 5 prompts" and `git diff` does not touch it; the table under "The MCP tools" names 53 tools, the same 53 names the code declares (47 in `CoreTools.php`, five in `PageTools.php`, `jira_read`) |
| AC-8 | The lines that are history or an example are as they were: `docs/live-run.md`, `docs/design.md`'s "the first release is 0.4.0", the README's "(`0.4.0`, not `v0.4.0`)" and `workflow/README.md` still say 0.4.0, and no spec or ticket but this one is changed | manual — that lines did not change is read in the diff. Read 2026-12-30 by Claude: `git diff c2bbf20 -- docs workflow/README.md` is empty; `README.md` line 1364 still says "(`0.4.0`, not `v0.4.0`)"; `git status --short` under `workflow/` names this spec and this ticket only |
| AC-9 | The run pushes nothing and makes no tag and no release: `origin` has no branch `release-0.6.0`, and neither this checkout nor `origin` has a tag `0.6.0` | manual — what is on GitHub is not in the suites. Seen 2026-12-30 by Claude: `git ls-remote origin refs/heads/release-0.6.0 refs/tags/0.6.0` printed nothing, and `git tag` lists 0.4.0 and 0.5.0 only |

## Test plan

- The cockpit's suite: `droost-cockpit/tests/VersionTest.php`, changed in
  one literal, `RELEASE`, to 0.6.0. Its two tests then hold the constant
  to 0.6.0 and the README and `package.json` to the constant (AC-4,
  AC-1). No assertion is taken out or loosened.
- The supervisor's suite: `droost-cockpit/supervisor/test/version.test.mjs`
  gains a literal for this release and one test, that `package.json` says
  it (AC-5). Its four tests stay as they are (AC-3).
- By hand: `workflow ci --tag=0.6.0` and `--tag=v0.6.0`, reading the
  `versions_agree` line of each (AC-2); the README's line about an
  extension and a search of the README for "About" (AC-6); the drawing
  against the table and the code's count (AC-7); `git diff` for the lines
  that must not change (AC-8); `git ls-remote origin` and `git tag`
  (AC-9).

## Documentation

- `README.md`: "This is version 0.6.0"; under "What is not built", the
  page an extension cannot add a section to is the Skills page.

## Decisions

- **The supervisor's test names the release too.** `tests_changed` asks
  for a changed test of the supervisor when its `lib/` or `bin/` changes,
  and both do. The change is one that adds a check and takes none away:
  the number itself, as the cockpit's test has it.
- **Each release edits its two tests.** One literal in each, beside the
  seven lines.
- **The supervisor's literal in `supervisor.mjs` stays a literal.** The
  levers find the version there by a pattern, and the levers are not this
  run's to change.
- **The tag is `0.6.0`, with no `v`**, as 0.4.0's and 0.5.0's are and as
  the check demands.
- **The README's row for Skills keeps "where About was".** It is history:
  it says where the page is for a person who knew the old bar.

## Questions for the owner

1. **Should the comment in `KernelTest.php` that says "The cockpit's 59"
   be put right in this run?** The assertion under it counts 53 and is
   right; only the comment is old. It is left out unless the owner says
   otherwise.
2. **Should `versions` in the levers name the lock file and `codex.mjs`
   too?** Still open from TICKET-81. That is a change between runs, in a
   ticket of its own.
3. **TICKET-82 to TICKET-90 are in review, not done.** The release would
   hold them as they are on `main`. Moving them to done is the owner's
   word, before or after the release.

## Approach

1. The seven lines to 0.6.0; `RELEASE` in `VersionTest.php` to 0.6.0; the
   README's line about an extension to "Skills page".
2. `version.test.mjs`: the literal and its test.
3. `workflow advance` through code, test and document; `workflow ci
   --tag=0.6.0` and `--tag=v0.6.0` read by hand.
4. Verified by, Realized. One commit on `release-0.6.0`. Nothing pushed.

## Realized

### Why

- **The supervisor's test names the release now.** Its `lib/` and `bin/`
  change in a release, and `tests_changed` asks for a changed test of the
  supervisor. The test that was there named no number, so it gained one:
  `RELEASE`, and a test that `package.json` says it. The four tests it had
  are as they were.
- **A release changes one literal in each of two tests**, beside the seven
  lines: `VersionTest::RELEASE` in the cockpit's suite and `RELEASE` in
  `supervisor/test/version.test.mjs`.
- **The README's row for Skills keeps "where About was".** It says where
  the page is for a person who knew the old bar. Only the line that named
  an About page as one there is was changed.
- **The owner's answers to the three questions**: the old comment in
  `KernelTest.php` is left alone, the levers are left alone, and
  TICKET-82 to TICKET-90 are moved by the owner's word outside this run.

### What

- 0.6.0 in `README.md`, `droost-cockpit/src/Cockpit.php`,
  `droost-cockpit/supervisor/package.json`, `package-lock.json` (two
  lines), `bin/supervisor.mjs` and `lib/codex.mjs`.
- `droost-cockpit/tests/VersionTest.php`: `RELEASE` is 0.6.0.
- `droost-cockpit/supervisor/test/version.test.mjs`: `RELEASE`, and the
  test "package.json says this release's version".
- `README.md`, under "What is not built": an extension cannot add a
  section to a project's Skills page.
- On the branch `release-0.6.0`, here only. Not pushed, not tagged, not
  released by the run: those follow it, on the owner's word.

### How to check it

```bash
workflow/bin/workflow ci --tag=0.6.0     # versions_agree: 0.6.0 in 4 place(s), and the tag 0.6.0
workflow/bin/workflow ci --tag=v0.6.0    # versions_agree: the tag is not the version
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter VersionTest'
npm test --prefix droost-cockpit/supervisor
```

Then, on the owner's word: push the branch and merge it, and on the commit
of `main` whose check passed, `gh release create 0.6.0 --target <commit>
--title 0.6.0 --notes-file <the notes>`.
