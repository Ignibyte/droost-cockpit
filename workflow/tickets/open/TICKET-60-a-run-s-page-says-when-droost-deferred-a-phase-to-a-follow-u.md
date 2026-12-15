---
title: A run's page says when droost deferred a phase to a follow-up ticket
status: backlog
ticket_number: 60
type: bug
created: 2026-12-15
---

# TICKET-60: A run's page says when droost deferred a phase to a follow-up ticket

## Summary

A run's page says, in its own line for a phase, when droost deferred that phase to a follow-up ticket, and names the ticket.

## Why

In attempt 4 of TICKET-1's live run droost's test phase failed three times on playwright, its loops were spent, and droost recorded test as `deferred` and filed TICKET-2 in the cockpit as a follow-up. The run's page reads "test, attempt 3: failing playwright" and then "complete, attempt 1"; that test was deferred, and to which ticket, is only in the whole record of the `phase.attempted` and `follow_up.filed` events.

## Done when

- The run's page shows a deferred phase as deferred, with the follow-up ticket's id linked, from the run's events.
- A test over the real database feeds the events of a deferred phase and reads the page.
