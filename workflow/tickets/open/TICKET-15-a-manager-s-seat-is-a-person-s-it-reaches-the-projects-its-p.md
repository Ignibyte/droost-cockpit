---
title: A manager's seat is a person's: it reaches the projects its person is in
status: backlog
ticket_number: 15
type: feature
created: 2026-12-15
---

# TICKET-15: A manager's seat is a person's: it reaches the projects its person is in

## Summary

A manager's seat reaches what it is bound to, whoever is given its token.
Bound to no project (`desk`, which `cockpit setup` makes) it reaches every
project over MCP and `/work-items/v1`. Since TICKET-3 a person sees only the
projects they are let into, on the pages. A person who is handed the `desk`
seat's token, or whose desktop app sits in it, still reaches every project
through the tools.

This ticket lets a manager's seat be a person's: the seat names the person
it is for, and then it reaches the projects that person may use
(`User::mayUse()`), no more. A seat that names nobody is as today.

TICKET-7 (sign-in for Claude's custom connectors) may take this instead:
its connector signs in as a person, and what it reaches would be that
person's.

## Why

TICKET-3 left seats alone, as its ticket asked, and says so in the README:
give `desk` to an admin only, and make a manager's seat bound to one project
for anyone else. That holds while an admin remembers it. A person in three
projects needs three seats and three connections in their desktop app, and
one seat handed to the wrong person shows them every project. The rule
about who sees a project should not rest on which token was handed out.

## Done when

- A manager's seat can name the person it is for, when it is made on the
  Agents page and with `cockpit seat:add`, and the Agents page shows whose
  it is.
- Over MCP and `/work-items/v1`, a seat that names a person reaches the
  projects that person may use: a project they are not in is refused as one
  that is not there, and is in none of the seat's lists, the overview and
  `cockpit_check` included.
- Letting the person into a project or taking them out holds for the seat
  from its next request.
- A seat that names nobody reaches what it reaches today, and an agent's
  seat is unchanged.
- What the seat does is still recorded as the seat's, and whether a person
  signed in or a seat gave an answer is still kept apart.
- The README's "Who may do what" says which seat to give whom in its new
  words.
