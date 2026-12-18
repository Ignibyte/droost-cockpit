---
title: A decision: whether a tool or a command may set the limits over all projects
status: backlog
ticket_number: 80
type: feature
created: 2026-12-18
---

# TICKET-80: A decision: whether a tool or a command may set the limits over all projects

## Summary

An admin sets the limits over all projects on the Dashboard: how many tickets are worked at once, and what a day may cost. No tool and no command sets them, by a decision recorded in `docs/design.md` on 2026-12-15: a project's limits can be loosened by the person's desktop app, and the limit over all projects is "the one no program lifts".

TICKET-76 asks that every action a page offers have a tool or a command. This is the one action it found that has neither and that it did not give one: doing so would undo that decision, and that is the owner's to decide. The check (`cockpit actions`, `Droost\Cockpit\Web\Actions`) names this ticket beside the action until it is decided.

## Why

Either answer is small to build: the rule is `Queue::setOverAll()`, which refuses whoever is not an admin signed in. What is not small is the choice. A tool would let a manager's seat lift the one limit that today holds whatever a program does; a command would let whoever has a shell on the host do it, who can already reach the database.

## Done when

- The owner has said which it is: a manager's tool, a command for the operator, both, or neither.
- If a tool or a command: it is built, held to the page's limits (0 to 500 at once, 0 to 1000000 US dollars a day), and the Dashboard's action names it in place of this ticket.
- If neither: the action is an exception in the check's list, with the reason, in place of this ticket.
- `docs/design.md` says what was decided and why.
