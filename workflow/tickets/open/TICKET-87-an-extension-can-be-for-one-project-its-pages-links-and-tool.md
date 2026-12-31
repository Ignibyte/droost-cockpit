---
title: An extension can be for one project: its pages, links and tools are there for the projects it is turned on in
status: review
ticket_number: 87
type: feature
priority: 25
created: 2026-12-30
---

# TICKET-87: An extension can be for one project: its pages, links and tools are there for the projects it is turned on in

## Summary

The owner said on 2026-12-30: "we should be able to extend out the per project extensions as well im thinking". He asked for the ticket to be made and run, so it was made ready on his word.

An extension is for the whole cockpit today: its links, pages, panels and tools are there for every project. An extension can instead be for some projects: an admin turns it on for a project, and its links in the project's bar, its pages under `/p/<project>`, its panels and its tools are there for that project and for no other.

The plan settles with the owner what exactly is meant before anything is built: whether a project's own checkout can also carry an extension for itself (the add-on's `.ddev/droost-cockpit/extensions/`), and whether components (TICKET-83) follow the same switch.

## Why

The owner's words, above. Our own cockpit holds four projects, and a page made for one of them shows in the bar of all four.

## Done when

- An extension says it is for projects, and an admin turns it on and off for each project on a page.
- In a project it is off for, its links are not in the bar, its pages answer as not there, its panels do not draw, and its tools refuse, saying it is off for that project.
- An extension that does not say so works for every project, as today.
- `docs/extending.md` says how an extension is made for projects.
