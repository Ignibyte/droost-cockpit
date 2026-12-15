---
title: The MCP server speaks revision 2026-07-28 beside the three it speaks
status: backlog
ticket_number: 26
type: feature
created: 2026-12-15
---

# TICKET-26: The MCP server speaks revision 2026-07-28 beside the three it speaks

## Summary

The cockpit's MCP server answers a client of revision 2026-07-28 of the Model Context Protocol (`server/discover`, the protocol version in every request, no `initialize`) as well as clients of 2025-06-18, 2025-03-26 and 2024-11-05.

## Why

TICKET-7 built sign-in to the 2026-07-28 revision's authorization rules, but the server still speaks only the three earlier revisions, all of which begin with `initialize`. Claude speaks the earlier ones today, so nothing is broken; a client that speaks only the current revision would not get past the first message.

## Done when

- A client of 2026-07-28 discovers the server, lists its tools and calls one, without `initialize`.
- A client of each of the three earlier revisions is answered as before, over HTTP and over stdio.
- `Server::PROTOCOLS` and the README say which revisions the server speaks. 
