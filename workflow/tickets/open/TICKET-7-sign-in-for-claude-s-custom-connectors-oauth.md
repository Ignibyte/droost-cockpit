---
title: Sign-in for Claude's custom connectors (OAuth)
status: backlog
ticket_number: 7
type: feature
priority: 70
created: 2026-12-14
---

# TICKET-7: Sign-in for Claude's custom connectors (OAuth)

## Summary

Let a person add the cockpit's MCP endpoint as a custom connector in Claude, signing in as themselves instead of pasting a seat's bearer token.

## Why

Over HTTP the MCP endpoint takes a bearer token only. Claude's custom connectors sign in with OAuth, so today the cockpit reaches Claude Desktop over stdio (a `docker exec`), which works only on the machine the cockpit runs on.

## Done when

- A person adds the cockpit's `/mcp` as a custom connector and signs in on the cockpit's own page.
- What the connector may do is what a manager's seat of that person may do, and the cockpit keeps that it came through the connector.
- A bearer token still works as it does today.

## Notes

Read the MCP specification's authorization section as it stands on the day: it has changed more than once.
