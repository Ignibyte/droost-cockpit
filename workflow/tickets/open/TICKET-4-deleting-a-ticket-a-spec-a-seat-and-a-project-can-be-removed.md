---
title: Deleting: a ticket, a spec, a seat and a project can be removed, and it is on the record who did
status: backlog
ticket_number: 4
type: feature
priority: 40
created: 2026-12-14
---

# TICKET-4: Deleting: a ticket, a spec, a seat and a project can be removed, and it is on the record who did

## Summary

Give a person a way to remove what was made by mistake or is no longer wanted, without touching the database by hand.

## Why

Nothing is deleted through a page, a tool or the command, apart from documents a project no longer has. A ticket filed twice stays; a seat can be revoked (`cockpit seat:revoke`) and still stands in the list; a project made to try the cockpit stays in every list.

## Done when

- A person removes a ticket, a spec, a seat or a project on its page, after being asked once more.
- What is removed is said in the activity log, with who removed it and when.
- An agent's seat can remove nothing.
- A ticket that others wait on, or that a run is at work on, is refused, and the refusal says why.

## Notes

The plan decides whether removed means gone or hidden (a row kept and marked), and says why. The run events are a record: think before letting anything remove them.
