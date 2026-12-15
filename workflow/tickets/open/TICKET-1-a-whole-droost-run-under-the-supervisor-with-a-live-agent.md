---
title: A whole droost run under the supervisor, with a live agent
status: backlog
ticket_number: 1
type: task
priority: 10
created: 2026-12-14
---

# TICKET-1: A whole droost run under the supervisor, with a live agent

## Summary

Take one real ticket through droost's phases to review under `ddev cockpit-supervisor`, with a live Claude Code session, in a project that has droost and the cockpit installed.

## Why

0.3.0 and 0.4.0 built the queue, readiness, the watch for stuck sessions, answers on record and the person's agent keeping watch. All of it has run under tests and on pages. One live session was run through the supervisor, with a question and an approval answered on the Questions page; a full ticket to review has not been. Until it has, nobody knows what breaks when the parts meet a real agent, and every later ticket builds on parts not yet seen working together.

## Done when

- A ready ticket is given to the agent seat by the queue, and its session opens with the project's first words.
- The run's events reach the cockpit and the Runs page shows each phase and each gate as it happens.
- A question the agent asks is answered on the Questions page and the answer reaches the session.
- The ticket ends in review, with its diff on its page.
- Everything that went wrong on the way is written down, and each is filed as a ticket here.

## Notes

This is mostly finding out, not building: the spec's criteria are what was seen, and what it files is its real product. It needs a project to run in (droost-cms-latest and droost-dev are beside this one).
