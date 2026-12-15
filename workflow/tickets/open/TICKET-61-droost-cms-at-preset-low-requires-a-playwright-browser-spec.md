---
title: droost_cms at preset low requires a Playwright browser spec, and the project has no Playwright setup (droost_cms, droost/workflow)
status: backlog
ticket_number: 61
type: bug
created: 2026-12-15
---

# TICKET-61: droost_cms at preset low requires a Playwright browser spec, and the project has no Playwright setup (droost_cms, droost/workflow)

## Summary

A droost_cms project at `preset: low` either has what droost's required browser gate needs, or that gate is not required there. This belongs to droost_cms and droost/workflow; it is filed here because it decided how TICKET-1's live run ended.

## Why

TICKET-1's spec took `low` to run static checks and no test suite. At `low` droost runs playwright as required, and droost-cms-latest has no `package.json`, Playwright config or browser specs. In attempt 4 the test phase failed on "required, and the run changed no browser spec" three times; the agent asked, `live-run` declined adding Playwright (the ticket asked for one module, and Playwright's browsers install outside the project) and declined a waiver, and the run reached complete only through droost's own deferral once its two loops were spent, with a follow-up ticket filed.

## Done when

- droost_cms's project template has a Playwright setup droost's browser gate can run, or its droost.yml at `low` does not require the gate.
- droost/workflow's description of `low` says the browser gate is required.
