# TICKET-47: The add-on is published: a remote, a first push that is checked, a release, and the README's install line

## Summary

The cockpit's repository is on GitHub at `Ignibyte/droost-cockpit`, public,
and `main` passes the check there (TICKET-62). What is still missing before
`ddev add-on get Ignibyte/droost-cockpit` works:

- a push that breaks one gate, seen to fail on GitHub;
- a release;
- a README install line that names the repository.

`ddev add-on get <owner>/<repository>` takes the release GitHub marks
latest, and there is none.

This run:

1. Writes the README's install line as `ddev add-on get
   Ignibyte/droost-cockpit`, keeps the path form for installing a checkout,
   puts the `ci` badge at the head of the page as droost/workflow's README
   has it, and takes "Publishing" out of "What is not built".
2. Pushes that commit to `main` and watches the check pass.
3. Pushes a branch `ci-proof` whose one commit breaks `versions_agree`,
   watches the check fail and name that gate, then deletes the branch on
   GitHub and here.
4. Makes the release `0.4.0` from `main`, so the release holds the line it
   is installed by.
5. Installs it, with the README's own line, into a new ddev project under
   `~/tmp`, and reads `/health` on port 8787. Then it removes that project
   and the add-on's two volumes.

The owner's three answers (2026-12-15):

- **Where:** `Ignibyte/droost-cockpit`, public, as it already is.
- **Who publishes:** the builder may push, make the release and delete the
  branch.
- **Release number:** `0.4.0`, the version the README names.

Left out, by name:

- Installing on every push (TICKET-48) and a check that a tag is the version
  (TICKET-49).
- Raising the version. No ticket raises it, and the owner chose 0.4.0.
- What an update over an earlier install leaves behind (TICKET-45).

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What install line does the README give now? | a path, "until it is published" | `README.md::ddev add-on get /path/to/droost-cockpit   # this directory, until it is published` |
| What does "What is not built" say of publishing? | that it is not published and is TICKET-47 | `README.md::names it are TICKET-47.` |
| Which ddev does the add-on need? | 1.24 or later | `install.yaml::ddev_version_constraint: '>= v1.24.0'` |
| What runs the check on a push? | `workflow/bin/workflow ci` on Node 22 under ddev | `.github/workflows/ci.yml::run: workflow/bin/workflow ci` |
| Which gate is the cheapest to break on purpose? | `versions_agree`, which reads the README, `Cockpit.php` and the supervisor's two places | `workflow/lib/checks.mjs::versions_agree(ctx) {` |
| Where is the version the release must be? | `Cockpit::VERSION`, 0.4.0 | `droost-cockpit/src/Cockpit.php::public const VERSION = '0.4.0';` |
| What does `/health` answer? | `ok` and the cockpit's version | `droost-cockpit/src/Controller/HealthController.php::'cockpit' => Cockpit::VERSION,` |
| Where does the add-on put the cockpit? | its own container at port 8787 through ddev's router | `README.md::https://<project>.ddev.site:8787` |
| Which volumes does the add-on make, that `ddev delete` leaves? | the database's and the state's | `docker-compose.droost-cockpit.yaml::droost-cockpit-db-` |
| How do droost/workflow's newest tags read? | the version with no `v` (1.5.0) | `none: v0.4.0` |
| Is there a release already? | none | `none: gh release create` |

## Acceptance criteria

The first three are TICKET-2's, word for word, as the ticket gives them.

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | On GitHub, the push of `main` to the published repository starts the check, and the check passes with every gate `passed`. Only a real push shows this. | |
| AC-2 | On GitHub, a push of a commit that makes one gate fail, on a branch made for it and deleted afterwards, shows the check failed, and its log names the gate that failed. Only a real push shows this. | |
| AC-3 | In a new ddev project, the install command exactly as the README gives it, which names the published repository and no path, installs the release whose tag is the version the README names; after `ddev restart`, `/health` on the project's port 8787 answers ok with that version. Only the published release shows this. | |
| AC-4 | GitHub has a release `0.4.0`, marked latest, whose tag `0.4.0` is on the commit of `main` that holds the README's new install line | |
| AC-5 | The README's install line is `ddev add-on get Ignibyte/droost-cockpit` with no "until it is published"; it still says how to install a checkout by its path; the page begins with the `ci` badge linked to the check; and "What is not built" no longer says the cockpit is not published | |

## Test plan

No test of a suite: every criterion is on GitHub or in a new ddev project.
Each is `manual —` with what was seen, by whom and when: the run ids of the
two checks, the release's page, and the output of the install and of
`curl https://<project>.ddev.site:8787/health`. AC-5 is read in the README.

## Documentation

- `README.md`: the install line, the line for a checkout, the badge, and the "Publishing" entry of "What is not built" taken out.
- `docs/design.md`: "Where it lives", among the owner's questions, is decided: the repository, who publishes, the first release. (Added at code: the plan missed that this passage named TICKET-47 as still to come.)

## Decisions

- **`versions_agree` is the gate broken on purpose.** One line of the
  README changed to `0.4.9` breaks it. That changes no code, and the gate's
  failure names the places that disagree.
- **The README's line is pushed before the release.** The release's
  tarball is what `ddev add-on get` installs, so it holds the line it was
  installed by.
- **The install is made in `~/tmp/droost-cockpit-install`.** That is a new
  project, removed afterwards together with the add-on's two volumes. It
  uses a project name of its own, so it does not touch this checkout's
  cockpit or `../droost-live-run`.

## Questions for the owner

None. The owner answered the ticket's three questions on 2026-12-15.

## Approach

1. README: badge, install line, the checkout's line, and the entry in "What
   is not built". Commit in the run and push `main`, then
   `gh run watch`.
2. `git switch -c ci-proof`, the README's version to 0.4.9, commit, push,
   then `gh run watch`. Read the failing gate in the log. Delete the branch
   on GitHub and here.
3. `gh release create 0.4.0 --target main --title 0.4.0 --notes …`.
4. In `~/tmp/droost-cockpit-install`: `ddev config --project-type=php
   --project-name=droost-cockpit-install`, `ddev start`, the README's line,
   `ddev restart`, `ddev cockpit setup`,
   `curl -s https://droost-cockpit-install.ddev.site:8787/health`, and
   `ddev add-on list --installed`. Then `ddev delete -Oy
   droost-cockpit-install` and the two volumes.
5. Verified by, Realized.
