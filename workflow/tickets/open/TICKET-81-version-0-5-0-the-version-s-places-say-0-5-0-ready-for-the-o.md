---
title: Version 0.5.0: the version's places say 0.5.0, ready for the owner to push and release
status: in_progress
ticket_number: 81
type: task
created: 2026-12-23
---

# TICKET-81: Version 0.5.0: the version's places say 0.5.0, ready for the owner to push and release

## Summary

The version is raised from 0.4.0 to 0.5.0 in every place it is written: the
README's "This is version", `Cockpit::VERSION`, the supervisor's
`package.json` and its lock file, the line the supervisor says of itself
(`supervisor.mjs`) and the version it gives Codex (`lib/codex.mjs`). A test
of each part holds its places to that number. The README's count of MCP
tools, 57 in its drawing, is put right: the table below it and the code
have 60.

It is made on a branch, `release-0.5.0`, and committed here. Pushing it,
the tag `0.5.0` and the release on GitHub are the owner's, and are not part
of this ticket.

## Why

The only release is 0.4.0, tagged on 2026-12-15. `main` is 51 commits past
it (the Scratchpad, the To-do list, the Vault, the one-time sign-in link,
the icons across the top, Research, Pages, a seat's cost limit, the check
that every action has a tool or a command, tickets read from Jira) and
still says 0.4.0, so `ddev add-on get Ignibyte/droost-cockpit` installs
none of it. The owner asked for the release on 2026-12-23: "Cut 0.5.0".

## Done when

- Every place the version is written says 0.5.0, and `workflow ci
  --tag=0.5.0` finds the tag to be the version.
- A test of the cockpit and a test of the supervisor fail when one of
  their places says another number.
- The lines that are history or an example still say 0.4.0.
- Nothing is pushed, tagged or released by the run.
