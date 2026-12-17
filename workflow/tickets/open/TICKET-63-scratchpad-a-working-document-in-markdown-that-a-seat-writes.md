---
title: A Scratchpad is a working document in Markdown that a seat writes and a person edits, on its own pages and through MCP tools
status: review
ticket_number: 63
type: feature
created: 2026-12-17
---

# TICKET-63: A Scratchpad is a working document in Markdown that a seat writes and a person edits, on its own pages and through MCP tools

## Summary

The cockpit keeps scratchpads: working documents in Markdown that an agent's seat writes for the people and a person can edit. A status write-up, a comparison, a plan to read. A scratchpad is for one project or, with no project, for every project. It is long and is rewritten in place, and the newest one is the current scratchpad. It has its own link in the navigation and its own pages (the current one, the list, one scratchpad, New, Edit, Remove), and four MCP tools for seats: list, read, write a new one, rewrite one. The Edit and New forms are a plain textarea that the TOAST UI Editor, served by the cockpit itself, takes the place of when scripts are on.

## Why

Knowledge holds short entries that are never rewritten: a newer entry supersedes an older one. A seat that writes up where a piece of work stands, or lays out a comparison for a person to read and correct, has nowhere to put it: a spec is what gets built, a ticket comment is a line in a log. The owner asked for the Scratchpad in the cockpit's core, with nothing in it specific to one company or to one tracker, so that any cockpit has it.

## Done when

- A table kept by a migration holds a scratchpad: its project or none, a title, a summary, a source line, a Markdown body, who wrote it and who last rewrote it, when, and a revision that counts its rewrites.
- The rules are in a domain service: list newest first, the newest is the current one, read one, write one, rewrite one, remove one. A rewrite names the revision its writer read, and is refused with nothing changed when the scratchpad was rewritten since. An empty title and anything over its length are refused. Each refusal is a `CockpitError` in plain words.
- A person and a seat reach the scratchpads of the projects they may use and those of every project, and no other's.
- `Scratchpad` is in the navigation. The pages show the current one, the list, one scratchpad, and New, Edit and Remove forms with CSRF tokens. One that is not there is a 404.
- The forms work with scripts off as a textarea. With scripts on the TOAST UI Editor (MIT), vendored under `public/` and served by the cockpit, takes its place, with `usageStatistics` off, under the pages' Content-Security-Policy as it stands.
- Seats have `scratchpad_list`, `scratchpad_get`, `scratchpad_write` and `scratchpad_rewrite`, with the same rules and refusals as the pages. No tool removes one.
- PHPUnit tests over the test database cover the rules and each refusal, the pages, the tools and reach across projects.
- The README, `docs/design.md` and `docs/extending.md` say what is now true.
