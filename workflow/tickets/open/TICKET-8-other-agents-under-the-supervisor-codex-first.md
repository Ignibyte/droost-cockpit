---
title: Other agents under the supervisor: Codex first
status: backlog
ticket_number: 8
type: feature
priority: 80
waits_on: TICKET-1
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

Waits on the live run (TICKET-1): what that finds about the supervisor comes first. How Codex lets a host answer for it is the thing to find out at plan.
