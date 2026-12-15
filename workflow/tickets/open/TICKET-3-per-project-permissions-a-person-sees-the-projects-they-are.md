---
title: Per-project permissions: a person sees the projects they are let into
status: backlog
ticket_number: 3
type: feature
priority: 30
created: 2026-12-14
---

# TICKET-3: Per-project permissions: a person sees the projects they are let into

## Summary

A person signed in sees and changes only the projects they are a member of. An admin sees all and says who is in which.

## Why

Today a person signed in sees every project. That is fine for one person's cockpit and wrong for the standalone cockpit, which is meant for many projects and agents.

## Done when

- A person who is not a member of a project gets no page, no list entry and no search result from it.
- An admin adds a person to a project and takes them out, on a page and with `cockpit`.
- A seat is unchanged: it is already of one project.
- What a person may do in a project they are in is what they may do today.

## Notes

The README lists this with single sign-on and password reset under "More than a name and a password". They are three tickets, and this is the one the standalone cockpit cannot do without.
