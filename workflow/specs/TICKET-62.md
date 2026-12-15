# TICKET-62: The supervisor's and the workflow's tests run on Node 22, as the supervisor's engines promise, so the check passes on GitHub

## Summary

The first push to GitHub (run 49581529277, 2026-12-15) failed at two gates:
supervisor_tests and workflow_tests stopped in under a second with "Cannot
find module" for the folder they were given. GitHub's runner has Node 22,
as `.github/workflows/ci.yml` asks, and Node 22 reads `node --test
<folder>/` as one module; Node 26, on the machine the gates ran on until
now, takes a folder. The supervisor's `package.json` promises Node 22 and
later.

This run names the supervisor's tests by a glob the shell expands
(`test/*.test.mjs`), as the workflow's own tests already are since the
owner changed that lever between runs (commit 050d8ab), and proves both on
Node 22 and on Node 26. Then a push shows the check on GitHub.

Left out, by name:

- The Node version `ci.yml` asks for: it stays 22, the lowest the
  supervisor promises.
- Any test's content: only how the files are named to `node --test`.
- TICKET-47's release, tag and install line.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What does the supervisor's test script run? | `node --test` with the folder `test/` | `droost-cockpit/supervisor/package.json::"test": "node --test --test-timeout=20000 test/"` |
| Which Node does the supervisor promise? | 22 and later | `droost-cockpit/supervisor/package.json::"node": ">=22"` |
| Which Node does the check on GitHub use? | 22 | `.github/workflows/ci.yml::node-version: 22` |
| How does the workflow run a gate's command? | through a shell, so a glob is expanded | `workflow/lib/engine.mjs::shell: true` |
| How are the workflow's own tests named now? | by a glob, since the lever changed between runs | `workflow/workflow.config.mjs::node --test workflow/test/*.test.mjs` |
| Which files in the supervisor's test folder are not tests? | the stand-ins and the plays, which a glob of `*.test.mjs` leaves out | `droost-cockpit/supervisor/test/codex-stand-in.mjs`, `droost-cockpit/supervisor/test/cockpit-stand-in.mjs`, `droost-cockpit/supervisor/test/codex-plays.mjs` |
| What does the README say runs the supervisor's tests? | `npm test --prefix droost-cockpit/supervisor` | `AGENTS.md::npm test --prefix droost-cockpit/supervisor` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | `npm test --prefix droost-cockpit/supervisor` runs every `*.test.mjs` file of the supervisor's `test/` folder and no other file, and passes, on Node 22 and on Node 26 | manual — no test of the suite can run another Node. Seen 2026-12-15 on this Mac: `npm test --prefix droost-cockpit/supervisor` on Node 22.24.0 (npx node@22) 87 of 87 passed, on Node 26.9.0 87 of 87; the glob names the 6 `*.test.mjs` files of `test/` and none of its 3 stand-ins; on GitHub's Node 22 (run 49584878258) it passed |
| AC-2 | The workflow's `workflow_tests` gate passes on Node 22 and on Node 26 | manual — no test of the suite can run another Node. Seen 2026-12-15: `node --test workflow/test/*.test.mjs` 35 of 35 on Node 22.24.0 and on Node 26.9.0 here, after the stand-in's held answer was made to keep the event loop alive; workflow_tests passed on GitHub's Node 22 (run 49584878258) |
| AC-3 | After a push of this run's commit to GitHub, the `ci` check on `main` passes, every gate of it | manual — seen on GitHub: run 49584878258 of `ci` on `main` at b9d0627, 2026-12-15, every gate passed (phpcs, phpstan, phpunit, supervisor_tests, workflow_tests, versions_agree: "ci: no gate blocks (6 passed, 0 skipped)") |

## Test plan

No new test: the criteria are about how the existing tests are found. AC-1
and AC-2 are seen by running the two commands on Node 22 (in Docker's
`node:22` image, over this checkout) and on this machine's Node 26, and
counting the files each ran against the `*.test.mjs` files in the folder.
AC-3 is seen on GitHub after the push. Each is `manual — why`, with what
was seen and when, since no test of the suite can run another Node or
GitHub.

## Documentation

- `README.md`: the line on running the supervisor's tests says they run on Node 22 and later, named by a glob.

## Decisions

- **A glob, not a list of files.** A new test file is found without
  editing the script. `npm` runs a script through a shell, which expands
  it, as the workflow's gates are.
- **Node 22 stays in `ci.yml`.** Raising it would make the check pass and
  leave the supervisor's promise untested.

## Questions for the owner

None: the owner chose this fix on 2026-12-15 ("yes" to the glob, the lever
change and a push).

## Approach

1. In `droost-cockpit/supervisor/package.json`, the `test` script becomes
   `node --test --test-timeout=20000 test/*.test.mjs`.
2. Run it and `node --test workflow/test/*.test.mjs` on Node 26 here and in
   `docker run --rm -v "$PWD":/w -w /w node:22 …`, and count the files.
3. The README line, Verified by and Realized; push; read the check.

## Realized

### Why

- **Two causes, not one.** The folder given to `node --test` was the first.
  With the glob in place, four of the workflow's relay tests were then
  cancelled on Node 22: the stand-in cockpit (TICKET-12, made in-process at
  review) held an answer on a promise that waited only on the caller's
  `AbortSignal.timeout`, whose timer does not keep Node 22's event loop
  alive, so the loop ended under the test. The held answer now keeps an
  interval open until the signal aborts, as an open socket would. No test's
  assertions changed.
- **The workflow's command was the owner's lever.** It was changed between
  runs, in its own commit (050d8ab), on the owner's word, before this run
  began; the run's levers hash is that commit's.
- **Docker's `node:22` image was not enough to see AC-1.** There, one
  supervisor test (a Codex seat with a broken `codex`) fails because
  Debian's `/etc/profile` resets `PATH` in the login shell the supervisor
  finds commands with, so the stand-in `codex` is not found. On this Mac's
  Node 22 and on GitHub's Ubuntu runner the same test passes. Not filed: the
  supervisor finds commands as a person's login shell does, by design.

### What

- `droost-cockpit/supervisor/package.json`: `"test": "node --test --test-timeout=20000 test/*.test.mjs"`.
- `workflow/test/support.mjs`: `standIn()`'s held answer keeps an interval open until the caller aborts.
- `workflow/workflow.config.mjs` (before the run, commit 050d8ab): `workflow_tests` runs `node --test workflow/test/*.test.mjs`.
- `README.md`: the supervisor's tests on Node 22 and later.

### How to check it

```bash
npm test --prefix droost-cockpit/supervisor
node --test workflow/test/*.test.mjs
npx -y -p node@22 node --version   # then run the two above with that node first on PATH
gh run list --repo Ignibyte/droost-cockpit --limit 1
```
