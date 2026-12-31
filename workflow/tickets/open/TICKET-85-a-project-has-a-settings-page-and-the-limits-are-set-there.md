---
title: A project has a Settings page, and the limits are set there, per project, and no longer on the Dashboard
status: review
ticket_number: 85
type: feature
priority: 23
created: 2026-12-30
---

# TICKET-85: A project has a Settings page, and the limits are set there, per project, and no longer on the Dashboard

## Summary

The owner said on 2026-12-30: "limits over all projects goes into settings", and later the same day: "limits should be per project settings (it was on the top layer and i asked to go with settings but lets not do global settings per project)", and of a project's pages, "Need a settings here". He asked for the ticket to be made and run, so it was made ready on his word.

Each project gets a Settings page, in its own bar. The limits are set there, for that project: how many of its tickets are worked at once and what a day may cost. The form of limits on the Dashboard goes away, and there is no Settings page for the whole cockpit. The Settings page is also where the settings that About holds today move to (TICKET-90).

The plan settles with the owner what becomes of the two limits over all projects themselves, which hold whatever a project's own limits say: whether they stay as numbers an admin sets somewhere, or go, leaving each project's limits as the only ones. The rule of who sets a limit does not change without his word (TICKET-80 is still his to decide).

## Why

The owner's words, above. A limit is thought of project by project, the form is the largest thing on an admin's Dashboard, and a project has no place for its settings.

## Done when

- A project's bar has Settings, and the page sets that project's limits, held to what they are held to today, and says who last changed them and when.
- The Dashboard has no form of limits; it still says what is used against each limit.
- There is no Settings page for the whole cockpit, and what became of the limits over all projects is as the owner decided in the plan, and `docs/design.md` says so.
- Who may set a project's limits is who may today, and someone who may not is not shown the form.
- The check of actions (`cockpit actions`) names the new address for each action that moved.
- The README's rows for the Dashboard and for a project's Settings say where the limits are set.
