---
title: The two findings of a code scan are settled: the redirect back to a page and the ticket form are each shown safe by a test, or fixed
status: review
ticket_number: 67
type: bug
created: 2026-12-17
---

# TICKET-67: The two findings of a code scan are settled: the redirect back to a page and the ticket form are each shown safe by a test, or fixed

## Summary

A code scan (Snyk Code, 2026-12-16, over `droost-cockpit/src`) names two findings, both in code older than the desk pages: an open redirect in `WebController::back()` (about line 224) and a request forgery from the server in `TicketController` (about line 87). Read by eye, `back()` already takes only a path that starts with one `/`, has no `//` and no backslash, and the ticket form fetches no address. Both look like false alarms, and neither is shown to be one by a test.

## Why

A finding that is only believed false is still open. A test that holds the rule keeps it false when the code changes, and lets the scan's finding be marked as answered with a reason.

## Done when

- A test holds that `back()` never leaves the cockpit: `//host`, `/\\host`, `https://host`, a path with a control character or an encoded slash, each goes to the named route instead.
- It is settled what the scan follows in the ticket form to an outgoing request; if there is one, the address is one the cockpit made and never one a form gave, and a test holds it; if there is none, the reason is written down.
- Whatever turns out real is fixed, with its test.
- The scan is run again over `src` and what it still names is written in the ticket with the reason.

## Read on 2026-12-16, changing nothing

- The only place under `src` that makes an outgoing request is `Domain/Connectors.php` (Symfony's HTTP client). Every `file_get_contents` under `src` reads a local file in a command (`Cli/`). The run starts from there: can anything the ticket form takes reach `Connectors`?

## The scan run again, 2026-12-17, at 16a5a19

Snyk Code over `droost-cockpit/src` names three things:

- **Open redirect, `WebController::back()` (medium): still named, answered.** The scanner follows `_back` to the redirect and does not read the two patterns in front of it. `tests/BackTest.php` holds that 29 bad forms go to the named route.
- **Request forgery, `TicketController` (high): still named, a false alarm.** What it follows ends at `WebController::field()`, at `$request->request->get($name)`: it takes reading a posted form's field for an HTTP GET. No request is made. `tests/BackTest.php` holds that the ticket form asks nothing of the HTTP client.
- **New, `Domain/Vaults.php` line 130 (low): "non-post-quantum cryptography".** libsodium's `crypto_box_seal` is X25519. Not a fault today and not part of this ticket; left as it is.

`composer audit --locked` at the same commit: no advisory.
