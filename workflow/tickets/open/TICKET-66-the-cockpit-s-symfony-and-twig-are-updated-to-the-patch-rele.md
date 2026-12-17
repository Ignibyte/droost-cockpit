---
title: The cockpit's Symfony and Twig are updated to the patch releases that close the eleven advisories a dependency scan names
status: backlog
ticket_number: 66
type: bug
priority: 1
created: 2026-12-17
---

# TICKET-66: The cockpit's Symfony and Twig are updated to the patch releases that close the eleven advisories a dependency scan names

## Summary

A dependency scan (Snyk, 2026-12-16) names eleven advisories in what `droost-cockpit/composer.lock` holds: `symfony/http-kernel` v7.4.23 (one of high severity), `symfony/framework-bundle`, `symfony/routing`, `symfony/security-core` and `symfony/security-http` v7.4.23, `symfony/doctrine-bridge` v7.4.22 and `twig/twig` v3.30.0 (medium). `composer.json` asks for `symfony/*: 7.4.*`, so the fix is a patch update inside 7.4 and Twig 3, with no change of what is required.

## Why

The cockpit is public and holds sign-ins, seats' tokens and now a Vault. The versions were already in `main` before the desk pages (TICKET-63 to 65), whose only change to the lock file is `ext-sodium`; nothing has looked at them since.

## Done when

- `composer update "symfony/*" twig/twig --with-dependencies` inside 7.4.* and Twig 3, and nothing else moved that does not have to.
- `composer audit --locked` names no advisory, and the same scan names none of the eleven.
- Every gate of the workflow passes: phpcs, phpstan and the whole PHPUnit suite.
- The change log says which versions moved and which advisories each closed.
