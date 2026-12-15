---
title: A supervisor with no session open says so when it is stopped, and exits at once
status: backlog
ticket_number: 40
type: bug
created: 2026-12-15
---

# TICKET-40: A supervisor with no session open says so when it is stopped, and exits at once

## Summary

A supervisor stopped with Ctrl-C while no session is open says that it is stopping, not that a session is being closed, and exits at once.

## Why

At the end of the live run the supervisor, holding no session, printed "Stopping: the session is being closed. Press Ctrl-C again to leave at once." and took about twenty seconds to exit, the length of its wait between looks.

## Done when

- Stopped with no session, it prints that it stops and exits within a second.
- A supervisor test.
