---
title: A ticket's worktree is landed on a person's word: its branch merged and the worktree removed
status: backlog
ticket_number: 31
type: feature
created: 2026-12-15
---

# TICKET-31: A ticket's worktree is landed on a person's word: its branch merged and the worktree removed

## Summary

On a person's word, a ticket's worktree is landed: its branch `cockpit/<ticket id>` merged into the checkout's branch, the gates run, and the worktree removed; when any step fails, what was done is undone and the person is told why.

## Why

TICKET-11 keeps a ticket's worktree and branch and leaves merging and removing to a person with git. The Drupal cockpit's `land` took a database dump, merged, ran the gates and undid all three on failure. TICKET-11's follow-up 4.

## Done when

- A person lands a ticket's worktree on the ticket's page or with a command, and nothing lands without them.
- A merge that conflicts, or gates that fail, leave the checkout and the branch as they were, and say why.
- A landed ticket's worktree is removed and its branch deleted only once its commits are on the checkout's branch. 
