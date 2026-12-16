# The workflow

How the cockpit is built: every change is a ticket taken through
**plan → code → test → document**, and each phase ends with gates. It is
droost's idea, sized for this repository: droost itself maps a Drupal
codebase, and this is a Symfony application, a Node supervisor and a ddev
add-on.

```
 a ticket, made ready by a person
        │
        ▼
   ┌─ plan ─────┐   ┌─ code ─────┐   ┌─ test ──────────┐   ┌─ document ───────────┐
   │ the spec    │   │ build to    │   │ tests that prove │   │ the documents named, │
   │ grounded in │──▶│ the         │──▶│ each criterion   │──▶│ what was built, then │──▶ review
   │ the code    │   │ criteria    │   │                  │   │ every gate once more │
   └─────────────┘   └─────────────┘   └──────────────────┘   └──────────────────────┘
     held for the      phpcs, phpstan    + PHPUnit, the         + the version is one
     person's yes                          Node suites            number
```

It is one command, `workflow/bin/workflow` (Node 22 or later, nothing to
install), four skills for Claude Code under `.claude/skills/`, and one file
of levers.

## Use it

In Claude Code: `/workflow-next` says what to build next, `/workflow-start`
begins a run on a ticket, `/workflow-continue` works the run to its end, and
`/workflow-status` says where it is. Any other agent finds the same
procedure through `AGENTS.md`, and a person can type the commands:

```
workflow/bin/workflow next                      what starts next and why, or why nothing does
workflow/bin/workflow ticket new "<title>"      file a ticket in the backlog
workflow/bin/workflow ticket move <id> ready    the person's word to build it
workflow/bin/workflow run --ticket=<id>         begin the run
workflow/bin/workflow advance                   run the phase's gates; move on when none blocks
workflow/bin/workflow approve                   the person's yes to a held phase
workflow/bin/workflow status                    where the run is
workflow/bin/workflow report                    each phase, each gate's verdict and why
workflow/bin/workflow reset --force             give the run up
workflow/bin/workflow relay [--all]             send a cockpit the events it has not taken
workflow/bin/workflow ci [--tag=<name>]         every gate the levers name, with no run: a push's check
```

It exits 0 when it did what was asked, 1 when a gate blocks, and 2 when it
refuses (and says why). `workflow relay` exits 0 when no event waits, 1
when the cockpit did not take them, and 2 when no cockpit is named; it says
how many events the cockpit took, how many still wait, and how many lines
of the log it passed over. `--all` sends the log again from its first
event. `workflow ci` exits 0 when no gate blocks and 1 when one does
([On a push](#on-a-push)).

## Tickets

A ticket is a Markdown file, `workflow/tickets/open/TICKET-<n>-<slug>.md`,
or under `closed/` once it is done: droost's own shape, so
`ddev cockpit ticket:import` can bring the folder into a cockpit. Its
frontmatter has `title`, `status`, `ticket_number` and `type`, and may have
`priority` (lower is sooner; 100 when it says nothing) and `waits_on` (the
tickets that must be done first).

The states are the cockpit's: `backlog`, `ready`, `in_progress`, `review`,
`done`. Two of the moves are a person's. **Ready** is their word to build
the ticket: a run begins on no other. **Done** is theirs too: a run that
completes leaves its ticket in review. The workflow moves a ticket to
`in_progress` as a run begins, to `review` as it completes, and back to
`ready` when a run is given up.

`workflow next` reads the tickets as a queue: the ready ones in order, one
that waits on unfinished work passed over, and one line that says what
starts next or why nothing does.

The files are the truth, and a cockpit is a mirror of them. The workflow
never asks a cockpit what is next, and works from a plain checkout with no
cockpit running. What a run does to a ticket (in progress, review) reaches
the cockpit with the run's events. What a person does in the files (ready,
done, a new ticket, new words) reaches it when
`cockpit ticket:import <project> workflow/tickets --update` is run at the
cockpit's command line; until then its board is behind. A run given up
leaves its ticket in progress there until that command, or the next run.
What a person does to these tickets in the cockpit is not read back, and
the next `--update` puts the file's state and words back. The README's
Develop section has the commands that set the development cockpit up.

## The spec

Plan's product is `workflow/specs/<ticket>.md`, written from
`workflow/templates/spec.md`. The gates read five of its sections:

| Section | What it holds | What reads it |
|---|---|---|
| `## Summary` | what is wanted and why, and what is left out | a person, at plan's hold |
| `## Grounding` | a table of Asked, Found, Evidence: what the plan looked up | `plan_grounded` |
| `## Acceptance criteria` | a table of ID (`AC-<n>`), Criterion, Verified by | `spec_shape`, `criteria_as_approved`, `criteria_verified` |
| `## Test plan` | which suite gets which test, and what is checked by hand | a person |
| `## Documentation` | a list: a `file` and what changes in it, or `- none: why` | `docs_declared`, `docs_changed` |
| `## Realized` | added at document: why, what, how to check it | `realized` |

**Evidence is checked.** A citation is in backticks and is one of:

| Form | Example | Holds when |
|---|---|---|
| a file | `droost-cockpit/src/Domain/Queue.php` | the file is there (`:120` after it is allowed) |
| a file and words | `droost-cockpit/src/Domain/Queue.php::function next` | the file holds the words |
| a claim of absence | `none: deleteTicket` | nothing git tracks outside `workflow/` holds the words |

Every row cites something, every citation holds, and at least one names a
file: a table of `none:` claims is true of any project. A folder is not
evidence, and nor is a spec.

**Verified by** is empty until test. Then each row names the test that
proves it, as a file and words under one of the test folders
(`droost-cockpit/tests/QueueTest.php::testAHeldQueueStartsNothing`), or says
`manual — why no test can`, then what was seen, by whom and when. The
report counts manual as manual. A manual cell that says the criterion was
not seen (`not seen`, `unseen`, `never seen`, `not looked at`,
`not verified`, `unverified`) fails `criteria_verified`: a criterion nobody
saw is not met, and the run does not end on it.

## The phases and their gates

A gate is one of the workflow's own checks, which read the spec, the ticket
and the diff, or a command. Its verdict is one of four, and none of them is
"probably fine":

| Verdict | Means | The phase |
|---|---|---|
| `passed` | it holds | may close |
| `failed` | it does not | waits |
| `did_not_run` | the command was missing or timed out | waits |
| `skipped` | it had nothing to judge, and says what | may close |

A command with `when:` paths runs only if the run changed a file under one
of them. A run that touches only the README does not start PHPUnit, and the
report says `skipped: nothing under … changed`, never `passed`.

| Phase | Gates | Why |
|---|---|---|
| **plan** | `spec_shape`, `docs_declared`, `plan_grounded`, `plan_wrote_no_code` | There is no code to measure. The plan must have looked before it proposed, and written the spec and nothing else. |
| **code** | `criteria_as_approved`, `phpcs`, `phpstan` | The analysers, on code that now exists. |
| **test** | the above, `phpunit`, `supervisor_tests`, `workflow_tests`, `tests_changed`, `criteria_verified` | The suites; the analysers again over the tests just written; code that changed has a test that changed; each criterion is tied to its proof. |
| **document** | `docs_changed`, `realized`, `versions_agree`, and every gate of test again | The documents the plan named did change, the spec says what was built, the version is one number, and nothing broke since test. |

The checks, in `lib/checks.mjs`:

| Check | Holds when |
|---|---|
| `spec_shape` | the spec is there, has its five sections, and its criteria are `AC-<n>` rows that say something |
| `docs_declared` | `## Documentation` names files, or says `none:` with a reason |
| `plan_grounded` | the Grounding table's citations hold (above) |
| `plan_wrote_no_code` | only the spec and the ticket differ from where the run began |
| `criteria_as_approved` | the criteria's words are those the run left plan with |
| `tests_changed` | each part whose code changed (the cockpit, the supervisor, the workflow) has a changed test |
| `criteria_verified` | every criterion names a test that is there, or a manual that says what was seen, and none says it was not seen |
| `docs_changed` | each document the spec named differs from where the run began |
| `realized` | the spec has a `## Realized` |
| `versions_agree` | the README, `Cockpit.php` and the supervisor's two places say one version |

### The hold at plan

The levers hold plan: once its gates pass, the run stops and
`workflow advance` is refused until `workflow approve`. That is the cheapest
moment to be told the request was understood wrong. The agent shows the
person the spec; their yes is recorded with their name. `approve` runs the
gates once more first, because their yes is to the spec as it stands, which
may have been edited at their word since.

As the run leaves plan, the criteria's words are kept. From then on
`criteria_as_approved` fails if one is reworded, removed or added: what is
built is what the person approved. To change a criterion, change it with the
person and begin again (`workflow reset --force`, then a new run).

## On a push

`workflow ci` is the check a push gets, and `.github/workflows/ci.yml` runs
it on every push and every pull request, once the repository is on GitHub.
It runs every command the levers name under `gates` (phpcs, phpstan,
PHPUnit, the supervisor's tests and the workflow's tests), then
`versions_agree`, and exits 1 when one of them fails or does not run.

- **`when` is not consulted.** It is measured from the commit a run began
  at, and a push has none, so every command runs and none is recorded
  skipped.
- **A gate that blocks does not stop the others**, and all of what its
  command printed is shown, not the last 25 lines a run keeps: a push has
  no terminal to scroll back in.
- **It needs no run and changes none.** It makes no state folder, writes no
  event, and leaves an open run, its relay and the tickets as they were. It
  relays nothing, and says so in one line: with no `cockpit.env`, as on
  GitHub's runner, that no cockpit is named.
- **The other checks do not run there.** `spec_shape`, `docs_declared`,
  `plan_grounded`, `plan_wrote_no_code`, `criteria_as_approved`,
  `tests_changed`, `criteria_verified`, `docs_changed` and `realized` judge
  a run's spec against what the run changed, and a push has no run.
  `versions_agree` reads the checkout alone, so it does.
- **A tag's push is held to the version.** On a push of a tag, GitHub sets
  `GITHUB_REF_TYPE=tag` and names the tag in `GITHUB_REF_NAME`, and
  `versions_agree` fails unless the tag is exactly the version the places
  agree on: "the tag is not the version", with both numbers. `v0.4.0` is
  not `0.4.0`. `--tag=<name>` names the tag instead, to check one before it
  is pushed. A branch or a pull request has no tag, and nothing changes.

The gates are written once, in the levers: a gate added there runs on the
next push, and the CI file names none of their commands.

## What keeps a run honest

There is no hook. Everything below is the command's own, so it holds for any
agent and for a person at a terminal.

- **The levers do not change under a run.** A run keeps the hash of
  `workflow.config.mjs` from when it began, and `gate`, `advance` and
  `approve` are refused once the file says something else. Loosening a gate
  is done between runs, in a commit a reviewer can see.
- **A gate is run, never reported.** `advance` runs the gates itself each
  time. There is nothing an agent can say that counts as a gate passing.
- **A run begins from a clean checkout** (`--allow-dirty` says otherwise),
  so what differs from the base commit is what the run changed.
- **A phase that failed is never recorded as passed.** `advance` goes
  nowhere while a gate blocks; a run given up is kept in history as given
  up.

What it does not do: it does not stop an agent editing files in the wrong
phase as it happens (plan's gate finds it afterwards), and `approve` and
`ticket move <id> ready` are commands an agent could type. The skills say
those two are a person's; nothing but the record of who was named enforces
it.

## The record

State is in `workflow/state/`, which git ignores:

| File | What it is |
|---|---|
| `run.json` | the open run: its ticket, the commit it began at, each phase's state, every attempt with each gate's verdict. Written through a temporary file and a rename. One that does not parse is never replaced. |
| `events.jsonl` | every change, one JSON event per line: droost's own run events, `droost.run-event/1` (`schema`, `event_id`, `seq`, `run_id`, `work_item_id`, `at`, `type`, `payload`). An event's `seq` is its line's number. |
| `history/<run>.json` | each run that ended, completed or given up |
| `cockpit.env` | a person's, not the workflow's: `DROOST_COCKPIT_URL=` the cockpit to relay to and `DROOST_COCKPIT_TOKEN=` an agent seat's token, as `cockpit setup --env-file` writes it. With no such file, or one that lacks either line, nothing is sent and nothing is said of a cockpit. |
| `relay-cursor` | the last line of the log the cockpit took or the relay passed over |
| `relay-error` | the last time the cockpit did not take the events, one line; gone after a delivery |

One run per checkout.

| Event | When | Payload |
|---|---|---|
| `run.started` | a run begins | `preset` (`cockpit-workflow`), `mode`, `enforcement` (`off`: no hook holds the run), `phases`, `spec`, `base_commit` |
| `phase.began`, `phase.ended` | a phase becomes current, or is left | `phase` |
| `phase.attempted` | a phase's gates ran | `phase`, `attempt`, `report`: `phase`, `advance`, `tally` (the gates counted by status) and `gates`, each `gate`, `status` (`passed`, `failed`, `did_not_run`, `skipped`) and `summary` (the reason) |
| `phase.held` | a phase passed and waits on the person's yes | `phase` |
| `phase.approved` | the person said yes | `phase`, `by`, `at` |
| `run.completed` | the last phase passed | `outcome`: `outcome` (`completed`) and `notes` |
| `run.reset` | the run was given up | `archived_run_id` (the run's own id), `notes` |

Lines written before the workflow wrote droost's schema keep their
`droost-cockpit.workflow-event/1`; they are never relayed, and they hold
their places, so the events after them are numbered on.

### Relaying to a cockpit

When `cockpit.env` names a cockpit, each of `run`, `gate`, `advance`,
`approve` and `reset` ends by posting the events the cockpit has not taken
to `<URL>/work-items/v1/events` with the seat's token, in `seq` order, at
most 100 events and 256 KiB of events a request, as the contract in
`docs/cockpit-provider-api.md` asks. A 2xx answer with `accepted` and
`duplicates` moves the cursor; the cockpit keeps each event once, so a
batch sent again counts once. Anything else (no connection, no answer in
5 seconds, a 401, a 500, a redirect, which is not followed) stops the relay
for that command with one line on stderr that names the cockpit and how
many events wait; the command does all it would have done and exits as it
would have, and the events go with the next command that relays. A line
that is not a `droost.run-event/1` is passed over, and an event over
256 KiB goes as the contract's stand-in, its payload `{"omitted_bytes": n}`.
The token is read from `cockpit.env` and written nowhere else.

## The levers

`workflow/workflow.config.mjs`. Each is explained where it is written.

| Lever | What it sets |
|---|---|
| `mode` | `interactive` holds the phases in `holds`; `agentic` runs plan through document without stopping |
| `holds` | the phases held for the person's yes: plan |
| `phases` | the phases in order, and each one's gates |
| `gates` | the commands: `run`, and optionally `when` (paths) and `timeout` (seconds, 900 unless said) |
| `tests` | where tests live: what Verified by may name |
| `pairs` | for `tests_changed`: a part's code and its tests |
| `versions` | for `versions_agree`: each file and the pattern that finds the version in it |

## Its own tests

```bash
node --test workflow/test/
```

They run each case in a small git checkout of its own, under the system's
temporary folder. A run that changes the workflow is held to them
(`workflow_tests`).
