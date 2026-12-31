---
title: A page holds components: a named block in its Markdown is drawn by PHP behind it, from a folder of its own
status: review
ticket_number: 83
type: feature
priority: 21
created: 2026-12-30
---

# TICKET-83: A page holds components: a named block in its Markdown is drawn by PHP behind it, from a folder of its own

## Summary

The owner said on 2026-12-30: "how they can be md and also php driven at the same time. We would call it code behind", after ASP.NET's code behind a page and Drupal's single directory components; and of a fenced block in place of a tag, "i would be ok with the ``` if we needed and it made sense". He asked for the ticket to be made and run, so it was made ready on his word.

A page's Markdown names a component and gives it attributes, and when the page is drawn the component's PHP makes what stands there: a person by their id, a ticket, a graph from figures written in the page, or a graph from a named function that reads the figures when the page is drawn. A component is one folder: its PHP class (the code behind), its template and its styles. The cockpit ships some, and an extension adds its own. The chart a page draws today becomes one of them.

The code behind is in files, never in a page: a page names a component or a function and holds no PHP and no SQL. A component is handed who is reading, and draws only what they may see.

Built on TICKET-82 (one editable Pages system). Left out: a component that takes input (a filter, a button), and a code-behind file that belongs to one page alone: a page that needs that is an extension's page, as today.

## Why

The owner's words, above. A page is fixed words today, and only a chart is drawn from data, from figures written into the page. A seat that wants a page to show what is so now (the open tickets, a release's state, a person) has to rewrite the page each time.

## Done when

- A page that names a component the cockpit has is drawn with the component in that place, and the same page read by someone who may not see what it shows does not show it.
- A page that names a component there is none of is refused when it is saved, and the refusal lists the components there are.
- A component names a function for its figures, and the figures are read when the page is drawn; a page cannot hold the function, or SQL.
- A component survives a person editing the page in the editor and saving it.
- An extension adds a component by adding a folder, and it is listed with the cockpit's own.
- The chart block pages have today still draws, as a component.
- `docs/extending.md` says how a component is written, and the README names the ones the cockpit ships.
