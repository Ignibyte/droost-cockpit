---
title: To-do is a list a seat keeps for the people: things a person must do or decide, and reminders with a time, that a seat writes and a person crosses off
status: review
ticket_number: 64
type: feature
created: 2026-12-17
---

# TICKET-64: To-do is a list a seat keeps for the people: things a person must do or decide, and reminders with a time, that a seat writes and a person crosses off

## Summary

The cockpit keeps a to-do list for the people: things a person must do or decide, and reminders with a time. A seat writes a to-do down, a person crosses it off. A to-do is for one project or, with no project, for every project. It has a one-line title, an optional description in Markdown, an optional time it is due, and tags. `To-do` is in the navigation next to Scratchpad: the page lists the open ones, soonest due first with the overdue ones marked, then the ones crossed off in the last seven days, and a person adds, edits, crosses off, puts back and removes one there. Seats have five MCP tools: list, add, edit, and, for a manager's seat only, cross off and put back. The dashboard shows the open ones that are overdue or due within a day.

## Why

An agent that finds something only a person can do (a decision, a sign-in, a call to make, a thing to check on Thursday) has nowhere to leave it that the person will see and tick: a question waits on an answer inside a run, a ticket is work for an agent, a scratchpad is a document. The owner asked for To-do in the cockpit's core, with nothing in it specific to one company or to one tracker, so that any cockpit has it.

## Done when

- A table kept by a migration holds a to-do: its project or none, a title, a description, when it is due, its tags, who wrote it, when it was written and last edited, when and by whom it was crossed off, and when and by whom it was removed.
- The rules are in a domain service: add, edit, cross off, put back, list, remove. Crossing off and putting back are a person's: a person on the page, or a manager's seat through a tool. An agent's seat is refused in plain words. Crossing off one already crossed off changes nothing and keeps the first time.
- The list has the open ones soonest due first, the undated after them; the ones crossed off in the last seven days newest first, or all of them when asked, with a count of the older ones left out; it is filtered by project, by tag and by what is due by a moment; an open one whose time is past is overdue.
- A time due is an ISO 8601 date and time, a date alone, or a number and `m`, `h` or `d` from now. Anything else is refused in words that say what is accepted.
- Each refusal is a `CockpitError` in plain words that say nothing was saved: an empty title, a title, description or tag over its length, too many tags, words that are not UTF-8, a time that cannot be read, a to-do that is not there, a project that is not the writer's.
- A person and a seat reach the to-dos of the projects they may use and those of every project, and no other's.
- `To-do` is in the navigation. `/todo` lists, and has the forms to add, edit, cross off, put back and remove, each with a CSRF token. One that is not there is a 404, and a person who is not signed in is sent to sign in.
- The dashboard shows the open to-dos that are overdue or due within 24 hours, with a link to `/todo`.
- Seats have `todo_list`, `todo_add` and `todo_edit`; a manager's seat also has `todo_done` and `todo_reopen`. No tool removes one.
- PHPUnit tests over the test database cover the rules and each refusal, the order and the seven days with a fixed clock, the pages, the tools and reach across projects.
- The README, `docs/design.md` and `docs/extending.md` say what is now true. Reminders that pop up or are sent by mail, and to-dos that come round again, are not built.
