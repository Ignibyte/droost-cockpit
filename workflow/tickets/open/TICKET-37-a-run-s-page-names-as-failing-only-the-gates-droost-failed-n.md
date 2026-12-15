---
title: A run's page names as failing only the gates droost failed, not those that were off, labelled or waived
status: backlog
ticket_number: 37
type: bug
created: 2026-12-15
---

# TICKET-37: A run's page names as failing only the gates droost failed, not those that were off, labelled or waived

## Summary

A run's page and the Runs list name as failing only the gates whose verdict is a failure (`failed`, `error-tool-missing`, `error-tool-failed`), not those that were `off`, `labelled`, `reported`, `waived` or `skipped-no-site`.

## Why

`Runs::failing()` skips only `passed`, `skipped` and nothing. On the live run's page an attempt read "code, attempt 1: failing phpcs, phpstan, eslint, stylelint, prettier, phpunit, mutation, coverage", where six of those were off by the `low` level and house_rules, which passed, was not named. The page's own line gave droost's verdicts wrongly (AC-6 of TICKET-1).

## Done when

- An attempt whose gates are off, labelled or waived reads as passed for those gates on the run's page.
- A PHPUnit test over a recorded `phase.attempted` with off and labelled gates.
