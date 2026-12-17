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

## Read on 2026-12-16, changing nothing

- `composer audit --locked` names more than the scan did: 62 advisories over 16 packages. High: `symfony/http-foundation` (3), `symfony/http-kernel` (2), `symfony/cache` (2), `symfony/security-bundle` (1), `symfony/security-http` (1), `symfony/browser-kit` (1, tests only). The rest medium or low, in `symfony/http-client` (7), `symfony/routing` (5), `symfony/framework-bundle` (4), `symfony/security-core` (3), `twig/twig` (9), `league/commonmark` (3) and four more.
- A dry run of `composer update "symfony/*" twig/twig --with-dependencies` moves 45 packages and installs or removes none: Symfony 7.4.8–7.4.26 to 7.4.25–7.4.27, `twig/twig` 3.30.0 to 3.31.1, and with them `doctrine/collections`, `masterminds/html5`, `monolog/monolog` by a patch or minor.
- `league/commonmark` is not moved by that command. Its three advisories need it named in the update too, and "Done when" holds either way: the audit must name nothing.
- Not known until the run: whether 7.4.27 and 3.31.1 close every advisory, and whether the suite passes on them.
