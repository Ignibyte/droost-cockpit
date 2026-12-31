---
title: droost sends a run's spec to the cockpit itself, when its plan passes and when the run is archived
status: backlog
ticket_number: 91
type: feature
created: 2026-12-31
---

# TICKET-91: droost sends a run's spec to the cockpit itself, when its plan passes and when the run is archived

## Summary

A droost run a person starts by hand in a terminal, with no supervisor,
sends the cockpit its events and nothing else. Its spec reaches the cockpit
only when someone runs `cockpit spec:read` over the checkout (TICKET-88).
droost/workflow's `droost_cockpit` provider should send the spec itself:
`PUT /work-items/v1/items/{id}/spec` with `{"body", "title", "run"}`, when
the run's plan phase passes and when the run is archived.

This is a change to droost/workflow, not to this repository, and to the
contract the two share (`docs/cockpit-provider-api.md`, copied from
droost/workflow and held to it by a test). What this repository does once
droost has it: the contract's copy and its test are brought up to date, and
the README's line under "What is not built" goes.

## Why

The supervisor sends the spec of a session it hosts, and `spec:read` brings
in the rest, so a run with no supervisor has no spec in the cockpit until a
command is run by hand. The owner asked on 2026-12-30 why no spec was
showing; with droost sending it, none is missing whichever way a run is
started.

## Done when

- droost/workflow sends a run's spec to the address when its plan passes
  and when the run is archived, and a cockpit that refuses it does not fail
  the run
- the contract says so, and this repository's copy and its test agree
- the README no longer lists it under "What is not built" 
