---
title: Passwords on a page: a person changes their own, an admin resets one
status: backlog
ticket_number: 6
type: feature
priority: 60
created: 2026-12-14
---

# TICKET-6: Passwords on a page: a person changes their own, an admin resets one

## Summary

A person changes their own password on a page. An admin sets a new one for someone who has lost theirs, on a page as well as with `cockpit user:password`.

## Why

A person is made with `cockpit user:add`, and `cockpit user:password` sets a new password from the cockpit's host. There is no page for either: a person cannot change their own, and an admin who is not at the host's terminal cannot help someone who has lost theirs.

## Done when

- A person signed in changes their password, after giving the one they have.
- An admin sets a new password for another person on a page; the cockpit says it once and does not keep it readable.
- Both are in the activity log, without the password.

## Notes

Reset by mail needs the cockpit to send mail, which it does not. That is a ticket of its own if it is wanted; this one needs no mail.
