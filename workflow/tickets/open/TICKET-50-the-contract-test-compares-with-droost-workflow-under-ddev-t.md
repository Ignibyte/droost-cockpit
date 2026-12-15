---
title: The contract test compares with droost/workflow under ddev too
status: backlog
ticket_number: 50
type: task
created: 2026-12-15
---

# TICKET-50: The contract test compares with droost/workflow under ddev too

## Summary

`ContractDocumentTest::testTheContractIsDroostWorkflowsOwn` compares the
contract with droost/workflow's copy wherever PHPUnit runs, under ddev and
on GitHub's runner too.

## Why

It reads a `droost_workflow` folder beside this checkout, and is skipped
without it. PHPUnit runs in ddev's web container, where that folder is
never mounted, so the comparison is skipped here and on the runner, and
`workflow ci` passes over a contract that may have drifted.

## Done when

- The comparison runs under ddev on this machine (droost/workflow mounted
  into the container, or the check moved to a host-side test).
- On the runner it compares with droost/workflow's published copy, or says
  plainly why it is skipped.
