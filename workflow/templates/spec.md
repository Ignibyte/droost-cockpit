# TICKET-n: the ticket's title

## Summary

What is wanted and why, in a paragraph a person can say yes or no to. What
is deliberately left out.

## Grounding

What the plan looked up before it proposed anything: one row per lookup.
Evidence is checked. It is a `file`, a `file::words that file holds`, or a
`none: words` that nothing in the project holds. At least one row names a
file.

| Asked | Found | Evidence |
|---|---|---|
| where is … decided today? | … | `path/to/the/file.php::words it holds` |
| is there already a …? | nothing | `none: theWordsLookedFor` |

## Acceptance criteria

Each one observable: if nobody can say how it would be checked, rewrite it.
Their words are fixed once the plan is approved. `Verified by` is filled at
test: the test that proves the row (`file::method`), or `manual — why no
test can`, then what was seen, by whom and when. A manual cell that says it
was not seen fails: the criterion is not met.

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | When …, the cockpit … | |
| AC-2 | A … that … is refused, and says why | |

## Test plan

Which suites get which tests, and what is checked by hand in the browser.

## Documentation

The documents this changes and what changes in each, or `- none: why`.
Each named here must change before the run can end.

- `README.md`: the page's row in "The pages"; the line in "What is not built"
- `docs/design.md`: why it is built this way

<!-- At document, add a last section headed Realized: why it was built this
way (what the diff does not show), what was built and where, and how to
check it. -->
