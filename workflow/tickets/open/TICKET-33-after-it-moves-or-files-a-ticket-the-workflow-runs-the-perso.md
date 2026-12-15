---
title: After it moves or files a ticket, the workflow runs the person's own command to bring the cockpit up to date
status: backlog
ticket_number: 33
type: feature
created: 2026-12-15
---

# TICKET-33: After it moves or files a ticket, the workflow runs the person's own command to bring the cockpit up to date

## Summary

After the workflow moves a ticket or files one (`workflow ticket move`,
`workflow ticket new`) and a cockpit is named in `workflow/state/cockpit.env`,
it runs the person's own `ticket:import --update` so the cockpit's copy is
up to date, without anyone typing it.

## Why

Since TICKET-12 the cockpit mirrors the files, but a person's ready, done
or new ticket reaches it only when the import is typed, so the board is
behind until then. The import has to run as the operator at the cockpit's
command line, not with an agent seat's token.

## Done when

- Moving a ticket to ready or done in the files shows on the cockpit's
  board without a second command.
- A cockpit that is not running never fails the move; it says so in one line.
- No agent seat sets a ticket ready or done in the cockpit.
