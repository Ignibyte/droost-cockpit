---
title: A plan's hold shows on the Questions page, and a person's yes there releases it
status: backlog
ticket_number: 32
type: feature
created: 2026-12-15
---

# TICKET-32: A plan's hold shows on the Questions page, and a person's yes there releases it

## Summary

A run of the workflow held at plan for a person's yes shows on the
cockpit's Questions page as waiting on that person, with the spec to read,
and a yes given there releases the hold as `workflow approve` does.

## Why

Today a hold is relayed only as an event in the run's list (TICKET-12). The
owner reads plans on the cockpit's pages, and has to go back to a terminal
to say yes. Shown as a question with nothing to take its answer, a yes on
the page would release nothing, so it was left out until the workflow can
take one.

## Done when

- A held plan is on the Questions page and the run shows as waiting.
- A person's yes there is taken by the workflow, recorded as theirs, and the
  run moves on; the cockpit marks the answer as taken only then.
- A yes typed with `workflow approve` closes the question on the page.
