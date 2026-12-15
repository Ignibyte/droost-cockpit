---
title: A Codex session's cost is known in dollars from Codex's own estimate, where its sign-in gives one
status: backlog
ticket_number: 53
type: feature
created: 2026-12-15
---

# TICKET-53: A Codex session's cost is known in dollars from Codex's own estimate, where its sign-in gives one

## Summary

A Codex session's cost is known in dollars where Codex's own usage estimate gives one (`account/usage/read` with the thread's id, `estimatedUsageUsdMicros`), and is then counted against a project's limits as a Claude Code session's is.

## Why

Codex reports tokens, not dollars, with each turn, so TICKET-8 counts a Codex session's cost nowhere and the session's page and the Queue page say so. Codex's documentation names a dollar estimate for a thread only "when a thread was requested and its billing route is available"; it was not seen at plan. Until it is, a project with a limit on cost does not hold a Codex session to it.

## Done when

- Where Codex answers `account/usage/read` for the thread with an estimate in dollars, the supervisor sends it as the session's cost, and the day's cost and a session's limit count it.
- Where it does not, the session's page says the cost is not known, as now.
- A test against the stand-in app-server covers both.
