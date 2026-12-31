---
title: A project's specs show on its Specs page, and it is decided who keeps a spec: droost or the cockpit
status: review
ticket_number: 88
type: bug
priority: 26
created: 2026-12-30
---

# TICKET-88: A project's specs show on its Specs page, and it is decided who keeps a spec: droost or the cockpit

## Summary

The owner said on 2026-12-30: "specs not showing on projects", and "im not seeing any specs anywhere. i think that droost may remove them or is that a thing we decide?" He asked for the ticket to be made and run, so it was made ready on his word.

On his cockpit a project's Specs page is empty though droost runs have written specs in those projects. The ticket finds out why, with the evidence: whether droost sends a spec to the cockpit at all, whether the cockpit drops it, or whether the spec is gone from the checkout before anything reads it (the projects' pipeline keeps planning specs out of git). Then it puts to the owner the one decision that is his, which is who keeps a spec: droost in the checkout, or the cockpit once a run has written one. What he decides is built here when it is small, or filed as its own ticket.

## Why

The owner's words, above. A spec is what a run was built from, and the Specs page is where a person approves one; a page that is always empty is a part of the cockpit that does not work for him.

## Done when

- The reason the Specs page is empty for a project whose runs wrote specs is written down, with what was checked.
- The owner has said who keeps a spec, and `docs/design.md` says what was decided and why.
- After a droost run that writes a spec, that spec is on the project's Specs page, or a ticket is filed for the part of that which is not in this repository.
- The README says where a project's specs come from.
