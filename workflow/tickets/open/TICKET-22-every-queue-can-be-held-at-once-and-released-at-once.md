---
title: Every queue can be held at once, and released at once
status: backlog
ticket_number: 22
type: feature
created: 2026-12-15
---

# TICKET-22: Every queue can be held at once, and released at once

## Summary

A person holds every queue they may use with one click, and releases them
with one, where today a queue is held project by project on its Queue page.

## Why

When something goes wrong across the cockpit (a bad release of droost, a
spend that runs away) the person wants nothing new to start anywhere at
once. The limit over all projects (TICKET-9) can be set to 1, but that is
an admin's and is not a hold.

## Done when

- The Dashboard has a button that holds every queue the person may use,
  and one that releases them; each queue says who held it.
- Releasing all releases only the queues that the hold-all held, not one a
  person held on its own page before.
- A manager's seat can do the same with a tool, on the person's word. 
