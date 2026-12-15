---
title: The add-on is published: a remote, a first push that is checked, a release, and the README's install line
status: in_progress
ticket_number: 47
type: task
waits_on: TICKET-2
created: 2026-12-15
---

# TICKET-47: The add-on is published: a remote, a first push that is checked, a release, and the README's install line

## Summary

The cockpit is published where `ddev add-on get <owner>/<repository>` finds
it. The repository is created and `main` pushed, the check in
`.github/workflows/ci.yml` is seen to pass there, a branch made to fail one
gate is pushed, seen to fail and deleted, a release is made, and the
README's install line names the published repository.

Three answers from the owner are wanted before it is ready:

1. Where it is published, and whether anyone may read it. TICKET-2's
   recommendation: `Ignibyte/droost-cockpit`, public, as droost/workflow
   and droost/engine are. A public repository shows the whole history, with
   the author address the commits carry. A private add-on asks every person
   who installs it for a GitHub token (`DDEV_GITHUB_TOKEN`, contents read),
   and a private repository's runner minutes are metered.
2. Whether the builder may publish, or the owner types the commands.
3. Which number the first release is. No ticket raises the version, so it
   is the one the README names unless the owner raises it first.

The commands, with the answers recommended above (from TICKET-2's spec,
"For the publishing ticket"):

```bash
gh repo create Ignibyte/droost-cockpit --public --source=. --remote=origin \
  --description "The Droost Cockpit: tickets, runs, specs and agents for the projects droost works on."
git push -u origin main
gh run watch                              # the check passes
git switch -c ci-proof                    # one commit that breaks one gate
git push origin ci-proof && gh run watch  # the check fails and names the gate
git push origin --delete ci-proof && git switch main && git branch -D ci-proof
gh release create <version> --target main --title <version> --notes "…"
```

- A release, not only a tag: the plain `ddev add-on get <owner>/<repository>`
  takes the release GitHub marks latest, and says "no releases found" when
  there is none. The tag is the version with no `v`, as droost/workflow's
  newest tags are.
- The README's install line is written before the release is made, so the
  release holds the line it is installed by. "Until it is published" goes
  then, the path form stays as the way to install a checkout, and the `ci`
  badge heads the page as droost/workflow's does.
- The install, in a folder under `~/tmp`: `ddev config --project-type=php`,
  `ddev start`, the README's line, `ddev restart`, `ddev cockpit setup`,
  then `curl -s https://<project>.ddev.site:8787/health`. Afterwards
  `ddev delete -Oy <project>` and
  `docker volume rm droost-cockpit-db-<project> droost-cockpit-state-<project>`:
  the add-on's two volumes are its own, and `ddev delete` leaves them.
- The CI file sets Node 22, the floor the README and the supervisor
  promise. Whether `node --test workflow/test/` and the supervisor's
  `node --test … test/` find their tests on Node 22 was not checked: every
  run so far used this machine's Node 26. If the first push fails there,
  the runner takes the lowest Node on which both gates pass, and the floor
  the documents name is put right in a ticket of its own (the levers'
  commands are a person's to change between runs).

## Why

TICKET-2 built the check and proved it on this machine, and left publishing
out by the owner's decision of 2026-12-14 ("CI only, don't publish yet").
Until it is published, the add-on installs from a path and the check has
never run on GitHub.

## Done when

The three criteria taken out of TICKET-2's spec, word for word:

- On GitHub, the push of `main` to the published repository starts the
  check, and the check passes with every gate `passed`. Only a real push
  shows this.
- On GitHub, a push of a commit that makes one gate fail, on a branch made
  for it and deleted afterwards, shows the check failed, and its log names
  the gate that failed. Only a real push shows this.
- In a new ddev project, the install command exactly as the README gives
  it, which names the published repository and no path, installs the
  release whose tag is the version the README names; after `ddev restart`,
  `/health` on the project's port 8787 answers ok with that version. Only
  the published release shows this.
