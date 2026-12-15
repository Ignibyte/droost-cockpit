---
title: The runner's diff and cockpit ticket:diff name the files the work added that git does not yet know of
status: backlog
ticket_number: 55
type: feature
created: 2026-12-15
---

# TICKET-55: The runner's diff and cockpit ticket:diff name the files the work added that git does not yet know of

## Summary

The diff the runner sends after each command (`Runner::sendDiff`, `git diff HEAD`) and the one `cockpit ticket:diff` and the Diff tab's form read from a checkout (`Checkout::diff`, `git diff <base>`) also hold each file the work added and nobody has added to git, as the supervisor's diff does since TICKET-36: as a new file with its whole text after the tracked changes, files git ignores left out, a binary file or one over 256 KiB named as binary, and nothing written to the checkout's index.

## Why

Since TICKET-36 the supervisor's diff names new files that git does not track, and the runner's and the cockpit's own read of a checkout do not, so a ticket's Diff tab shows a new module or not depending on which of the three sent it last. The README says so in "What is not built".

## Done when

- A file the work added and did not add to git is in the diff the runner sends, and in the one `cockpit ticket:diff` and the Diff tab's form read, as a new file with its whole text, after the changes to tracked files.
- Ignored files, a nested repository and `.worktrees/` are in neither; a binary new file, or one over 256 KiB, is named as binary with none of its contents.
- Neither writes to the checkout's index or object store.
- The README's line in "What is not built" about the runner and `ticket:diff` comes off.
