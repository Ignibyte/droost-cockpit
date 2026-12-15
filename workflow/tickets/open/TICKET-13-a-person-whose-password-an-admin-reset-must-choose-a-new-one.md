---
title: A person whose password an admin reset must choose a new one at their next sign-in
status: backlog
ticket_number: 13
type: feature
priority: 65
waits_on: TICKET-6
created: 2026-12-15
---

# TICKET-13: A person whose password an admin reset must choose a new one at their next sign-in

## Summary

After an admin resets a person's password on the People page, that person is made to choose a new one the first time they sign in with it, before they reach any other page.

## Why

TICKET-6 has the cockpit make the password an admin hands on and show it once. The admin has seen it, so until the person changes it two people know it. TICKET-6's reset page only tells the admin to ask the person to change it. The owner chose on 2026-12-14 to leave the forced change out of TICKET-6 and file it here: it needs a column, a check on every page and a page that cannot be left.

## Done when

- A person signing in with a password an admin reset is sent to a page that asks for a new one, and reaches no other page until they have given it.
- A password a person chose themselves, on their account page or with `cockpit user:password`, does not send them there.
- The People page shows which people have a password still to be changed.

## Notes

Waits on TICKET-6. Whether `cockpit user:password` at the host counts as a reset is the plan's to decide.
