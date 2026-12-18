---
title: Jira as a ticket source the cockpit reads itself: a module a project turns on, off by default
status: review
ticket_number: 74
type: feature
created: 2026-12-17
---

# TICKET-74: Jira as a ticket source the cockpit reads itself: a module a project turns on, off by default

## Summary

The owner said on 2026-12-17: "I feel like even the jira should go in core and we still have the modules and ability to turn on and off". Reading tickets from Jira is to be the cockpit's own, as a module a project turns on.

Made ready on 2026-12-17 on the owner's word: "i would like to finish off the remaining cockpit tickets".

Today a tool outside the cockpit does it: it copies a Jira ticket into the cockpit under the ticket's own key through `ticket:import`, and posts the project's run events to `/work-items/v1/events`. This ticket asks for the cockpit to do the reading itself. A project names Jira as where its tickets come from; its tickets are read from Jira under their own keys; Jira stays the truth; and the credentials are never stored in the repository and never shown. The module is off by default.

## Why

A team whose tickets live in Jira has to build and run a bridge of its own before the cockpit can show a run beside its ticket. Each such bridge reads Jira a little differently, and none of them is tested with the cockpit. Having it in core, switched on per project, gives one way that is tested, and costs a project that does not use Jira nothing.

## Done when

- A project can be set to take its tickets from Jira: which site, which Jira project, and which credentials to use. Until someone does, nothing of Jira is asked for, shown or contacted.
- With it on, a ticket of that Jira project is in the cockpit under its own key, with its title, its description and its state, and a run's events for that key attach to it.
- Jira stays the truth: the cockpit reads and does not write to Jira, a ticket read from Jira is not edited in the cockpit, and what the cockpit shows says when it was last read.
- The credentials are not in the repository, are not printed by a command, a tool, a log or a page, and are given to the cockpit in a way the README names.
- When Jira cannot be reached or refuses, the cockpit says so on the project's tickets page and keeps what it last read.
- With the module off for a project, or turned off again, its pages, tools and commands are as they are today, and `ticket:import` and `/work-items/v1/events` work as they do now.
- Tests use a stand-in for Jira's API: none of them needs a Jira site.
- The README and `docs/design.md` say how a project turns it on, what is read, how often, and what is not built (writing back to Jira).
