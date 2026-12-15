---
title: The supervisor ends a session only when the cockpit itself says it is gone, not on a 404 from ddev's router while the project restarts
status: backlog
ticket_number: 35
type: bug
created: 2026-12-15
---

# TICKET-35: The supervisor ends a session only when the cockpit itself says it is gone, not on a 404 from ddev's router while the project restarts

## Summary

The supervisor ends a session as gone only when the cockpit's own answer says so (its JSON error), and treats a 404 from something in front of the cockpit as a sync that failed, to be tried again.

## Why

In attempt 3 of the live run the agent ran `ddev start` in the running project, which recreated the web and cockpit containers. While ddev's router reloaded, a sync got a 404 with no body of the cockpit's, and `session.mjs` stops a session on any 401, 403, 404 or 409: "the cockpit ended this session: the cockpit answered 404". The session was stopped mid-command and the run was lost at code.

## Done when

- A sync that gets a 404 without the cockpit's error body keeps the session and tries again at the next sync; one with the cockpit's "no such session" still ends it.
- A supervisor test covers both.
