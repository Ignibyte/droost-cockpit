# TICKET-88: A project's specs show on its Specs page, and it is decided who keeps a spec: droost or the cockpit

## Summary

The owner said on 2026-12-30: "specs not showing on projects", and "im not
seeing any specs anywhere. i think that droost may remove them or is that a
thing we decide?"

**The reason.** Nothing sends a droost run's spec to the cockpit. A spec is
on a project's Specs page only when a person writes one there or a seat
calls the tool `spec_save`, and no droost run does either. droost does not
remove a spec: it writes the file in the project's checkout and keeps it
there, in a folder git ignores. So the page is empty because nothing was
ever sent, and nothing was lost. It is a thing we decide.

What was checked, on the owner's machine on 2026-12-30, reading only:

- His cockpit (0.5.0, `http://localhost:8790`) holds no spec in any of the
  four projects: the tool `spec_list` with the retired ones answered an
  empty list for `edg`, `emt`, `lcr` and `shop`. The same cockpit holds
  their runs: `run_list` for `emt` answered five, one waiting (EMT-477)
  and four completed.
- In the EMT checkout droost (droost/workflow 1.6.0) wrote the spec of the
  run that is open to `droost/droost-workflow/spec-EMT-477.md`, 333 lines.
  The record of the run beside it, `run.json`, names the file (`spec_path`)
  and the ticket (`work_item.id`).
- When a run completes or is reset droost moves its spec to
  `droost/droost-workflow/history/run-<id>.spec.md`, beside the run's
  record `run-<id>.json`. It deletes neither. This is in droost's
  `src/WorkflowFacade.php`, where a run is archived: "The spec that
  governed the run goes with it". The EMT checkout holds 21 such specs,
  the oldest from October; Edge holds 7, LCR 1, SHOP none, and the sixteen
  worktrees under `~/Projects/worktrees` hold 20 more and two open ones.
- git ignores the whole folder: line 253 of EMT's `.gitignore` is
  `droost/droost-workflow/`. A spec is therefore in no commit and no pull
  request, and a worktree that is taken down takes its specs with it. That
  is the one way a spec is lost today, and it is the taking down, not
  droost, that loses it.
- What reaches the cockpit from a run is its events. The EMT events file
  holds eight kinds (`run.started`, `phase.began`, `phase.attempted`,
  `phase.ended`, `question.asked`, `question.answered`, `run.completed`,
  `run.reset`). `run.started` has a `spec` field that holds a path or
  nothing (it was `null` for EMT-477's run); no event holds a spec's text.
  droost's own code names one address of the cockpit, `/work-items/v1`,
  and sends events there; the Control Plane's relay posts the same events
  to `/work-items/v1/events` and nothing else.

**The decision that is the owner's: who keeps a spec.**

- *droost keeps it, in the checkout* (as today). Nothing is built but
  words: the Specs page says it holds only what is written in the cockpit.
  For him: the Specs page stays empty for his four projects, a run's spec
  is read by opening a file in the checkout that ran it, and a spec is
  gone when its worktree is taken down.
- *The cockpit keeps a copy once a run has written one* (recommended).
  droost still writes its file, because the run reads it there; the
  cockpit keeps what the file says as a spec of the project, named for the
  ticket, every change a revision. For him: each run's spec is on the
  project's Specs page and one link from its ticket and its questions, it
  outlives the worktree, and the 52 specs already on his disk can be
  brought in once.

**What this ticket builds, for the recommended answer.**

1. An address that takes a run's spec for a ticket,
   `PUT /work-items/v1/items/{id}/spec`, beside the one that takes its
   diff. The spec is kept under the ticket's key in lower case (`emt-477`),
   so one ticket has one spec however many runs it has.
2. The supervisor sends the spec of the session's ticket when a turn ends,
   as it sends the diff: it reads droost's record of the run in the
   session's folder (`droost/droost-workflow`, or `.droost-workflow` as
   droost named it before), and the file the record names or the copy
   droost archived.
3. A command, `cockpit spec:read <project> <dir>`, that brings in every
   spec in a checkout's droost folder, the archived ones too. It is how the
   specs of runs that are over get in, and how a run with no supervisor
   gets its spec in.
4. A ticket's page and a question about it link the spec kept for it.
5. The Specs page, when empty, says where a project's specs come from.

**The part that is droost's.** A run a person starts by hand in a terminal,
with no supervisor, sends its events and nothing else, so its spec gets in
only when `spec:read` is run. For droost to send the spec itself it must
call the new address when its plan phase passes and when the run is
archived; that is a change to droost/workflow and to the contract it shares
with the cockpit, and it is not made here. At document a ticket for it is
filed in this repository's backlog.

**Left out.**

- Nothing is written, moved or deleted in a project's checkout. droost
  keeps its own file as it does today.
- A spec kept from a run is a draft, as every spec a seat writes is.
  Approving it in the cockpit sends nothing to droost: the yes a run waits
  for is still the answer to its plan hold. A ticket is not held in the
  queue for it, because the ticket is not made to "build" it: the cockpit
  finds it by its name.
- A spec a person retired comes back as a draft when a run sends a changed
  one, as with any new revision. One a person removed is made anew under
  the same name.
- Bringing the specs on the owner's disk into his cockpit is a command he
  or the Control Plane runs once this is installed there; no part of this
  ticket runs it. Starting `spec:read` from the Control Plane's relay is
  the Control Plane's.
- No new MCP tool: `spec_save` already writes a revision.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where is a spec written? | one method of the domain service, which takes the project, a short name, a title, the text, who writes it and a note | `droost-cockpit/src/Domain/Specs.php::public function save(int $projectId, string $slug, string $title, string $body, ActorInterface $by, string $note = ''): array` |
| who calls it? | the tool `spec_save` | `droost-cockpit/src/Mcp/CoreTools.php::$c->specs->save($pid($a, $s)` |
| and who else? | the Specs page's two forms, and nothing more under `src` | `droost-cockpit/src/Controller/SpecController.php::$this->cockpit->specs->save($in->id, '', $values['title'], $values['body'], $this->person(), $values['note'])` |
| does a run's event make a spec? | no: `run.started` keeps its payload as the run's levers, and no event reaches `Specs` | `droost-cockpit/src/Domain/Runs.php::$run->levers = $payload;` |
| does the cockpit read droost's record of a run's spec anywhere? | no | `none: spec_path` |
| or the name droost archives a spec under? | no | `none: .spec.md` |
| does `project:sync` read droost's run folder? | no: it keeps the wiki, the intake folder and `docs` | `droost-cockpit/src/Cli/ProjectSync.php::private const FOLDERS = ['droost/wiki', 'droost/intake', 'docs'];` |
| is there an address that takes a spec? | none; the nearest takes a ticket's diff | `none: items/{id}/spec` |
| how does the diff's address look? | a `PUT` under the ticket, for a seat of the project | `droost-cockpit/src/Controller/Api/WorkItemsController.php::#[Route('/items/{id}/diff', methods: ['PUT'], requirements: ['id' => '[^/]+'])]` |
| what does the supervisor send when a turn ends? | the diff, and only that | `droost-cockpit/supervisor/lib/session.mjs::// The change the work has made, sent when a turn ends.` |
| does the supervisor's client have a call for a spec? | no | `none: putSpec` |
| what did the owner decide before about a run's spec file? | that the cockpit does not hold it, so nothing links to it (TICKET-71) | `docs/design.md::the cockpit does not hold that file` |
| does the same text sent twice make two revisions? | no: the service answers the spec as it stands | `droost-cockpit/src/Domain/Specs.php::$spec->body === $body` |
| how large may a spec be? | 1 MiB, refused over that | `droost-cockpit/src/Domain/Specs.php::a spec is at most 1 MiB.` |
| how is a short name made from a ticket's key? | lower case, with dashes for what is not a letter or digit: `EMT-477` is `emt-477` | `droost-cockpit/src/Domain/Specs.php::public static function slug(string $words): string` |
| would a draft spec hold a ticket in the queue? | yes, when the ticket builds it | `droost-cockpit/src/Readiness/SpecCheck.php::Read the spec and approve it, or change it first.` |
| where do a question's links find the spec? | the one the ticket builds | `droost-cockpit/src/Domain/Reading.php::$spec = $ticket?->spec;` |
| and a ticket's page? | the same, in its spec panel | `droost-cockpit/src/Web/Panel/SpecTicketPanel.php::return $ticket->spec === NULL ? NULL` |
| what does the empty Specs page say? | to write one, and nothing of runs | `droost-cockpit/templates/spec/index.html.twig::Write one here, or have your desktop app or an agent draft it` |
| which command already reads a checkout and keeps what it finds for a ticket? | `ticket:diff`, as the operator | `droost-cockpit/src/Command/TicketDiffCommand.php::new Operator()` |
| how does the add-on run such a command in a project? | with the project's folder as `/project` | `commands/host/cockpit::cockpit ticket:diff "$project" "$ticket" --dir=/project "$@"` |
| what does the README say of where specs come from? | who may write one; nothing of runs | `README.md::A ticket can name the spec it builds.` |
| where is the API's test of what a project sends? | beside the test of `PUT /documents` | `droost-cockpit/tests/WorkItemsApiTest.php::PUT /documents keeps what a project sends` |
| where is the supervisor's test of what it sends at a turn's end? | the diff's test | `droost-cockpit/supervisor/test/diff.test.mjs` |
| where are the commands tested? | with `ticket:diff` | `droost-cockpit/tests/CliTest.php::'ticket:diff', 'demo', 'TICKET-1'` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | When a seat of a project sends `PUT /work-items/v1/items/{id}/spec` with `{"body", "title", "run"}` for a ticket the project holds, the cockpit keeps the body as a spec of that project whose short name is the ticket's key in lower case, as a revision written by that seat whose note names the run, answers `{"spec", "revision", "changed": true}`, and the project's Specs page lists the spec | `droost-cockpit/tests/WorkItemsApiTest.php::testRunsSpecIsKeptUnderItsTicketsKey`, `droost-cockpit/tests/PagesTest.php::testKeptSpecIsListedAndLinkedFromItsTicket` |
| AC-2 | When the same body is sent again for the same ticket, the cockpit adds no revision and answers `"changed": false` | `droost-cockpit/tests/WorkItemsApiTest.php::testRunsSpecIsKeptUnderItsTicketsKey` |
| AC-3 | When a changed body is sent for the same ticket, the spec gets the next revision, the earlier one is kept and the two can be compared on the spec's page, and the spec is a draft | `droost-cockpit/tests/WorkItemsApiTest.php::testRunsSpecIsKeptUnderItsTicketsKey`, `droost-cockpit/tests/PagesTest.php::testKeptSpecIsListedAndLinkedFromItsTicket` |
| AC-4 | When no title is sent, the spec's title is the body's first heading, and the ticket's key when the body has no heading | `droost-cockpit/tests/WorkItemsApiTest.php::testRunsSpecIsKeptUnderItsTicketsKey` |
| AC-5 | The address refuses, and keeps nothing: a ticket the project does not hold (404), a body that is empty (400), a body over 1 MiB (413), a request with no token (401), and a seat of another project, which is refused as it is for a diff | `droost-cockpit/tests/WorkItemsApiTest.php::testRunsSpecIsKeptUnderItsTicketsKey` |
| AC-6 | A ticket that builds no spec shows the spec kept under its key on its page, and an open question about that ticket has the link *Read the spec* to it; the spec's page lists that ticket. A ticket that names a spec it builds shows that one and not the kept one | `droost-cockpit/tests/PagesTest.php::testKeptSpecIsListedAndLinkedFromItsTicket` |
| AC-7 | A ready ticket with text whose kept spec is a draft is given by the queue: the kept spec does not hold it | `droost-cockpit/tests/QueueTest.php::testKeptDraftSpecDoesNotHoldItsTicket` |
| AC-8 | When a turn ends in a session on a ticket, and droost's record of the open run in the session's folder names that ticket and a spec file, the supervisor sends that file's text with the run's id to the spec's address; when the run is over and droost has archived its spec, the supervisor sends the archived copy of the latest run of that ticket | `droost-cockpit/supervisor/test/spec.test.mjs::when a turn ends, the spec of the open run of the session`, `droost-cockpit/supervisor/test/spec.test.mjs::the archived copy of the latest run of the ticket is sent` |
| AC-9 | The supervisor sends no spec, and the session goes on, when the folder has no droost record, when the record names another ticket or none, when the spec's path leads outside the session's folder or is a link, and when the file is over 1 MiB or not UTF-8 text; a file over 1 MiB is said once in the session's events. A cockpit that refuses the spec does not end the session | `droost-cockpit/supervisor/test/spec.test.mjs::no spec is sent, and the session goes on`, `droost-cockpit/supervisor/test/spec.test.mjs::a spec over 1 MiB is not sent and is said once in the session`, `droost-cockpit/supervisor/test/spec.test.mjs::a cockpit that refuses the spec, or does not answer, does not end the session` |
| AC-10 | `cockpit spec:read <project> <dir>` reads the open run and every archived run in the droost folder under `<dir>`, and for each run that names a ticket the project holds and has a spec file, keeps the spec as AC-1 does, the oldest run first, so a ticket that was run twice has both specs as revisions; it prints a line for each spec it kept and a total, and exits 0 | `droost-cockpit/tests/CliTest.php::testSpecsOfDroostRunsAreRead` |
| AC-11 | Run a second time over the same folder, `spec:read` adds no revision and says nothing changed | `droost-cockpit/tests/CliTest.php::testSpecsOfDroostRunsAreRead` |
| AC-12 | `spec:read` names and skips a run whose ticket the project does not hold, and counts the runs that name no ticket or have no spec file; it exits 1 and keeps nothing for a project the cockpit does not have and for a `<dir>` with no droost folder, saying which; after it has run, every file under `<dir>` is as it was | `droost-cockpit/tests/CliTest.php::testSpecsOfDroostRunsAreRead`, `droost-cockpit/tests/CliTest.php::testSpecReadNeedsProjectAndDroostFolder` |
| AC-13 | `ddev cockpit spec:read` in a project reads that project's own folder | `droost-cockpit/tests/AddOnTest.php::testHostCommandReadsTheProjectsOwnSpecs` |
| AC-14 | A project's Specs page with no spec says that a droost run's spec is kept here when its supervisor sends it, and names `spec:read` for the runs that are over | `droost-cockpit/tests/PagesTest.php::testEmptySpecsPageSaysWhereSpecsComeFrom` |

## Test plan

`droost-cockpit/tests/WorkItemsApiTest.php`: a new test of the spec's
address: a first body, the same body, a changed body, no title with and
without a heading, and each refusal with the count of specs unchanged
(AC-1 to AC-5).

`droost-cockpit/tests/PagesTest.php`: the Specs page lists a kept spec and
compares its two revisions (AC-1, AC-3); a ticket's page and the Questions
page link the kept spec, the spec's page lists the ticket, and a ticket
that builds another spec shows that one (AC-6); the empty Specs page's
words (AC-14).

`droost-cockpit/tests/QueueTest.php`: a ready ticket with a kept draft spec
is given (AC-7).

`droost-cockpit/tests/CliTest.php`: `spec:read` over a fixture folder
shaped as droost's (`run.json`, `spec-<key>.md`, `history/run-<id>.json`,
`history/run-<id>.spec.md`, one ticket run twice, one run of a ticket the
project lacks, one run with no ticket): what it keeps and prints, the
second run, the two refusals, and a listing of the folder before and after
(AC-10 to AC-12). The fixture is made by the test from the shape read in
the EMT checkout; it holds no text of the owner's projects.

`droost-cockpit/tests/AddOnTest.php`: the add-on's command passes
`spec:read` the project and `/project` (AC-13).

`droost-cockpit/supervisor/test/`: a new test beside `diff.test.mjs`, over
a folder made by the test and the cockpit stand-in: the open run's spec
is sent with its run id, the archived copy after the run is over, and
nothing for each case of AC-9, with the session still open (AC-8, AC-9).

By hand: nothing a test cannot see. The pages get words and a link, and no
new styling.

## Documentation

- `README.md`: "Specs, and diffs" says where a project's specs come from (a person, a seat's `spec_save`, a droost run's spec by the supervisor or `spec:read`); the Specs and Questions rows in "The pages"; the API table gets `PUT /items/{id}/spec`; the commands get `spec:read`; "What is not built" says droost does not send a spec itself
- `docs/design.md`: the decision, who keeps a spec and why, in the owner's words and with what was found; why the kept spec is named for the ticket and does not hold the queue; and the lines of TICKET-71 that say the cockpit does not hold a run's spec file are brought up to date
- `docs/supervisor-api.md`: what the supervisor sends when a turn ends now names the spec, where it is read from and when nothing is sent
- `docs/extending.md`: the `Specs` and `Reading` rows say a ticket's kept spec is found by the ticket's key

## Realized

**Why.** The decisions the diff does not show.

- The owner chose that the cockpit keeps a copy of a run's spec, and that a
  kept spec that is a draft does not hold its ticket in the queue. So the
  ticket is not made to build the kept spec: `Ticket::$spec` stays empty,
  `SpecCheck` is unchanged, and the pair is found by the name (the spec's
  short name is the ticket's key in lower case).
- The field names of droost's record were not in the plan. They were asked
  of the planning agent, who had read them in the owner's checkout
  (droost/workflow 1.6.0): `run_id`, `work_item.id`, `spec_path` (from the
  project's folder, or whole), `started_at`; an archived run is
  `history/<run>.json` with its spec at `history/<run>.spec.md`, and its
  `spec_path` still names the old file. The value of `started_at` was not
  seen: it is read with a date parser, and a record without one that parses
  is ordered by the file's time. No checkout of the owner's was read in
  this run.
- A second `spec:read` adding nothing (AC-11) needed more than "the same
  text adds no revision": a ticket run twice has two texts, and the first
  is no longer the spec's text once the second is kept. So an earlier run's
  text that is already a revision of the spec is left, and the text of the
  ticket's latest run in the folder is what the spec ends at. One thing
  follows: when a supervisor has since sent a later text and `spec:read` is
  run, the folder's latest run's text becomes the newest revision again.
- For an archived run with no `.spec.md` beside it, `spec_path` is read only
  when it names a file outside droost's folder (droost moves the ones inside
  it): a file there under the old name is the open run's.
- With a run open on another ticket, the supervisor sends nothing for the
  session's ticket, archived run or not, as AC-9 says.
- The supervisor remembers the text the cockpit last took and does not send
  it again until it changes; a refusal is forgotten, and the next turn's
  end sends it again.
- `spec:read` also skips, with a line, a spec that is empty, over 1 MiB or
  not UTF-8 text, and counts it apart; the criteria did not name this.
- The same body sent again answers `"changed": false` whatever title comes
  with it.
- The API test's count of the cockpit's API routes (`ActionsTest`) went
  from 14 to 15: the new route.
- The version was not changed.

**What.**

- `droost-cockpit/src/Domain/Specs.php`: `keep()` (a run's spec under its
  ticket's key; `spec`, `revision`, `changed`), `keeps()`, `of()` (the spec
  to read for a ticket), `keptFor()` (the ticket a spec is kept for).
- `droost-cockpit/src/Controller/Api/WorkItemsController.php`:
  `PUT /work-items/v1/items/{id}/spec`.
- `droost-cockpit/src/Domain/Reading.php`,
  `droost-cockpit/src/Web/Panel/SpecTicketPanel.php`,
  `droost-cockpit/src/Controller/SpecController.php` and the templates
  `panel/ticket_spec`, `spec/show`, `spec/index`: a ticket's page and its
  questions link the kept spec, the spec's page names the ticket, and the
  empty Specs page says where a run's spec comes from.
- `droost-cockpit/src/Cli/SpecRead.php` and
  `droost-cockpit/src/Command/SpecReadCommand.php`: `cockpit spec:read
  <project> <dir>`; `commands/host/cockpit`: `ddev cockpit spec:read`.
- `droost-cockpit/supervisor/lib/spec.mjs` (reads droost's folder),
  `lib/session.mjs` (`sendSpec()` at a turn's end), `lib/cockpit.mjs`
  (`putSpec()`).
- Tests: `WorkItemsApiTest`, `PagesTest`, `QueueTest`, `CliTest`,
  `AddOnTest`, `ActionsTest` (the count), and the supervisor's
  `test/spec.test.mjs`.
- Documents: `README.md`, `docs/design.md`, `docs/supervisor-api.md`,
  `docs/extending.md`.
- TICKET-91 is filed in the backlog: droost sending the spec itself.

**How to check it.**

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter Spec'` and
  `npm test --prefix droost-cockpit/supervisor`.
- In a project with the add-on: `ddev cockpit spec:read`, then the
  project's Specs page lists a spec for each ticket droost ran, and a
  ticket's page shows it in its Spec panel. Run it again: nothing changed.
- By hand, nothing was checked. The run was made in a git worktree, which
  the site does not serve, so no page was opened in a browser and no
  command was run against a cockpit or a project's real droost folder: the
  pages' words and links, the address, the command and the supervisor are
  proven by the tests alone, over folders the tests make in droost's shape.
  Not yet seen: `spec:read` over one of the owner's checkouts, and a
  supervised session sending a real run's spec.

