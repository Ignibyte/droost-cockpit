---
title: A project's Knowledge page shows the project's wiki pages
status: review
ticket_number: 89
type: feature
priority: 27
created: 2026-12-30
---

# TICKET-89: A project's Knowledge page shows the project's wiki pages

## Summary

The owner said on 2026-12-30: "knowledge should pull the projects wiki pages. it shows nothing" He asked for the ticket to be made and run, so it was made ready on his word.

A project's Knowledge page shows entries seats added, specs, and the documents a project sent. On his cockpit it shows nothing, though each project has a wiki of its own code (its droost wiki). The Knowledge page is to show the project's wiki pages, each readable there and found by its search and by `knowledge_search`.

The plan finds out first why nothing shows: the cockpit already takes a project's documents (`cockpit project:sync`, the work-items API's documents), so either the wiki is not sent or it is sent and not shown.

## Why

The owner's words, above. The wiki is what a project knows about itself, and an agent that searches the cockpit's knowledge finds none of it.

## Done when

- A project's wiki pages are listed on its Knowledge page, each opens there as it was written, and each says when it was read.
- The page's search and `knowledge_search` find a wiki page by its words.
- A wiki page that changed or went away in the project is as it is there after the next read.
- Another project's wiki is not shown or found.
- The README says how a project's wiki reaches the cockpit.
