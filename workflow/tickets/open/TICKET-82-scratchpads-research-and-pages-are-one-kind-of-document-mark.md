---
title: Scratchpads, research and pages are one kind of document: Markdown a person can edit on the page, with every earlier version kept
status: review
ticket_number: 82
type: feature
priority: 20
created: 2026-12-30
---

# TICKET-82: Scratchpads, research and pages are one kind of document: Markdown a person can edit on the page, with every earlier version kept

## Summary

The owner said on 2026-12-30: "i think that we should combine scratchpad, research, and pages into 1 editable md system", and then "lets do the core droost cockpit fixes". He asked for this change by name, so the ticket was made ready on his word.

The cockpit holds three kinds of long writing, each with a table, a page, a service and four tools of its own: scratchpads, research and pages. All three are Markdown with a title, a project or every project, a revision, and a seat or a person who wrote it. They are to be one kind of thing: Markdown that a seat writes through a tool and a person can edit on the page, with every earlier version kept. The owner chose its name on 2026-12-30: Pages ("document" is already a project's own files). Pages take in scratchpads and research; what kind of writing a page is (a note, research, a report) is a label on it, which the list can be narrowed by, and no longer a separate store. He also chose that the `scratchpad_` and `research_` tools are removed, that what a page may hold today is the rule for all of them, and that a piece of research's parts become headings in its words.

What exists today is carried over: every scratchpad and every piece of research becomes a page, and none is lost.

Left out: no new editor (the page's form stays a plain text box over Markdown), no change to who may read or write (a project's people and seats, as today), no change to knowledge entries, specs, tickets or to-dos, and no change to what Markdown and which charts a document may hold beyond what pages allow today.

## Why

The owner's words, above. The three differ today in ways that are accidents of when each was built: a person can edit a scratchpad and a piece of research on the page but not a page; only a page keeps its earlier versions; only a page draws a chart; research has seven fields where the others have one body. A seat has to choose among twelve tools and three places for what is the same act, and a person has three links to look under for one piece of writing.

## Done when

- One page lists the documents of a person's projects and of every project, the newest written first, and can be narrowed to one kind.
- A person opens a document, edits its Markdown on the page and saves it; the save is refused when someone else changed it since it was read, as today.
- Every save, a person's or a seat's, keeps the version before it, and a person can read an earlier version.
- A chart and a table draw in any document, held to the rules pages have today.
- A seat lists, reads, writes and rewrites documents through one set of tools, and names the kind when it writes.
- Every scratchpad, piece of research and page there was before is a document after, with its title, project, author, dates and words; a piece of research's parts are headings in its words; a page's earlier versions are still there.
- The addresses a person may have kept (`/scratchpad`, `/research`, `/pages` and one item of each) lead to the document.
- Removing a document is a person's, on the page, and is written in the removals log, as it was for each of the three.
- The README says there is one kind of document, in the pages, the tools and who may do what.
