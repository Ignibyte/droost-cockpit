---
title: The pages update as things happen, without asking every few seconds
status: backlog
ticket_number: 5
type: feature
priority: 50
created: 2026-12-14
---

# TICKET-5: The pages update as things happen, without asking every few seconds

## Summary

The parts of a page that change (the board, the runs, the agents, the questions) change when the cockpit knows of something new, pushed to the browser.

## Why

The pages poll every few seconds. A question an agent is waiting on can sit unseen for that long, each open page asks whether or not anything changed, and a run's events arrive in lumps.

## Done when

- A question raised by an agent shows on an open Questions page without the page asking again.
- A run's event shows on its open page as it is taken in.
- A browser or a proxy that cannot hold a stream still gets the page, by asking as it does today.
- It works in FrankenPHP as the add-on runs it, and behind ddev's router.

## Notes

Server-sent events are the small thing; Mercure comes with FrankenPHP. The plan says which and why.
