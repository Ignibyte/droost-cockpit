---
title: An order between projects decides which project gets the last free place under the cockpit's limit
status: backlog
ticket_number: 21
type: feature
created: 2026-12-15
---

# TICKET-21: An order between projects decides which project gets the last free place under the cockpit's limit

## Summary

Under the cockpit's limit over all projects (TICKET-9), the last free place
goes to the first seat that asks, in whichever project. A person can say
which projects come first, so that when one place is left, a seat of the
project that comes first is given it.

## Why

A seat is bound to one project, so each project's queue is ordered only
within the project. With a limit over all projects, an urgent project and a
quiet one compete for the same places, and today the person can steer that
only with each project's own limits or by holding a queue.

## Done when

- A person sets an order between the projects they may use, and the
  queue gives the last free place under the cockpit's limit to a seat of
  the first project in it that has a ticket to start.
- A seat of a project further down is told, in a sentence, that the place
  is kept for a project that comes first.
- One request for work is still decided at a time over all projects. 
