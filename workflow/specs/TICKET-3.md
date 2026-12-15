# TICKET-3: Per-project permissions: a person sees the projects they are let into

## Summary

Today a person signed in sees every project. After this run a person sees
and changes only the projects they are a member of. An admin is in every
project and says who is in which, on a project's About page and with
`cockpit member:add` and `member:remove`. Whoever is not in a project gets
a 404 from its pages, as if it were not there, and finds nothing of it in
any list, panel, count or search. What a member may do in a project is what
a person may do today. People who exist when the update runs become members
of every project that exists then, so nothing changes under them. Letting a
person in and taking one out are written to the People log that TICKET-6
adds, and shown there only to those who may use the project.

The ticket says "a seat is unchanged: it is already of one project". That
is true of an agent's seat and untrue of a manager's seat bound to no
project (`desk`), which reaches every project over MCP. This run leaves
seats alone, as the ticket asks. So a person who is in some projects is not
given that seat: an admin makes them a manager's seat bound to their
project, which the cockpit already has (`cockpit seat:add <name>
--role=manager --project=<slug>`, or Agents, New seat). On the pages only
an admin makes a seat or is shown its token, today as after.

Left out, by name:

- **Roles inside a project** (a reader, a manager). A person is in a
  project or is not.
- **A seat that is a person's.** A manager's seat bound to no project still
  reaches every project, whoever's desktop app sits in it.
- **Members letting others in.** Only an admin and the operator at the
  cockpit's command do.
- **Adding a person, or making or unmaking an admin, on a page.** That
  stays `cockpit user:add` at the host.
- **An MCP tool for membership.** No seat lets a person in.
- **What an extension reads by itself** through Doctrine. The cockpit
  filters what it hands an extension, not what an extension fetches.
- **Single sign-on and password reset by mail**, which are other tickets.

Follow-up tickets for the builder to file:

- A manager's seat is a person's: it reaches the projects its person is in
  (TICKET-7 may take it, since its connector signs in as a person).
- People on a page: an admin adds a person and makes or unmakes an admin
  without the host's terminal.

## Decisions

**Membership is yes or no.** Chosen because the ticket says a member may do
what a person may do today. Turned down: roles for each project. They would
be a second set of rules beside manager and agent, and nobody asked.

**An admin is who has `ROLE_ADMIN` today, and is in every project without
being listed.** A new project has no member, and someone has to reach it to
let people in; an admin already adds projects and makes seats. Turned down:
an owner for each project who manages its members. It is more to build and
to explain, and an admin can do it meanwhile.

**Not a member means 404, never 403.** A 403 says the project is there. The
cockpit already answers a seat that asks for another project's session with
"no session", so "not yours" and "not there" read the same. That holds for a
page under the project's slug, for a thing reached by its number (a
session, a request, a question, an entry, an answer on record) and for a
form: the form changes nothing. What only an admin may do (make a seat, add
a project, change members) keeps its 403: it says nothing of a project.

**People who exist become members of every project that exists.** The
migration adds those rows. Turned down: starting with no members, which
locks every person who is no admin out of a cockpit on update; and making
everyone an admin, which hands out the right to make seats. From then on a
new person is in no project until an admin lets them in, and
`cockpit user:add` says so.

**Members are kept on the project's About page.** That is where an admin
asks "who is in this project". The People page that TICKET-6 adds lists
everyone for an admin, so it gains one column: the projects each person is
in. Turned down: a page for each person. There is nothing else to put on
one yet.

**Letting in and taking out are logged, and the log does not leak.**
TICKET-6 adds a People log that everyone signed in reads. An entry about a
project is shown to an admin and to that project's members only, since its
line names the project. Turned down: no record of who was taken out, which
leaves a change of who may see a project with no trace.

**A seat bound to no project is shown to admins only.** On the Agents page,
in the Dashboard's agents panel and on its own page. What such a seat
holds, runs and did spans every project, and its health is worked out by
checks that are not told who is looking, so its lines can name another
project's tickets. A person sees a seat when they may use its project.
Turned down: showing it to everyone with its lists cut down, which leaves
the health lines leaking. Nothing else about such a seat changes.

**The rule is asked in the services too.** A page gate alone is one
forgotten call away from a leak. The services that change a project's
things for an actor ask the same question, so a later page, tool or
connector cannot skip it.

**An entry written for every project stays everyone's.** A knowledge entry
with no project shows on each project's Knowledge page, as today. It
belongs to no project, so it is no project's secret.

**Extensions keep their interfaces.** `DashboardPanelInterface::render()`
still takes `NULL` for every project. Changing it would break every panel
written so far. A panel asks the cockpit which projects the person may see.

## Questions for the owner

1. **A manager's seat bound to no project keeps reaching every project in
   this run. Is that right?** Recommended: yes. The ticket says to leave
   seats alone, only an admin can hand out that seat, and a person of one
   project gets a manager's seat bound to it. Tying a seat to a person is
   the follow-up ticket above.
2. **People who exist today become members of every project that exists
   when the update runs. Is that right?** Recommended: yes. Nobody loses a
   page, and you take people out of the projects they should not see.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Is there already a rule for who may use a project? | Yes: every actor answers `mayUse()`, and a person answers yes to every project | `droost-cockpit/src/Domain/ActorInterface.php::Whether the actor may work in a project.` `droost-cockpit/src/Entity/User.php::mayUse(int $projectId)` |
| Is a seat already of one project, as the ticket says? | An agent's is. A manager's seat bound to none may use every project | `droost-cockpit/src/Entity/Seat.php::return $this->project === NULL ? $this->isManager() : $this->project->id === $projectId;` `README.md::Bound to no project, it sees every project` |
| Is there a membership table, or a command for it? | Neither | `none: project_members` `none: member:add` |
| What is an admin today? | A person with `ROLE_ADMIN`, set by `user:add --admin`; it gates making a seat and adding a project | `droost-cockpit/src/Command/UserAddCommand.php::Give them ROLE_ADMIN.` `droost-cockpit/src/Controller/AgentController.php::#[IsGranted('ROLE_ADMIN')]` |
| How does a page under a project find its project? | One method, which every page under `/p/{project}` and the switch call; it checks only that the project is there | `droost-cockpit/src/Controller/WebController.php::protected function project(string $slug): Project` |
| How is the current project chosen on a page of no project? | The one last looked at, kept in the session, or else the cockpit's first | `droost-cockpit/src/Web/Workbench.php::return $project ?? ($this->projects->all()[0] ?? NULL);` |
| What gives the shell its list of projects? | A Twig function over every project | `droost-cockpit/src/Twig/CockpitExtension.php::new TwigFunction('cockpit_projects', $this->cockpit->projects->all(...))` |
| Does the navigation count across projects? | Yes: the number beside Questions is of every project | `droost-cockpit/src/Web/CoreNav.php::count($this->sessions->waiting()) + count($this->runs->questionEntities(NULL, 'open'))` |
| What does the Dashboard show? | Each panel, rendered for every project | `droost-cockpit/src/Controller/DashboardController.php::$html = $panel->render(NULL);` `droost-cockpit/src/Web/Panel/ProjectsPanel.php::$project === NULL ? $this->projects->all() : [$project]` |
| Which other pages list across projects? | Questions, Answers on record, Activity, Agents, Projects | `droost-cockpit/src/Controller/QuestionController.php::'requests' => $this->cockpit->sessions->waiting(),` `droost-cockpit/src/Controller/ActivityController.php::$this->cockpit->projects->find($slug)` `droost-cockpit/src/Controller/AgentController.php::$this->cockpit->seats->all()` `droost-cockpit/src/Controller/ProjectController.php::$this->cockpit->projects->all()` |
| Which pages reach a project's thing by a number, with no slug? | A session and its forms, a request, a question, an answer on record | `droost-cockpit/src/Controller/SessionController.php::$this->cockpit->sessions->entity($id)` `droost-cockpit/src/Controller/QuestionController.php::$this->cockpit->answers->retire($id, $this->person())` |
| Does any page already read another project's thing? | Yes: the new-entry form reads any entry named in `supersedes`, whatever its project | `droost-cockpit/src/Controller/KnowledgeController.php::$this->cockpit->knowledge->entity($supersedes)` |
| Is a search on a page kept to one project? | Yes: the project's own and the entries of no project | `droost-cockpit/src/Domain/Knowledge.php::(k.project_id = :project OR k.project_id IS NULL)` |
| Which services already ask `mayUse()` of whoever acts? | Those that reach a thing by its number, and the look | `droost-cockpit/src/Domain/Sessions.php::!$by->mayUse($session->project->id)` `droost-cockpit/src/Domain/Runs.php::!$by->mayUse($question->project->id)` `droost-cockpit/src/Domain/Lookout.php::if (!$by->mayUse($in->id)` |
| Is there a precedent for "not yours" reading as "not there"? | Yes, for a seat | `droost-cockpit/src/Mcp/CoreTools.php::sprintf('no session %d.', $a->int('session'))` |
| What may an extension rely on today? | The project from `WebController`, a panel given `NULL` for every project, and the rule that a seat sees only its project | `docs/extending.md::seat sees only its project` `droost-cockpit/src/Extension/DashboardPanelInterface.php` |
| Was this left to the owner? | Yes, in the design's open list | `docs/design.md::The owner's to decide` |
| What does TICKET-6, built first, leave to build on? | A service for people, a log for what is done to them that everyone signed in reads on Activity, and a People page for admins. It is being built in this checkout now | `droost-cockpit/src/Domain/People.php` `droost-cockpit/src/Entity/PersonLog.php` |
| How do the tests make a person? | With no role; the demo's person is an admin. The schema is migrated once for the suite | `droost-cockpit/tests/CockpitTestCase.php::$user = new User($username, $name);` `droost-cockpit/tests/Support/Demo.php::$person->roles = ['ROLE_ADMIN'];` `droost-cockpit/tests/CockpitTestCase.php::made by the migrations, once for the suite` |

## Acceptance criteria

"That person" below is a person signed in who is no admin and not a member
of the project spoken of.

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A person signed in who is no admin and not a member of a project is answered 404 by every page of it, as for a project that is not there: every page under `/p/<its slug>`, the project switch when it names the project, a session's page, the page of a seat bound to the project, and the new-entry form when `supersedes` names an entry of the project. The answer does not hold the project's name. Every form of the project they post is answered 404 and changes nothing: those under its slug, an answer to its question or to its session's request, overruling a request, steering its session, and putting on record or retiring an answer for it. | `droost-cockpit/tests/ReachTest.php::testPagesAndFormsOfAnotherProjectAreNotFound`, `droost-cockpit/tests/ReachTest.php::testEveryRoutePersonReachesIsAsked` |
| AC-2 | For that person nothing of the project is listed or found: not in the Dashboard's panels, on the Questions page, in the count beside Questions in the navigation, in Answers on record and its choice of project, in Activity (also when the address names the project), on Agents, on Projects, in the project switch or the project's bar; and a search on the Knowledge page or the ticket list of a project they are in finds none of its entries, documents, specs or tickets. No page they can open holds the project's name or a ticket title, question or entry of it. | `droost-cockpit/tests/ReachTest.php::testNothingOfAnotherProjectIsListedOrFound` |
| AC-3 | A member who is no admin does in the project what a person signed in does today: files, edits, moves, hands over and comments on a ticket, arranges the queue, holds it and sets its limits, writes and approves a spec, writes an entry, sets what an agent is first told, answers a run's question and a session's request, and steers a session; each is recorded under their name as today. Making a seat and adding a project are still answered 403. | `droost-cockpit/tests/MembersTest.php::testMemberDoesPersonsWorkInTheirProject` |
| AC-4 | An admin, a member of no project, opens every project's pages and sees every project in every list. Only an admin is shown a seat bound to no project, on Agents, in the Dashboard's agents panel and on its own page, which answers 404 to anyone else. | `droost-cockpit/tests/MembersTest.php::testAdminIsInEveryProjectAndOnlyAdminSeesSeatOfNoProject`, `droost-cockpit/tests/ReachTest.php::testAnAdminOfNoProjectOpensEveryPage` |
| AC-5 | On a project's About page an admin lets a person in and takes one out. The page lists who is in the project, each with who let them in and when, and names the admins as being in every project. A member who is no admin sees the list without the forms, and their post to either form is answered 403 and changes nothing. On the People page an admin reads which projects each person is in. | `droost-cockpit/tests/MembersTest.php::testAdminLetsInAndTakesOutOnTheAboutPage`, `droost-cockpit/tests/MembersTest.php::testMemberSeesTheListWithoutTheForms` |
| AC-6 | Letting in and taking out hold from that person's next request, without their signing in again: let in, the project's pages answer and it is in their lists; taken out, its pages answer 404 and it is gone from their lists, their project bar included when it was the project they last looked at. | `droost-cockpit/tests/MembersTest.php::testLettingInAndTakingOutHoldFromTheNextRequest` |
| AC-7 | `cockpit member:add <project> <person>` lets a person in, `cockpit member:remove <project> <person>` takes one out, and `cockpit member:list <project>` prints who is in the project and who let each in. A project or a person the cockpit does not have, a person already in, and a person who is not in are each refused in one line that names them, with exit 1 and nothing changed. | `droost-cockpit/tests/CliTest.php::testPersonIsLetIntoProjectAndTakenOut` |
| AC-8 | Letting a person in and taking one out, on the page or with the command, are each one entry in the People log on the Activity page: when, who was let in or taken out, of which project, and who did it (`operator` for the command). Such an entry is shown to an admin and to the project's members and to nobody else. A change that was refused adds none. | `droost-cockpit/tests/MembersTest.php::testLettingInAndTakingOutAreInThePeopleLog`, `droost-cockpit/tests/CliTest.php::testPersonIsLetIntoProjectAndTakenOut` |
| AC-9 | When the migration runs on a cockpit that already has people and projects, every one of those people is a member of every one of those projects, so nobody loses a page they could open. From then on a person who is added is in no project and a project that is added has no member: `cockpit user:add` without `--admin` says that the person is in no project yet and names `cockpit member:add`, and such a person, signed in, is told on the Dashboard that they are in no project yet and that an admin lets them in, with nothing of any project in its panels. | `droost-cockpit/tests/MembersTest.php::testMigrationLetsEveryoneIntoEveryProject`, `droost-cockpit/tests/MembersTest.php::testNewPersonIsInNoProjectAndNewProjectHasNoMember`, `droost-cockpit/tests/CliTest.php::testPersonAddedIsInNoProjectAndIsToldHowToBe` |
| AC-10 | The rule is the services' as well as the pages': asked directly for a person who is not in the project, the cockpit's services refuse to file, edit, move, place, hand over or comment on a ticket there and to save or mark a spec there, with the cockpit's not-found refusal and nothing changed; and the Lookout's look for that person leaves the project out. | `droost-cockpit/tests/MembersTest.php::testServicesRefusePersonWhoIsNotInTheProject`, `droost-cockpit/tests/LookoutTest.php::testLookForPersonLeavesOutProjectsTheyAreNotIn` |
| AC-11 | What a seat reaches does not depend on anybody's membership: over MCP and `/work-items/v1` an agent's seat and a manager's seat bound to a project reach that project only, and a manager's seat bound to no project reaches every project, one with no member included. No MCP tool lets a person in or takes one out. | `droost-cockpit/tests/McpTest.php::testSeatsReachDoesNotDependOnWhoIsInProject`, `droost-cockpit/tests/WorkItemsApiTest.php::testSeatsReachDoesNotDependOnWhoIsInProject` |
| AC-12 | An extension has the rule without code of its own: a page of an extension that takes its project from `WebController::project()` answers 404 to a person who is not in it; the project handed to a navigation provider and given by `cockpit_project()` in Twig is never one the person may not use; and a dashboard panel that asks `Workbench::projects()`, or `cockpit_projects()` in Twig, is given only the projects the person may use. | `droost-cockpit/tests/ExtensionTest.php::testExtensionIsGivenOnlyProjectsPersonMayUse` |

## Approach

Advice for the builder, not a criterion.

**The one place for the rule is `ActorInterface::mayUse(int $projectId)`.**
It is there today and a seat already answers it. `User::mayUse()` stops
answering `TRUE`: it answers yes for an admin and for a member. Everything
else asks it. TICKET-4 (deleting), TICKET-5 (a live stream of a project's
things), TICKET-9 (a plan across projects) and TICKET-7 (a connector that
acts for a person) ask `mayUse()` for one project and
`Workbench::projects()` for the list; none of them writes a second rule.

**Relied on from TICKET-6**, which is built first: `Domain\People`
(`entity()` finds a person by the name they sign in with, `all()`),
`PersonLog` and the People tab of Activity, and the People page. It will
also have reworded the README's line on people in "What is not built":
read that line as it then stands.

**Data.** A new entity `Membership` (table `project_members`): `project`,
`user`, `addedBy` (a name, 190), `addedAt`; unique on project and user;
both foreign keys `ON DELETE CASCADE`, so deleting a project in TICKET-4
takes its rows. `User` gets the inverse collection, and `User::isAdmin()`.
`PersonLog` gets two kinds (`let_in`, `taken_out`) and a nullable
`project` with `ON DELETE CASCADE`; its line reads the project's name from
there and its `body` does not hold it. One migration makes the table, adds
the column and backfills the members with one `INSERT … SELECT` over
`projects CROSS JOIN users` (it runs on MySQL 8 and MariaDB 10.6).

**Two traps in `User`.** Symfony keeps the `User` in the session, and a
Doctrine collection must not go in with it: give `User` a `__serialize()`
and `__unserialize()` over its id, username, password and roles. And the
tests keep one container and one entity manager for a whole test, so
letting in and taking out must keep the person's collection in step with
the rows, or the next request still sees the old answer.

**Service.** `Domain\Members`, added to `Cockpit`: `add(Project, User,
ActorInterface $by)`, `remove(…)`, `of(Project)`, and
`projects(ActorInterface $by)`, which is `Projects::all()` kept to what
`$by->mayUse()`. `add` and `remove` are an admin's or the `Operator`'s; a
seat is refused; each writes its `PersonLog` row in the same
`Unit::atomic()`. `People::activity()` takes the projects of whoever
reads: rows of no project, and rows of those. In the services that change
a project's things for an actor (`Tickets::create`, `update`, `move`,
`place`, `assign`, `comment`, `release`, `linkSpec`, `putDiff`;
`Specs::save`, `mark`), refuse `!$by->mayUse($projectId)` with
`CockpitError::notFound('no such project.')`. A seat reaches these only
after `Cockpit::projectFor()`, so nothing changes for a seat.
`Runs::answer`, `Sessions::command`, `mayAnswer` and `overrule`,
`Answers::check` and `retire`, `Queue::setLimits` and `Lookout::look`
already ask.

**Pages.** `Workbench` learns who is signed in (`Security`, as `CoreNav`
does after TICKET-6): `projects()` is the projects the person may use, and
`project()` picks only among them (a slug kept in the session that is no
longer theirs is dropped). `WebController::project()` answers 404 with the
same words for a project that is not there and one that is not theirs; add
a helper beside it for a thing reached by its number (`within(Project)`),
used before `attempt()`, so the answer is a 404 and not a flash. Let every
page go through one of the two and check nowhere else: TICKET-4 hangs its
"removed" on them, and adds its routes to the test that walks the router.
The Twig function `cockpit_projects()` gives `Workbench::projects()`.

Every place a person reaches a project's things today:

| Where | What to do |
|---|---|
| All routes under `/p/{project}` (Tickets, Queue, Runs, Specs, Knowledge, the project's About and its two forms) and `/switch` | closed by `WebController::project()` |
| `SessionController`: `show`, `command`, `answer`, `overrule` | 404 unless the session's project is theirs |
| `QuestionController`: `answer`, `recordAdd` (the project is a form field), `recordRetire` | the same |
| `QuestionController`: `index`, `record` | list the person's projects only; the form offers only those |
| `KnowledgeController::new` with `?supersedes=` | 404 for an entry of another project. This leak is there today |
| `DashboardController::index` and the five panels (`ProjectsPanel`, `QuestionsPanel`, `RunsPanel`, `AgentsPanel`, `ActivityPanel`) | given `NULL`, a panel shows the person's projects only |
| `ActivityController::index` | a `project` in the address that is not theirs is treated as none; none means theirs; the People tab leaves out rows of projects that are not theirs |
| `AgentController`: `index`, `show`; the Twig function `cockpit_holding` | a seat is shown when the person may use its project; a seat bound to none, to admins only |
| `ProjectController::index` | the person's projects |
| `CoreNav` | count the person's projects only |
| `base.html.twig`, `dashboard/index.html.twig`, `activity/index.html.twig`, `agent/form.html.twig` | they call `cockpit_projects()` and `cockpit_project()` |

The services these lists call take `?int $projectId`, where `NULL` means
every project: `Tickets::activity`, `Runs::entities`, `latestEvents` and
`questionEntities`, `Sessions::entities` and `waiting`,
`Answers::entities`, `Seats::all`. Let each also take a list of ids (an
empty list finds nothing), and let no page pass `NULL`. `NULL` stays for
the command line and for a seat bound to no project.

Where a page names a seat the person may not open (a ticket the `desk`
holds), write its name without the link.

**The members card** goes in the aside of `project/show.html.twig`:
the members, the admins in one line, and for an admin a select of the
people not yet in and a button to take each out (`data-confirm`). Two
routes under `/p/{project}/members`, both `#[IsGranted('ROLE_ADMIN')]`
after `project()`. `people/index.html.twig` gets the column of projects.

**Commands.** `MemberAddCommand`, `MemberRemoveCommand`,
`MemberListCommand` on `CockpitCommand`, acting as the `Operator`.
`UserAddCommand` adds a line for a person who is no admin.

## Test plan

PHPUnit, in `droost-cockpit/tests/`, over the real database:

- `Support/Demo.php` gains a second project with words of its own in every
  corner (a ticket, a run, a question, a session with a request, a spec, an
  entry, a document, an answer on record, a seat), so a test can look for
  those words. `CockpitTestCase::person()` gains a way to make an admin or
  a member; the tests that sign in or act as its person today
  (`ExtensionTest`, `QueuePagesTest`, `SessionsTest`, `QueueTest`,
  `RecordTest`, `WatchTest`, `RunnerTest`, `CliTest`) are given one who
  may.
- A new `MembersTest`: the services (AC-10), the About page's card, its
  forms and the People page's column (AC-5), the next request (AC-6), a
  member doing a person's work (AC-3), an admin (AC-4), the log and who
  reads it (AC-8), a person in no project (AC-9).
- A new test that walks the router: for every route a person can reach, it
  fills the parameters for the second project and asks as a member of the
  first only. Every page of the second project answers 404, every form
  answers 404 and leaves the row counts as they were, and no page that
  answers 200 holds the second project's words (AC-1, AC-2). A route it has
  no parameters for fails the test by name, so a page added by a later
  ticket cannot go unlooked at.
- `CliTest`: the three commands and their refusals (AC-7), their log rows
  (AC-8), and `user:add`'s line (AC-9).
- The migration (AC-9): a test takes away the `project_members` table and
  the migration's row in `doctrine_migration_versions`, adds two people and
  two projects, runs `Schema::migrate()` and counts four rows. Should that
  prove too brittle beside later migrations, it is checked by hand on the
  development site, which has people and a project, and the row says so.
- `McpTest`, `WorkItemsApiTest`, `LookoutTest`: a seat's reach with a
  project that has no member, and the look for a person (AC-10, AC-11).
- `ExtensionTest` and `tests/Extension/`: a stand-in page and a stand-in
  panel (AC-12).

The supervisor's and the workflow's suites are not touched.

By hand in the browser, signed in as a person who is no admin: the project
bar and the switch with one project and with two; the Dashboard in no
project; the members card in a narrow pane and in the dark theme.

## Documentation

- `README.md`: the Projects row in "The pages" (members, and that a person sees the projects they are in), the People row (each person's projects) and the Activity row (the People log holds who was let in and taken out); the paragraph on people (`member:add`, what an admin is); the person's row in "Who may do what" and which manager's seat to give whom; `member:add` in "Run it on its own"; in "What is not built", per-project permissions leave the line on people, and a line is added for a seat that is a person's
- `docs/design.md`: a decision, "A person sees the projects they are in" (membership is yes or no, 404 and not 403, the admin, people who exist, a seat bound to no project, the log that does not leak); item 4 of "The owner's to decide" is struck as decided
- `docs/extending.md`: what an extension may rely on (`WebController::project()`, `Workbench::projects()`, `cockpit_projects()`, `mayUse()`), that what it reads by itself is not filtered, `Members` in the table of services, and the rule added to "What is not a socket"

## Realized

### Why

- **The owner's two answers.** A manager's seat bound to no project keeps
  reaching every project, and the people a cockpit has when the update runs
  are let into every project it has. Both are held by tests (AC-11, AC-9).
- **One rule, asked where it was already asked.** `User::mayUse()` answers
  yes for an admin and for a person with a row in `project_members`. The
  pages go through `WebController::project()` or, for a thing reached by its
  number, `within()`; the services ask `Members::within()`; the lists are
  given `Workbench::ids()`. Nothing else decides who sees a project.
- **The project is asked about before the form's token.** A person who is
  not in a project is answered 404 by its forms with a token or without
  one. Checking the token first would answer 403 to a forged form of a
  project that is "not there".
- **The two member forms check the admin inside the method, after
  `project()`.** The Approach has `#[IsGranted('ROLE_ADMIN')]` on them. An
  attribute is judged before the method runs, so a person who is neither
  in the project nor an admin would be answered 403, which says the project
  is there. `denyAccessUnlessGranted()` after `project()` gives them 404 and
  gives a member 403, as AC-1 and AC-5 ask.
- **`Seats::all()` is as it was.** The Approach lets it take a list of ids.
  Whether a person is shown a seat is one question with two halves (its
  project is theirs, or it has none and they are an admin), so it is
  `Members::sees()` and `Members::seats()`, which the Agents page, the
  agents panel, a seat's own page and the Twig function `cockpit_sees` ask.
  Where a page names a seat the person is not shown, the macro `ui.seat`
  writes its name without the link.
- **A question or an answer on record that is not there is now a 404.**
  `QuestionController::answer` and `recordRetire` used to answer a missing
  number with a flash. They find the thing first so that `within()` can ask
  about its project, and "not there" and "not yours" must read the same.
- **`?supersedes=` of another project's entry is 404 for everyone,** an
  admin included: an entry is read on its own project's page, as its own
  page already had it.
- **`Members::add()` lets an admin be let in.** The page's select leaves the
  admins out, since they are in already; the command does not refuse one.
  The row costs nothing and holds if they stop being an admin, which is
  also why the migration gives the admins rows.
- **The migration says `cockpit` let them in**, since nobody did, and
  writes no log entry.
- **What TICKET-6 changed since the plan.** `Domain\People` and `PersonLog`
  were there as the Approach expected. `People::activity()` takes the
  reader's projects; `People::reset()` asks `User::isAdmin()`. The People
  table has a fourth column, Projects, and stays `table--compact`. The
  README's line on people in "What is not built" was reworded as it stood
  after TICKET-6.
- **The session keeps the person's own columns.** `User::__serialize()`
  keeps the id, the two names, the hash and the roles, and no collection.
  The name shown is among them so the top bar has it if the row is not
  read again.
- **A request reads the person again.** Symfony's kernel resets Doctrine
  before each request after the first, in the tests as on a server, so the
  person and their rows are read from the database each time: being let in
  or taken out holds at the next click. `Members` keeps the person's
  collection in step as well, for whatever calls it twice in one request.
- **A person in no project** is told so on the Dashboard in the same words
  whether the cockpit has projects or none, and the other pages say
  "No seat in your projects." and the like, not "No seat yet.".
- **The add-on's `commands/host/cockpit` Usage line is not changed.** It
  hands every word on to the cockpit's command, so `ddev cockpit
  member:add` works as it is; the line is a hint that already leaves
  commands out.
- **Tests.** `CockpitTestCase::person()` makes a person in no project (or an
  admin), and a new `member()` makes one who is let in; the tests that
  signed in or acted as a person use `member()`. The demo's second project
  is `Demo::second()`, called by the tests that need it, so `PagesTest`
  reads the demo it always read. The migration's test runs the migrations
  back to the one before members and forward again, with the migrations
  loaded anew each way, and so stays right beside later migrations.

### What

- `droost-cockpit/src/Entity/Membership.php` (table `project_members`),
  `User::$memberships`, `User::isAdmin()`, `User::mayUse()`,
  `User::__serialize()`; `PersonLog::LET_IN`, `TAKEN_OUT` and `$project`;
  `droost-cockpit/migrations/Version20261215021113.php`.
- `droost-cockpit/src/Domain/Members.php`, on `Cockpit` as `members`:
  `add()`, `remove()`, `of()`, `admins()`, `projects()`, `ids()`, `sees()`,
  `seats()`, `within()`.
- `Tickets` and `Specs` call `Members::within()` first in each method that
  changes a project's things for an actor. `Tickets::activity`,
  `Runs::entities`, `latestEvents`, `questionEntities`,
  `Sessions::entities`, `waiting` and `Answers::entities` take one id, a
  list of ids or `NULL`.
- `Web\Workbench` knows who is signed in: `projects()`, `ids()`,
  `project()`, `seats()`, `sees()`, `theirs()`. `WebController::project()`,
  `theirs()` and `within()`. The controllers, `CoreNav` and the five panels
  go through them. Twig: `cockpit_projects`, `cockpit_holding`,
  `cockpit_sees`.
- `POST /p/{project}/members/add` and `/members/remove`
  (`cockpit_project_member_add`, `cockpit_project_member_remove`); the card
  *Who is in it* on `templates/project/show.html.twig`; the Projects column
  on `templates/people/index.html.twig`; the two kinds of line in the
  People log on `templates/activity/index.html.twig`.
- `cockpit member:add`, `member:remove`, `member:list`
  (`droost-cockpit/src/Command/Member*Command.php`); `user:add` says a
  person who is no admin is in no project yet.
- Tests: `droost-cockpit/tests/ReachTest.php` (four; it walks the router),
  `droost-cockpit/tests/MembersTest.php` (nine), and tests added to
  `CliTest`, `McpTest`, `WorkItemsApiTest`, `LookoutTest` and
  `ExtensionTest`; `tests/Extension/CalendarController.php` is a stand-in
  extension's pages.
- `README.md`, `docs/design.md`, `docs/extending.md`.
- Filed: TICKET-15 (a manager's seat is a person's) and TICKET-16 (people
  on a page).

### How to check

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpcs && vendor/bin/phpstan analyse && vendor/bin/phpunit'
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "ReachTest|MembersTest"'
```

By hand, at `https://droost-cockpit.ddev.site`:

1. `ddev cockpit user:add pat` prints that pat is in no project yet. Signed
   in as pat: the Dashboard says "You are in no project yet.", there is no
   project bar, and `/p/harbour` answers 404 in the words `/p/nowhere`
   does.
2. Signed in as `chad` (an admin), on Harbour Lights, About, *Who is in
   it*: choose pat and press **Let in**. In pat's browser, without signing
   in again, the next click shows Harbour Lights in the project bar and on
   the Dashboard.
3. **Take out** on the same card, or `ddev cockpit member:remove harbour
   pat`: pat's next click has no project again.
4. Activity, People: chad reads both entries; pat reads them only while in
   the project.
5. As pat, Agents does not list `desk`, and `/agents/desk` answers 404.

