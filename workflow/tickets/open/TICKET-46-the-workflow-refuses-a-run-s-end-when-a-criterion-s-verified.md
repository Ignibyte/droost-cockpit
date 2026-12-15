---
title: The workflow refuses a run's end when a criterion's Verified by says it was not seen
status: in_progress
ticket_number: 46
type: chore
priority: 125
created: 2026-12-15
---

# TICKET-46: The workflow refuses a run's end when a criterion's Verified by says it was not seen

## Summary

`criteria_verified` passes a criterion whose Verified by cell begins
`manual —`, whatever follows. On 2026-12-15 TICKET-1's run ended with four
criteria marked `manual — not seen: …`, and the workflow called the run
complete and moved the ticket to review. A manual cell is meant to say what
a person saw; one that says nothing was seen is a criterion not met.

## Why

The gate's word is what "complete" means. A run that ends with criteria
unmet should stop at test and say so, as it does for a criterion with no
test, so that the person reading `workflow status` is not told a run
completed that did not.

## Done when

- A Verified by cell that is `manual —` followed by words saying it was not
  seen (at least `not seen`, `not looked at`, `unverified`) fails
  `criteria_verified`, naming the criterion.
- `workflow/README.md` says what a manual cell must hold: what was seen, by
  whom, when.
- The workflow's tests hold both.
