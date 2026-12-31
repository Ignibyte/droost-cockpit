---
title: A project's About page becomes Skills: its CLAUDE.md or AGENTS.md to edit, and its hooks and skills
status: review
ticket_number: 90
type: feature
priority: 28
created: 2026-12-30
---

# TICKET-90: A project's About page becomes Skills: its CLAUDE.md or AGENTS.md to edit, and its hooks and skills

## Summary

The owner said on 2026-12-30: "About should show editable version of the CLAUDE.md or AGENTS.md. It shoudl then show all the claude hooks and skills. Rename this to Skills. Most of this stuff on this page can be removed and/or moved into a settings. We dont need dashboard info here at all" He asked for the ticket to be made and run, so it was made ready on his word.

A project's About page becomes Skills. It shows the project's `CLAUDE.md` or `AGENTS.md`, which a person can edit there, and lists the project's Claude hooks and skills. What About holds that is a setting moves to the project's Settings page (TICKET-85), and what it holds that the Dashboard already says (counts, what is running) is removed.

The plan settles with the owner how an edit reaches the project: the file is in the project's checkout, which the cockpit reads and does not write today.

## Why

The owner's words, above. What an agent is told in a project, and which hooks and skills it has there, is what a person wants to see and change in one place; the page today is mostly facts that are elsewhere.

## Done when

- The project's bar has Skills where About was, and the old address leads to it.
- The page shows the project's `CLAUDE.md` or `AGENTS.md`, and a person edits it there; how the edit reaches the checkout is as the plan decided, and the page says when it has not reached it.
- The page lists the project's hooks and its skills, each with what it does.
- Nothing of the Dashboard is on the page, and each setting About held is on the project's Settings page.
- The README's row for the page says what it is now.
