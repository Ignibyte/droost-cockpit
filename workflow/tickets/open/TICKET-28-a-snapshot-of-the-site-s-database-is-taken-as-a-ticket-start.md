---
title: A snapshot of the site's database is taken as a ticket starts, and going back to it is a person's command
status: backlog
ticket_number: 28
type: feature
created: 2026-12-15
---

# TICKET-28: A snapshot of the site's database is taken as a ticket starts, and going back to it is a person's command

## Summary

Before a ticket's session starts, the supervisor runs a command of the person's own that takes a snapshot of the site's database (`ddev snapshot` under ddev), names it on the session's page, and starts no agent when it fails. Going back to a snapshot is a command a person types; no agent and no page does it.

## Why

A run writes to the site's database, and git cannot take that back. The supervisor runs on the host, where `ddev snapshot` is, so it is a small step there. The Drupal cockpit refused to build without a snapshot (`druplit/app/src/Workflow/Snapshot.php`). Decided wanted at TICKET-11's plan (2026-12-15), as its follow-up 1.

## Done when

- A supervisor given a snapshot command runs it before each ticket's session and names the snapshot in the session's events and on its page.
- A snapshot command that fails starts no agent: the session ends as an error that says why, and the seat lets go of the ticket.
- Nothing in the cockpit or the supervisor restores a snapshot; the README says the command a person types to go back. 
