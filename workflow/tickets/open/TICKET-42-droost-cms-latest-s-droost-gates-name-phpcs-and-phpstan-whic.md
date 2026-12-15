---
title: droost-cms-latest's droost gates name phpcs and phpstan, which the project does not have, and a gate that could not run spends droost's only retry at low (droost_cms, droost/workflow)
status: backlog
ticket_number: 42
type: bug
created: 2026-12-15
---

# TICKET-42: droost-cms-latest's droost gates name phpcs and phpstan, which the project does not have, and a gate that could not run spends droost's only retry at low (droost_cms, droost/workflow)

## Summary

A project that names phpcs and phpstan in its droost gates has them installed, and droost does not spend a gate's retry on a gate that could not run. This belongs to droost_cms (the project's tooling) and droost/workflow (the retry rule); it is filed here because it ended a live run.

## Why

droost-cms-latest's `droost/droost.yml` names phpcs (Drupal, DrupalPractice) and phpstan, and its `composer.json` has neither drupal/coder nor phpstan. At `low` a gate gets one retry. In attempt 2 of the live run the agent ran the code gate once before installing the tools, the "could not run" spent the retry, and the run could not go on without a person's terminal.

## Done when

- droost_cms's project template requires drupal/coder (with its Composer plugin allowed) and phpstan as dev packages, or its droost.yml does not name those gates.
- droost/workflow does not count an attempt whose gates only could not run against `max_gate_retries`, or says so before the first attempt.
