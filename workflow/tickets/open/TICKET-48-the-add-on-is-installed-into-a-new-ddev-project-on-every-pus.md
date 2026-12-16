---
title: The add-on is installed into a new ddev project on every push, from the checkout and from the latest release
status: in_progress
ticket_number: 48
type: task
waits_on: TICKET-47
created: 2026-12-15
---

# TICKET-48: The add-on is installed into a new ddev project on every push, from the checkout and from the latest release

## Summary

Every push installs the add-on into a new ddev project, once from the
checkout and once from the latest release, restarts it, and asks `/health`
on port 8787 for ok and the version, as ddev's own add-ons do (bats and
`ddev/github-action-add-on-test`).

## Why

TICKET-2 holds the add-on by one test: what `install.yaml` copies is
tracked by git, and the `Dockerfile` copies nothing the add-on leaves
behind. A real install builds the image and runs the add-on's actions,
which no test here does. It needs bats, which this machine does not have,
and its test folder added to the levers' `tests` by a person between runs,
or its criteria can be verified only as manual.

## Done when

- A push installs the add-on from the checkout into a new ddev project, and
  `/health` answers ok with the version the four places name; the check
  fails when it does not.
- The same from the latest release, once there is one (TICKET-47).
