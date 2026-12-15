---
title: droost workflow:run after a completed run opens a new run with no ticket and archives the completed one as reset (droost/workflow)
status: backlog
ticket_number: 57
type: bug
created: 2026-12-15
---

# TICKET-57: droost workflow:run after a completed run opens a new run with no ticket and archives the completed one as reset (droost/workflow)

## Summary

droost does not open a new run with no ticket when `workflow:run` is run after a run has completed, and archiving a completed run is not sent as `run.reset`. This belongs to droost/workflow; it is filed here because it showed in the cockpit during a live run.

## Why

In attempt 4 of TICKET-1's live run the agent ran `droost workflow:answer "Finish the run"; droost workflow:run` in one command. The answer completed the run; the `workflow:run` that followed archived it (event `run.reset`, seq 55) and opened `run-96241db865f2`, a run in plan with no spec and no ticket. The agent then asked on the Questions page to abandon it with `workflow:reset --force`, which a person allowed.

## Done when

- `droost workflow:run` with no open run and no `--ticket` after a completed run says the run is complete and opens nothing, or asks for a ticket.
- Archiving a completed run sends no `run.reset`, or one that says the run had completed.
