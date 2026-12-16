---
title: A tag that is not the version fails the check
status: in_progress
ticket_number: 49
type: task
created: 2026-12-15
---

# TICKET-49: A tag that is not the version fails the check

## Summary

A push of a tag whose name is not the version the four places name
(`versions_agree`) fails the check.

## Why

TICKET-2's check runs on tags too, and holds the four places to one number,
but nothing holds a tag to that number. A release tagged 0.5.0 whose
`/health` says 0.4.0 would pass.

## Done when

- On a push of a tag, the check fails and says both numbers when the tag is
  not the version the four places name, and passes when it is.
