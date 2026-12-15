---
title: A ticket's worktree under ddev is a site of its own, with its own address, database and settings
status: backlog
ticket_number: 30
type: feature
created: 2026-12-15
---

# TICKET-30: A ticket's worktree under ddev is a site of its own, with its own address, database and settings

## Summary

Under ddev, a ticket's worktree (`.worktrees/<ticket id>`, from TICKET-11) gets a site of its own: an address, a database copied from the site's, and settings that point at it, so that a droost run in a Drupal site can be worked in a worktree.

## Why

TICKET-11 made a worktree files and a branch only. Under ddev the web container serves the checkout, there is one database, and git in the container cannot read a worktree the host made, so droost cannot work a Drupal site's ticket from a worktree, and two agents cannot both build a Drupal site at once. The Drupal cockpit gave each worktree a database `wt_<name>`, a `settings.php` and an address `<name>.<project>-wt.ddev.site` (`druplit/app/src/Worktree/WorktreeJob.php`). TICKET-11's follow-up 3.

## Done when

- A supervisor started with `--worktrees` in a ddev project can give a ticket's worktree its own address, database and settings, and the session's page names the address.
- droost, run for a ticket in its worktree, reads the worktree's git and builds against the worktree's site.
- The site's own database and the checkout's settings are left as they were. 
