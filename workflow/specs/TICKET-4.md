# TICKET-4: Deleting: a ticket, a spec, a seat and a project can be removed, and it is on the record who did

## Summary

A person removes what was made by mistake or is no longer wanted: a ticket,
a spec, a seat or a project, from its own page, after a second page has
asked them once more. Until now that meant editing the database by hand.

**Removed means hidden.** The row is kept and marked. The thing leaves
every page, list, search, tool answer and API answer, and its own page
answers 404. This run deletes no row, so nothing a person removes takes a
line out of the ticket log, a revision out of a spec's history or an event
out of a run.

- **A ticket** is hidden with its log and its diff. Its runs and sessions
  stay on their own pages. Its id is never given to another ticket.
- **A spec** is hidden with its revisions, and its short name is free
  again. *Retire* stays what it is: a retired spec is still on a page and
  can be brought back there.
- **A seat** is ended, which is what `cockpit seat:revoke` does today. New
  here: the tickets it held are let go of, and its name is free again.
- **A project** is hidden with everything in it, its seats are ended, and
  its slug is free again.

Each removal is one line in a new **Removed** log on the Activity page:
what, in which project, who, when and why.

Removing is a person's. Anyone in a project (TICKET-3) removes its tickets
and specs; an admin removes a seat and a project. No MCP tool removes
anything, and a seat that reaches the rule another way is refused. A ticket
others wait on, a ticket in progress or with an open session, a spec a
ticket builds, a seat at work and a project with work under way are each
refused, and the refusal says what to do first.

Two things the ticket says are not true of the code. A revoked seat does
not "still stand in the list": the list, the Agents page and the lookup by
name leave it out. What is wrong with it today is that nobody is on record
as having ended it, its name is taken for good, the tickets it held stay
held by a seat that will never work them, and the page asks once more only
through a JavaScript dialog. And "the activity log" cannot say that a spec,
a seat or a project was removed: a line in the ticket log must have a
ticket. Hence the new log.

Left out, by name:

- **Putting back** what was removed, on a page. Whoever runs the cockpit
  can put a hidden thing back in the database; nobody else can yet.
- **Erasing for good**: deleting the rows of what was removed, a project's
  run events included.
- **A page that lists what is removed**, other than the Removed log.
- **Commands** that remove a ticket, a spec or a project. `seat:revoke`
  stays, held to the new rules.
- **An MCP tool or a `/work-items/v1` route** that removes anything.
- **Removing anything else**: a person, a knowledge entry, a comment, a
  run, a session, a question, an answer on record (which has *Retire*).

The builder files two follow-up tickets, one line each: *Putting back: a
removed ticket, spec or project is listed for whoever may remove it, and
they put it back*; *Erasing for good: an admin erases the rows of what was
removed, a project's run events included, after being told how many*.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What is removed today, and by what? | Only the documents a project no longer has, when it sends its files. No page, tool or command removes a ticket, a spec or a project, and no tool is named for it. | `droost-cockpit/src/Domain/Knowledge.php::public function pruneDocuments(int $projectId, array $keep): int` `README.md::Nothing is deleted through a page, a tool or the command` `none: ticket_remove` |
| Does a revoked seat still stand in the list, as the ticket says? | No. Revoking sets a time on the seat, and the list, the Agents page and the lookup by name leave such a seat out. Its row stays, and nothing keeps who revoked it. | `droost-cockpit/src/Domain/Seats.php::$seat->revokedAt = Time::now();` `droost-cockpit/src/Domain/Seats.php::return $seat === NULL || $seat->revokedAt !== NULL ? NULL : $seat;` `droost-cockpit/src/Domain/Seats.php::The seats that have not been ended, by name.` |
| Can a revoked seat's name be used again? | No. The name is unique in the table and the check before making a seat finds the revoked row. `cockpit setup`, run again after `desk` was revoked, finds no seat by that name, tries to make it and is refused. | `droost-cockpit/src/Domain/Seats.php::there is already a seat named %s.` `droost-cockpit/migrations/Version20261123010819.php::UNIQUE INDEX UNIQ_BFE257505E237E06 (name)` `droost-cockpit/src/Command/SetupCommand.php::if ($this->seats->byName('desk') === NULL) {` |
| How does a page end a seat today, and how is the person asked once more? | One POST, for an admin, with a CSRF token. The question is a JavaScript dialog and nothing else: with scripts off the click ends the seat. | `droost-cockpit/src/Controller/AgentController.php::name: 'cockpit_agent_revoke'` `droost-cockpit/templates/agent/show.html.twig::data-confirm="End the seat` `droost-cockpit/public/cockpit.js::window.confirm(asks.getAttribute('data-confirm'))` |
| What is deleted with a ticket's row? | Its log and its diff, by foreign key. Deleting the row would delete the record of everything done to it, the line that says who removed it included. | `droost-cockpit/migrations/Version20261123010819.php::FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE` `droost-cockpit/src/Entity/TicketLog.php::#[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]` |
| What names a ticket without a foreign key? | Run events, runs and sessions keep its id as text, and other tickets keep it in their waits-on list. They would go on naming a ticket that is not there. | `droost-cockpit/migrations/Version20261123010819.php::work_item_id VARCHAR(64) DEFAULT NULL` `droost-cockpit/migrations/Version20261123041358.php::ticket_key VARCHAR(64) DEFAULT NULL` `droost-cockpit/migrations/Version20261123134809.php::ADD queue_rank INT NOT NULL, ADD waits_on LONGTEXT NOT NULL` |
| Would a deleted ticket come back? | Yes. `ticket:import` skips a number only while the project has a ticket with it, and it is made to be run again. A ticket filed on a page never reuses a number: the project's next number only goes up. | `droost-cockpit/src/Domain/Tickets.php::if ($this->find($projectId, $key) !== NULL) {` `droost-cockpit/src/Domain/Tickets.php::$project->nextNumber = $number + 1;` |
| What is deleted with a seat's row? | Its sessions, and with them their journal, what was asked in them and what a person answered. Log lines, run events, runs and held tickets lose the link and keep the name as text. | `droost-cockpit/migrations/Version20261123041358.php::FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE CASCADE` `droost-cockpit/migrations/Version20261123010819.php::FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE SET NULL` |
| What is deleted with a project's row? | Everything: every table's rows of that project, the run events among them. | `droost-cockpit/migrations/Version20261123010819.php::ALTER TABLE events ADD CONSTRAINT FK_5387574A166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE` `droost-cockpit/migrations/Version20261123010819.php::UNIQUE INDEX UNIQ_5C93B3A4989D9B62 (slug)` |
| What is deleted with a spec's row, and what does a spec have already for one no longer wanted? | Its revisions go with it, each of which says who wrote it. A ticket that builds it loses the link without a word, and is then judged ready by its own text, with no spec to approve. A spec already has *retired*: out of the list and the search, still on its page, everything kept. The short name is unique in its project, and saving under one that exists adds a revision to that spec. | `droost-cockpit/migrations/Version20261123010819.php::FOREIGN KEY (spec_id) REFERENCES specs (id) ON DELETE CASCADE` `droost-cockpit/migrations/Version20261123010819.php::FOREIGN KEY (spec_id) REFERENCES specs (id) ON DELETE SET NULL` `droost-cockpit/src/Readiness/DescribedCheck.php::if ($ticket->spec !== NULL) {` `droost-cockpit/src/Domain/Specs.php::$query->andWhere("s.status <> 'retired'");` `droost-cockpit/migrations/Version20261123010819.php::UNIQUE INDEX specs_slug (project_id, slug)` |
| How does the cockpit know a run is at work on a ticket? | A run's first event moves its ticket to in progress. A run's own state changes only when an event arrives, so a run whose process died reads `running` for good; the ticket's state is the one a person can correct, by moving it back to ready. | `droost-cockpit/src/Domain/Runs.php::$this->tickets->moveByRun($project->id, $ticket, 'in_progress'` `droost-cockpit/src/Domain/Tickets.php::'in_progress' => ['review', 'ready'],` |
| Can a run start on a ticket the cockpit says is not there? | No. droost asks the cockpit for the ticket as a run begins, and a 404 refuses the run. | `docs/cockpit-provider-api.md::404 refuses` |
| When is a session open, and can a person end one whose supervisor is gone? | In five states. *Stop* on its page ends it there and then, supervisor or not. | `droost-cockpit/src/Entity/AgentSession.php::public const OPEN = ['starting', 'running', 'waiting', 'idle', 'paused'];` `droost-cockpit/src/Domain/Sessions.php::The supervisor may be gone. The session is stopped here and now` |
| What does a ticket do when one it waits on is not there? | The queue passes it over and says "no such ticket" until a person edits it. | `droost-cockpit/src/Readiness/WaitsOnCheck.php::(no such ticket)` |
| How is a ticket given to an agent, so that a removal cannot cross it? | Under a lock on the project's row: the ticket is handed over and its session opened in one step. | `droost-cockpit/src/Domain/Queue.php::cannot both take the last free place` |
| Can either log say that a spec, a seat or a project was removed? | No. A line in the ticket log must have a ticket, and the Activity page links each line to its ticket's page. Run events are the runs'. There is no log of removals. | `droost-cockpit/src/Entity/TicketLog.php::public Ticket $ticket,` `droost-cockpit/templates/_ui.html.twig::path('cockpit_ticket', {project: entry.ticket.project.slug, key: entry.ticket.key})` `none: Entity\Removal` |
| How do the rules tell a person from a program? | Every actor answers `isPerson()`. A person signed in and the operator at the command line are; a seat, manager's or agent's, is not. | `droost-cockpit/src/Domain/ActorInterface.php::public function isPerson(): bool;` `droost-cockpit/src/Domain/Operator.php::final class Operator implements ActorInterface` |
| How does a page take a form and show a refusal? | `fromOurForm()` checks the CSRF token and answers 403 without one; `attempt()` shows the rule's one line and changes nothing. Making a seat and adding a project are an admin's, by `IsGranted`. | `droost-cockpit/src/Controller/WebController.php::protected function fromOurForm(Request $request, string $form): void` `droost-cockpit/src/Controller/ProjectController.php::#[IsGranted('ROLE_ADMIN')]` |
| What happens to an ended seat's programs? | Its token is refused, and a stdio server sitting in it is told so at its next message. | `droost-cockpit/tests/WorkItemsApiTest.php::public function testRevokedTokenIsRefused(): void` `droost-cockpit/src/Command/McpCommand.php::if ($seat === NULL || $seat->revokedAt !== NULL) {` |
| Where would a link to a removed ticket lead? | A run's page and a session's page link to their ticket by its id. A link to an ended seat answers 404 today. | `droost-cockpit/templates/run/show.html.twig::path('cockpit_ticket', {project: project.slug, key: run.ticketKey})` `droost-cockpit/src/Domain/Seats.php::A seat by its name; an ended seat is not found.` |
| What do extensions hear about a ticket? | An event for each thing that happens, sent after the change is kept. None says a ticket is no longer there. | `docs/extending.md::edited, assigned, claimed, released, or its diff arrived` `droost-cockpit/src/Domain/Unit.php::public function raise(object $event): void` |
| How are these parts tested today? | Pages through the kernel's browser, which runs no JavaScript; the command in the test's own kernel; the tools' names pinned in a list. | `droost-cockpit/tests/PagesTest.php::public function testPersonWorksTicket(): void` `droost-cockpit/tests/CliTest.php::['seat:revoke', 'demo-agent']` `droost-cockpit/tests/McpTest.php::public function testEachSeatHasItsTools(): void` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A person who is in a project removes a ticket of it from the ticket's page. From then on the ticket is on no board, list or queue page, in no line of the ticket log as the Activity page and the Dashboard show it, in no MCP tool's answer and in no `/work-items/v1` answer; its own page and `GET /work-items/v1/items/{id}` answer 404; and the seat that held it holds it no longer. | `droost-cockpit/tests/RemovingTest.php::testMemberRemovesTicketAndItIsNowhere` |
| AC-2 | Nothing of a removed ticket is deleted: its log lines, its diff, its runs, their events and its sessions are still in the database, and its runs and sessions still open on their own pages. Run events that arrive for it afterwards are stored and move nothing. Its id is taken for good: `cockpit ticket:import` of a folder that holds a ticket with its number does not bring it back, and no ticket filed later gets its id. | `droost-cockpit/tests/RemovingTest.php::testRemovedTicketIsKeptAndItsIdIsTakenForGood` |
| AC-3 | A ticket is not removed, nothing about it changes, and the person is told why: (a) while a ticket of the same project that is not itself removed waits on it, and the refusal names each such ticket; (b) while it is in progress, and the refusal says to move it on or back to the queue first; (c) while an agent's session is open on it, and the refusal says to stop that session first. | `droost-cockpit/tests/RemovingTest.php::testTicketIsNotRemovedWhileWaitedOnOrAtWork` |
| AC-4 | A person who is in a project removes a spec of it from the spec's page. From then on its page answers 404 and it is in no list, with the retired ones or without, in no search result and in no MCP tool's answer. No row of it is deleted, its revisions included. A spec written afterwards under the same short name is a new spec, at revision 1. A spec that a ticket builds is not removed, a removed ticket not counting: the refusal names those tickets and says to retire the spec or to change what they build, and nothing changes. | `droost-cockpit/tests/RemovingTest.php::testMemberRemovesSpecAndItsNameIsFree` |
| AC-5 | An admin removes a seat from its page. From then on its token is refused, it is on no page's list of seats and in no MCP tool's, and its own page answers 404. Each ticket it held is held by no one, and that ticket's log says so under the admin's name. Its sessions, its runs and the log lines it wrote are still in the database. A new seat can be made under its name. | `droost-cockpit/tests/RemovingTest.php::testAdminRemovesSeat` |
| AC-6 | A seat is not removed, nothing about it changes, and the refusal says why, while a session of it is open or a ticket it holds is in progress. `cockpit seat:revoke` removes a seat by the same rules: it is refused in those two cases with the same words, lets go of the seat's tickets, and leaves the name free. | `droost-cockpit/tests/RemovingTest.php::testAdminRemovesSeat`, `droost-cockpit/tests/CliTest.php::testSeatRevokeRemovesBySeatPagesRules` |
| AC-7 | An admin removes a project from its page. From then on it is in no list of projects; its pages answer 404, and so do the pages of its sessions and of its seats; nothing of it (a ticket, a run, a question, a session, a log line, a spec, a search result) is on any other page, in any MCP tool's answer or in any `/work-items/v1` answer; and its seats' tokens are refused. No row of it is deleted. A project added afterwards under the same slug has no tickets, and the first one filed in it is number 1. | `droost-cockpit/tests/RemovingTest.php::testAdminRemovesProjectAndNothingOfItIsAnywhere` |
| AC-8 | A project is not removed while a ticket of it is in progress or an agent's session in it is open. The refusal names them, nothing changes, and the project's seats still work. | `droost-cockpit/tests/RemovingTest.php::testAdminRemovesProjectAndNothingOfItIsAnywhere` |
| AC-9 | Each removal on a page takes two requests and no JavaScript: a link on the thing's page opens a page that names what is to be removed, and only the form on that page removes it. A removing request with no token, or with the token of any other form, is answered 403 and removes nothing. The seat's page no longer ends a seat in one request. | `droost-cockpit/tests/RemovingTest.php::testRemovingTakesTwoRequestsAndItsOwnForm`, `droost-cockpit/tests/PagesTest.php::testEveryPageAnswers` |
| AC-10 | Removing is a person's. Someone who is not in the project is answered 404 by the page that asks about a ticket or a spec and by the request that removes it, as by that project's other pages, and nothing is removed. Someone who is not an admin is answered 403 by both for a seat and for a project, and nothing is removed. No MCP tool removes anything, in a manager's seat or an agent's. A seat that reaches the cockpit's own rule for removing a ticket, a spec, a seat or a project, as an extension's tool would, is refused and told that removing is a person's, on the cockpit's pages. | `droost-cockpit/tests/RemovingTest.php::testRemovingIsPersonsAndSeatIsRefused`, `droost-cockpit/tests/McpTest.php::testNoToolRemovesAnything`, `droost-cockpit/tests/ReachTest.php::testPagesAndFormsOfAnotherProjectAreNotFound` |
| AC-11 | Each removal is one line in a Removed log on the Activity page: when, what kind of thing, which one (a ticket's id and title, a spec's short name and title, a seat's name, a project's slug and name), the project it was in, who removed it, and the reason they typed on the page that asked. A seat removed with `cockpit seat:revoke` is in it as `operator`'s. A refused removal adds no line. An admin reads every line. Another person reads the lines about the tickets, specs and seats of the projects they are in, and no line about a project's own removal or about a seat bound to no project. | `droost-cockpit/tests/RemovingTest.php::testEachRemovalIsLineInRemovedLog`, `droost-cockpit/tests/CliTest.php::testSeatRevokeRemovesBySeatPagesRules` |
| AC-12 | An extension hears each removal: one event, sent after the removal is kept and not when it is refused, that says what kind of thing was removed, which one, in which project and by whom. | `droost-cockpit/tests/ExtensionTest.php::testListenerHearsEachRemoval` |

## Test plan

PHPUnit, in `droost-cockpit/tests/`, over the test database. The supervisor
and the workflow do not change, so their suites get nothing.

- **A new `RemovingTest.php`**, through the services and the kernel's
  browser (which runs no JavaScript, so every page test here is also a test
  that none is needed):
  - AC-1: as a member, follow the link on a ticket's page, submit the form
    on the page that asks; then the board, the list, the Queue page,
    `/activity`, the dashboard, the ticket's page (404), `ticket_list`
    and `ticket_get` through `/mcp`, `GET /work-items/v1/items` and `/items/{id}` (404), and
    the seat's `holding`.
  - AC-2: count `ticket_log`, `ticket_diffs`, `runs`, `events` and
    `agent_sessions` before and after; open the run's page and the
    session's page; post a `run.started` for the removed ticket and see one
    more event and the ticket still removed; import the fixture folder
    again after removing a ticket that came from it; file a ticket and read
    its number.
  - AC-3: three refusals, each asserting the flash names what it should
    and that the ticket still answers on its page. For (a), a second case:
    once the waiting ticket is itself removed, the first can be.
  - AC-4: remove a spec with two revisions: 404, absent from the Specs
    page with and without `?retired=1`, from the Knowledge page's search
    and from `spec_list` and `spec_get`; `specs` and `spec_revisions`
    counted before and after; save a spec with the same title and read
    revision 1 and three revision rows in all. Then the refusal, with a
    live ticket that builds it, and its passing once that ticket is
    removed.
  - AC-5, AC-6: as an admin, remove a seat that holds a ready ticket:
    `authenticate()` answers nothing, `/agents` and `seat_list` do not name
    it, `/agents/{name}` is 404, the ticket has no holder and its last log
    line is the admin's, `agent_sessions` rows of the seat are counted
    before and after, and `seats->create()` with the same name works. The
    two refusals, on the page.
  - AC-7, AC-8: with two projects, remove one: `/projects`, the dashboard,
    `/questions`, `/agents`, each log on `/activity`, `cockpit_overview`
    and `cockpit_check` from a manager's seat bound to no project, the
    removed project's pages, a session's page and a seat's page of it
    (404 each), its agent seat's token (401), and
    `rows($table, $projectId)` for every table before and after. Add the
    slug again and file a ticket. The refusal with a ticket in progress and
    with an open session, and the agent seat's token still working after
    it.
  - AC-9: the thing's page holds no form that posts to the removing route;
    a POST to it with `forged`, and one with the token of the ticket's
    move form, answer 403 and change nothing; `POST /agents/{name}/revoke`
    is no longer a route.
  - AC-10: a person who is not in the project, and a person who is not an
    admin, at both requests of each kind; `tickets`, `specs`, `seats` and
    `projects` asked to remove by a manager's seat and by an agent's seat,
    each throwing a `CockpitError` with status 403.
  - AC-11: after one removal of each kind with a reason typed,
    `/activity?log=removed` has four lines with those words; a refused one
    adds no row; a person who is in one project reads its lines and not the
    other's.
- **`CliTest.php`**: AC-6 and AC-11 for the command, beside
  `testSeatIsAddedAndItsTokenWorks`: `seat:revoke` of a seat with an open
  session exits 1 with the refusal; of one that holds a ready ticket exits
  0, the ticket is held by no one, the log's line is `operator`'s, and
  `seat:add` with the same name exits 0.
- **`McpTest.php`**: AC-10: `tools/list` for a manager's seat and an
  agent's holds no tool whose name has `remove` or `delete` in it.
  `testEachSeatHasItsTools` pins the manager's tools and stays as it is.
- **`ExtensionTest.php`**: AC-12, with a listener under `tests/Extension/`
  that keeps what it heard: one event after a removal, none after a
  refusal.
- **`PagesTest.php`**: `testEveryPageAnswers` gets the four pages that ask
  and `/activity?log=removed`.

By hand, in the browser at `https://droost-cockpit.ddev.site` after
`php tests/Support/seed-dev.php`: that the page that asks reads well in a
narrow pane and says plainly what stays and what goes, and that the link to
it on each page looks like something to be careful with. No criterion rests
on these.

## Documentation

- `README.md`: in "The pages", the Tickets, Specs, Agents and Projects rows say a person removes one there, and the Activity row names the Removed log; "Who may do what" says removing is a person's and never a seat's, and who removes what; the paragraph on a seat's token says `seat:revoke` lets go of the seat's tickets and frees its name; the "Deleting" line in "What is not built" is replaced by what is still not built: putting back on a page, and erasing for good
- `docs/design.md`: under "Decisions", what removed means for each of the four and why (the two logs lose nothing; what each foreign key would have taken), why a seat does not remove, why the question is a page and not a dialog, and why there is a log of removals
- `docs/extending.md`: the row for the new event in "Listen for what happens"

## Decisions

**Removed means hidden, for all four, and nothing is erased.** The schema's
foreign keys would let a row be deleted, and say what would go with it: a
ticket's log; a seat's sessions with every answer a person gave in them; a
spec's revisions; a project's everything, run events included. The design's
own words are that a log is never rewritten, and the ticket says to think
before anything removes run events. So each row is kept and marked, and a
seat is ended as it is today. One rule is also easier to hold in the head
than four: this run deletes no row. Turned down: deleting the rows and
keeping a copy of what mattered in the removals log. A copy is a second
record that has to be kept right, and a ticket that was deleted comes back
the next time `ticket:import` is run.

**A spec is hidden too, though it has *retired*.** Retired is a state a
person still sees (the list shows retired specs when asked, and *Bring
back* is a button); removed is for the one made by mistake, which should
be on no page. Turned down: erasing a spec, since no log hangs on it. Its
revisions say who wrote what, and it would be the one thing in the cockpit
a person could destroy with two clicks.

**A hidden ticket's id is taken for good; a spec's short name, a seat's
name and a project's slug are free again.** A run, an event and a session
name a ticket by its id, and must never come to mean another ticket. The
other three names are how a person starts again after a mistake: a spec
written again under its title, a seat made with the wrong role, and
`cockpit setup`, which makes `desk` and `<project>-agent` by name.

**What stays on pages.** A removed ticket's runs and sessions stay on the
Runs page and their own pages: they are the record of work that was done.
Their link to the ticket answers 404, as a link to an ended seat does
today. The ticket's own log lines leave the Activity page (each links to
the ticket, and a comment on a ticket filed by mistake should not go on
being shown) and stay in the database. Run events that arrive later for a
removed ticket are stored, since a batch refused would stall the project's
relay, and move nothing.

**"At work" is the ticket's state, not the run's.** A ticket in progress is
refused, and so is one with an open session. A run's own state is not
asked: a run whose process died reads `running` for ever and would make
its ticket impossible to remove. The ticket's state is the one a person
can put right (*Back to the queue*), and a session is one they can stop
from its page.

**"Waited on" is any ticket that is not removed**, whatever its state. The
person takes the removed ticket's id off the others first. Turned down:
counting only tickets that are not done. A done ticket that is reopened
would then wait on nothing the queue can find.

**A held ticket is let go of, not refused.** A ready ticket handed to a
seat is the common case of a ticket filed twice. droost asks the cockpit
for the ticket as a run begins and a 404 refuses the run, so a seat cannot
start one on a ticket that is no longer there. The same when a seat is
removed: its ready and review tickets go back to nobody, and each ticket's
log says so. A seat with a ticket in progress or an open session is
refused: that is work under way.

**A project's removal ends its seats and marks nothing else.** Its tickets
are hidden because their project is. It is refused while a ticket is in
progress or a session is open, which is what "work under way" can be read
from without guessing.

**Removing is a person's, and the question is a page.** A manager's seat
does what the person says, and the desktop app asks before a tool that
writes; but it asks once, or not at all where the person allowed the tool
for good. "Asked once more" is something only a page can promise. So there
is no tool, and the rule itself refuses an actor that is not a person,
which also holds for a tool an extension adds. The page that asks is a
plain page with its own form and CSRF token: the cockpit's existing
`data-confirm` is a JavaScript dialog, and with scripts off it asks
nothing. `data-confirm` stays where it is used for other things.

**Who.** A ticket and a spec: anyone in the project, as with every other
thing a person does to them. Hidden and logged, a wrong removal costs
little. A seat and a project: an admin, since making them is an admin's.
The operator at the command line keeps `seat:revoke` and gets no new
command: the pages are where a person is asked once more.

**A log of removals, beside the others.** A removal of a spec, a seat or a
project has no ticket to be logged on, and a removed ticket's own log is
hidden with it. TICKET-6 adds a log for people and leaves a log of what is
removed to this plan. It is a table of its own, never rewritten, that keeps
the thing's name and its project's slug as text, so a line still reads when
another thing has taken the name. It is read as the other logs are after
TICKET-3: a person sees the lines of the projects they are in, an admin
all of them. A removed ticket also gets a last line in its own log, so
that log stays whole.

**One event.** Extensions hear everything else that happens to a ticket.
One `Removed` event, carrying the log's line, tells them of all four
kinds. TICKET-5 will want it to update pages.

## Questions for the owner

1. **Is what a person removes kept in the database, or erased?**
   Recommended: kept, all four, as written here. The cost is that the
   database does not shrink, and that putting a thing back is the
   operator's until the follow-up ticket. Erasing a project is the one act
   that would delete run events, and it deserves a ticket and a question of
   its own.
2. **May your desktop app (a manager's seat) remove a ticket on your
   word?** Recommended: no. A page can promise that you were asked once
   more; a tool call cannot. The desktop app asks once, or not at all where
   you allowed the tool for good.
3. **May anyone in a project remove its tickets and specs, or only an
   admin?** Recommended: anyone in the project. They already move, edit and
   approve there, what they remove is hidden and not erased, and the log
   says who.

## Approach

Advice for the builder. Nothing here is a criterion.

- **Relies on TICKET-3**, as its spec names them: `mayUse()` says who is in
  a project, and a person who is not gets a 404 from its pages and
  `CockpitError::notFound('no such project.')` from its services;
  `User::isAdmin()`; `Workbench::projects()` and `Members::projects()` are
  the projects an actor sees, built on `Projects::all()`; the services that
  list across projects take a list of ids. A removed project is never among
  the projects anyone sees, an admin included. Relies on **TICKET-6** only
  for the shape of a third log on the Activity page (`PersonLog`, the
  People tab); this adds a fourth beside it.
- **Two things TICKET-3 leaves that bite here.** An admin's `mayUse()` says
  yes to any project id, so a thing reached by its number (a session, a
  request, a question, an entry, an answer on record) would still open for
  an admin after its project is removed: TICKET-3's helper for those
  (`within(Project)`) has to answer 404 for a removed project too. And its
  test that walks every route fails by name on a route it has no
  parameters for: the four new routes are added to it.
- **Columns** (one migration, made with `doctrine:migrations:diff`):
  `removed_at` and `removed_by` on `tickets`, `specs` and `projects`;
  `seats.revoked_by`. For the names to be free again the unique indexes on
  `specs` (project, slug), `seats.name` and `projects.slug` have to let a
  removed row keep its name beside a live one. One way that MySQL 8 and
  MariaDB 10.6 both run: a nullable column that is 1 while the row is live
  and NULL once removed, and the unique index over the name and that
  column, since a unique index does not compare NULLs. Do not rename the
  removed row: an ended seat's name is shown on its old sessions.
- **The log**: entity `Removal`, table `removals`: `at`, `kind` (`ticket`,
  `spec`, `seat`, `project`), `name`, `title`, `project_slug` as text and
  `project` (nullable, `SET NULL`), `actor` (190), `user` (nullable,
  `SET NULL`), `reason`, `note` (what went with it: "with 3 revisions",
  "let go of TICKET-3", "ended harbour-agent"). A service
  `Domain\Removals`, on `Cockpit` as `removals`, writes the row and raises
  `Event\Removed` through `Unit::raise()`, inside the same
  `Unit::atomic()` as the removal.
- **The rules**, each in the service that owns the thing, each taking the
  actor and a reason, each refusing first when `!$by->isPerson()` (403,
  "removing is a person's, on the cockpit's pages"), then as TICKET-3's
  services do when `!$by->mayUse($projectId)`. A seat's and a project's
  also refuse a `User` who is not an admin (`User::isAdmin()`, from
  TICKET-3); the `Operator` passes.
  - `Tickets::remove()`: inside `atomic()`, take the project's lock as
    `Queue::next()` does, then the ticket through `locked()`; the three
    refusals; clear `assignee`, `claimedAt`, `queueRank`; mark; write the
    ticket's own `removed` log line. Leave removed tickets out in
    `lookup()`, `entities()` and `locked()`, which covers the board, the
    queue, the tools and the API; and in `activity()`,
    `Specs::tickets()`, `Seats::holding()`, `Projects::counts()` and the
    direct read in `Sessions::open()`. `import()` must still see a removed
    ticket's number, or it fails on the unique key.
  - `Specs::remove()`: refuse while `tickets()` finds one; mark. Leave
    removed specs out in `find()` and `entities()` and in the SQL over
    `specs` in `Knowledge::search()`. A removed ticket keeps its link to
    a removed spec; nothing reads it.
  - `Seats::revoke(string $name, ActorInterface $by, string $reason = '')`:
    the two refusals; `Tickets::release()` for each ticket it holds, as
    `$by`. `SeatRevokeCommand` passes `new Operator()`. Two tests call
    `revoke()` today and need the actor.
  - `Projects::remove()`: the refusal; end each seat bound to it; mark.
    `find()`, `bySlug()`, `entity()`, `all()` and `list()` leave a removed
    project out, which covers `WebController::project()`, `SeatGate`,
    `Cockpit::projectFor()` and `overview()`, the commands and `Workbench`.
    `Lookout::look()`, `Cockpit::overview()` and the MCP server's list of
    documents loop over `all()`, so they follow. The reads that take
    "every project" (runs, questions, sessions, the logs, answers on
    record, seats) are the ones TICKET-3 gave a list of ids; where one is
    still called with `NULL` (the command line, a manager's seat bound to
    no project) it leaves removed projects out itself. `knowledge_search`
    from a seat bound to no project is one of those: its SQL joins
    `projects` and is given no list.
- **Routes**: `GET, POST /p/{project}/tickets/{key}/remove`
  (`cockpit_ticket_remove`), `/p/{project}/specs/{spec}/remove`,
  `/agents/{name}/remove` and `/p/{project}/remove`, the last two with
  `#[IsGranted('ROLE_ADMIN')]`. GET renders the page that asks; POST checks
  `fromOurForm($request, 'remove')` and calls the rule through `attempt()`,
  then goes to the list the thing was in, or back to the thing's page with
  the refusal as the flash. `cockpit_agent_revoke` goes, with its button.
- **Templates**: one `templates/remove/ask.html.twig` for all four: what it
  is, what goes and what stays, a field "Why (for the log)", the button,
  and a link back. The form is always there, so the refusal is the rule's
  and is tested by sending it. On each thing's page a plain link in the
  page's actions, styled `btn--danger`. `activity/index.html.twig` gets the
  Removed tab, which keeps the project select.
- **Hard parts**: no read of tickets may forget the mark (AC-1 and AC-7
  are written to catch one that does); the unique indexes that let a name
  be used again; the order of locks against `Queue::next()`; and AC-7's
  "nothing of it on any other page", which is only as good as TICKET-3's
  one place for the projects an actor sees. A read that goes round it is
  found here. TICKET-3's demo data has a second project with words of its
  own in every corner: remove that project and look for those words.

## Realized

**Why, where the diff does not say.**

- *Reads, not a filter.* Every read in `Domain\` that could reach a removed
  row leaves it out by name (`removedAt IS NULL`, or a join to the project
  with its `removedAt IS NULL`), and each lookup by number (a session, a
  request, a question, an entry, an answer on record) answers "not found"
  for a thing of a removed project. A Doctrine SQL filter was turned down:
  the tests keep one entity manager across requests, `find()` answers from
  its identity map without asking the filter, and a filtered row behind a
  lazy link throws instead of answering 404.
- *The project's page that asks is `/projects/<slug>/remove`*, not
  `/p/<slug>/remove` as the Approach put it. Under `/p/<slug>` TICKET-3's
  rule answers 404 to anyone not in the project, while AC-10 says anyone who
  is not an admin is answered 403. Under `/projects`, with `IsGranted`, every
  person who is not an admin is answered 403 whatever slug they ask for, and
  learns nothing of whether there is such a project. ReachTest asks it as an
  admin's page.
- *TICKET-3's pieces.* `WebController::within()` answers 404 for a removed
  project's things, an admin included. `Members::projects()` and `ids()` are
  built on `Projects::all()`, which leaves removed projects out, so every
  list narrowed by them follows. Membership rows and People-log entries of
  a removed project are kept; `People::activity()` gives none of them.
- *Words the criteria leave open.* The refusals are the rule's one line,
  shown by the page and printed by `seat:revoke`. The page that asks has a
  "Why (for the log)" field and a red "Remove it" button; on each thing's
  page the link is a quiet red "Remove…". `seat:revoke` takes no reason.

**What was built.**

- Migration `Version20261215030243`: `removed_at`, `removed_by` on tickets,
  specs and projects; `seats.revoked_by`; a nullable `live` column on specs,
  projects and seats, in the unique index beside the name; the `removals`
  table. Seats ended before it runs have their names freed.
- `Entity\Removal`, `Domain\Removals` (on `Cockpit` as `removals`: `record()`,
  `latest()`, and the person and admin rules), `Event\Removed`.
- The rules: `Tickets::remove()` (under the project's lock, as the queue
  takes it), `Specs::remove()`, `Seats::revoke($name, $by, $reason)` and
  `Projects::remove()`. Hidden in `Tickets`, `Specs`, `Seats`, `Projects`,
  `Runs`, `Sessions`, `Answers`, `Knowledge` (its three SQL searches too) and
  `People`.
- Pages: `cockpit_ticket_remove`, `cockpit_spec_remove`, `cockpit_agent_remove`
  and `cockpit_project_remove`, each GET for `templates/remove/ask.html.twig`
  and POST with the `remove` token; `cockpit_agent_revoke` and its button are
  gone. The Activity page has a Removed tab.
- Tests: `tests/RemovingTest.php` (nine), and one each in `CliTest`,
  `McpTest` and `ExtensionTest` (with `tests/Extension/RemovalListener.php`);
  `PagesTest` and `ReachTest` ask the new pages.
- Filed: TICKET-17 (putting back) and TICKET-18 (erasing for good).

**How to check it.**

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "RemovingTest|testSeatRevokeRemovesBySeatPagesRules|testNoToolRemovesAnything|testListenerHearsEachRemoval"'
ddev exec 'cd droost-cockpit && php tests/Support/seed-dev.php'
```

Signed in as `chad` / `cockpit`: on `/p/harbour/tickets/TICKET-7` follow
*Remove…*, give a reason and *Remove it*; the board has six tickets and
`/activity?log=removed` has the line. *Remove…* on the News listing spec is
refused while TICKET-1 builds it, and on Harbour Lights' About page while
its tickets are in progress.
