---
title: The pages' stream goes through FrankenPHP's Mercure hub, for a cockpit with more open pages than PHP workers
status: backlog
ticket_number: 19
type: feature
created: 2026-12-15
---

# TICKET-19: The pages' stream goes through FrankenPHP's Mercure hub, for a cockpit with more open pages than PHP workers

## Summary

The pages' stream (`/live`, TICKET-5) is held by PHP, one worker for each
open page, at most `COCKPIT_LIVE_STREAMS` at once; the pages beyond that
ask every few seconds. Publish the rows of the `changes` table through
FrankenPHP's Mercure hub instead, so any number of open pages are told.

## Why

A team with many open pages, or one person with many tabs, runs out of
places, and those pages go back to asking on a timer. A hub costs no PHP
worker. What stood in the way (docs/design.md, "The pages are told, and
still ask"): the stdio server and the watch would publish over HTTP with a
signed token; ddev's nginx-fpm project and a cockpit without Docker have no
hub; and a subscriber's token would keep a person taken out of a project
listening until it expires.

## Done when

- A cockpit served by FrankenPHP with the hub on tells any number of open
  pages, and one without a hub keeps `/live` as it is.
- A change kept by `cockpit mcp` or the watch reaches a page as one kept by
  the web server does.
- A person taken out of a project hears no more of it within the time the
  owner agrees. 
