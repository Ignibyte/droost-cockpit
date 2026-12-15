---
title: People on a page: an admin adds a person and makes or unmakes an admin without the host's terminal
status: backlog
ticket_number: 16
type: feature
created: 2026-12-15
---

# TICKET-16: People on a page: an admin adds a person and makes or unmakes an admin without the host's terminal

## Summary

A person is added, removed and made an admin only on the cockpit's host:
`cockpit user:add <name>` and `--admin`. On the pages an admin lists the
people, resets a password (TICKET-6) and says who is in which project
(TICKET-3), and cannot add the person they want to let in.

This ticket puts the rest on the People page: an admin adds a person, makes
a person an admin and takes that away, without the host's terminal.

## Why

Since TICKET-3 a new person is in no project until an admin lets them in,
so adding someone is two steps in two places: a command at the host, then
the project's About page. An admin who has no shell on the host cannot do
the first, and on a cockpit that stands alone the host is somebody else's
machine. `docs/design.md` keeps it as open under "The owner's to decide",
item 4.

## Done when

- On the People page an admin adds a person: the name they sign in with and
  their name. The cockpit makes the password, shows it once on that answer
  and keeps only its hash, as a reset does. A name that is taken is refused
  in a sentence and nothing is added.
- The page offers to let the new person into projects, or says where to: a
  person who is added is in no project.
- An admin makes a person an admin and takes that away. The last admin is
  not unmade, and an admin does not unmake themselves.
- Each of the three is an entry in the People log: when, about whom, and
  who did it.
- Someone who is not an admin is answered 403 by each form, and nothing
  changes.
- `cockpit user:add` works as before.
- Whether a person can be removed on the page is decided with TICKET-4
  (deleting), and this ticket says which.
