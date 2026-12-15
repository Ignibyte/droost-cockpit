# TICKET-37: A run's page names as failing only the gates droost failed, not those that were off, labelled or waived

## Summary

A run's page, the Runs list, the Dashboard's runs, the seat's overview and
the `runs` tool name as failing only the gates whose verdict stops a phase.
Of droost's eight verdicts those are `failed`, `error-tool-missing` and
`error-tool-failed`; of this repository's workflow's four, `failed` and
`did_not_run`. A gate that is `off`, `waived`, `reported`,
`skipped-no-site` or `skipped`, or that passed (labelled or not), is not
named. Today `Runs::failing()` leaves out only `passed` and `skipped`, so the
live run of 2026-12-15 read "code, attempt 1: failing phpcs, phpstan,
eslint, stylelint, prettier, phpunit, mutation, coverage" where droost said
two gates could not run, one passed and six were off.

The attempt's line in the run's events says the rest truly too: it names the
failing gates and counts the others by their verdict, as droost's own
summary line does, and it says "every gate passed" only when every gate
passed. The live run's attempt reads "code, attempt 1: failing phpcs,
phpstan; 1 passed, 6 off".

Two things in the ticket are not quite so. `labelled` is not a verdict: it
is a flag on a `passed` gate that examined nothing, and the cockpit already
leaves it out of the failing gates. And an `off` or `waived` gate does not
"read as passed": droost keeps those apart from a pass on purpose, so the
page reads them as not failing and counts them as `off` or `waived`.

Left out: showing every gate's verdict on the run's page outside its whole
record (the record already holds them), droost's wording for each verdict
("tool missing", "could not run") on the page, the `blocked` checks of a
`phase.attempted` payload, and correcting the failing gates already stored
for runs that have ended.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where is a gate decided to be failing? | `Runs::failing()` skips `passed`, `skipped` and an empty status and names every other, `off` included | `droost-cockpit/src/Domain/Runs.php::['passed', 'skipped', '']` |
| When is it decided? | on each `phase.attempted`, and stored on the run until the next attempt | `droost-cockpit/src/Domain/Runs.php::$run->failing = self::failing(` |
| Where is the attempt's line made? | `Runs::summary()`, from the same list, at reading, so a stored event reads by today's rule | `droost-cockpit/src/Domain/Runs.php::'failing ' . implode(', ', array_column($failing, 'gate'))` |
| Is the line made when the page is read, not when the event came? | yes: the line is built from the stored payload each time | `droost-cockpit/src/Domain/Runs.php::return self::summary($event->type, $event->payload);` |
| What did the live run's page say? | eight gates failing where phpcs and phpstan could not run, house_rules passed and six were off | `docs/live-run.md::house_rules passed, and the other six were off by the level` |
| What are droost's verdicts? | eight, in `../droost_workflow/src/Gate/GateStatus.php` (the same in droost/workflow 1.3.2 the live run used): passed, failed, reported, skipped-no-site, error-tool-missing, error-tool-failed, off, waived; `blocksAdvance()` is true for failed and the two errors only. Nothing in this repository outside workflow/ names them | `none: error-tool-missing` |
| What is `labelled`? | a boolean beside `status` on a passed gate that examined nothing; droost's tally counts it apart and its summary line calls it "passed measuring nothing" | `none: passed measuring nothing` |
| What does this repository's workflow write? | `droost.run-event/1` with each gate's verdict as its status: passed, failed, did_not_run, skipped; failed and did_not_run block | `workflow/lib/engine.mjs::const BLOCKS = ['failed', 'did_not_run'];` |
| How does the workflow's report reach the cockpit? | each gate as gate, status and summary, with no labelled flag | `workflow/lib/engine.mjs::gates: report.gates.map(({ gate, verdict, why }) => ({ gate, status: verdict, summary: why ?? '' }))` |
| Where does the run's page show the failing gates? | a "Failing now" card, for a running or waiting run | `droost-cockpit/templates/run/show.html.twig::Failing now` |
| Where else? | the Runs list and a ticket's runs (a badge per gate), the Dashboard's runs (a count) | `droost-cockpit/templates/panel/runs.html.twig::failing</span>` |
| What else reads the list? | the seat's health says "Gates keep failing" at a third attempt with any failing gate | `droost-cockpit/src/Web/Check/RunsCheck.php::Gates keep failing` |
| And the tools? | the seat's overview and the `runs` tool give `failing` from the stored run | `droost-cockpit/src/Cockpit.php::'failing',` |
| What does a test promise today? | an attempt with phpcs passed, phpunit passed and playwright skipped reads "every gate passed" | `droost-cockpit/tests/RunsTest.php::code, attempt 2: every gate passed` |
| Is there a recorded droost attempt in the tests? | only the workflow's, with failed and passed | `droost-cockpit/tests/fixtures/workflow-run.jsonl::"tally":{"failed":3,"passed":1}` |
| Where is the list stored? | a JSON column on the run | `droost-cockpit/src/Entity/Run.php::public array $failing = [];` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | Given the live run's recorded attempt (phpcs and phpstan `error-tool-missing`, house_rules `passed`, eslint, stylelint, prettier, phpunit, mutation and coverage `off`), the run's failing gates are phpcs and phpstan only, each with its verdict and summary, and the run's page's "Failing now" names those two and no other gate | `droost-cockpit/tests/RunsTest.php::testTheLiveRunsAttemptFailsOnlyTheGatesThatCouldNotRun` |
| AC-2 | That attempt's line in the run's events, on the run's page and in the `runs` tool, reads `code, attempt 1: failing phpcs, phpstan; 1 passed, 6 off` | `droost-cockpit/tests/RunsTest.php::testTheLiveRunsAttemptFailsOnlyTheGatesThatCouldNotRun` |
| AC-3 | Of droost's verdicts, a gate that is `failed`, `error-tool-missing` or `error-tool-failed` is named as failing, and one that is `passed` (labelled or not), `off`, `waived`, `reported` or `skipped-no-site` is not; of the workflow's, `failed` and `did_not_run` are named and `passed` and `skipped` are not | `droost-cockpit/tests/RunsTest.php::testOnlyTheVerdictsThatStopThePhaseAreFailing` |
| AC-4 | A gate whose verdict is none of those ten words is named as failing, with its own word as its status | `droost-cockpit/tests/RunsTest.php::testAnUnknownVerdictIsFailing` |
| AC-5 | An attempt in which no gate is failing reads `every gate passed` only when every gate's verdict is `passed` and none is labelled; otherwise it reads `no gate failed;` and the counts, as in `code, attempt 2: no gate failed; 2 passed, 1 skipped`. The counts come in this order: passed, passed measuring nothing (a labelled pass), reported, waived, skipped, skipped-no-site, off | `droost-cockpit/tests/RunsTest.php::testAnAttemptsLineCountsTheGatesThatDidNotFail`, `droost-cockpit/tests/RunsTest.php::testRunShowsTheGatesFailingNow` |
| AC-6 | An attempt whose report holds no gate reads `no gates` after its phase and attempt, as in `plan, attempt 1: no gates` | `droost-cockpit/tests/RunsTest.php::testAnAttemptsLineCountsTheGatesThatDidNotFail` |
| AC-7 | A running run whose latest attempt has only gates that are off, waived, reported or passed shows no failing badge on the Runs list or the Dashboard, has an empty `failing` in the `runs` tool and the seat's overview, and at its third such attempt the seat's health does not say "Gates keep failing" | `droost-cockpit/tests/RunsTest.php::testRunWhoseGatesDidNotFailShowsAsFailingNowhere` |

## Test plan

- `droost-cockpit/tests/RunsTest.php`: AC-1 and AC-2 over a fixture made
  from the live run's record; AC-3 with one attempt per verdict family (one
  droost report holding all eight verdicts and a labelled pass, one workflow
  report holding its four); AC-4 with a made-up verdict; AC-5 and AC-6
  through the events' lines. The existing
  `testRunShowsTheGatesFailingNow` changes its second line to
  `code, attempt 2: no gate failed; 2 passed, 1 skipped`, as AC-5 says.
- `droost-cockpit/tests/PagesTest.php` (or a controller test beside it):
  the run's page for AC-1, the Runs list and Dashboard for AC-7.
- A test over `RunsCheck` and the `runs` tool and the seat's overview for
  AC-7, where the existing tests of those live.
- By hand: the development cockpit's run page for a run relayed from this
  repository's workflow, whose skipped gates read as counts and not as
  failing.

## Documentation

- `README.md`: the Runs row in "The pages" says which verdicts are failing
  and that the attempt's line counts the others.
- `docs/design.md`: a decision on what the cockpit counts as failing, the
  fail-closed reading of an unknown verdict, and the line that counts the
  rest.

## Decisions

- **Failing is any verdict not on a list of those known not to fail**:
  `passed`, `off`, `waived`, `reported`, `skipped-no-site`, `skipped`. An
  unknown verdict is named, with its word. Turned down: a list of the
  failing words, under which a blocking verdict added by a later droost
  would read as fine, which is the mistake droost's own `GateStatus` exists
  to prevent. A new verdict that does not block shows as failing until the
  list learns it, which is the safe side.
- **The cockpit reads each gate's status, not the report's `tally` or
  `advance`.** The workflow's report has no labelled flag and its tally is
  its own; `advance` is the phase's, not a gate's. One rule reads both
  writers.
- **The line counts what is not failing, by verdict, like droost's
  `summaryLine()`**, and does not name each such gate: six `off` gates are
  one count, and the whole record holds the names. "Every gate passed" is
  kept for the case that is true, so existing runs that passed read as they
  did.
- **A labelled pass is not failing, and is counted as "passed measuring
  nothing"**, droost's own words for it.
- **No migration.** The lines are made at reading, so every stored event
  reads rightly at once. The stored list is replaced at a run's next
  attempt, and the pages and the health check show it only for a running
  or waiting run, so a stale list lasts at most until that run's next
  attempt. Turned down: a migration re-reading each run's last attempt, for
  the few runs that are under way at the upgrade.

## Questions for the owner

1. Should a verdict the cockpit does not know be named as failing?
   Recommended: yes. Hiding it would read as a pass; naming it shows the
   word, and a person can tell it is new. The spec is written so.

## Approach

- `droost-cockpit/src/Domain/Runs.php`: a constant of the verdicts that are
  not failing; `failing()` names every gate whose status is not on it, and
  still leaves out a gate row with no status, as today. `summary()` for
  `phase.attempted` builds its line from the gates: the failing names, then
  the counts in AC-5's order, a gate with `labelled: true` and status
  `passed` counted as "passed measuring nothing"; "every gate passed" when
  every gate is passed and none labelled; "no gates" for an empty list.
- Nothing else changes: the pages, the health check, the overview and the
  `runs` tool all read `Run::$failing` or `Runs::line()`. No template,
  entity or migration changes.
- The fixture: from the live run's
  `~/Projects/contrib/droost/droost-live-run/droost/droost-workflow/events.jsonl`,
  the `phase.attempted` of `run-72cb055f19f8` at `code` attempt 1, kept as
  `droost-cockpit/tests/fixtures/droost-attempt.json` with the payload's
  `phase`, `attempt`, `outcome`, `blocked` and its report's `phase`,
  `advance`, `tally` and each gate's `gate`, `status`, `summary` and
  `labelled`; any path on the owner's machine in a summary is cut to the
  part under the project.
- Relies on TICKET-12 for the workflow writing `droost.run-event/1` and on
  TICKET-1's record of the live run; nothing from TICKET-35 or TICKET-36.

## Realized

**Why.** A gate is failing when its verdict is not on `Runs::NOT_FAILING`
(`passed`, `reported`, `waived`, `skipped`, `skipped-no-site`, `off`), so a
verdict the cockpit does not know is named, with its word, as the owner
chose. A gate row with no status is still left out, and counted nowhere. The
spec named only the second line of `testRunShowsTheGatesFailingNow` as
changing; its first line changes too, to `code, attempt 1: failing phpunit;
1 passed, 1 skipped`, since AC-2's form (the failing names, then the counts)
holds for every attempt with a failing gate. `RunsCheck` speaks from its
`ATTEMPTS` (4) attempts, not from a third, so AC-7's test reads the seat's
health at the third attempt, at the fourth and at the fifth, after four
attempts that failed a gate and did make it speak, so that the test would
fail if the old rule came back.

**What.**

- `droost-cockpit/src/Domain/Runs.php`: `NOT_FAILING`; `failing()` names
  every gate whose status is not on it; `outcome()` makes the attempt's
  line: the failing names, then the counts in AC-5's order, `every gate
  passed` only when every gate passed unlabelled, `no gates` for none.
  Nothing else changed: the pages, `RunsCheck`, the overview and the tools
  read `Run::$failing` or `Runs::line()`.
- `droost-cockpit/tests/fixtures/droost-attempt.json`: the live run's
  `phase.attempted` at code, attempt 1 (`run-72cb055f19f8`), with each
  gate's gate, status, summary and labelled, and the owner's machine's path
  cut from the summaries.
- `droost-cockpit/tests/RunsTest.php`: five new tests, and the changed
  lines of `testRunShowsTheGatesFailingNow`.
- `README.md`'s Runs row and a dated decision in `docs/design.md`.

**How to check it.**

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter RunsTest'
```

On `https://droost-cockpit.ddev.site`, the `droost-cockpit` project's run of
this ticket (`run-17fe78fb3500`) reads `test, attempt 1: failing
criteria_verified; 5 passed, 2 skipped`: the workflow's skipped gates are
counted, not failing. The live attempt posted to a run of harbour showed
"Failing now" with phpcs and phpstan only, the line `code, attempt 1:
failing phpcs, phpstan; 1 passed, 6 off`, two badges on the Runs list and "2
failing" on the Dashboard; a second attempt with every gate off, waived or
passed showed no "Failing now", no badge and `no gate failed; 1 passed, 1
waived, 7 off`. That run was removed after.
