---
title: The add-on installed over an earlier version in a project under git: what an update leaves behind
status: backlog
ticket_number: 45
type: task
created: 2026-12-15
---

# TICKET-45: The add-on installed over an earlier version in a project under git: what an update leaves behind

## Summary

Installing the add-on over an earlier version in a project already under git, and what the update leaves behind: the supervisor's old packages, and the add-on's own files under `.ddev/` counted as uncommitted changes.

## Why

TICKET-1's run project got a first install, so neither was seen. Read in the code: the supervisor's packages are installed only when missing, and a project under git sees the add-on's new files as changes the supervisor's check refuses until they are committed.

## Done when

- The add-on installed over 0.3.0 in a project under git, and what was left and what the supervisor said, written down; a ticket for each fault.
