---
title: An app with no client document can register itself with the cockpit
status: backlog
ticket_number: 27
type: feature
created: 2026-12-15
---

# TICKET-27: An app with no client document can register itself with the cockpit

## Summary

An app that publishes no client document can still be let in by a person: it registers itself with the cockpit (OAuth dynamic client registration), on terms that keep strangers from making the cockpit write rows.

## Why

TICKET-7 knows an app only by its client document and takes no registration, as the current revision of MCP prefers and as Claude and Claude Code need. If an app that is wanted turns out to have no client document, it cannot connect. Registration is an address anyone on the internet can call, so it needs limits that TICKET-7 had no reason to decide.

## Done when

- An app with no client document, from a host `COCKPIT_CONNECTOR_HOSTS` lets in, registers and a person lets it in on the same page that asks today.
- Registration is limited in how often and how much it writes, and a registration no person ever said yes to is forgotten.
- The authorization server's metadata names the registration endpoint only while it is on. 
