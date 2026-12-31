---
title: Each section of the Dashboard folds shut and stays as a person left it, and no two sections share a row
status: review
ticket_number: 84
type: feature
priority: 22
created: 2026-12-30
---

# TICKET-84: Each section of the Dashboard folds shut and stays as a person left it, and no two sections share a row

## Summary

The owner said on 2026-12-30: "Dashboard lets have each section collapsable and also lets not do 50/50 grids ther isnt enough room". He asked for the ticket to be made and run, so it was made ready on his word.

Each section of the Dashboard (the cockpit's own panels, an extension's, and the admin's limits while they are there) has a heading a person can fold it shut by, and it is as they left it when they come back. Every section takes the page's whole width: no two stand side by side.

Left out: reordering sections, and hiding one for good.

## Why

The owner's words, above. Two panels in one row are each too narrow for the tables they hold.

## Done when

- Each section of the Dashboard folds shut and opens from its heading, by mouse and by keyboard.
- A section a person folded shut is shut when they open the Dashboard again, and another person's Dashboard is not changed by it.
- No two sections share a row at any width; an extension's panel that asked for half the width gets the whole.
- A folded section still updates, so it is current when it is opened.
- `docs/extending.md` says what a panel's width means now.
