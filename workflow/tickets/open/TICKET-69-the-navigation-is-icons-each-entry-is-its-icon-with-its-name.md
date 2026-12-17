---
title: The navigation is icons: each entry is its icon, with its name on hover and for a screen reader
status: backlog
ticket_number: 69
type: feature
created: 2026-12-17
---

# TICKET-69: The navigation is icons: each entry is its icon, with its name on hover and for a screen reader

## Summary

Every entry of the navigation already has an icon beside its name (`templates/_ui.html.twig`, `nav_list`; the icons are in `templates/_icons.html.twig`). The owner wants the navigation to be icons only, if possible: a narrow rail of icons, each with its name shown on hover and on keyboard focus, so the pages get the width.

## Why

With Scratchpad, To-do, Vault and an extension's pages added, the navigation is long and its names take a column of every page.

## Done when

- The navigation is a rail of icons. An entry's name is not shown in the rail; it shows beside the icon on hover and on keyboard focus, and is still the link's name for a screen reader (`aria-label` or text hidden from sight only, never `title` alone).
- A section (a project's name, "Cockpit", an extension's own) is still told apart: a divider with the section's name on hover and as the list's `aria-label`.
- A count (open questions) stays visible, as a small badge on the icon.
- The page that is open is still marked (`aria-current="page"` and to the eye).
- Every core entry has an icon of its own, no two alike; an extension's entry that names an icon that does not exist gets the default one and is not left blank.
- A person can turn the names back on with one control in the rail, and the choice is kept for them (no account setting: the browser keeps it).
- On a narrow screen the navigation behaves as it does today.
- Tests hold the names for a screen reader, the current page's mark, the count, and the default icon.
- `docs/extending.md` says an entry's icon is now what a person sees first, and which icon names exist.
