---
title: Erasing for good: an admin erases the rows of what was removed, a project's run events included, after being told how many
status: backlog
ticket_number: 18
type: feature
created: 2026-12-15
---

# TICKET-18: Erasing for good: an admin erases the rows of what was removed, a project's run events included, after being told how many

## Summary

An admin erases the rows of a removed ticket, spec or project for good,
after a page has told them how many rows go, a project's run events among
them. The line in the Removed log stays.

## Why

TICKET-4 removes by hiding: no row is deleted, so the database never
shrinks, and something removed for a reason that needs it gone (words
that should not have been written down) is still there. Erasing deletes
run events, which the design keeps as the record of a run, so it is its own
ticket and its own question for the owner.

## Done when

- Only what was removed can be erased, and only by an admin, on a page that
  names how many rows of each table go.
- The erasing is a line in the Removed log, and no other log line is
  rewritten.
- A removed project's erasing takes everything of it, its run events
  included; a removed ticket's takes its log and its diff. 
