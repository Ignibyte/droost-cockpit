---
title: A person attaches files to a ticket, such as a design, and the agent that works it is given them
status: backlog
ticket_number: 29
type: feature
created: 2026-12-15
---

# TICKET-29: A person attaches files to a ticket, such as a design, and the agent that works it is given them

## Summary

A person attaches files to a ticket on its page (a design, a mock-up, a picture), and the agent that works the ticket is given them. No zip is unpacked into the site and no repository is cloned.

## Why

A design a person has cannot reach the agent that builds, except by committing it to the project by hand. The Drupal cockpit took a zip in its chat and unpacked it into the site; this cockpit has no chat and cannot write to the project. Decided wanted at TICKET-11's plan (2026-12-15), as its follow-up 2, after the worktree and the snapshot.

## Done when

- A person attaches a file to a ticket on its page; its type is checked by content, its size is capped, it is stored under a name the cockpit makes, and it is never served with a type that runs in the browser.
- The supervisor gives the agent that works the ticket the ticket's files, and the session's events say which.
- A removed ticket's files are hidden with it. 
