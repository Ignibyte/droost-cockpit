---
title: The supervisor gives the session it hosts the address and token droost needs to reach the cockpit
status: backlog
ticket_number: 34
type: bug
created: 2026-12-15
---

# TICKET-34: The supervisor gives the session it hosts the address and token droost needs to reach the cockpit

## Summary

`ddev cockpit-supervisor` passes `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN` to the Claude Code session it hosts, so droost run by the agent on the host reaches the cockpit.

## Why

The add-on sets both variables in the web container only, and the supervisor hosts the session on the host. In the live run of 2026-12-15 (docs/live-run.md) the agent's first command, `tools/droost/vendor/bin/droost workflow:run --ticket=TICKET-1`, failed with "the environment variable DROOST_COCKPIT_URL (work_item.cockpit.url_env) is not set". The agent then ran droost in the web container, where ddev's Mutagen sync leaves out `.git` (TICKET-41), and the run could not pass its code gate. Exporting the two variables in the shell that started the supervisor was the way round.

## Done when

- `commands/host/cockpit-supervisor` puts the cockpit's address (the plain-HTTP port the supervisor already uses) and the agent seat's token from `seat.env` into the session's environment, and the token is not written to the supervisor's output or the cockpit.
- A supervisor test shows a session started with those two variables.
- README's "Host an agent's session" says droost run by the agent on the host reaches the cockpit.
