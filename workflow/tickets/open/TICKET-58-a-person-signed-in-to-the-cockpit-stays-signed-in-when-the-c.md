---
title: A person signed in to the cockpit stays signed in when the cockpit's container is recreated
status: backlog
ticket_number: 58
type: bug
created: 2026-12-15
---

# TICKET-58: A person signed in to the cockpit stays signed in when the cockpit's container is recreated

## Summary

A person signed in to the cockpit stays signed in when ddev recreates the cockpit's container, as `ddev start` on a running project does.

## Why

In attempt 4 of TICKET-1's live run the agent ran `ddev start` in the running project; ddev recreated the containers, and the builder's sign-in as `live-run` was gone at the next page (a redirect to `/login`). The cockpit keeps its sessions where PHP's default puts them (`framework.session: true` in `config/packages/framework.yaml`), inside the container, so a container recreated mid-run signs everyone out while a question waits for them.

## Done when

- The cockpit's sign-in sessions are kept in its database or in its state volume, and survive `ddev restart`.
- The README says what a restart does to a person's sign-in.
