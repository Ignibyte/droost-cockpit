---
title: The cockpit holds its own tickets: this workflow's runs show on its pages
status: backlog
ticket_number: 12
type: feature
priority: 120
created: 2026-12-14
---

# TICKET-12: The cockpit holds its own tickets: this workflow's runs show on its pages

## Summary

Bring this repository's tickets into a cockpit and relay the workflow's run events to it, so the cockpit's own development is read on the cockpit's pages.

## Why

The workflow keeps tickets as Markdown and writes `workflow/state/events.jsonl`. The cockpit takes exactly those two things from droost: `ticket:import` reads this folder's shape, and `/work-items/v1/events` takes run events. Using the cockpit to build the cockpit is the surest way to find what is awkward in it.

## Done when

- `ticket:import` brings in workflow/tickets, each with its number, state and text.
- A run of this workflow shows on the Runs page with its phases and gates.
- The workflow reads what is next from the cockpit's queue, or the plan says why the files stay the truth.

## Notes

The workflow's events are in the same envelope as droost's run events and not the same schema. The plan decides whether the workflow writes droost's schema or the cockpit learns a second one. Needs a cockpit whose database is kept: the development one here holds demo data.
