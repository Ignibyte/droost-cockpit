# TICKET-48: The add-on is installed into a new ddev project on every push, from the checkout and from the latest release

## Summary

Nothing on a push installs the add-on. The check (`ci.yml`) runs this
repository as a ddev project of its own, and one PHPUnit test holds what
`install.yaml` copies to what git tracks. A real install does what no test
here does: it runs the add-on's actions, builds the cockpit's image and
starts it beside a project. TICKET-47 did one by hand.

This run adds a second workflow on GitHub, `.github/workflows/install.yml`,
built as ddev's own add-ons are: `ddev/github-action-add-on-test` and a bats
file, `tests/test.bats`. On every push and pull request it makes a new ddev
project twice:

- **From the checkout:** `ddev add-on get <the checkout>`, `ddev restart`,
  then `/health` on port 8787 must answer ok with the version
  `Cockpit.php` names. `versions_agree` holds the four places to that
  number.
- **From the latest release:** `ddev add-on get Ignibyte/droost-cockpit`,
  `ddev restart`, then `/health` must answer ok with the version ddev says
  it installed, in `.ddev/addon-metadata/droost-cockpit/manifest.yaml`.

If either answer is wrong, the workflow fails.

It is shown working on GitHub, then shown failing. To make it fail, a branch
leaves the migrations out of `install.yaml`'s files, the workflow fails,
and the branch is deleted.

Left out, by name:

- **ddev's HEAD and ARM runners,** which ddev's template runs in a matrix.
  One runner and ddev stable is what a person installing it has.
- **Running the bats file here,** which needs bats, and the levers' `tests`
  naming `tests/`. Both are a person's to add between runs. The criteria
  are seen on GitHub, and one is held by a workflow test.
- **What an update over an earlier install leaves** (TICKET-45).

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What runs on a push today? | `ci.yml`: this repository's own ddev project and `workflow ci`; no add-on is installed | `.github/workflows/ci.yml::run: workflow/bin/workflow ci` |
| What holds the add-on's files today? | a PHPUnit test: what `install.yaml` copies is tracked by git | `droost-cockpit/tests/AddOnTest.php::testEveryEntryTheAddOnCopiesIsTrackedByGit` |
| Which files does the add-on copy, the migrations among them? | `project_files` in `install.yaml` | `install.yaml::  - droost-cockpit/migrations` |
| What does `/health` answer? | `ok` and the version; 503 while migrations are pending | `droost-cockpit/src/Controller/HealthController.php::$pending === [] ? 200 : 503` |
| Where is the version a checkout's install must answer? | `Cockpit::VERSION` | `droost-cockpit/src/Cockpit.php::public const VERSION = '0.4.0';` |
| What does ddev record of an installed add-on? | a manifest with `name`, `repository` and `version` (empty for a folder) | `none: addon-metadata` |
| What does the CI file's test refuse? | a secret or `GITHUB_TOKEN` in `ci.yml`, and any job's own permissions there | `workflow/test/ci.test.mjs::the CI file asks for read access to the contents alone, and names no secret` |
| Is there a bats file or a second workflow? | no | `none: test.bats` |
| Where does the README say what runs on a push? | the paragraph on `workflow ci` | `README.md::runs this one command` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | On GitHub, a push runs the install workflow, which installs the add-on from the checkout into a new ddev project; after `ddev restart`, `/health` on the project's port 8787 answers ok with the version `Cockpit.php` names, and the workflow passes | |
| AC-2 | The same run installs the latest release with `ddev add-on get Ignibyte/droost-cockpit` into a new ddev project; after `ddev restart`, `/health` answers ok with the version ddev's manifest says it installed | |
| AC-3 | On GitHub, a push of a branch whose `install.yaml` leaves out `droost-cockpit/migrations` shows the install workflow failed; the branch is deleted afterwards | |
| AC-4 | The install workflow starts on every push and pull request with no filter of branches, tags or paths, asks for read access to the contents alone, runs the release's test on a push too (no `!release` filter), and its bats file asks `/health` on port 8787 for both installs | |
| AC-5 | The README says that every push installs the add-on from the checkout and from the latest release, and how to run that test on a machine with bats | |

## Test plan

AC-4 is a workflow test in `workflow/test/ci.test.mjs` that reads
`install.yml` and `tests/test.bats`. AC-1 to AC-3 are seen on GitHub.
The work is pushed first on a branch, `ticket-48`, until the install
workflow passes there. That branch is deleted, and the same commit goes to
`main`, where it is seen again. Then `ci-proof-install` is pushed to show
AC-3. AC-5 is read in the README.

## Documentation

- `README.md`: the Develop section says that every push installs the add-on from the checkout and from the latest release (`install.yml`), and gives the bats command.

## Decisions

- **A workflow of its own, not a gate.** The levers' gates run in every
  run and in `workflow ci`. An install takes minutes, makes ddev projects,
  and reaches GitHub for the release, which a run here should not do.
  `ci.yml` stays one command.
- **ddev's action and bats, as ddev's add-ons do.** A person who knows one
  ddev add-on's tests knows these. The action's token is the job's own
  `GITHUB_TOKEN` with read access to the contents alone. It is there so
  that `ddev add-on get` is not rate-limited by GitHub's API from a shared
  runner, and it can write nothing.
- **On a push the release is installed too.** The action leaves the release's
  test out on a push unless told otherwise. The ticket asks for it on every
  push, so the workflow gives `test_command: bats tests`.
- **The release's install is held to the version ddev installed, not to
  the checkout's.** A push that raises the version before its release
  would otherwise fail on a release that is right. TICKET-49 holds a
  release's tag to its version.
- **`/health` is asked a few times.** The cockpit migrates as it starts, and
  answers 503 until it has. The test asks every two seconds, for up to a
  minute.

## Questions for the owner

None. The owner asked for this ticket on 2026-12-15 ("lets finish 48 and
49"). Pushing the two branches and deleting them is in this plan for their
yes.

## Approach

1. `tests/test.bats`: setup and teardown after ddev's template; a
   `health_checks <version>` helper; the two installs.
2. `.github/workflows/install.yml`: push and pull request, `contents: read`,
   one job on ubuntu-latest with `ddev/github-action-add-on-test@v2`
   (`addon_repository`, `addon_ref`, `token`, `test_command: bats tests`).
3. The workflow test for AC-4; the README.
4. Push `ticket-48` and watch it, then `main`, then `ci-proof-install`.
   Delete both branches.
