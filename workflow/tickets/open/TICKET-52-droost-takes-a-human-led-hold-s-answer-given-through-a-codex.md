---
title: droost takes a human-led hold's answer given through a Codex session
status: backlog
ticket_number: 52
type: feature
created: 2026-12-15
---

# TICKET-52: droost takes a human-led hold's answer given through a Codex session

## Summary

droost takes a human-led hold's answer when a person gives it through a Codex session's AskUserQuestion tool, as it takes one from Claude Code's dialog. This belongs to droost/workflow; it is filed here as TICKET-41 and TICKET-42 were.

## Why

droost takes a human's answer to a hold from Claude Code's own dialog or a person's terminal, and refuses one relayed by an agent. Under the supervisor a Codex session asks through a tool the supervisor gives it, so a hold in a run a Codex agent works is not released by a click on the Questions page, and the Codex session's page says so (TICKET-8, AC-10).

## Done when

- droost, run by a Codex agent under the supervisor, takes the answer a person gave on the Questions page to a human-led hold, and a hold answered so is released.
- The line on a Codex session's page that says a hold is not released by a click comes off, and the README says the hold is released for both agents.
