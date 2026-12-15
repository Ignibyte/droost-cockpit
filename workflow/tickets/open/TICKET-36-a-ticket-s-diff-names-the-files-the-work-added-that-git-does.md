---
title: A ticket's diff names the files the work added that git does not yet know of
status: backlog
ticket_number: 36
type: bug
created: 2026-12-15
---

# TICKET-36: A ticket's diff names the files the work added that git does not yet know of

## Summary

The diff the supervisor sends for a ticket names every file the work added, including those git does not yet track.

## Why

`git diff HEAD` leaves out untracked files. In attempts 1 and 2 of the live run the agent's new module (three and four files under `web/modules/custom/`) was never added to git, and the ticket's Diff tab named only `composer.json` and `composer.lock`. AC-9 of TICKET-1 could not be seen.

## Done when

- A file added in the checkout and not added to git appears in the ticket's diff, with its whole text.
- Ignored files (`.gitignore`) do not.
- A supervisor test covers it.
