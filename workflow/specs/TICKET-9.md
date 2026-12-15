# TICKET-9: A plan across projects: what starts next, over all of them

## Summary

The cockpit gets two limits over all projects: how many tickets are worked
at once, and what a day may cost. An admin sets them on the Dashboard. When
one is reached, no queue gives a ticket, in any project, and every place
that says why nothing starts says so in a sentence: "3 tickets are being
worked over all projects, and the cockpit allows 3 at once." Each project's
own limits hold as they do today, and are the reason said when both apply.

The Dashboard becomes the one place to read the plan. It already says each
project's queue in one line (the ticket's first "Done when" is true today).
It gains, for each project, how many tickets are being worked and what
today has cost, and once, over all projects, the same two numbers against
the cockpit's limits.

The limit holds when two supervisors ask at once because the cockpit
decides one request for work at a time. Today that is a lock on the
project's row, so two projects are decided side by side. It becomes a lock
on one row for the whole cockpit, the row that holds the two limits.

Left out, by name:

- **One queue over all projects.** The order stays each project's own. An
  agent's seat is bound to one project, so an order between projects would
  decide only which project gets the last free place under the cockpit's
  limit. Here that place goes to the first seat that asks. A person steers
  it with the projects' own limits, or by holding a queue.
- **Holding every queue at once.** A queue is held project by project.
- **Setting the limits from a seat or the command line.** An admin sets
  them on a page (see the second question). `queue_limits` still sets a
  project's.
- **One session's cost over all projects.** It stays a project's limit.
- **A session opened without the queue** (`POST /sessions`) is counted as
  being worked and is not refused, as it is not under a project's limit
  today. The supervisor always asks the queue.
- **The runner's window.** A runner opens no session, so its ticket counts
  as being worked once its run starts, as today.
- **A new page.** Everything is on the Dashboard and the Queue page.

Follow-up tickets for the builder to file:

- An order between projects: which project gets the last free place under
  the cockpit's limit.
- Hold every queue at once.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What does the Dashboard show of each project's queue today? | A card for each project: its ticket counts by state, and one line, "Queue:" and the queue's verdict. Not how many are being worked, not what today has cost. | `droost-cockpit/templates/panel/projects.html.twig::row.queue.verdict` `droost-cockpit/src/Web/Panel/ProjectsPanel.php::$this->queue->look(` |
| Where is a day's cost shown to a person today? | On a project's Queue page only, beside "being worked". | `droost-cockpit/templates/queue/index.html.twig::spent today (UTC)` |
| Where is it decided why a queue gives nothing, and in what order? | `Queue::stopped()`: the queue is held, then as many are being worked as the project allows, then today has cost what the project's day may cost. The same sentence is the verdict of `look()` and the `why` of `next()`. | `droost-cockpit/src/Domain/Queue.php::private function stopped(Project $project, array $working): ?string` `droost-cockpit/src/Domain/Queue.php::and the project allows %d at once.` |
| What is the lock under which a seat is given a ticket? | A write lock on the seat's project row, the first statement of the transaction; the session is opened in the same transaction. Two projects are decided side by side. | `droost-cockpit/src/Domain/Queue.php::One seat is given its ticket at a time` `droost-cockpit/src/Domain/Queue.php::cannot both take the last free place` |
| What else locks a project's row? | Filing a ticket, while the project's next number is taken. Nothing locks more than one project. | `droost-cockpit/src/Domain/Tickets.php::The project's row is locked while its next number is taken` |
| Where are limits kept, and is there anything kept for the whole cockpit? | On the project's row: held, at once, a day's cost, one session's cost, who changed them and when. The cockpit has no table of its own settings; what is set for the whole cockpit is in the environment, read as the container starts. | `droost-cockpit/src/Entity/Project.php::public int $atOnce = 0;` `droost-cockpit/config/services.yaml::env(COCKPIT_QUIET_MINUTES)` `none: cockpit_limits` |
| What counts as a ticket being worked? | A seat that hosts an open session, or an agent's seat that holds a ticket in progress; each seat once. | `droost-cockpit/src/Domain/Queue.php::A seat is at work when it hosts an open session, or holds a ticket in` |
| What counts as today's cost? | The cost, with the narrator's, of the project's sessions that started today (UTC). A run started by the runner is not counted. | `droost-cockpit/src/Domain/Queue.php::s.startedAt >= :since` `README.md::A run started by the runner` |
| Who sets a project's limits, and where? | A manager who may use the project: a person on the Queue page, or a manager's seat with `queue_limits`. No command sets them. | `droost-cockpit/src/Domain/Queue.php::seat does not set them` `droost-cockpit/src/Mcp/CoreTools.php::$tools['queue_limits'] = [` |
| How does the cockpit know an admin? | `ROLE_ADMIN` among a person's roles, asked by the controllers and the templates. The rules in `Domain\` do not ask it today. | `droost-cockpit/src/Controller/ProjectController.php::ROLE_ADMIN` `droost-cockpit/src/Entity/User.php::ROLE_ADMIN` |
| What does the person's own agent read of the queues? | `cockpit_check` answers `queues`: for each project the seat may use, its verdict, what is next, how many are ready, whether it is held and what today has cost. | `droost-cockpit/src/Domain/Lookout.php::'spent_today_usd' => $look['spent_today'],` `droost-cockpit/src/Domain/Lookout.php::$by->mayUse($in->id)` |
| How do a supervisor and a runner get work, and what do they do with `why`? | Both ask `POST /queue/next` and nothing else. The supervisor prints `why` and reports it as the seat's state; the runner logs it. Neither needs a change. | `droost-cockpit/supervisor/lib/dispatch.mjs::cockpit.queueNext(` `droost-cockpit/supervisor/bin/supervisor.mjs::No ticket to start:` `droost-cockpit/src/Runner/Runner.php::'/queue/next'` |
| Can a session be opened without the queue? | Yes: `POST /sessions`, for a ticket the seat holds or for none. It asks no limit. | `droost-cockpit/src/Domain/Sessions.php::a session works a ticket its seat holds` |
| Can a ticket of one project be given to another project's agent? | No. The queue gives a ticket only to an agent's seat bound to a project, from that project. | `droost-cockpit/src/Domain/Queue.php::seat that is bound to a project` |
| How are the limits tested today? | One ask after another, through the service and over HTTP. No test has two ask at once. Every table is emptied between tests. | `droost-cockpit/tests/QueueTest.php::public function testLimitsHold(): void` `droost-cockpit/tests/CockpitTestCase.php::TRUNCATE TABLE` |
| What do the documents say that this changes? | The README lists a plan across projects as not built; the design says the lock is on the project. | `README.md::Each project has its own queue and limits.` `docs/design.md::under a lock on the` `docs/supervisor-api.md::No ticket is given when:` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | On the Dashboard, each project's entry says its queue's one line (what starts next and why, or why nothing does) and, beside it, how many tickets are being worked there and what today's sessions there have cost, each with the project's own limit when it has one. | `droost-cockpit/tests/QueuePagesTest.php::testDashboardSaysThePlanOverAllProjects` |
| AC-2 | The Dashboard says once, over all projects, how many tickets are being worked and what today has cost, each with the cockpit's limit when one is set. Each total is the sum of the projects' own numbers, as their Queue pages show them. | `droost-cockpit/tests/QueuePagesTest.php::testDashboardSaysThePlanOverAllProjects` |
| AC-3 | An admin sets on the Dashboard how many tickets may be worked at once over all projects and what a day may cost over all projects; 0 or nothing is no limit. The Dashboard then says who last changed them and when. Until an admin sets one, the cockpit has no limit over all projects. | `droost-cockpit/tests/QueuePagesTest.php::testAdminSetsTheLimitsOnTheDashboard`, `droost-cockpit/tests/QueueTest.php::testOnlyAnAdminSetsTheLimitsOverAllProjects` |
| AC-4 | The limits over all projects are an admin's alone. A person who is not an admin is shown no form for them and gets a 403 when they post one. The cockpit's rule refuses a seat, a manager's included, with a sentence. A count that is not a whole number from 0 to 500, or an amount that is not a number of dollars from 0 to 1000000, is refused with a sentence that says what is allowed. After each refusal the limits are as they were. | `droost-cockpit/tests/QueuePagesTest.php::testAdminSetsTheLimitsOnTheDashboard`, `droost-cockpit/tests/QueueTest.php::testOnlyAnAdminSetsTheLimitsOverAllProjects` |
| AC-5 | When as many tickets are being worked over all projects as the cockpit allows, `POST /queue/next` gives no ticket to a seat of any project, and its `why` reads, for 3 of 3: "3 tickets are being worked over all projects, and the cockpit allows 3 at once." Once fewer are being worked, the next seat that asks is given its ticket. | `droost-cockpit/tests/QueueTest.php::testLimitAtOnceHoldsOverAllProjects` |
| AC-6 | When today's sessions over all projects have cost what a day may cost over all projects, `POST /queue/next` gives no ticket in any project, and its `why` reads, for $4.10 of $4.00: "today's sessions over all projects have cost $4.10 of the $4.00 a day may cost over all projects: nothing new starts until tomorrow (UTC), or until an admin raises the limit." A session that is open goes on: it is neither paused nor stopped. Once the limit is raised or lifted, the next seat that asks is given its ticket. | `droost-cockpit/tests/QueueTest.php::testDayCostHoldsOverAllProjects` |
| AC-7 | A project's own limits hold as before while a limit over all projects is set: a held queue, the project's own limit at once and its own day's cost each give no ticket, with the sentence each gives today, and what one session may cost is still the project's. Where a project's own reason and the cockpit's both keep a ticket from starting, the project's is the one said. A seat that is itself at work is still told that first. | `droost-cockpit/tests/QueueTest.php::testProjectsOwnReasonsComeFirst` |
| AC-8 | While a limit over all projects is reached, the sentence of AC-5 or AC-6 (begun with a capital) is the queue's line for every project whose own queue is not held and whose own limits are not reached: in its entry on the Dashboard, on its Queue page, as `verdict` in `queue_get` and as its `verdict` in `cockpit_check`. None of these names a ticket as next. | `droost-cockpit/tests/QueuePagesTest.php::testReachedLimitIsEveryQueuesLine`, `droost-cockpit/tests/McpTest.php::testReachedLimitOverAllProjectsIsTheQueuesVerdict`, `droost-cockpit/tests/LookoutTest.php::testLookSaysThePlanOverAllProjects` |
| AC-9 | `cockpit_check` answers `over_all`: `at_once` (0 for no limit), `day_budget_usd` (null for no limit), `working`, `spent_today_usd`, and `stopped`, which is the sentence of AC-5 or AC-6 when a limit over all projects is reached and null when none is. A manager's seat bound to one project is answered the same `over_all`. | `droost-cockpit/tests/LookoutTest.php::testLookSaysThePlanOverAllProjects` |
| AC-10 | The cockpit decides one request for work at a time over all projects: a request made while another is being decided, for a seat of the same project or of another, waits for it. So of two seats in two projects that ask together with one place left under the cockpit's limit, one is given a ticket and the other is told the limit is reached. | `droost-cockpit/tests/QueueTest.php::testOneRequestForWorkIsDecidedAtOnce` |
| AC-11 | A person who is not an admin sees on the Dashboard an entry for each project they are a member of and for no other, and the totals and limits over all projects as numbers. The entries and the totals show them nothing else of a project they are not in: not its name, not a ticket, not a seat. | `droost-cockpit/tests/QueuePagesTest.php::testMemberSeesTheirProjectsAndTheTotals` |
| AC-12 | A project's Queue page says, beside the project's own limits, the limits over all projects when one is set, and that an admin sets them on the Dashboard. | `droost-cockpit/tests/QueuePagesTest.php::testQueuePageSaysTheLimitsOverAllProjects` |

## Decisions

- **Where the limits are kept: one row in the database.** A new table with
  a single row holds the two limits and who last changed them. Turned down:
  the environment, where the cockpit's other whole-cockpit settings are. A
  day's limit that is reached has to be raised by a click, without a
  terminal and without starting the container again.
- **What the lock becomes: that one row.** Every request for work locks the
  cockpit's row first, whether or not a limit is set, and in place of the
  project's row. One lock, always taken, has no order to get wrong and no
  moment at which a limit just set is missed. Requests in different
  projects no longer run side by side; each is a few statements. Turned
  down: locking every project's row, and a named database lock, which is
  not let go of when a transaction ends.
- **Who sets them: an admin, on the Dashboard.** No command and no tool. A
  project's limits can be loosened by the person's desktop app; the limit
  over all projects is the one no program lifts. A project's limits have no
  command either. The rule is in the domain service, so a command or a tool
  later is small.
- **What is counted: the projects' own numbers, added up.** "Being worked"
  and "today's cost" mean over all projects exactly what they mean in one,
  so the Dashboard's totals are the sum of what the Queue pages show.
- **Which reason is said: the nearest one.** The seat's own (it is at
  work), then the project's (held, at once, a day's cost), then the
  cockpit's (at once, a day's cost). A member can act on their project's
  reason; the cockpit's is an admin's. Every sentence of today stays as it
  is.
- **What a person who is not an admin sees: the numbers.** The limits over
  all projects and the two totals, and nothing of what makes them up
  outside their own projects. The sentence that tells them why their
  project starts nothing has to carry those numbers (see the first
  question).
- **One queue over all projects: out.** See the summary. The last free
  place goes to the first seat that asks.
- **A reached limit pauses and stops nothing.** As with a project's day,
  what is being worked goes on. It is said in each queue's line and is not
  added to what waits on the person in `cockpit_check`, as a project's
  reached limit is not.
- **No new page and no new tool.** The totals are in the Dashboard's
  Projects panel; the form is on the Dashboard; `cockpit_check` gains one
  key. The count of tools stays as it is.

## Questions for the owner

1. **May a person who is not an admin see the totals over all projects?**
   They are two numbers that include projects the person is not in.
   Recommended: yes, the numbers only. Without them the sentence that says
   why their own project starts nothing could not say how many or how much.
2. **May a manager's seat (the desktop app) set the limits over all
   projects?** Recommended: no. It reads them in `cockpit_check`; an admin
   sets them by a click. It can still set each project's.

## Approach

Relied on from earlier tickets: TICKET-3 for who is a member of a project
(the Dashboard's entries are already only the person's projects, and
`cockpit_check` only the seat's) and for how a rule in `Domain\` knows an
admin; if it left that to the controllers, the service asks the person's
roles for `ROLE_ADMIN`. TICKET-4: count only the projects the cockpit still
lists. TICKET-5: the entries and totals sit inside whatever part of the
Dashboard it keeps up to date.

- **Entity and migration.** `Entity\CockpitLimits`, table `cockpit_limits`:
  `id` (always 1), `atOnce` (0), `dayBudgetUsd` (nullable), `changedBy`,
  `changedAt`. The migration is made with `doctrine:migrations:diff`, as
  `Version20261123162837` was.
- **`Domain\Queue`.** A read of the limits and totals over all projects
  (limits, `working`, `spent_today`, `stopped`); a setter that takes an
  actor and refuses as AC-4 says; `stopped()` gains the two reasons after
  the project's three; `next()` locks the cockpit's row in place of the
  project's and counts after it holds the lock. `Queue` needs `Projects`.
- **Pages.** `Web\Panel\ProjectsPanel` and `panel/projects.html.twig` for
  the totals and each entry's two numbers. `DashboardController` gets
  `POST /limits` with `#[IsGranted('ROLE_ADMIN')]`; its form is in
  `dashboard/index.html.twig`, shown with `is_granted('ROLE_ADMIN')`.
  `queue/index.html.twig` gets the line of AC-12 in its Limits card.
  `QueueController::whole()` and `amount()` read what a person typed.
- **Tools.** `Domain\Lookout::look()` adds `over_all`; the descriptions of
  `cockpit_check` and `queue_get` in `Mcp\CoreTools` say so. The supervisor
  and the runner do not change.

Four things that are easy to get wrong:

1. **The lock is the first statement of the transaction.** MySQL's default
   isolation fixes what plain reads see at the first plain read. A read
   before the lock, even one that looks for the row, makes the count stale
   and the limit leak. Today's code has the lock first for this reason.
2. **The row may not be there.** `CockpitTestCase` empties every table
   between tests, so a row the migration inserts is gone after the first
   test. Make it when it is missing, before the transaction opens, with a
   statement that skips a duplicate (as `Runs` stores an event), so two
   that ask at once cannot both make it.
3. **Read the row fresh.** The MCP server over stdio is one long process:
   refresh the entity under the lock, as the project is refreshed today,
   and keep no totals in the service between calls.
4. **Count once for a page.** The Dashboard and `cockpit_check` call
   `look()` for each project. Work the totals out once and hand them to
   each `look()`, or the page asks the database for every project times
   every project.

## Test plan

PHPUnit, over the real database:

- `droost-cockpit/tests/QueueTest.php`: the limit at once over two projects
  (AC-5); a day's cost over two projects, with the open session going on
  (AC-6); the project's own limits and which reason is said (AC-7); only an
  admin sets them, through the service, with each refusal (AC-3, AC-4); and
  one request at a time (AC-10). For AC-10 a second database connection
  holds the cockpit's row locked, as a request being decided does; the test
  sets a lock wait of one second and sees a seat of another project wait
  (the ask fails on the wait); the lock is let go, and the two seats then
  ask in turn with one place left: one gets a ticket, the other the
  sentence.
- `droost-cockpit/tests/QueuePagesTest.php`: the Dashboard's entries and
  totals with two projects (AC-1, AC-2); an admin sets the limits on the
  Dashboard, a person who is not an admin sees no form and gets a 403
  (AC-3, AC-4); the sentence on the Dashboard and the Queue page (AC-8);
  the Queue page's line (AC-12); a member of one project of two (AC-11).
  `CockpitTestCase::person()` makes a person who is not an admin.
- `droost-cockpit/tests/LookoutTest.php` and `droost-cockpit/tests/McpTest.php`:
  `over_all` in `cockpit_check`, for a manager's seat bound to no project
  and to one (AC-9); the verdicts in `cockpit_check` and `queue_get` (AC-8).

The supervisor's code does not change, so its suite gets no test.

By hand, in the browser: the Dashboard with three projects in a narrow
pane, in the light and the dark theme, with a limit reached; the form saved
and refused; that the numbers move as a session's cost does, without the
form losing what is being typed.

## Documentation

- `README.md`: the Dashboard's row in "The pages"; under "The queue", the limits over all projects, who sets them and the two sentences; `cockpit_check` in "The MCP tools"; in "What is not built", "A plan across projects" becomes what is left, one queue over all projects
- `docs/design.md`: why the limits are one row, why the lock is the cockpit's and no longer the project's, why only an admin sets them, and why there is no order between projects
- `docs/supervisor-api.md`: under `POST /queue/next`, the two new reasons no ticket is given, with their sentences, and that one request is decided at a time over all projects

## Realized

### Why, where the diff does not say

- **The lock is the cockpit's row, taken first, every time.** `Queue::next()`
  locks `cockpit_limits` as the transaction's first statement and then
  refreshes the project with a plain read, which sees what the request
  before it kept. The project's row is no longer locked there; filing a
  ticket still locks it, and nothing locks the two in the other order.
- **The row is made before the transaction, by looking first.**
  `makeRow()` reads the row in autocommit and inserts it (`INSERT IGNORE`)
  only when it is missing. An `INSERT IGNORE` on a row that is there would
  wait on the lock a request being decided holds, before the transaction
  had even opened; a plain read waits on nothing.
- **The totals are counted only while a limit over all projects is set**,
  inside `next()`. With none set, the lock is the only cost a request pays
  for this ticket. A page always counts them, once (`Queue::overAll()`),
  and hands them to each `look()`.
- **Who sets them is asked of the actor, as `Members` does**: a `User` who
  is an admin. TICKET-3 left "is an admin" to `User::isAdmin()`, and its
  `Members::mayChange()` lets the operator in too; here the operator is
  refused, since the decision was "no command".
- **The form sits outside the part of the Dashboard that refreshes**, so a
  refresh never touches what is being typed. The totals card is inside the
  Projects panel, under `#dashboard`'s `data-live` topics as before
  (`tickets runs questions agents sessions`); no topic was added. A person
  hears of changes in their own projects only, so a change of cost in a
  project they are not in reaches their totals at the minute's fetch.
- **Where the spec's Approach was overtaken.** `whole()` and `amount()`
  moved from `QueueController` to `WebController`, so both forms read what
  was typed the same way. Three tests of TICKET-3 (`MembersTest` twice,
  `ReachTest`) counted the Projects panel's cards as its projects; they now
  count `.card[id^="project-"]`, as the totals card is no project.
  `ReachTest::asks()` asks `POST /limits` of a person who is not an admin
  (403).
- Follow-ups filed: TICKET-21 (an order between projects) and TICKET-22
  (hold every queue at once).

### What was built

- `droost-cockpit/src/Entity/CockpitLimits.php` and
  `droost-cockpit/migrations/Version20261215040313.php`: the table
  `cockpit_limits`, one row with no limit.
- `droost-cockpit/src/Domain/Queue.php`: `overAllLimits()`, `overAll()`,
  `setOverAll()` (an admin's; 0 to 500, 0 to 1000000 dollars; each refusal
  a sentence and nothing changed); `stopped()` says the cockpit's two
  reasons after the project's three; `look()` takes the plan over all
  projects and answers it as `over_all`; `next()` locks the cockpit's row.
- `droost-cockpit/src/Domain/Lookout.php`: `over_all` in `cockpit_check`;
  the descriptions of `cockpit_check` and `queue_get` in
  `droost-cockpit/src/Mcp/CoreTools.php`.
- `droost-cockpit/src/Web/Panel/ProjectsPanel.php`,
  `droost-cockpit/templates/panel/projects.html.twig`: each entry's line
  with its two numbers, and the "Over all projects" card;
  `droost-cockpit/public/cockpit.css` lays the line out.
- `droost-cockpit/src/Controller/DashboardController.php`: `POST /limits`
  (`ROLE_ADMIN`), the form in `droost-cockpit/templates/dashboard/index.html.twig`;
  the line on the Queue page in `droost-cockpit/templates/queue/index.html.twig`.

### How to check it

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "QueueTest|QueuePagesTest|LookoutTest|McpTest"'
```

Signed in as `chad`, the Dashboard has "Over all projects" above the
projects and "Limits over all projects" below the panels. Set 1 ticket at
once: the harbour demo has one at work, so its line becomes "1 ticket is
being worked over all projects, and the cockpit allows 1 at once.", as does
its Queue page, which says the limits beside its own. Type `lots` as the
day's cost and the form is refused in a sentence. Set both back to nothing.
