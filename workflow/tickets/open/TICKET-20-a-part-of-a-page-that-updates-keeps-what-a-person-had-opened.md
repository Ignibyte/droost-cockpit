---
title: A part of a page that updates keeps what a person had opened in it
status: backlog
ticket_number: 20
type: feature
created: 2026-12-15
---

# TICKET-20: A part of a page that updates keeps what a person had opened in it

## Summary

A part of a page that the stream tells to update (TICKET-5) is fetched and
swapped in whole. What a person typed or chose in a form inside it is put
back, but what they opened is not: an opened "the whole record" on a run's
page, or any other `<details>`, closes when the part is replaced.

## Why

With the stream, a run's page or a session's page is replaced each time
its run or its session changes, which is often. A person reading an event's
whole record loses it each time, and has to open it again.

## Done when

- An opened `<details>` inside a part that is replaced is open in the fresh
  copy when the same one is there.
- Nothing else about a refresh changes. 
