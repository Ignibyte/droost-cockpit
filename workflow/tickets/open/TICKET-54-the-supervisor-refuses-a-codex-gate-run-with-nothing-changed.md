---
title: The supervisor refuses a Codex gate run with nothing changed
status: backlog
ticket_number: 54
type: feature
created: 2026-12-15
---

# TICKET-54: The supervisor refuses a Codex gate run with nothing changed

## Summary

The supervisor refuses a Codex agent's gate run (`droost workflow:run`) when nothing has changed since its last one, as it refuses a Claude Code agent's, through Codex's PreToolUse hook or its approvals.

## Why

The gate guard sees a Claude Code step before it runs, through the Agent SDK's hook. The supervisor sees a Codex command only once it has run, unless Codex asks for approval first, so a Codex agent can spend a workflow's attempts on runs that fail the same way, and a Codex session's page says so (TICKET-8, AC-10). Codex has a `PreToolUse` hook that can deny a shell command before it runs.

## Done when

- A Codex agent under the supervisor that runs a gate again with nothing changed is refused before the run, with the guard's words, and the refusal is a `guard` line in the session's events.
- The line on a Codex session's page that says the guard does not hold comes off.
