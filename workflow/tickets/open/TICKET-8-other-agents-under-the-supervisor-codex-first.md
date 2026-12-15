---
title: Other agents under the supervisor: Codex first
status: backlog
ticket_number: 8
type: feature
priority: 80
created: 2026-12-14
---

# TICKET-8: Other agents under the supervisor: Codex first

## Summary

The supervisor hosts a Codex session for a ticket as it hosts Claude Code's, with the agent's questions and approvals going to a person on the Questions page.

## Why

The supervisor hosts Claude Code, through the Agent SDK. Codex and the others go through the runner, which runs a command and cannot relay a question: an agent that asks one there waits for nobody.

## Done when

- A seat says which agent it hosts, and the supervisor starts that one.
- A question a Codex session asks reaches the Questions page, and the answer reaches the session.
- Pause, hand back, stop, the journal and the cost work for it, or the page says which do not and why.

## Notes

It waited on the live run (TICKET-1) for what that found about the supervisor. The run's findings are in `docs/live-run.md` and TICKET-34 to TICKET-45, and the plan needs none of their fixes, so it no longer waits (2026-12-15). How Codex lets a host answer for it is the thing to find out at plan.
