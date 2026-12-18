---
title: A page an agent writes through a tool: text, tables and charts that show at once with no rebuild, listed and revisable
status: review
ticket_number: 73
type: feature
created: 2026-12-17
---

# TICKET-73: A page an agent writes through a tool: text, tables and charts that show at once with no rebuild, listed and revisable

## Summary

The owner said on 2026-12-17: "We need a page functionality in which you can create pages in code using whatever the user needs. Reports etc". An agent is to be able to make a page in the cockpit by calling a tool: a report, a summary, a table of figures, whatever the person asked to see.

Made ready on 2026-12-17 on the owner's word: "i would like to finish off the remaining cockpit tickets".

A page is content: text, tables and charts that an agent writes with a tool and that shows at once, with no rebuild, no deploy and no restart. Pages are listed, each can be revised, and no agent removes one. A page that needs code of its own (its own routes, its own storage, its own rules) is not this: it stays an extension, as `docs/extending.md` describes.

## Why

Today a new page in the cockpit is code: a controller and a template in the application, or an extension that is built and installed. That is right for a page with behaviour and far too much for a report a person asked for this afternoon. Without this, such reports land in the Scratchpad, which is one stream of notes and draws no table of figures or chart as such.

## Done when

- A tool writes a page from a title and its content: text, tables and charts. The page is there on the next request, with nothing rebuilt.
- The cockpit lists the pages a person may see, and each has an address of its own that can be linked to.
- A tool reads a page and a tool revises it; a revision must name the version it read, and earlier versions are kept.
- No tool removes a page. Removing one, if it is offered at all, is a person's, on the page.
- What a page may hold is stated and held to: content that is drawn, never script that runs. A page that asks for more is refused, and the refusal says an extension is the way.
- A chart is drawn from the figures the page was given, in the design system's colours, in both themes, and a reader who cannot see it has the figures as a table.
- `docs/extending.md` says when a page is content written through a tool and when it is an extension; the README's pages and tools tables say what is so.
