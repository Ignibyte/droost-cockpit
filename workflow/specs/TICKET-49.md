# TICKET-49: A tag that is not the version fails the check

## Summary

`workflow ci` holds the four places the levers name (`versions_agree`) to
one number, but nothing holds a tag to that number. The check runs on a
push of a tag as on any push, so a release tagged 0.5.0 whose `/health`
says 0.4.0 would pass.

In this run, `workflow ci` learns which tag it is checking. It takes
`--tag=<name>`, and without that flag it reads the tag GitHub names on a
tag's push (`GITHUB_REF_TYPE=tag`, `GITHUB_REF_NAME`). Then `versions_agree`
fails when the tag is not exactly the version, and says both numbers. A
push of a branch or a pull request has no tag, and the check is as before.
`.github/workflows/ci.yml` does not change: GitHub sets both variables in
every job.

Left out, by name:

- A tag with a `v` before the version (`v0.4.0`) fails. The release tags
  here are the version alone, as droost/workflow's are (TICKET-47).
- A tag that is no version at all, such as `nightly`, fails too: every tag
  pushed here is a release's.
- `versions_agree` during a run is unchanged. A run has no tag.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where does `workflow ci` run `versions_agree`? | after the levers' gates, with the run's context and no changed files | `workflow/lib/engine.mjs::gates.push({ gate: 'versions_agree', detail: [], ...checks.versions_agree(judged) });` |
| What does `versions_agree` say when places disagree? | "the version is not one number", and each place with its number | `workflow/lib/checks.mjs::the version is not one number` |
| How does the command read a flag? | `--name=value` into `flags` | `workflow/lib/cli.mjs::const flag = /^--([a-z-]+)(?:=(.*))?$/.exec(arg);` |
| What does `ci` print at the end? | each gate's line, then `ci: <gate> failed.` or `ci: no gate blocks` | `workflow/lib/cli.mjs::ci: no gate blocks` |
| Does the CI file start on tags? | yes: `push` with no filter of branches, tags or paths | `.github/workflows/ci.yml::  push:`, `workflow/test/ci.test.mjs::no filter of branches, tags or paths` |
| Does anything read GitHub's ref today? | no | `none: GITHUB_REF_TYPE` |
| How are the ci tests written? | `main()` with the argv, over a fixture project whose places say 1.2.3 | `workflow/test/ci.test.mjs::ci exits 1 when the places the levers name do not say one version` |
| Which tag is published? | 0.4.0, on 0619752 | `README.md::ddev add-on get Ignibyte/droost-cockpit` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | `workflow ci --tag=<name>` where the name is not the version the places agree on exits 1; `versions_agree` fails and its detail names the tag and the version, each with its number | `workflow/test/ci.test.mjs::ci with a tag that is not the version exits 1, and says the tag and the version` |
| AC-2 | `workflow ci --tag=<name>` where the name is the version passes `versions_agree`, and its line names the tag | `workflow/test/ci.test.mjs::ci with the tag that is the version passes, and its line names the tag` |
| AC-3 | With no `--tag`, `workflow ci` takes the tag from `GITHUB_REF_TYPE=tag` and `GITHUB_REF_NAME`; when `GITHUB_REF_TYPE` is `branch` or unset, no tag is judged and `versions_agree` says what it said before | `workflow/test/ci.test.mjs::ci takes the tag GitHub names on a tag push, and judges none on a branch push or here` |
| AC-4 | A tag with a `v` before the version, or a tag that is no version, fails as in AC-1 | `workflow/test/ci.test.mjs::ci refuses a tag with a v before the version, and a tag that is no version` |
| AC-5 | On GitHub, a push of a tag that is not the version shows the check failed, and its log names both numbers; the tag is deleted afterwards | manual — only a push to GitHub shows this. Seen 2026-12-15 by Claude: tag 0.4.9 pushed on 684a6b9; run 49682312103 completed failure, its log "failed versions_agree the tag is not the version / tag: 0.4.9 / version: 0.4.0" and "ci: versions_agree failed.", every other gate passed (workflow_tests too, under GitHub's tag variables); the tag was then deleted on GitHub and here (`git ls-remote --tags origin` lists only 0.4.0). The same commit on main passed (run 49682307184) |

## Test plan

`workflow/test/ci.test.mjs`: AC-1 to AC-4 through `main()`, with the
environment given to it rather than taken from the process, so the tests
do not depend on where they run. AC-5 is seen on GitHub: push the tag
`0.4.9` on `main`, watch the check fail, read the log, then delete the tag.
The passing case on GitHub needs a tag that is the version, and 0.4.0 is
taken by the release, so AC-2 is held by its test and by
`GITHUB_REF_TYPE=tag GITHUB_REF_NAME=0.4.0 workflow/bin/workflow ci` here.

## Documentation

- `workflow/README.md`: "On a push" says a tag's push is held to the version, and how `ci` learns the tag; the line for `workflow ci` in the commands names `--tag`.
- `README.md`: the paragraph on `workflow ci` says a tag must be the version.

## Decisions

- **In `versions_agree`, not a new gate.** The ticket's words name it, and
  a person reading the check sees the tag beside the four places it is
  held to.
- **GitHub's variables, with a flag that overrides them.** `ci.yml` stays
  one command with nothing GitHub-specific in it. The flag lets a person
  check a tag before pushing it.
- **`main()` takes the environment as an option**, defaulting to
  `process.env`, so a test can give it GitHub's variables without setting
  them for the other tests.

## Questions for the owner

None. The owner asked for this ticket on 2026-12-15 ("lets finish 48 and
49").

## Approach

1. `cli.mjs`: `main()` takes `env`; `ci` gets `tag` from `--tag` or, when
   `env.GITHUB_REF_TYPE === 'tag'`, from `env.GITHUB_REF_NAME`.
2. `engine.mjs`: `ci(ctx, { tag })` hands the tag to `versions_agree`.
3. `checks.mjs`: when the context has a tag and the places agree, the tag
   must equal the version: `the tag is not the version` with
   `tag: <name>` and `version: <number>`. When they pass, the line ends
   `, and the tag`.
4. Tests, the two documents, then the tag on GitHub.

## Realized

### Why

- **The ci tests give `main()` an empty environment.** On GitHub a tag's
  push sets `GITHUB_REF_TYPE=tag` for every step, and the ci tests' fixture
  says 1.2.3. Had they read the process's environment, `workflow_tests`
  would fail on every release tag. On the 0.4.9 push, `workflow_tests`
  passed while `versions_agree` failed, so the tests did not read it.
- **The places are judged first.** When the four places disagree, that is
  said as before, and the tag is not judged against a number that is not
  one.
- **The passing case on GitHub was seen here instead.** 0.4.0 is the
  release's tag, so no tag that is the version could be pushed.
  `GITHUB_REF_TYPE=tag GITHUB_REF_NAME=0.4.0 workflow/bin/workflow ci` on
  this machine passed every gate, `versions_agree` saying "0.4.0 in 4
  place(s), and the tag 0.4.0".

### What

- `workflow/lib/cli.mjs`: `main()` takes `env`; `pushedTag()` takes
  `--tag`, or GitHub's tag on a tag's push; the help line.
- `workflow/lib/engine.mjs`: `ci(ctx, { tag })`.
- `workflow/lib/checks.mjs`: `versions_agree` fails "the tag is not the
  version" with `tag:` and `version:`, and names the tag when it passes.
- `workflow/test/ci.test.mjs`: four tests; the helper's empty environment.
- `README.md`, `workflow/README.md`: a tag's push is held to the version.

### How to check it

```bash
workflow/bin/workflow ci --tag=9.9.9   # versions_agree: the tag is not the version
node --test workflow/test/ci.test.mjs
```
