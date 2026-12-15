---
title: The supervisor's and the workflow's tests run on Node 22, as the supervisor's engines promise, so the check passes on GitHub
status: backlog
ticket_number: 62
type: bug
priority: 5
created: 2026-12-15
---

# TICKET-62: The supervisor's and the workflow's tests run on Node 22, as the supervisor's engines promise, so the check passes on GitHub

## Summary

The first push to GitHub (run 49581529277, 2026-12-15) failed: phpcs,
phpstan, phpunit and versions_agree passed, and supervisor_tests and
workflow_tests failed in under a second with "Cannot find module
.../workflow/test" (and the same for the supervisor's `test/`). The runner
has Node 22, as `.github/workflows/ci.yml` asks, and on Node 22
`node --test <folder>/` reads the folder as a module. Here, on Node 26, the
same commands pass. The supervisor's `package.json` says `"node": ">=22"`.

## Why

The check on every push is red for a reason no change of the cockpit holds,
and TICKET-2's manual criterion (AC-8) was seen on Node 26 only.

## Done when

- `npm test --prefix droost-cockpit/supervisor` and the workflow's own tests
  pass on Node 22 and on Node 26 (named test files or a glob Node 22 takes,
  in the supervisor's `package.json` and in the levers' `workflow_tests`
  command, a lever a person changes between runs).
- The check on GitHub passes on a push.
