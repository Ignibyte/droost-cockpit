---
title: Putting back: a removed ticket, spec or project is listed for whoever may remove it, and they put it back
status: backlog
ticket_number: 17
type: feature
created: 2026-12-15
---

# TICKET-17: Putting back: a removed ticket, spec or project is listed for whoever may remove it, and they put it back

## Summary

A removed ticket, spec or project is listed on a page for whoever may
remove it (anyone in the project for a ticket or a spec, an admin for a
project), and they put it back there. What was put back is on every page
again, and the Removed log says who put it back and why.

## Why

TICKET-4 hides what a person removes and keeps every row, so a removal made
by mistake can be undone; today only whoever runs the cockpit can, by
editing the database. A spec's short name and a project's slug are free
once removed, so putting one back must refuse while another has taken it.

## Done when

- A page lists the removed tickets and specs of a project to the people in
  it, and the removed projects to an admin, each with who removed it, when
  and why.
- Putting one back takes a page that asks, as removing does, and is refused
  while its name is taken, saying so.
- Each putting back is a line in the Removed log and an event for
  extensions. 
