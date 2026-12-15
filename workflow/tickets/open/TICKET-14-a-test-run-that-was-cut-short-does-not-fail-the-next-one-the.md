---
title: A test run that was cut short does not fail the next one: the sign-in throttle is cleared before each test
status: backlog
ticket_number: 14
type: chore
priority: 130
created: 2026-12-15
---

# TICKET-14: A test run that was cut short does not fail the next one: the sign-in throttle is cleared before each test

## Summary

The cockpit counts wrong passwords for a name and refuses sign-in for a
quarter of an hour after five. In the test environment that count is kept
in a cache (`cache.rate_limiter`) that outlives the PHPUnit process. The
tests that sign in through the form (`droost-cockpit/tests/PeopleTest.php`)
give a wrong password on purpose and then a right one, which resets the
count. A run that stops between the two, or two runs over `cockpit_test` at
once, leaves the count standing, and every form sign-in of the next run
fails with too many attempts though nothing is wrong with the code.

## Why

It happened on 2026-12-14 while TICKET-6 was built: two PHPUnit runs
overlapped, and the next run failed at each sign-in until the pool was
cleared by hand
(`php bin/console cache:pool:clear cache.rate_limiter --env=test`). A gate
that fails for a reason the diff does not hold costs a builder an
afternoon, and the workflow's `phpunit` gate is one such run.

## Done when

- A test run starts with no wrong sign-ins counted, whatever the run before
  it left: after five wrong passwords for a name are counted and the
  process ends, the next run's form sign-ins for that name pass.
- The throttle itself is still held by a test: five wrong passwords for a
  name refuse the sixth.
- `workflow/README.md` or `AGENTS.md` says that two PHPUnit runs do not
  share `cockpit_test`, in a sentence.
