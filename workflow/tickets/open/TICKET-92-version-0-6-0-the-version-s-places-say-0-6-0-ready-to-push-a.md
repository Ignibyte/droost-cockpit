---
title: Version 0.6.0: the version's places say 0.6.0, ready to push and release
status: review
ticket_number: 92
type: task
created: 2026-12-31
---

# TICKET-92: Version 0.6.0: the version's places say 0.6.0, ready to push and release

## Summary

The version is raised from 0.5.0 to 0.6.0 in every place it is written: the
README's "This is version", `Cockpit::VERSION`, the supervisor's
`package.json` and the two lines of its lock file, the line the supervisor
says of itself (`supervisor.mjs`) and the version it gives Codex
(`lib/codex.mjs`). The cockpit's test of the version names this release as
a literal, and that literal goes to 0.6.0 with them; the supervisor's test
holds its places to `package.json` and needs no new number.

One line of the README is untrue after the work since 0.5.0 and is put
right: under "What is not built" it says an extension cannot add a section
to a project's "About page", and that page is the Skills page since
TICKET-90. The README's count of MCP tools, 53, was checked and is right.

It is made on a branch, `release-0.6.0`, and committed here. Pushing it,
the tag `0.6.0` and the release on GitHub follow the run, on the owner's
word, and are not part of this ticket.

## Why

The last release is 0.5.0, tagged on 2026-12-23. `main` is 18 commits past
it (Pages as the one kind of writing, components in a page, the
Dashboard's folding sections, a project's Settings page and its limits,
Activity under Agents, an extension for some projects, a droost run's spec
kept in the cockpit, a project's wiki pages on its Knowledge page, About
become Skills: TICKET-82 to TICKET-90) and still says 0.5.0, so
`ddev add-on get Ignibyte/droost-cockpit` installs none of it. The owner
asked for the release on 2026-12-30: "lets push another release 0.6.0
upstream".

## Done when

- Every place the version is written says 0.6.0, and `workflow ci
  --tag=0.6.0` finds the tag to be the version.
- The cockpit's test and the supervisor's test of the version pass at
  0.6.0, and each still fails when one of its places says another number.
- The README names no About page of a project as a page there is.
- The lines that are history or an example still say 0.4.0.
- Nothing is pushed, tagged or released by the run.
