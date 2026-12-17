---
title: A one-time sign-in link: a command on the host makes a link that signs one person in once, for a few minutes
status: backlog
ticket_number: 68
type: feature
priority: 1
created: 2026-12-17
---

# TICKET-68: A one-time sign-in link: a command on the host makes a link that signs one person in once, for a few minutes

## Summary

`cockpit user:login <username>` makes a link that signs that person in to the cockpit's pages once, the way `drush uli` does for Drupal. Whoever can run commands on the host can already set anyone's password (`cockpit:user:password`), so the link gives the host nothing new; it saves a person typing a password, and lets an agent that drives a browser for a person open the cockpit as them without ever holding their password.

## Why

The owner works with an agent that drives the browser for them. A build of the app signs everyone out, and the agent must not be given the person's password to sign them back in.

## Done when

- `cockpit user:login <username>` prints one link (`/login/once/<token>`) and how long it lasts. `--open` opens it in the host's browser instead and prints no token. An unknown username is refused in plain words.
- The token is random (32 bytes), kept only as a hash, good for one use and for five minutes; making a new one for a person ends their earlier ones.
- Opening a good link signs the person in exactly as the sign-in form does (session renewed, last sign-in recorded) and goes to the dashboard. A used, expired or unknown link goes to the sign-in form with one sentence, the same for all three.
- The route answers GET only, is throttled like the sign-in form, and says `Cache-Control: no-store` and `Referrer-Policy: no-referrer`. The token reaches no log, activity record or event.
- The activity record says a one-time link was made for whom, and that it was used, without the token.
- There is no MCP tool, API route or page that makes a link: only the command on the host. A test holds that.
- It does not open a person's Vault: the vault password is still asked.
- The README says what it is for and that it is as strong as access to the host.
