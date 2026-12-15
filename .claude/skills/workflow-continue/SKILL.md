---
name: workflow-continue
description: Work the open run of this repository's workflow through code, test and document to review. Use after workflow-start, or to resume a run. Each phase ends with `workflow advance`, which runs the phase's gates and moves on only when none blocks.
---

Work the run that is open. `workflow/bin/workflow status` says which phase it
is in; if none is open, `/workflow-start`. If the phase is plan, or is held,
the rest of plan is in `/workflow-start`.

The loop is the same in every phase: do the phase's work, then
`workflow/bin/workflow advance`. It runs the gates itself; nothing you say
counts as a gate passing.

## When a gate blocks

- Read what it names (`workflow report` prints it again) and fix the cause.
- Do not run it again with nothing changed.
- Never weaken a test, a rule or an analyser's level to get past it, and
  never edit `workflow/workflow.config.mjs` during a run: the run is
  refused once the levers change. If a gate is wrong, say so to the person.
  Changing it is theirs, between runs.
- `criteria_as_approved` blocking means a criterion was changed after the
  person's yes. Put its words back. If the criterion itself is wrong, stop
  and tell them: that is a new plan.
- `did_not_run` means the tool did not start (is ddev up? `ddev start`).

## Code

Build to the acceptance criteria, in order, checking each as you go.

- **Where things go.** A rule lives in a domain service
  (`droost-cockpit/src/Domain/`), and its refusal is the message the page,
  the tool and the command all show. A page is a controller and a Twig
  template, with a plain HTML form and a CSRF token. A change to the schema
  is a Doctrine migration. `docs/design.md` says why, and
  `docs/extending.md` says what an extension may rely on: do not break it
  without the spec saying so.
- **The standard** is Drupal's (phpcs) at PHPStan's highest level. The
  supervisor is plain Node with no build.
- **Look at it.** A page you changed is at
  `https://droost-cockpit.ddev.site` (the demo sign-in is `chad` /
  `cockpit`; the README's Develop section has the command that seeds the
  demo data). Open it before you say it works.
- Write only what the criteria need. What you find on the way and do not
  fix, file: `workflow ticket new "<what>"`.

Exit: `workflow advance` (`phpcs`, `phpstan`).

## Test

Write the tests that prove the criteria, then tie each criterion to its
proof.

- **Tests that bite.** PHPUnit runs over a real database (`cockpit_test`),
  through the same services and controllers a person and an agent reach. A
  test that would pass with the change taken out proves nothing: check that
  yours fails without it. Cover the refusals as well as the yes.
- The supervisor's tests are `droost-cockpit/supervisor/test/` (Node's
  runner); the workflow's own are `workflow/test/`.
- `tests_changed` wants a changed test for each part whose code changed.
- **Fill Verified by** in the spec, for every row: the test, as
  `` `droost-cockpit/tests/QueueTest.php::testName` ``, or
  `manual — why no test can`. Manual is for what only eyes can judge, and
  the report counts it as manual. A criterion you can tie to neither is one
  this run has not met: say so to the person, do not leave it blank or
  dress it up.

Exit: `workflow advance` (the analysers again, `phpunit`, about a minute,
`supervisor_tests`, `workflow_tests`, `tests_changed`, `criteria_verified`).

## Document

Write down what is now true, for the person who arrives after the run.

- **The documents the spec named**, each one: `docs_changed` checks that
  they differ from where the run began. In `README.md` that is usually the
  row in "The pages" or the tools table, and the line in "What is not
  built" that is now built or now different. A decision goes in
  `docs/design.md`, dated, with what was turned down.
- Write as the documents are written: plain sentences that say what is so,
  no praise, no history of the work.
- **`## Realized`**, added to the end of the spec. Why: the decisions the
  diff does not show. What: what was built and where. How to check it: the
  commands or the clicks.
- **The version** is the owner's to raise. If the change is one a release
  would name, ask them; if it goes up, it goes up in all four places
  (`versions_agree` names them).

Exit: `workflow advance`. Document's gates are its own three and then every
gate of test again, so it takes as long as test did.

## The end of the run

When document passes, the run is complete and the ticket is in **review**.

- Show the person `workflow report`: each phase, each gate, what was
  skipped and what was manual. Say plainly what was not done.
- Offer a commit message in this repository's way: one sentence that says
  what is now true (`git log --oneline` has the pattern). Commit only on
  their word.
- **Done is the person's move**, as ready was:
  `workflow ticket move <id> done`. Do not make it for them.
- Then `/workflow-next`.
