# TICKET-46: The workflow refuses a run's end when a criterion's Verified by says it was not seen

## Summary

`criteria_verified` passes any Verified by cell that begins `manual —` and
has a word after it. On 2026-12-15 TICKET-1's first run ended with four
criteria marked `manual — not seen: …`, and the workflow called the run
complete and moved the ticket to review. A manual cell is meant to say what
a person saw. One that says nothing was seen is a criterion not met.

This run makes `criteria_verified` fail a manual cell whose words say it was
not seen, naming the criterion and the words. The run then stays at test, or
at document if the cell was changed after test, as it does for a criterion
with nothing that proves it. `workflow/README.md` and the spec template say
what a manual cell holds: why no test can, then what was seen, by whom and
when.

Left out, by name:

- Requiring a date or a name in every manual cell. The ticket asks the gate
  to refuse a cell that says it was not seen. A cell that gives a reason and
  no evidence still passes, as it does today. The README asks for the
  evidence, and a person reading the spec at review sees whether it is there.
- The specs of the tickets already done. They are history and no gate reads
  them again.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where is a manual cell judged today? | `criteria_verified` counts any `manual` followed by a separator and a word | `workflow/lib/checks.mjs::if (/^manual\s*[:—–-]\s*\S/i.test(row.verified)) {` |
| What does it say for a manual cell with no reason? | "manual needs its reason", naming the criterion | `workflow/lib/checks.mjs::manual needs its reason: manual — why no test can` |
| Which phases run `criteria_verified`? | test, and document again | `workflow/workflow.config.mjs::'criteria_as_approved', 'criteria_verified', 'tests_changed',` |
| What did TICKET-1's first run write? | criteria it did not see were marked `manual — not seen: <the fault>, <its ticket>`, and the run completed with four such cells | `docs/live-run.md::No run completed, so the move to review was not seen.` |
| What does the README say a manual cell holds? | only the reason no test can | `workflow/README.md::The report counts manual as manual.` |
| What does the spec template say? | the same | `workflow/templates/spec.md::test: the test that proves the row` |
| Where is the gate tested? | one test walks a run through test with a bare `manual`, then an honest one | `workflow/test/run.test.mjs::each criterion tied to a test or an honest manual` |
| How does a test set a Verified by cell? | `verify(root, id, by)` rewrites the row in the fixture's spec | `workflow/test/support.mjs::export function verify(root, id, by)` |
| Would any Verified by cell of the sixteen specs already done hold the words refused here (`not seen`, `unseen`, `never seen`, `not looked at`, `not verified`, `unverified`)? | no: searched every manual row of the specs; the one match is in TICKET-1 AC-11's criterion, not its Verified by | `none: manual — not looked at` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | At test, a criterion whose Verified by is `manual — not seen: <anything>` fails `criteria_verified`; its detail names the criterion and the words `not seen`, and the run stays at test | `workflow/test/run.test.mjs::manual — not seen: the page did not load, TICKET-9` |
| AC-2 | The same holds for a manual cell holding `not looked at`, `unverified`, `not verified`, `unseen` or `never seen`, in any case and anywhere after `manual —` | `workflow/test/run.test.mjs::manual — the browser was down, so Not Looked At`, `workflow/test/run.test.mjs::manual - never seen on a live cockpit` |
| AC-3 | A manual cell that says what was seen, with none of those words, still passes and is counted as manual in the gate's line, as before | `workflow/test/run.test.mjs::seen on 2026-12-15 by Chad, the page says hello` |
| AC-4 | At document, a Verified by changed after test to say it was not seen fails `criteria_verified` and the run does not end | `workflow/test/run.test.mjs::document does not end a run whose Verified by was changed after test to say it was not seen` |
| AC-5 | `workflow/README.md` says a manual cell holds why no test can, then what was seen, by whom and when, and that one saying it was not seen fails `criteria_verified`; `workflow/templates/spec.md` says the same in a line | manual — a document's words are read, not run. Read on 2026-12-15 by Claude: `workflow/README.md` under Verified by and in the `criteria_verified` row, and the Verified by line of `workflow/templates/spec.md`, each say a manual cell holds why no test can, then what was seen, by whom and when, and the README names the refused words |

## Test plan

`workflow/test/run.test.mjs`: the test that walks test with a bare `manual`
gets a `manual — not seen: …` step (AC-1) and one per other word, in another
case and later in the reason (AC-2), before the honest manual that passes
with "1 by a test, 1 manual" (AC-3). A new test takes a run to document,
changes a cell to `manual — not looked at`, and sees the run held (AC-4).
AC-5 is read in the two files.

## Documentation

- `workflow/README.md`: what a manual cell holds (why no test can, what was seen, by whom, when), and that one saying it was not seen fails; the `criteria_verified` row says so.
- `workflow/templates/spec.md`: the line on Verified by says the same.

## Decisions

- **The words anywhere after `manual —`, not only first.** A cell such as
  `manual — the browser was down, so not seen` says the same as one that
  begins with it. A cell that uses the words for something else ("the old
  error was not seen again") is refused too. The refusal names the words,
  so it is reworded in a moment, and that costs less than a run called
  complete that was not.
- **A short list of words.** These say outright that nothing was seen.
  Words such as `not tested` or `not run` are left out. A truthful reason
  for a manual cell often holds them ("no suite runs another Node").

## Questions for the owner

None. The owner made the ticket ready on 2026-12-15 by choosing it.

## Approach

1. In `criteria_verified`, after a manual cell is found to have a reason,
   look in the reason for the words. If any is there, fail it:
   `AC-n: manual says it was not seen ("not seen"): a criterion not seen is not met`.
2. The tests above.
3. The README paragraph and table row, and the template line.

## Realized

### Why

- **The words are looked for after `manual` and its separator, anywhere in
  the reason.** A cell that ends "so not looked at" says what one that
  begins with it says. The refusal quotes the words it found, so a cell
  that uses them for something else is reworded quickly.
- **A missing reason is still named first.** A bare `manual` gets "manual
  needs its reason" as before. The new refusal is only for a cell that has
  a reason, and the reason says nothing was seen.
- **The tests were seen to fail against the gate as it was.** With the
  previous `checks.mjs` put back for one run, both changed tests failed, and
  with the new one both pass.

### What

- `workflow/lib/checks.mjs`: `NOT_SEEN`, the six phrases; `criteria_verified`
  fails a manual cell that holds one, as `AC-n: manual says it was not seen
  ("<words>"): a criterion not seen is not met`.
- `workflow/test/run.test.mjs`: the test of test's gates refuses
  `manual — not seen: …` and each other phrase, in other cases and later in
  the reason, before an honest manual passes. A new test changes a cell
  after test and sees document hold the run.
- `workflow/README.md`: what a manual cell holds, the refused words, and
  the `criteria_verified` row.
- `workflow/templates/spec.md`: the Verified by line.

### How to check it

```bash
node --test workflow/test/*.test.mjs
```

In an open run at test, write `manual — not seen: why` in a criterion's
Verified by and run `workflow/bin/workflow advance`: `criteria_verified`
fails and names the criterion and "not seen".
