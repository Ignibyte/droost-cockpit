---
title: Worktrees, snapshots and the design upload of the Drupal cockpit
status: backlog
ticket_number: 11
type: feature
priority: 110
created: 2026-12-14
---

# TICKET-11: Worktrees, snapshots and the design upload of the Drupal cockpit

## Summary

Decide which of the three the Drupal cockpit had are wanted here, and build those: a worktree per ticket, a snapshot of the site's database a run can go back to, and uploading a design for a ticket.

## Why

The Drupal cockpit (ddev-droost-cockpit) had all three and this one has none. Two agents on one checkout cannot work two tickets at once without worktrees, which is what the queue's "how many at once" promises.

## Done when

- The plan says, for each of the three, whether it is wanted and why, and the owner agrees.
- For each that is wanted: its own criteria, written at plan.

## Notes

Likely three tickets once the plan is done; the worktree is the one the queue needs. The Drupal cockpit's code is beside this repository, in ddev-droost-cockpit.
