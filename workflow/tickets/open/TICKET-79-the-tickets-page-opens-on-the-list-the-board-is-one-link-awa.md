---
title: The Tickets page opens on the list; the board is one link away
status: review
ticket_number: 79
type: feature
created: 2026-12-18
---

# TICKET-79: The Tickets page opens on the list; the board is one link away

## Summary

The owner said on 2026-12-17: "lets default tickets to the list format btw." He asked for this change by name, so the ticket was made ready on his word.

A project's Tickets page has two views, the board and the list. Today the address with no view named (`/p/<project>/tickets`) is the board, and the list is `?view=list`. The list is to be what a person gets when the address names no view. The board stays, one link away on the same two tabs, at an address of its own, `?view=board`. `?view=list` keeps working.

Left out: no new view, no restyling, and no remembering of the last view a person chose. Nothing remembers it today. The list does not update by itself as the board does, and this ticket does not change that.

## Why

The owner's words: "lets default tickets to the list format btw." Every link that names no view (the bar's Tickets link, the crumbs, the redirect after a ticket is removed) lands on the board today, and the list is the view he wants first.

## Done when

- `/p/<project>/tickets` with no view named shows the list, and the List tab is the one marked.
- `/p/<project>/tickets?view=board` shows the board, and `?view=list` shows the list as before.
- The Board tab leads to the board and the List tab to the list, each keeping the search and the "held by" filter; filtering from the board stays on the board.
- Every link to the Tickets page in the templates and the tests lands on the view it meant.
- The README's row for the Tickets page says which view comes first.
