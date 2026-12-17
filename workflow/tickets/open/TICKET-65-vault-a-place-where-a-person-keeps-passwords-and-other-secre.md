---
title: Vault: a place where a person keeps passwords and other secrets sealed, each person's own and no one else's
status: review
ticket_number: 65
type: feature
created: 2026-12-17
---

# TICKET-65: Vault: a place where a person keeps passwords and other secrets sealed, each person's own and no one else's

## Summary

The cockpit gets a Vault: a place where a person keeps passwords and other secrets sealed. Each person has one vault, made the first time they set a vault password, which is its own and not the one they sign in with. Adding an item needs no password; showing or removing one asks for the vault password every time, and nothing unlocked is kept anywhere. `Vault` is in the navigation after To-do. It is each person's own, and a person's alone: no agent's seat, no manager's seat, no MCP tool, no `cockpit` command, no API route, no event, no extension point and no other person, an admin included, reads an item's value or learns the vault password.

## Why

A person who works with agents has passwords and keys to keep near the work, and the one place they must never be is where an agent can read them. The owner asked for a Vault in the cockpit's core, with nothing in it specific to one company, so that any cockpit has it. The cryptography is the one already designed and tested in another product (libsodium only), ported and not invented.

## Done when

- Two tables kept by a migration: a person's vault (the person, a public key, the private key locked, a salt, the cost, the wrong tries in a row, the time to wait until) and its items (the vault, a name of at most 120 characters, the sealed value, when it was added and changed). Deleting a person deletes their vault and its items.
- A value (at most 16,384 bytes) is sealed to the vault's public key with `crypto_box_seal`. The private key is locked with `crypto_secretbox` under a key made from the vault password with Argon2id (`crypto_pwhash`), its cost kept beside it. The vault password (12 to 1024 characters, typed twice) is never stored, and nothing unlocked outlives the request: no session, cookie, cache, file or log. An item's name and dates are not encrypted, and the page says not to put a secret in a name.
- The rules are in a domain service, each refusal a `CockpitError` in plain words: set up once; add an item; list names; show one value for the vault password; remove one for the vault password; change the vault password for the old one, the items untouched.
- Five wrong passwords in a row make the vault wait 60 seconds, during which the right one is refused too and told how long is left; a right password resets the count. The count and the wait are in the database, per vault, and two requests at once cannot both get a free try.
- Removing an item deletes its row for good. It does not go through the Removed log and leaves no copy.
- Only a person signed in, on their own vault. A seat is refused before anything is read. Another person's item is "no such item", for an admin too.
- `/vault`: the form that sets the vault password, with the warning that it cannot be recovered; then the names with their dates, a form to add, Show and Remove per item, each a POST that asks for the vault password, and a form to change the vault password. Every form has a CSRF token. A shown value is in the answer to that POST only. Every Vault response says `Cache-Control: no-store`. Signed out goes to sign in.
- No value, vault password or key reaches a log, the session, the activity logs, the pages' stream or an error page.
- There is no MCP tool, prompt or resource, no `cockpit` command, no API route, no event, no dashboard panel and no search entry for the vault, and tests hold that.
- PHPUnit tests over the test database cover all of the above, with a low Argon2id cost passed by the tests only.
- The README, `docs/design.md` and `docs/extending.md` say what is now true: no recovery of a lost vault password, no sharing, no seat or tool ever reads it, no export or import, no second factor.
