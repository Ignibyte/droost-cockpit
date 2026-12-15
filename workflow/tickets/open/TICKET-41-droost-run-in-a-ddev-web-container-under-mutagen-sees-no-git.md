---
title: droost run in a ddev web container under Mutagen sees no .git, so its run has no base commit (droost/workflow)
status: backlog
ticket_number: 41
type: bug
created: 2026-12-15
---

# TICKET-41: droost run in a ddev web container under Mutagen sees no .git, so its run has no base commit (droost/workflow)

## Summary

droost run in a ddev web container works under Mutagen, where `.git` is not synced into the container, or says what to do instead. This belongs to droost/workflow; it is filed here because the cockpit's supervisor and README lead an agent into it.

## Why

ddev's Mutagen configuration ignores `/.git`. In attempt 1 of the live run droost ran in the container (`ddev exec`), the run opened with `base_commit: null`, phpcs and phpstan could not be scoped to the ticket, and the house rules gate could not read the run's diff ("house_rules could not run (exit 1): the run's diff could not be read").

## Done when

- droost under ddev with Mutagen either reads git from the host's checkout or refuses to open a run with no base commit, with a message that says to run droost on the host.
- This repository's README says, for the supervisor, that droost is run on the host.
