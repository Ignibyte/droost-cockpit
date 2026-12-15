---
title: An agent seat's blocked state clears once its supervisor's next look finds the checkout fit and it takes a ticket
status: backlog
ticket_number: 38
type: bug
created: 2026-12-15
---

# TICKET-38: An agent seat's blocked state clears once its supervisor's next look finds the checkout fit and it takes a ticket

## Summary

When a supervisor that was blocked looks again, finds its checkout fit and takes a ticket, its seat is no longer shown as blocked.

## Why

In the live run the supervisor was blocked once (not a git checkout, AC-1). For the next twenty minutes, while three sessions ran in that seat, the Agents page and the ticket's page still said "Blocked needs you" with that reason.

## Done when

- A seat blocked by its supervisor's check shows its new state once the supervisor takes a ticket or reports itself idle.
- A test covers the change of state.
