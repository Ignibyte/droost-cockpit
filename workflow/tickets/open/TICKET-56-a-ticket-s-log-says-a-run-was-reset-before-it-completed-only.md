---
title: A ticket's log says a run was reset before it completed only when it had not completed
status: backlog
ticket_number: 56
type: bug
created: 2026-12-15
---

# TICKET-56: A ticket's log says a run was reset before it completed only when it had not completed

## Summary

When droost archives a run that has already completed, the cockpit says so as it is, and does not write on the ticket that the run was reset before it completed. Found in attempt 4 of TICKET-1's live run.

## Why

In attempt 4, `run-46d93e1eccae` completed at 15:02:14 UTC and moved TICKET-1 to review. In the same second droost sent a `run.reset` for it (the agent's next `workflow:run` archived the completed run to open a new one), and `Runs` wrote "run run-46d93e1eccae was reset before it completed." on the ticket (`droost-cockpit/src/Domain/Runs.php`, the `run.reset` case). The run's own page still says Completed; the ticket's log says the opposite.

## Done when

- A `run.reset` for a run the cockpit holds as completed writes no "before it completed" note, and leaves the run completed and the ticket where it is.
- A test over the real database sends `run.completed` then `run.reset` for one run and reads the ticket's log.
