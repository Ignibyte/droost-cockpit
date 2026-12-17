# TICKET-66: The cockpit's Symfony and Twig are updated to the patch releases that close the eleven advisories a dependency scan names

## Summary

A dependency scan named eleven advisories in what the cockpit's lock file
holds, and `composer audit --locked` names more: 62 advisories over 16
packages (thirteen Symfony 7.4 components, `twig/twig` 3.30.0 and
`league/commonmark` 2.10.7). The cockpit is public and holds sign-ins,
seats' tokens and a Vault, so the lock file is moved to the patch releases
that close them.

What is done:

- **One update, inside what is required today.**
  `composer update "symfony/*" twig/twig league/commonmark --with-dependencies`
  in the app's folder. `league/commonmark` is named because the ticket's
  own command does not move it and its three advisories would stay. A dry
  run on 2026-12-17 moves 46 packages and installs or removes none:
  Symfony's components to 7.4.25–7.4.27, `twig/twig` to 3.31.1,
  `league/commonmark` to 2.10.14, and with them `doctrine/collections`,
  `masterminds/html5`, `monolog/monolog` and four `symfony/polyfill-*`.
- **`composer.json` is not changed.** The project's Composer setting
  `bump-after-update` would raise `league/commonmark` from `^2.10` to
  `^2.10.14` after the update; that line is put back, so the file is as it
  was and the lock file's hash of it is the one it has today.
- **A test holds the floor**: each of the sixteen packages is locked at or
  above the first release its advisories do not name, so a later change
  that takes one back fails.
- **The change is written down** in `docs/design.md`, which is where the
  cockpit's changes are written with their date (there is no change log
  file): each package that moved, from which version to which, and which
  advisories each of the sixteen closed.

Left out, by name:

- **Any change to what `composer.json` requires**, and any package the
  update does not have to move.
- **An advisory with no fixed release inside the constraints.** None is
  expected: every advisory the audit names today gives a fixed release in
  7.4, Twig 3 or commonmark 2.10. If one stays, no constraint is widened
  and none is ignored: the run stops and says which.
- **The scan (Snyk) run again.** This run has `composer audit`, not the
  scanner; the scan is the owner's session's to run.
- **The version** is not raised.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What does the cockpit require of Symfony, Twig and commonmark? | every `symfony/*` at `7.4.*`, held there by Flex as well; commonmark at `^2.10`; Twig is not required by name and comes with `symfony/twig-bundle` | `droost-cockpit/composer.json::"symfony/framework-bundle": "7.4.*",`, `droost-cockpit/composer.json::"league/commonmark": "^2.10",`, `droost-cockpit/composer.json::"require": "7.4.*"` |
| Does Composer change `composer.json` on an update here? | yes: `bump-after-update` is on, and the dry run says it would write `require.league/commonmark: ^2.10.14` | `droost-cockpit/composer.json::"bump-after-update": true,` |
| What does the lock file hold of the sixteen packages? | the versions the audit names, among them these | `droost-cockpit/composer.lock::"name": "twig/twig",`, `droost-cockpit/composer.lock::"name": "symfony/http-foundation",`, `droost-cockpit/composer.lock::"name": "league/commonmark",` |
| Is `ext-sodium` in the lock file's platform? | yes, since the Vault | `droost-cockpit/composer.lock::"ext-sodium": "*"` |
| Which gates run when only the lock file and a test change? | PHPUnit (the lock file is under its paths), and phpcs and phpstan once a file under the tests changes | `workflow/workflow.config.mjs::'droost-cockpit/composer.lock',` |
| Is there a change log to write in? | no file of that name; a change and its reason are written in the design document with a date | `docs/design.md::**A one-time sign-in link, made on the host and nowhere else**`, `none: CHANGELOG` |
| Is there a test that reads the lock file's versions? | none; one test names the lock file, for what the image copies | `droost-cockpit/tests/AddOnTest.php::self::assertContains('composer.lock', $copied);`, `none: DependenciesTest` |
| Where is the audit run? | in the web container, in the app's folder; the README's Develop section has the commands of the gates beside it | `README.md::ddev start && ddev composer install` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | `droost-cockpit/composer.json` is byte for byte what it was at the commit the run began at, and the lock file's `content-hash` is the one it had there | `droost-cockpit/tests/DependenciesTest.php::testLockFileIsOfWhatIsRequiredAndStillAsksForSodium`; and manual — a file cannot say what it was at another commit. Seen by Claude (the agent of this run) on 2026-12-17: after the update Composer had written ^2.10.14 for commonmark and a new hash; the line and the hash were put back, git diff of composer.json then printed nothing, the lock file's content-hash was the one at 25a1531, and composer validate said the file is valid with no word of a stale lock file |
| AC-2 | The lock file differs from the commit the run began at only in packages the one update command moved: none is added, none is removed, every `symfony/*` component stays in 7.4, `twig/twig` in 3 and `league/commonmark` in 2.10, and `ext-sodium` is still in its platform section | `droost-cockpit/tests/DependenciesTest.php::testEachFamilyStaysInTheBranchThatIsRequired`, `droost-cockpit/tests/DependenciesTest.php::testLockFileIsOfWhatIsRequiredAndStillAsksForSodium`; and manual — a file cannot say what it was at another commit. Seen by Claude (the agent of this run) on 2026-12-17: the lock file at 25a1531 and the one after were compared package by package: 118 packages in each, the same names, 46 with another version, each of them one the update command printed as upgraded, and no other key of the file differed |
| AC-3 | `composer audit --locked`, run in the app's folder after the update, names no advisory | manual — the audit asks Packagist for today's advisories over the network, which a suite cannot hold steady. Seen by Claude (the agent of this run) on 2026-12-17, in the web container in the app's folder: before the update composer audit --locked ended with "Found 62 security vulnerability advisories affecting 16 packages"; after it, and again after composer.json was put back, it printed "No security vulnerability advisories found." |
| AC-4 | In the lock file, each of the sixteen packages the audit named is at or above the first release none of its advisories names: 7.4.27 for `symfony/http-foundation`, `http-kernel`, `cache`, `security-bundle`, `security-http`, `security-core`, `http-client`, `routing`, `framework-bundle`, `monolog-bridge`, `error-handler`, `dom-crawler` and `browser-kit`; 7.4.24 for `symfony/doctrine-bridge`; 3.31.1 for `twig/twig`; 2.10.9 for `league/commonmark` | `droost-cockpit/tests/DependenciesTest.php::testPackageIsLockedAtOrAboveTheReleaseThatClosedItsAdvisories`, `droost-cockpit/tests/DependenciesTest.php::testFloorsAreTheSixteenPackagesTheAuditNamed` |
| AC-5 | phpcs, phpstan and the whole PHPUnit suite pass on the new versions, with no test removed or weakened | manual — the analysers and the suite are the workflow's own gates, run by its advance and recorded in its report, not something a test of the suite can run. Seen by Claude (the agent of this run) on 2026-12-17 on the new versions, before the gates ran them again: vendor/bin/phpunit ended OK with 363 tests, 38785 assertions and 1 skipped; vendor/bin/phpcs exited 0; vendor/bin/phpstan analyse said No errors. No test was removed or changed; one test file was added |
| AC-6 | `docs/design.md` says, under the date, each package that moved with the version it left and the version it reached, and for each of the sixteen packages the advisories it closed | `droost-cockpit/tests/DependenciesTest.php::testDesignDocumentSaysWhichVersionsMoved` |

## Test plan

`droost-cockpit/tests/DependenciesTest.php`, new, with no database: it
reads `composer.lock` and `composer.json` as text.

- The sixteen floors: AC-4.
- The platform section's `ext-sodium`, the branches the three families are
  in, and that the lock file's hash is the hash of `composer.json`: AC-1
  and AC-2, as far as a file can say.
- The design document names each of the sixteen packages: AC-6.

By hand, at a terminal:

- `git diff` of `composer.json` (nothing) and of the lock file's package
  names and versions against the dry run's list: AC-1, AC-2.
- `composer audit --locked`: AC-3. It asks Packagist for today's
  advisories, so no suite can hold it.
- The gates, as `workflow advance` runs them: AC-5.

## Documentation

- `docs/design.md`: a dated entry among the decisions: the versions that
  moved, the advisories each of the sixteen packages closed, and why
  `composer.json` was left as it was.

## Realized

**Why it was done this way.** What the diff does not show:

- The command was the ticket's with `league/commonmark` added:
  `composer update "symfony/*" twig/twig league/commonmark --with-dependencies`,
  run in the web container in the app's folder. It moved 46 packages and
  added or removed none.
- Composer then bumped `composer.json`, as the project's setting
  `bump-after-update` tells it to: `league/commonmark` from `^2.10` to
  `^2.10.14`, and a new `content-hash` in the lock file. Both were put
  back by hand: the line with `git checkout`, the hash to the value it had
  at 25a1531. The lock file is then what the same update would have
  written with the setting off. `composer validate` and
  `composer install --dry-run` (nothing to install) agreed, and a test
  works the hash out from `composer.json` as Composer does.
- `droost-cockpit/config/reference.php` changed, and nobody edited it:
  Symfony writes it when the cache is warmed, and Composer's script warmed
  it after the update. It is committed as the new releases write it.
- No line of the app's code or of an existing test was changed. The suite
  passed on the new versions as it stood.
- Every advisory had a fixed release inside the constraints. None remains,
  none is ignored, and no constraint was widened.

**What moved.** The sixteen packages the audit named:

| Package | From | To |
|---|---|---|
| league/commonmark | 2.10.7 | 2.10.14 |
| symfony/browser-kit | 7.4.23 | 7.4.27 |
| symfony/cache | 7.4.23 | 7.4.27 |
| symfony/doctrine-bridge | 7.4.22 | 7.4.26 |
| symfony/dom-crawler | 7.4.22 | 7.4.27 |
| symfony/error-handler | 7.4.22 | 7.4.27 |
| symfony/framework-bundle | 7.4.23 | 7.4.27 |
| symfony/http-client | 7.4.26 | 7.4.27 |
| symfony/http-foundation | 7.4.23 | 7.4.27 |
| symfony/http-kernel | 7.4.23 | 7.4.27 |
| symfony/monolog-bridge | 7.4.22 | 7.4.27 |
| symfony/routing | 7.4.23 | 7.4.27 |
| symfony/security-bundle | 7.4.23 | 7.4.27 |
| symfony/security-core | 7.4.23 | 7.4.27 |
| symfony/security-http | 7.4.23 | 7.4.27 |
| twig/twig | 3.30.0 | 3.31.1 |

The other thirty, which closed nothing the audit named: doctrine/collections
3.1.0 to 3.1.1, masterminds/html5 2.12.0 to 2.13.0, monolog/monolog 3.13.0
to 3.14.0, four symfony/polyfill packages (intl-grapheme and mbstring
1.43.3 to 1.44.1, php83 and php86 1.43.0 to 1.44.1), and 23 more Symfony
components, each to 7.4.25, 7.4.26 or 7.4.27. `docs/design.md` has every
one with both versions, and the advisories each of the sixteen closed.

**What was built, and where.**

- `droost-cockpit/composer.lock`: the 46 versions.
- `droost-cockpit/config/reference.php`: as Symfony wrote it.
- `droost-cockpit/tests/DependenciesTest.php`, new: 20 tests (sixteen of
  them one floor each).
- `docs/design.md`: "The patch releases that close what a dependency audit
  named".

**How to check.**

- `ddev exec -d /var/www/html/droost-cockpit composer audit --locked`:
  "No security vulnerability advisories found."
- `ddev exec -d /var/www/html/droost-cockpit vendor/bin/phpunit tests/DependenciesTest.php`.
- `git diff 25a1531 -- droost-cockpit/composer.json` prints nothing.

**The ticket's "Done when", line by line.**

- The update inside 7.4 and Twig 3, nothing else moved that did not have
  to: done, with commonmark named as well; held by AC-1, AC-2.
- The audit names no advisory: seen (AC-3). "The same scan names none of
  the eleven": not done here. This run has no scanner; the scan is to be
  run again by the session that started the run.
- Every gate passes: seen, 363 tests, 1 skipped, as the gates ran them.
- The change log says which versions moved and what each closed: there is
  no change log file, so it is the dated entry in `docs/design.md`; held
  by a test.

**Not verified.** The dependency scan (Snyk) was not run again. Which
eleven advisories it meant was not matched one by one to the audit's 62.
The running cockpits were not rebuilt or looked at: the new versions were
exercised by the suite and the analysers only, in the ddev web container.
The one skipped test was not looked into; it was not compared with a run
of the suite before the update. That the less exact array keys in
`reference.php` come from the new releases was inferred from when the
file changed, not read in Symfony's change log.
