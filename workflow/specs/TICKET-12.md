# TICKET-12: The cockpit holds its own tickets: this workflow's runs show on its pages

## Summary

The cockpit's own development is read on the cockpit's pages. This
repository's tickets are brought into a cockpit as a project of their own,
`droost-cockpit`, and every run of this workflow is relayed to it, so the
board shows the tickets in their states and the Runs page shows each run's
phase, attempts and failing gates as they happen.

Three things are decided here, each the smallest that works:

- **The workflow writes droost's own run events** (`droost.run-event/1`), and
  the cockpit's reading of events does not change. Today the workflow writes
  a schema of its own, and the cockpit would show every failed attempt as
  "every gate passed".
- **The Markdown files stay the truth and the cockpit is a mirror.** The
  workflow does not ask the cockpit's queue what is next. What a run does to
  a ticket reaches the cockpit with the run's events; what a person does
  (ready, done, a new ticket, new words) reaches it when
  `ticket:import --update` is run.
- **The cockpit is the development one**, where `droost-cockpit` stands
  beside the demo project. Its database is emptied by a re-seed, and that
  loses nothing: the tickets are files, the events are a log, and three
  commands bring both back.

Two things in the ticket are not quite so. `ticket:import` does read this
folder's number, state and text today, but a file's `priority` and
`waits_on` land among the extra fields, so the cockpit's queue would order
the tickets its own way; and a second import leaves every ticket it already
has alone, so a ticket moved in the files is never moved in the cockpit. And
the cockpit does not "need a database that is kept" once the files are the
truth.

Left out, by name:

- **The workflow reading what is next from the cockpit's queue.** See
  Decisions.
- **A held plan showing on the Questions page, and a person's yes given
  there.** A hold is relayed and listed among the run's events; the run does
  not show as waiting on a person. Follow-up ticket: *A plan's hold shows on
  the Questions page, and a person's yes there releases it.*
- **The mirror keeping itself up to date after a person's move.** The import
  is typed. Follow-up ticket: *After it moves or files a ticket, the workflow
  runs the person's own command to bring the cockpit up to date.*
- **Runs that ended before this one.** Their events are in the workflow's
  older schema; they stay in the log and are not sent. This ticket's own run
  shows from the first event the changed engine writes.
- **Deleting from the mirror.** A ticket the folder no longer has is left in
  the cockpit.
- **What a person does to these tickets in the cockpit going back to the
  files.** The cockpit's comments and its log are kept; a move or an edit
  made there is put back by the next `--update`.
- **Moving a ticket back to ready in the cockpit when its run is given up.**
  The cockpit notes a reset and moves nothing, for droost as for this; the
  next `--update`, or the next run, puts it right.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What does the workflow write for each event today? | The envelope of droost's run events under a schema name of its own; an attempt's gates are at the payload's top as `gate`, `verdict`, `why`. | `workflow/lib/engine.mjs::schema: 'droost-cockpit.workflow-event/1'` `workflow/lib/engine.mjs::gates: gates.map(({ gate, verdict, why }) => ({ gate, verdict, why }))` |
| What does the Runs page need from an attempt to show failing gates? | `payload.report.gates`, each with `gate`, `status` and `summary`. Anything whose status is not `passed`, `skipped` or empty is failing. With no `report` nothing is failing, and the event's line reads "every gate passed". | `droost-cockpit/src/Domain/Runs.php::$run->failing = self::failing(Json::record($payload['report'] ?? NULL));` `droost-cockpit/src/Domain/Runs.php::if (in_array($status, ['passed', 'skipped', ''], TRUE)) {` `droost-cockpit/src/Domain/Runs.php::$failing === [] ? 'every gate passed'` |
| Does the cockpit read an event's schema name? | No. It asks for an `event_id` and reads `type` and `payload`; the workflow's schema name is known to nothing outside `workflow/`. | `droost-cockpit/src/Domain/Runs.php::every event needs an event_id.` `none: workflow-event` |
| Which events move a ticket in the cockpit? | `run.started` to in progress (and the seat holds it), `run.completed` to review. `run.reset` writes a note and moves nothing. | `droost-cockpit/src/Domain/Runs.php::$this->tickets->moveByRun($project->id, $ticket, 'in_progress', $seat, sprintf('run %s started', $runId));` `droost-cockpit/src/Domain/Runs.php::was reset before it completed.` |
| Can the contract document be changed to describe a second schema? | No. A test holds it to droost/workflow's copy, file for file. It names one schema. | `droost-cockpit/tests/ContractDocumentTest.php::assertFileEquals` `docs/cockpit-provider-api.md::droost.run-event/1` |
| What does the contract ask of a client that relays? | Batches of at most 100 events and 256 KiB; the cursor moves on a 2xx with `accepted` and `duplicates`; anything else stops the relay for that command with one line; redirects are not followed; an event over 256 KiB goes as a stand-in. | `docs/cockpit-provider-api.md::at most **100 events** and **256 KiB** of events per request` `docs/cockpit-provider-api.md::stops the relay for that command (one stderr line)` `docs/cockpit-provider-api.md::are never followed by the client` |
| How does droost say a run waits on a person, and what does the cockpit do with an answer given on its page? | `question.asked` makes the run waiting and puts a question on the Questions page. An answer given there waits for the project to fetch it; when the project's own `question.answered` arrives the cockpit marks that answer as taken. | `droost-cockpit/src/Domain/Runs.php::$run->status = 'waiting';` `droost-cockpit/src/Domain/Runs.php::$found->deliveredAt ??= $now;` |
| What does `ticket:import` do with a ticket the cockpit already has? | Leaves it alone, so the import can be run again. There is no way to bring one up to date. | `droost-cockpit/src/Cli/TicketImport.php::A ticket whose id the project already has is left alone` `none: import --update` |
| What becomes of a file's `priority` and `waits_on`? | Only `title`, `status`, `type` and `ticket_number` are taken out of the frontmatter; the rest is kept as extra. The cockpit orders by its own priority, higher first; the workflow by the file's, lower first, 100 when it names none. The cockpit's readiness check reads its own `waitsOn`. | `droost-cockpit/src/Cli/MarkdownTicket.php::unset($front['title'], $front['status'], $front['type'], $front['ticket_number']);` `droost-cockpit/src/Domain/Tickets.php::->addOrderBy('t.priority', 'DESC')` `workflow/lib/tickets.mjs::priority: Number.isNaN(priority) ? 100 : priority` `droost-cockpit/src/Readiness/WaitsOnCheck.php::$ticket->waitsOn` |
| Who moves a ticket in the workflow, and who may in the cockpit? | The engine moves the file as a run begins and ends; `workflow ticket move` is the person's. In the cockpit an agent's seat never moves a ticket. | `workflow/lib/engine.mjs::moveTicket(ctx, ticket.id, 'in_progress');` `droost-cockpit/src/Domain/Tickets.php::seat does not move one` |
| Does the runner already relay events for a plain command? | No. It starts a command and leaves the events to droost. Nothing in the cockpit's code keeps a relay's cursor. | `droost-cockpit/src/Runner/Runner.php::the run's events move the ticket` `none: relay-cursor` |
| Where can the cockpit's URL and a seat's token live? | Not in the levers: a run is refused once that file changes. `workflow/state/` is ignored by git already, and `cockpit setup` writes a seat's token to an env file as `DROOST_COCKPIT_TOKEN`. No file of that name exists yet. | `workflow/lib/engine.mjs::changed since this run began` `.gitignore::workflow/state/` `droost-cockpit/src/Command/SetupCommand.php::EnvFile::set($envFile, self::TOKEN, $token);` `none: cockpit.env` |
| What does a re-seed of the development cockpit do? | Empties every table but the migrations', then fills the demo project. | `droost-cockpit/tests/Support/seed-dev.php::TRUNCATE TABLE` |
| Does a new project take this folder's ids? | Yes: a project's ticket prefix is `TICKET` unless said otherwise. | `droost-cockpit/src/Entity/Project.php::public string $ticketPrefix = 'TICKET';` |
| Can the workflow's command wait for an HTTP answer? | Yes: `main` is already async; the engine under it is not. The workflow has no HTTP anywhere today. | `workflow/lib/cli.mjs::export async function main(argv` |
| How are the two sides tested today? | The workflow in small git checkouts of its own; the cockpit's API through the kernel with a seat's token. The one stand-in cockpit that exists is PHP, for the runner. | `workflow/test/support.mjs::export function project(` `droost-cockpit/tests/WorkItemsApiTest.php::public function testEventsAreStoredOnceEach(): void` `droost-cockpit/tests/fixtures/fake-cockpit.php::Stands in for a cockpit's /work-items/v1, for the runner's own script.` |
| Does the add-on's command pass a flag on to `ticket:import`? | No: it passes the folder and nothing after it. | `commands/host/cockpit::cockpit ticket:import "$project" "/project/${1:-droost/tickets}"` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | `ticket:import` brings in a folder of tickets in the workflow's shape (`open/` and `closed/`, a frontmatter of `title`, `status`, `ticket_number`, `type`, `priority`, `waits_on` and `created`): each ticket has its file's number, title, type, state and text, a title with a colon in it is kept whole, and a ticket under `closed/` is done. | `droost-cockpit/tests/CliTest.php::testWorkflowTicketsAreImported` |
| AC-2 | A file's `priority` and `waits_on` come in as the cockpit's own and not as extra fields: the cockpit's queue for the project lists its ready tickets in the order `workflow next` gives them (the lower `priority` first, a file that names none counted as 100, then the lower number), and passes over one that waits on a ticket that is not done, saying which. A `waits_on` that names a ticket the folder does not have, or that would make two tickets wait on each other, is said on stderr and left out, and the rest of the import goes on. | `droost-cockpit/tests/CliTest.php::testWorkflowTicketsAreQueuedInTheWorkflowsOrder` |
| AC-3 | Run with `--update`, `ticket:import` brings a ticket the cockpit already has up to its file: its title, type, text, state, order and what it waits on become the file's. The ticket's log says, as `import`, what changed; a change of state is there as a move from the state it had to the file's. The command says how many tickets it imported, how many it brought up to date and how many it left alone. | `droost-cockpit/tests/CliTest.php::testWorkflowTicketsAreBroughtUpToDate` |
| AC-4 | Without `--update`, a ticket the cockpit already has is left as it is, whatever its file says. With it, a ticket whose file says what the cockpit has gains no line in its log; a ticket the cockpit has and the folder does not is left as it is; and a ticket brought up to date keeps its comments, its log, its runs and its diff. | `droost-cockpit/tests/CliTest.php::testWorkflowTicketsAreBroughtUpToDate` |
| AC-5 | When an agent's seat of a project posts to `/work-items/v1/events` the events of a run as the workflow writes them, the ticket goes to in progress as the run starts and to review as it completes, and the project's Runs pages show the run with its ticket, its phase and its attempt. After an attempt in which a gate failed or did not run, the run's page names that gate under "Failing now" with its verdict and the workflow's reason, and a gate that passed or was skipped is not there; after the next attempt in which no gate blocks, nothing is failing. `phase.held` and `phase.approved` are listed among the run's events and change nothing else. A run that was given up shows as reset. | `droost-cockpit/tests/WorkflowRunTest.php::testWorkflowRunShowsOnTheRunsPages` |
| AC-6 | Every event the workflow writes to `workflow/state/events.jsonl` is a `droost.run-event/1`: `run.started` carries `preset` (`cockpit-workflow`), `mode`, `enforcement` (`off`), `phases`, `spec` and `base_commit`; `phase.attempted` carries `phase`, `attempt` and a `report` with `advance`, a `tally` and, for every gate, its `gate`, its `status` (the verdict) and its `summary` (the reason); `run.completed` carries an `outcome` that is an object; `run.reset` carries `archived_run_id`, the run's own id. `phase.held` and `phase.approved` are written in the same envelope. The events the cockpit's tests post for AC-5 are what the engine writes for the same steps, ids, times and the commit aside. | `workflow/test/events.test.mjs::every event the workflow writes is a droost.run-event/1`, `workflow/test/events.test.mjs::the events the cockpit's tests post are the ones the engine writes` |
| AC-7 | With `workflow/state/cockpit.env` naming a cockpit (`DROOST_COCKPIT_URL`) and a seat's token (`DROOST_COCKPIT_TOKEN`), each of `workflow run`, `gate`, `advance`, `approve` and `reset` ends by posting the events the cockpit has not yet taken to `<URL>/work-items/v1/events`, as `{"events": [...]}` with `Authorization: Bearer <token>`, in `seq` order, at most 100 events and 256 KiB of events a request. An answer of 2xx with whole numbers `accepted` and `duplicates` is the cockpit taking them: the next command does not send them again. | `workflow/test/relay.test.mjs::each of run, gate, advance, approve and reset ends by posting`, `workflow/test/relay.test.mjs::a request carries at most 100 events and 256 KiB` |
| AC-8 | A cockpit that cannot be reached never fails or blocks a run. When it refuses the connection, does not answer in the time allowed, or answers anything but a 2xx with `accepted` and `duplicates` (a 401, a 500, or a redirect, which is not followed), the command does all it would have done with no cockpit named and exits with the same code. It says so in one line on stderr that names the cockpit's origin and how many events wait, sends nothing more in that command, and the events go with the next command that relays. | `workflow/test/relay.test.mjs::a cockpit that does not take the events never fails or blocks a run` |
| AC-9 | The token is read from `cockpit.env` and is written nowhere else: not in that line on stderr, not in what a command prints, not in `events.jsonl`, `run.json`, the history or the relay's own files. With no `cockpit.env`, or one that lacks the URL or the token, nothing is sent, the five commands say nothing of a cockpit, and no relay file is written. | `workflow/test/relay.test.mjs::the token is written nowhere but cockpit.env` |
| AC-10 | `workflow relay` sends what waits and says how many events the cockpit took and how many still wait. It exits 0 when none waits, 1 when the cockpit did not take them, and 2 when no cockpit is named, saying where one is named. `workflow relay --all` sends the log again from its first event. | `workflow/test/relay.test.mjs::workflow relay says what the cockpit took and what waits` |
| AC-11 | A line of the log that is not a `droost.run-event/1` (one written before this change, or one that does not parse) is never sent and does not hold back the events after it; `workflow relay` says how many such lines it passed over. An event that alone is over 256 KiB is sent as the contract's stand-in, its envelope whole and its payload `{"omitted_bytes": n}`, and stays whole in the log. | `workflow/test/relay.test.mjs::a line that is not a droost run event is passed over` |
| AC-12 | On the development cockpit, set up with the commands the README gives, the board of the project `droost-cockpit` shows this repository's tickets in their states, and its Runs page shows a run of this workflow with its phase, its attempts and a gate that failed. Judged by eyes: only a live cockpit and a browser show it. | manual — only a live cockpit and a browser show it; seen 2026-12-15 on https://droost-cockpit.ddev.site: the board of droost-cockpit with 31 tickets in their states, and run-e1bd14df3f92 at test, attempt 1, failing criteria_verified |

## Test plan

**PHPUnit, `droost-cockpit/tests/`** (over `cockpit_test`, through the
command, the services, the API and the pages):

- `CliTest`: a new fixture folder in the workflow's shape,
  `tests/fixtures/workflow-tickets/` (`open/` and `closed/`, with
  priorities, one `waits_on`, one `waits_on` that names no ticket, a title
  with a colon). AC-1: what comes in. AC-3 and AC-4: the test copies the
  folder to a temporary one, imports, rewrites files there (a state, a
  title, a body, a priority), and imports again with and without
  `--update`; it reads the ticket, its log and the command's line. The
  existing `testMarkdownTicketsAreImported` stays as it is: droost's shape
  is still read as before.
- `QueueTest` (or `CliTest`): AC-2, the order of the ready tickets and the
  one passed over, read from the queue as the Queue page reads it.
- A new `WorkflowRunTest`: AC-5. It reads
  `tests/fixtures/workflow-run.jsonl`, posts it in slices through
  `/work-items/v1/events` with an agent seat's token, and after each slice
  reads the ticket and the Runs pages as a person signed in.

**Node's runner, `workflow/test/`** (each case in a small git checkout, as
`support.mjs` makes them; the cockpit is `node:http` listening on
`127.0.0.1` at a port the system gives, in the test's own process):

- `events.test.mjs`: AC-6. It drives a run through a failed attempt, a
  passed one, a hold, an approval and completion, then a second run that is
  given up; checks each event's keys; and compares the log, with ids, times
  and the commit made constant, to
  `droost-cockpit/tests/fixtures/workflow-run.jsonl`. That file is the one
  thing both suites read, so neither side can drift from the other.
- `relay.test.mjs`: AC-7 to AC-11, through `main()` so exit codes and
  stderr are the command's own. The stand-in cockpit records each request
  and answers as the case needs: takes them, 401, 500, a 302, a 200 with no
  `accepted`, a socket held open (the test gives a short time allowed), a
  port nothing listens on. The existing test that reads the log's `seq`
  stays.

**By hand** (AC-12): the commands under Approach, then the board and the
Runs page of `droost-cockpit` at `https://droost-cockpit.ddev.site`, with a
run that has a failed attempt in it.

## Documentation

- `README.md`: `ticket:import --update` and what `priority` and `waits_on` become, where it speaks of bringing Markdown tickets in; under "Develop", that the cockpit holds its own tickets and the commands that set it up and bring it back after a re-seed; under "What is not built", that a held plan does not show as waiting and that the mirror is brought up to date by hand.
- `workflow/README.md`: under "Tickets", that the files are the truth and a cockpit is a mirror, and what reaches it how; under "The record", that the events are `droost.run-event/1`, the payload of each, and the files `cockpit.env`, `relay-cursor` and `relay-error`; `workflow relay` among the commands, and what its exit codes mean.
- `docs/design.md`: the decisions below: droost's schema and not a second one, the files as the truth, the mirror's cost, where the URL and token live.
- `.claude/skills/workflow-next/SKILL.md`: after a ticket is filed or moved on the person's word, bring the cockpit's copy up to date when `workflow/state/cockpit.env` is there.

## Decisions

**The workflow writes `droost.run-event/1`; the cockpit learns nothing.**
The two differ in four payloads, and all four are the workflow's to change:

| Event | The workflow writes today | droost's schema, and what the cockpit reads |
|---|---|---|
| `run.started` | `mode`, `phases`, `spec`, `base_commit` | also `preset` and `enforcement` |
| `phase.attempted` | `gates` at the top, each `gate`, `verdict`, `why` | `report.gates`, each `gate`, `status`, `summary`, with `advance` and `tally` |
| `run.completed` | `outcome` as a word | `outcome` as an object |
| `run.reset` | `outcome`, `notes` | `archived_run_id` |

The workflow's four verdicts go as `status` unchanged (`passed`, `failed`,
`did_not_run`, `skipped`): the cockpit already counts all but `passed` and
`skipped` as failing. `preset` is `cockpit-workflow`, so a reader of the
Runs page can tell these runs from droost's; `enforcement` is `off`, which
is droost's word for no hook. `phase.held` and `phase.approved` stay: the
schema lets new types come and a consumer ignore them.

Turned down: *the cockpit learns a second schema.* The contract document
cannot say so (a test holds it to droost's copy), and every reader of
events (the Runs page, the health check, `run_get`, an extension's
listener) would have two shapes to know for ever. Turned down: *the log
keeps its schema and the relay translates.* The log on disk and the
cockpit's record would then differ, and a second reader of the log would
need the translation too.

**A hold is not relayed as a question.** droost's word for a run that waits
on a person is `question.asked`, and the cockpit would then show the plan
on the Questions page with a form. But the workflow takes no answer from
the cockpit: a yes written there would release nothing, and when
`workflow approve` was later typed the cockpit would mark that answer as
taken by the project, which is not what happened. The cockpit keeps apart
what a person did and what a program did; this would blur it. The hold
shows among the run's events, and the follow-up ticket builds it whole.

**The files stay the truth.** The workflow has to work from a plain
checkout with no cockpit running, as droost's does. A ticket's move is part
of the commit that reviews the change. The cockpit that would hold the
queue is the one a run is changing, so a run that broke it would break its
own queue. And a cockpit that cannot be reached must never block a run,
which a queue read from it would. What it costs:

- Ready, done, a new ticket and new words reach the cockpit only when
  `ticket:import --update` is run; until then the board is behind.
- What a person does to these tickets in the cockpit is not read by the
  workflow, and the next `--update` puts the file's state and words back.
- A run given up leaves its ticket in progress in the cockpit until the
  next `--update` or the next run.
- Each checkout has its own log and cursor; a second checkout relays
  nothing until it has a `cockpit.env` of its own.

**A person's moves reach the mirror through `ticket:import --update`,** run
at the cockpit's command line, where the actor is the operator. Turned
down: *the workflow sends tickets over HTTP with the seat's token.* An
agent's seat would then set a ticket ready or done in the cockpit, which is
the one thing the cockpit never lets it do. Turned down: *an event that
moves a ticket to ready or done*, for the same reason.

**`--update` sets the file's state as it is,** as the first import always
has, and not through the table of moves: the file is the truth, and a
mirror that missed a step (backlog in the cockpit, review in the file) must
still be made true. It is a flag, and off unless given: for a project whose
tickets live in the cockpit the files are stale, and the default must go on
leaving them alone.

**`priority` and `waits_on` are read as the workflow defines them.** The
cockpit's priority is 100 minus the file's, kept within the cockpit's
bounds, so that a file that names none (100 to the workflow) is the
cockpit's 0, and lower in the file is sooner in both. They leave `extra`,
as `title` and `status` do. droost/workflow gives neither key a meaning of
its own.

**The URL and the token are in `workflow/state/cockpit.env`,** as
`DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN`: the names droost reads,
the file `cockpit setup --env-file` already writes a token to, in a folder
git already ignores. Turned down: *the levers* (they cannot change during a
run, and a token is not for git). Turned down: *environment variables*: a
variable set in a shell follows a person into every checkout, and into the
workflow's own tests, which would then post their runs to a real cockpit.

**The relay is droost's, in Node.** The log is the outbox; a cursor file is
the whole state; the first failure stops the relay for that command, so a
cockpit that is down costs one wait and no more.

**The development cockpit, as a second project.** What a person does once:

```bash
mkdir -p workflow/state
ddev exec 'cd droost-cockpit && php bin/cockpit setup droost-cockpit --name="Droost Cockpit" --dir=/var/www/html --env-file=/var/www/html/workflow/state/cockpit.env'
echo 'DROOST_COCKPIT_URL=https://droost-cockpit.ddev.site' >> workflow/state/cockpit.env
ddev exec 'cd droost-cockpit && php bin/cockpit ticket:import droost-cockpit /var/www/html/workflow/tickets --update'
workflow/bin/workflow relay --all
```

`setup` makes the project, its agent seat `droost-cockpit-agent` and the
token, and brings in the README, `AGENTS.md` and `docs/` as the project's
documents. After a re-seed the same commands, from the second on, bring it
all back: `setup` makes the seat again and writes its new token over the
old. The fourth is also the command typed after a ticket is moved or filed.

## Questions for the owner

1. **Which cockpit holds the cockpit's tickets?** Recommended: the
   development one, as the project `droost-cockpit` beside the demo. A
   re-seed empties it and the commands above bring it back; what is lost is
   what was written in the cockpit only (comments on these tickets). The
   other answer is a cockpit with a database of its own (the add-on
   installed into this project, or `compose.yaml`), which is a second
   cockpit to keep running and to keep at the code being built.
2. **Should a held plan show on the Questions page in this run?**
   Recommended: no. Shown now, it would be a question whose answer nothing
   takes. The follow-up ticket shows it and lets a person's yes there
   release the hold.
3. **Is one typed command after you move a ticket to ready or done
   acceptable?** Recommended: yes, for this run; the skill tells an agent
   to type it after a move made on your word. If it grates, the second
   follow-up ticket has the workflow run it.

## Approach

**The workflow** (plain Node, no package):

- `workflow/lib/engine.mjs`, `emit()` and its callers: the schema name, and
  the four payloads above. `tally` counts the gates by status. A
  `run.completed` outcome is `{outcome, notes}`. Nothing else about a run
  changes.
- A new `workflow/lib/relay.mjs`: reads `cockpit.env` (`NAME=value` lines,
  as `Cli\EnvFile` writes them); reads the log past the cursor; posts with
  the built-in `fetch`, `redirect: 'manual'` and a time allowed of 5
  seconds, which a caller may shorten; keeps `workflow/state/relay-cursor`
  (the last `seq` dealt with, so a line passed over does not wait for ever)
  and `relay-error` (the last failure, one line, gone after a delivery),
  both written through `writeAtomic`. droost/workflow's
  `src/WorkItem/CockpitEventRelay.php`, in the sibling checkout, is the
  model, down to the names.
- `workflow/lib/cli.mjs`: `main` awaits the relay after `run`, `gate`,
  `advance`, `approve` and `reset`, also when a gate blocked (exit 1) and
  the command's own exit code stands; the `relay` command and its `--all`;
  the help.
- `workflow/test/support.mjs` gains the stand-in cockpit and a helper that
  writes `cockpit.env`.

**The cockpit** (no migration, no route, no template, no tool):

- `Cli\MarkdownTicket::read()` answers `priority` (a whole number, or NULL)
  and `waits_on` (ids), and takes both out of `extra`.
- `Cli\TicketImport::folder()` takes whether to update; imports in two
  passes, tickets first and what they wait on second, because a ticket can
  only wait on one that is there; counts imported, brought up to date and
  left alone.
- `Domain\Tickets`: `import()` takes the priority; a new method beside it
  brings one ticket up to date. It changes only what differs, logs as
  `import` (an `edited` line that names what changed, a `moved` line from
  and to), clears the holder and the place in the queue when the state
  becomes done or backlog as a move does, and raises `TicketChanged` and
  `TicketMoved` so listeners and pages hear of it. It does not ask
  `TicketMoving`: nothing may refuse the truth.
- `Command\TicketImportCommand`: the `--update` option.
- `commands/host/cockpit`: pass what follows the folder on to the command,
  so `ddev cockpit ticket:import workflow/tickets --update` works where the
  add-on is installed. No suite covers that file.

**From earlier tickets.** TICKET-3 decides who sees a project: if a person
must be made a member, the README's commands gain that step (read its
spec's Realized). TICKET-4 adds deleting: `--update` still deletes nothing.
TICKET-5 makes pages update as things happen: raising the two events above
is what lets the board follow an import.

**What to watch.** The log on the owner's machine will hold the earlier
runs' events in the old schema, and this run's own first events: AC-11 is
about exactly those lines. The commands under Decisions were not run while
planning (other plans were being written in this checkout); run them at
test, for AC-12. Node here reaches `https://droost-cockpit.ddev.site`; on a
machine whose Node does not trust ddev's certificate,
`http://droost-cockpit.ddev.site` answers too.

## Realized

**Why, where the diff does not say.**

- The run was driven by the code it changed. `run.json` kept its shape, so
  the open run was read and advanced by the new engine without a step. Its
  log holds 150 lines of the older schema (the runs before it, and this
  run's plan and the start of code); from seq 151, code's first attempt,
  every line is `droost.run-event/1`. The relay passes the older lines over
  (AC-11), so on the cockpit this run begins at that attempt, with no
  `run.started`: the cockpit makes the run from its first event, and the
  ticket came in as in progress from its file.
- An event's `seq` is its line's number, as the engine already wrote it,
  and `relay-cursor` holds the last line dealt with. A line that does not
  parse has no `seq` of its own; the line number gives it a place, so it is
  passed over once and never holds back what follows.
- The import is one pass, not the two the Approach named. A file's
  `waits_on` is made sense of over the whole folder first (a ticket the
  folder lacks, and any wait that would close a circle, longer ones too, is
  said on stderr and left out), and a ticket may then name one brought in
  later in the same import, since `waits_on` is a list of ids. Without
  `--update` the command says what it always said, so droost's shape reads
  as before; with it, it counts imported, brought up to date and left alone.
- `--update` also takes back a place a person gave a ticket in the queue
  (`queue_rank`), logged as `order`: otherwise the cockpit's order would not
  be the file's. The text logged for a change of words names the fields
  (`title, body, order, what it waits on`); a change of state is a `moved`
  line from and to, with the actor `import`. It raises `TicketChanged` and
  `TicketMoved` with no actor, so pages and listeners hear of it, and asks
  no `TicketMoving`.
- Since TICKET-3 a project is seen by its members and every admin. `chad`
  is an admin, so the README's commands need no `member:add`; the README
  says how anyone else is let in.
- `main()` takes `err` (the refusals and the relay's line) and
  `relayTimeout`, so the tests read the command's own stderr and give a
  cockpit that holds its socket 0.3 seconds. The relay runs after the five
  commands whatever they answered, a refusal included, and never changes
  the exit code.
- Under ddev on macOS the token file `setup` writes in the container took a
  moment to reach the host (mutagen); the README says so.

**What was built, and where.**

- `workflow/lib/engine.mjs`: `SCHEMA`, droost's payloads for `run.started`,
  `phase.attempted` (`phaseReport()`), `run.completed`, `run.reset`.
- `workflow/lib/relay.mjs` (new): `cockpit()` reads `cockpit.env`,
  `relay()` posts batches of at most 100 events and 256 KiB with
  `redirect: 'manual'` and a 5 second limit, keeps `relay-cursor` and
  `relay-error`, sends the contract's stand-in for an event over 256 KiB.
- `workflow/lib/cli.mjs`: the relay after `run`, `gate`, `advance`,
  `approve`, `reset`; `workflow relay [--all]` (exit 0, 1, 2); the help.
- `droost-cockpit/src/Cli/MarkdownTicket.php`: `priority` and `waits_on`.
- `droost-cockpit/src/Cli/TicketImport.php`: the folder's waits, the
  priority (100 less the file's), `--update`, the counts.
- `droost-cockpit/src/Domain/Tickets.php`: `import()` takes the priority
  and waits; `bringUpToDate()`.
- `droost-cockpit/src/Command/TicketImportCommand.php`: `--update`.
- `commands/host/cockpit`: `ticket:import` passes what follows the folder
  on, so `ddev cockpit ticket:import --update` works (no suite covers it;
  `bash -n` passes).
- Tests: `workflow/test/events.test.mjs`, `workflow/test/relay.test.mjs`,
  `workflow/test/support.mjs` (`twoRuns()`, `constant()`, `standIn()`);
  `droost-cockpit/tests/WorkflowRunTest.php`, three tests in `CliTest`, the
  fixtures `tests/fixtures/workflow-run.jsonl` (written from `twoRuns()`;
  the workflow's test fails if the engine and it differ) and
  `tests/fixtures/workflow-tickets/`.
- Filed: TICKET-32 (a plan's hold on the Questions page) and TICKET-33 (the
  workflow brings the cockpit up to date after a move), the two follow-ups
  named in the Summary.
- The development cockpit holds the project `droost-cockpit`, its seat
  `droost-cockpit-agent`, the repository's 33 tickets and this run's events,
  set up with the README's commands; `workflow/state/cockpit.env` names it.
  This is the state the spec asks for, and it was left in place.

**How to check it.**

```bash
node --test workflow/test/
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "WorkflowRunTest|testWorkflowTickets"'
workflow/bin/workflow relay        # took n event(s); 0 wait
```

Then, signed in as `chad` at `https://droost-cockpit.ddev.site`, the board
of Droost Cockpit (`/p/droost-cockpit/tickets`) shows the tickets in their
files' states and order, and its Runs page shows `run-e1bd14df3f92` with its
phase, its attempts, and test's first attempt failing `criteria_verified`.
To take it all out of the development cockpit: remove the project on its
About page, and delete `workflow/state/cockpit.env`.
