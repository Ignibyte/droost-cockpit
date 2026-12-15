---
title: The gates run on every push, and the add-on can be installed from where it is published
status: backlog
ticket_number: 2
type: task
priority: 20
created: 2026-12-14
---

# TICKET-2: The gates run on every push, and the add-on can be installed from where it is published

## Summary

Give the repository a remote, run the workflow's gates there on every push (phpcs, phpstan, PHPUnit over MySQL, the supervisor's tests, the workflow's tests), and tag a version so `ddev add-on get` can name the repository instead of a path.

## Why

The repository has no remote and no tag: 0.4.0 is on one machine. The README installs the add-on with `ddev add-on get /path/to/droost-cockpit`, "until it is published". The gates run only where someone remembers to run them.

## Done when

- A push runs every gate the levers name, and a failing gate fails the push's check.
- A tagged version installs with `ddev add-on get <owner>/<repository>`, and the README's install line says so.
- The README no longer says "until it is published".

## Notes

Where it is published (which GitHub organisation, public or not) is the owner's to say before this is ready. droost/workflow is at Ignibyte/droost-workflow and has a ci workflow to read.
