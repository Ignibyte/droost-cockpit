# TICKET-85: A project has a Settings page, and the limits are set there, per project, and no longer on the Dashboard

## Summary

The owner said on 2026-12-30: "limits should be per project settings (it
was on the top layer and i asked to go with settings but lets not do global
settings per project)", and of a project's pages, "Need a settings here".

Each project gets a page, **Settings**, at `/p/{project}/settings`, with a
link in the project's bar, last, after About. The form that sets a
project's two limits (how many of its tickets are worked at once, and what
a day may cost) is on that page and no longer on the Queue page. The
Dashboard has no form of limits. The cockpit has no Settings page for all
projects.

What does not change: the rules. A project's limits are set through
`Queue::setLimits()`, by whoever may set them today (every person in the
project, and every admin), within today's bounds, with today's sentences.
The tool `queue_limits` is as it was. The limits over all projects are set
through `Queue::setOverAll()`, by an admin and by nothing else.

**Two decisions are the owner's, and the criteria are written for the
answer recommended here.** If he answers otherwise, the criteria named
change before the plan is approved.

1. *What becomes of the two limits over all projects.* The cockpit has two
   numbers that hold whatever a project's own limits say. An admin sets
   them on the Dashboard today. Three answers are possible:
   - **They stay, and an admin sets them on the Projects page**
     (recommended). `/projects` is the one page about every project, and
     it is where an admin already adds a project. The form moves there as
     it is, the address it posts to (`POST /limits`) and its rule do not
     change, and TICKET-80 stays the owner's open decision. It is not a
     Settings page, and no project's Settings page holds a number that is
     not that project's. AC-8, AC-9 and AC-12 are written for this answer.
   - *They go.* Each project's limits are the only ones. That removes a
     decision of 2026-12-15 (the limit "no program lifts"): the Dashboard's
     totals would be counted against nothing, `cockpit_check` would lose
     the limits in `over_all`, TICKET-80 would have nothing to decide, and
     TICKET-21 and TICKET-22 are written on those limits. The row
     `cockpit_limits` stays either way: it is the lock every request for
     work takes. This is a larger change than the ticket, and one that
     cannot be seen to be wrong until a day costs too much.
   - *They stay, on each project's Settings page, for an admin.* Turned
     down in the owner's own words: "lets not do global settings per
     project".
2. *Whether a project's limits are set on Settings only, or on the Queue
   page as well.* Recommended: **on Settings only.** One form in one place.
   The Queue page keeps what is said against the limits ("1 of 3 being
   worked", "$2.00 of $20.00 spent today") and gets a link to Settings.
   Holding and releasing the queue stays a button on the Queue page: it is
   something a person does while running the queue, not a number they set.
   AC-6 is written for this answer.

**About and TICKET-90.** TICKET-90 turns About into Skills and moves the
settings About holds onto this page. So that the two tickets do not move
the same thing, this ticket takes none of them. It builds the page, its
link and its address, and puts the limits on it. TICKET-90 moves these,
each as a card of its own on the page this ticket builds: what an agent is
told first, the project's name, where its code is and what it is, who is
in it, where its tickets are read from (Jira), and the link that removes
the project. This ticket does not edit About's methods of `ProjectController`, or
`templates/project/show.html.twig`, or About's link in the bar (its name,
its address and its icon are TICKET-90's; until then About and Settings
have the same icon).

Left out, by name:

- **Every setting About holds.** TICKET-90, above.
- **A tool or a command for the limits over all projects.** TICKET-80.
- **Any change to a rule**: who sets a limit, its bounds, what a reached
  limit says, how the totals are counted.
- **Folding the Dashboard's sections** (TICKET-84). It speaks of "the
  admin's limits while they are there"; after this ticket they are not.
- **TICKET-80's own words.** Its text says "on the Dashboard". It is the
  owner's ticket and this run leaves it; `docs/design.md` says where the
  form is now.
- **The old address of the limits form.** `POST /p/{project}/queue/limits`
  is a form's address, which nobody keeps a link to: it is gone, with no
  redirect.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What is in a project's bar today, and what has the icon `settings`? | Tickets, Queue, Runs, Specs, Knowledge, About; About has the icon, at weight 40, and is the current link for every route that starts `cockpit_project_` | `droost-cockpit/src/Web/CoreNav.php::yield new NavItem('About', 'cockpit_project', $in, 'settings', $project->name, 40, NULL, 'cockpit_project_');` |
| Is there a Settings page, or a route named for one? | none | `none: cockpit_settings` |
| Where is a project's limits form today? | on the Queue page, in the card Limits | `droost-cockpit/templates/queue/index.html.twig::<div class="form__actions"><button class="btn btn--primary" type="submit">Save limits</button></div>` |
| Which address does that form post to, and what else does it do? | `POST /p/{project}/queue/limits`, which also holds and releases the queue when the form has the field `hold` | `droost-cockpit/src/Controller/QueueController.php::#[Route('/p/{project}/queue/limits', name: 'cockpit_queue_limits', methods: ['POST'])]` |
| Where is the button that holds the queue? | at the top of the Queue page, a form of its own | `droost-cockpit/templates/queue/index.html.twig::<input type="hidden" name="hold" value="1"><button class="btn" type="submit">{{ icons.icon('pause') }} Hold the queue</button>` |
| Who may set a project's limits? | a manager that may use the project; an agent's seat is refused | `droost-cockpit/src/Domain/Queue.php::an agent\'s seat does not set them.` |
| Is a person signed in a manager? | always | `droost-cockpit/src/Entity/User.php::public function isManager(): bool {` |
| What does a page answer to a person who is not in the project? | not found, as if there were no such project | `droost-cockpit/src/Controller/WebController.php::A project the person is not in is answered as one that is not there.` |
| What are a project's limits held to? | at once: a whole number from 0 to 50; a day: 0 to 100000 US dollars | `droost-cockpit/src/Domain/Queue.php::how many at once is a whole number from 0 to 50; 0 is one each seat and no other limit.` |
| What says the day's bound? | one sentence | `droost-cockpit/src/Domain/Queue.php::a budget is between 0 and 100000 US dollars.` |
| Does the form say who last changed the limits, and when? | yes, under the button | `droost-cockpit/templates/queue/index.html.twig::Last changed by {{ limits.changed_by }},` |
| Which tool sets a project's limits? | `queue_limits`, a manager's, which also holds the queue and sets the first words | `droost-cockpit/src/Mcp/CoreTools.php::'title' => 'Hold the queue, set its limits or what agents are first told',` |
| Where is the form of the limits over all projects? | on the Dashboard, for an admin, outside the part that refreshes | `droost-cockpit/templates/dashboard/index.html.twig::<div class="card" id="limits-over-all">` |
| Which address does it post to, and what does the check of actions say of it? | `POST /limits`, an admin's, which waits on TICKET-80 | `droost-cockpit/src/Controller/DashboardController.php::#[Does(ticket: 'TICKET-80')]` |
| Who may set the limits over all projects, and what is a seat told? | an admin signed in; the refusal names the Dashboard | `droost-cockpit/src/Domain/Queue.php::an admin sets them on the Dashboard, and no seat sets them.` |
| What did the owner decide about a program setting them? | no command and no tool sets them | `docs/design.md::all projects is the one no program lifts. No command and no tool sets` |
| Why are they a row in the database and not a line of the environment? | so that a limit that is reached is raised by a click | `docs/design.md::raised by a click, without a terminal and without starting the container` |
| Is that row used for anything but the two numbers? | it is the lock every request for work takes first | `docs/design.md::Every request for work locks it first, whether or` |
| Is TICKET-80 still open? | yes, in the backlog | `workflow/tickets/open/TICKET-80-a-decision-whether-a-tool-or-a-command-may-set-the-limits-ov.md::status: backlog` |
| Does a test hold the action to TICKET-80 while it is open? | yes | `droost-cockpit/tests/ActionsTest.php::public function testLimitsOverAllProjectsWaitOnOpenTicket(): void {` |
| Does the Dashboard say what is used against each limit without the form? | yes: the Projects panel has each project's two numbers and the totals over all projects | `droost-cockpit/templates/panel/projects.html.twig::<div class="card__title">Over all projects</div>` |
| What else says that the limits over all projects are set on the Dashboard? | the Queue page's sentence under its limits form | `droost-cockpit/templates/queue/index.html.twig::An admin sets them on <a href="{{ path('cockpit_dashboard') }}#limits-over-all">the Dashboard</a>.` |
| And in a tool's words? | the description of `cockpit_check` | `droost-cockpit/src/Mcp/CoreTools.php::Only an admin sets those limits, on the Dashboard.` |
| And in the supervisor's API document? | one sentence | `docs/supervisor-api.md::admin sets the limits over all projects on the Dashboard; no seat sets them.` |
| What is on the Projects page for an admin today? | the form that adds a project | `droost-cockpit/templates/project/index.html.twig::<div class="card__header"><div class="card__title">Add a project</div></div>` |
| Which settings does About hold? | what an agent is told first, at an address of its own | `droost-cockpit/src/Controller/ProjectController.php::#[Route('/p/{project}/first-prompt', name: 'cockpit_project_first_prompt', methods: ['POST'])]` |
| And? | where the project's tickets are read from | `droost-cockpit/src/Controller/ProjectController.php::#[Route('/p/{project}/jira', name: 'cockpit_project_jira', methods: ['POST'])]` |
| And? | who is in it | `droost-cockpit/src/Controller/ProjectController.php::#[Route('/p/{project}/members/add', name: 'cockpit_project_member_add', methods: ['POST'])]` |
| And? | its name, where its code is and what it is | `droost-cockpit/src/Controller/ProjectController.php::#[Route('/p/{project}/edit', name: 'cockpit_project_edit', methods: ['POST'])]` |
| Which ticket moves About's settings? | TICKET-90, by its own Done when | `workflow/tickets/open/TICKET-90-a-project-s-about-page-becomes-skills-its-claude-md-or-agent.md::each setting About held is on the project's Settings page` |
| Does another open ticket touch the Dashboard's limits form? | TICKET-84 folds it with the other sections while it is there | `workflow/tickets/open/TICKET-84-each-section-of-the-dashboard-folds-shut-and-stays-as-a-pers.md::the admin's limits while they are there` |
| What does the README say of the Dashboard and the limits? | that an admin sets them there | `README.md::An admin sets the limits over all projects here` |
| Where does the README say a project's limits are set? | on the Queue page | `README.md::Limits, per project, on the Queue page` |
| Where does the README say the limits over all projects are set? | on the Dashboard | `README.md::Limits over all projects, set by an admin on the **Dashboard**:` |
| What does the README's part on actions say of them? | that they wait on TICKET-80 and are set on the Dashboard | `README.md::limits over all projects, which an admin sets on the Dashboard and which no` |
| Which test sets a project's limits on the Queue page today? | the one that runs the queue as a person | `droost-cockpit/tests/QueuePagesTest.php::$this->browser->submitForm('Save limits', ['at_once' => '1', 'day_budget_usd' => '$25']);` |
| Which test sets the limits over all projects on the Dashboard today? | one, which also holds the refusals | `droost-cockpit/tests/QueuePagesTest.php::public function testAdminSetsTheLimitsOnTheDashboard(): void {` |
| Which test holds the project's bar as a list? | one | `droost-cockpit/tests/PagesTest.php::self::assertSame(['Tickets', 'Queue', 'Runs', 'Specs', 'Knowledge', 'About'], $projects);` |
| Which test asks every address a person reaches, with a project that is not theirs? | `ReachTest`, which names the queue's limits address | `droost-cockpit/tests/ReachTest.php::$ask('cockpit_queue_limits', 'POST', $in, ['hold' => '1']);` |

## Acceptance criteria

AC-6 is written for the recommended answer to the second decision, and
AC-8, AC-9 and AC-12 for the recommended answer to the first (Summary).

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A project's bar has the link Settings, last, after About, and it leads to `/p/{project}/settings`. A person in the project, and an admin who is in no project, opens the page, and on it Settings is the bar's current link and About is not | `droost-cockpit/tests/SettingsPagesTest.php::testSettingsIsLastInProjectsBarAndCockpitHasNone`, `droost-cockpit/tests/PagesTest.php::testLinksAreTwoBarsAcrossTheTop`, `droost-cockpit/tests/NavTest.php::testEveryLinkKeepsItsNameForScreenReader` |
| AC-2 | The Settings page has a form, Limits, with "Tickets at once" and "A day may cost (US dollars)" filled with the project's own values. Saved, it sets the two limits of that project and of no other, says "Limits saved." and comes back to the Settings page; the Queue page and the Dashboard then count against the new numbers, and `queue_get` answers with them | `droost-cockpit/tests/SettingsPagesTest.php::testFormSetsThisProjectsLimitsAndNoOthers` |
| AC-3 | A value the rule refuses is refused on the Settings page with the sentence `queue_limits` gives for the same value, and the limits are as they were: tickets at once that is not a whole number from 0 to 50, and a day's cost that is no number or is outside 0 to 100000 US dollars. 0 at once, and 0 or nothing for a day, are taken as they are today: one for each agent and no other limit, and no limit on a day | `droost-cockpit/tests/SettingsPagesTest.php::testRefusalIsTheSentenceTheToolGives` |
| AC-4 | Under the form the Settings page says who last changed the project's limits and how long ago, and says nothing of it for a project whose limits nobody has changed. After a person saves the form it names that person | `droost-cockpit/tests/SettingsPagesTest.php::testFormSetsThisProjectsLimitsAndNoOthers` |
| AC-5 | To a person who is not in the project, `/p/{project}/settings` and a POST to `/p/{project}/settings/limits` are not found, as for a project that is not there, and the project's limits are as they were. Every person who opens the Settings page is shown the form, as every person in the project may set its limits today | `droost-cockpit/tests/SettingsPagesTest.php::testPersonOutsideProjectFindsNeither`, `droost-cockpit/tests/ReachTest.php::testPagesAndFormsOfAnotherProjectAreNotFound` |
| AC-6 | The Queue page has no form that sets the limits. It still has the button that holds the queue or releases it, still says how many are being worked and what today has cost against the project's limits, and has a link to the project's Settings page for setting them. Holding and releasing are posted to `/p/{project}/queue/hold`, and a POST to `/p/{project}/queue/limits` is not found and changes nothing | `droost-cockpit/tests/QueuePagesTest.php::testPersonRunsTheQueue` |
| AC-7 | The Dashboard has no form of limits, for an admin or for anyone else: no part with the id `limits-over-all` and no form that posts to `/limits`. It still says, for each project the person is in, how many are being worked and what today has cost against that project's limits, and once, over all projects, the same two numbers against the cockpit's limits | `droost-cockpit/tests/QueuePagesTest.php::testAdminSetsTheLimitsOnTheProjectsPage`, `droost-cockpit/tests/QueuePagesTest.php::testDashboardSaysThePlanOverAllProjects` |
| AC-8 | An admin has the form "Limits over all projects" on the Projects page (`/projects`), with the two numbers as they are set and who last changed them and when, or that no admin has set them. Saved, it sets them within the bounds of today (0 to 500 at once, 0 to 1000000 US dollars a day, 0 or nothing for no limit), says "The limits over all projects are saved." and comes back to the Projects page; a value outside the bounds is refused with today's sentence and nothing changes. A limit set there that is reached stops every project's queue with the sentence it has today | `droost-cockpit/tests/QueuePagesTest.php::testAdminSetsTheLimitsOnTheProjectsPage`, `droost-cockpit/tests/QueuePagesTest.php::testReachedLimitIsEveryQueuesLine` |
| AC-9 | A person who is not an admin is shown no form of the limits over all projects on the Projects page, and a POST to `/limits` from them is forbidden (403) and changes nothing. A seat that asks `Queue::setOverAll()` is refused, a manager's seat included, and the refusal says that an admin sets them on the Projects page. `cockpit actions` still prints `POST /limits` as waiting on TICKET-80, and no tool and no command sets those limits | `droost-cockpit/tests/QueuePagesTest.php::testAdminSetsTheLimitsOnTheProjectsPage`, `droost-cockpit/tests/QueueTest.php::an admin sets them on the Projects page, and no seat sets them.`, `droost-cockpit/tests/ActionsTest.php::testLimitsOverAllProjectsWaitOnOpenTicket`, `droost-cockpit/tests/ActionsTest.php::testActionsCommandPrintsAndFails` |
| AC-10 | The cockpit has no Settings page for all projects: the cockpit's bar, outside a project's bar, has no link named Settings, for an admin or anyone else, and `/settings` is not found | `droost-cockpit/tests/SettingsPagesTest.php::testSettingsIsLastInProjectsBarAndCockpitHasNone`, `droost-cockpit/tests/PagesTest.php::testLinksAreTwoBarsAcrossTheTop` |
| AC-11 | `cockpit actions` prints `POST /p/{project}/settings/limits` with the tool `queue_limits`, and `POST /p/{project}/queue/hold` with the tool `queue_limits`, prints no line for `/p/{project}/queue/limits`, and exits 0 | `droost-cockpit/tests/ActionsTest.php::testActionsCommandPrintsAndFails`, `droost-cockpit/tests/ActionsTest.php::testCockpitsOwnActionsAreAsInventoried` |
| AC-12 | No page and no tool says that a limit is set where it no longer is. Where a project's Settings page says the limits over all projects (when one is set), it says that an admin sets them on the Projects page, with a link to the form there. The description of `cockpit_check` says an admin sets them on the Projects page. Nothing the cockpit shows or answers says that the limits over all projects are set on the Dashboard, or that a project's limits are set on the Queue page | `droost-cockpit/tests/SettingsPagesTest.php::testNothingSaysLimitIsSetWhereItIsNot`, `droost-cockpit/tests/QueuePagesTest.php::testSettingsPageSaysTheLimitsOverAllProjects` |
| AC-13 | The tool `queue_limits` takes and refuses what it did before: it holds and releases the queue, sets the two limits and the first words, refuses an agent's seat, and refuses `run_budget_usd` with the sentence that names the seat's limit | `droost-cockpit/tests/McpTest.php::testQueueLimitsToolIsAsItWas` |

## Test plan

**`droost-cockpit/tests/` (PHPUnit, over the test database).**

- A new test class for the Settings page (`SettingsPagesTest`): the link
  in the bar and the current link (AC-1); the form saves, for this project
  only, and the Queue page, the Dashboard and `queue_get` follow (AC-2);
  each refusal, with the sentence the tool gives (AC-3); who last changed
  them, and nothing for a project nobody changed (AC-4); a person outside
  the project, and an admin in no project (AC-1, AC-5); the sentence about
  the limits over all projects and its link (AC-12).
- `QueuePagesTest`: the test that runs the queue as a person holds and
  releases on the Queue page and no longer saves limits there; the Queue
  page has no limits form and has the link; the old address is not found
  (AC-6). The test of the admin's limits on the Dashboard becomes the test
  of the form on the Projects page, with its refusals, the person who is
  not an admin and the 403 (AC-8, AC-9), and asserts that the Dashboard
  has no form while its numbers stay (AC-7). The test of the Queue page's
  sentence about the limits over all projects follows the sentence to the
  Settings page.
- `QueueTest`: the refusal of `Queue::setOverAll()` to a seat says the
  Projects page (AC-9).
- `ActionsTest`: the table of actions gets the two new routes and loses
  `cockpit_queue_limits`; `cockpit_limits` is as it was; what `cockpit
  actions` prints (AC-9, AC-11).
- `ReachTest`: the Settings page and its form are among the addresses
  asked with another person's project; the queue's address is the new one
  (AC-5, AC-6).
- `NavTest` and `PagesTest`: the project's bar ends in About, Settings;
  the cockpit's bar has no Settings; `/settings` is not found (AC-1,
  AC-10).
- `MembersTest` and `SeatLimitTest` save a project's limits on the Queue
  page on their way to something else: they save them on the Settings
  page.
- `McpTest`: `queue_limits` as before, and the words of `cockpit_check`
  (AC-12, AC-13).

**By hand, in the browser** (`https://droost-cockpit.ddev.site`, as an
admin and as a person who is not one): the Settings link and its icon in
the bar at a narrow and a wide window; the Limits form saved and refused;
the Queue page without the form; the Dashboard without the form; the form
on the Projects page, and that it is not there for the person who is not
an admin.

## Documentation

- `README.md`: in "The pages", the Dashboard's row no longer says an admin
  sets the limits over all projects there; the Queue's row no longer says
  it sets the two limits; a new row for a project's Settings says the
  limits are set there; the Projects' row says an admin sets the limits
  over all projects there. In "Every action has a tool or a command", the
  sentence on TICKET-80 names the Projects page. Under the queue, "Limits,
  per project, on the Queue page" and "Limits over all projects, set by an
  admin on the **Dashboard**" name the new places, and holding the queue
  is said to be on the Queue page.
- `docs/design.md`: a decision of its own, with the date and the owner's
  words: a project has a Settings page and its limits are set there; the
  cockpit has no Settings page; what became of the limits over all
  projects and why; what stays on the Queue page and why; which of About's
  settings TICKET-90 moves. The open question 6a names the Projects page.
- `docs/supervisor-api.md`: the sentence that says where an admin sets the
  limits over all projects.

## Realized

### Why, where the diff does not say

- **The owner's two answers were the recommended ones** (2026-12-30): the
  limits over all projects stay and an admin sets them on the Projects
  page; a project's limits are set on its Settings page only. No criterion
  changed.
- **The routes are `cockpit_settings` and `cockpit_settings_limits`**, not
  `cockpit_project_settings`: About is the bar's current link for every
  route that starts `cockpit_project_`, so a name under it would have
  marked About on the Settings page. Settings is the current link for
  every route that starts `cockpit_settings`, which is where TICKET-90's
  forms go.
- **Settings has an icon of its own, `gear`, and not About's.** The Summary
  said the two would share `settings` until TICKET-90. A test that was
  there before this run (`NavTest::testEveryCoreEntryHasAnIconOfItsOwn`)
  holds that no two links of the bars name the same icon or draw the same
  shape, and it was not weakened: a new shape was added to
  `templates/_icons.html.twig` and to the style guide's list. About's link
  is untouched. This is the one place the build differs from the plan's
  words.
- **`POST /limits` stays in `DashboardController`** and now comes back to
  the Projects page. Its address, its token (`limits`), its `#[Does]` and
  its rule are as they were; only where it redirects changed. It was left
  there so that the Dashboard's controller and template change as little
  as they can beside TICKET-84: the template lost the admin's card and
  nothing else, the controller no longer hands the page `over_all`.
- **Holding the queue has an address of its own**
  (`POST /p/{project}/queue/hold`). It takes `hold` as `1` or `0`. The old
  address took a form with no `hold` as the limits form; the new one hands
  anything else to the rule, which refuses it ("nothing to set"), so a
  form with no `hold` no longer releases or sets anything.
- **AC-3, exactly.** The page gives the sentence of `Queue::setLimits()`,
  as the Queue page did. For a number outside the bounds (51, -1 at once;
  -1, 100000.01 a day) that is word for word what `queue_limits` answers,
  and the test holds the two equal. For what is no number of the kind the
  tool takes ("many", 2.5 at once; "lots" a day) the tool's own reading of
  its arguments answers before the rule is asked (`"at_once" is a whole
  number.`), so there the page's sentence is the rule's and the tool's is
  its own. That was so before this run, on the Queue page; the rule and
  the tool were not changed to make them one. The test says which case is
  which.
- **The Queue page keeps a card, Limits, with no form**: the project's two
  limits in a sentence, the link to Settings, and the link to what an
  agent is first told, which a test of the Queue page already held.
- **The sentence about the limits over all projects moved with the form**,
  from the Queue page to the Settings page, and names the Projects page.
  The form on the Projects page kept its id (`limits-over-all`), so the
  link lands on it.
- **`Last changed by` is the queue's, as it was.** The project keeps one
  name and time for its hold and its two limits (`queueChangedBy`), so a
  person who holds the queue is named under the form too. Nothing was
  added to tell the two apart: no rule changed.

### What, and where

- `droost-cockpit/src/Controller/SettingsController.php` (new):
  `GET /p/{project}/settings` (`cockpit_settings`) and
  `POST /p/{project}/settings/limits` (`cockpit_settings_limits`, token
  `settings`, `#[Does(tool: 'queue_limits')]`).
- `droost-cockpit/templates/settings/index.html.twig` (new): a stack of
  cards (`#settings`). The block `settings_limits` is the card `#limits`;
  the block `settings_more`, empty, is after it for the next cards. The
  page is given `project`, `limits` and `over_all`.
- `droost-cockpit/src/Web/CoreNav.php`: the link Settings, last in the
  project's bar (weight 50, icon `gear`).
- `droost-cockpit/src/Controller/QueueController.php`: `limits()` is gone;
  `hold()` at `POST /p/{project}/queue/hold` (`cockpit_queue_hold`).
  `templates/queue/index.html.twig`: the hold button posts there, and the
  form of limits is the card without one.
- `droost-cockpit/src/Controller/DashboardController.php` and
  `templates/dashboard/index.html.twig`: no form of limits.
- `droost-cockpit/src/Controller/ProjectController.php::index()` and
  `templates/project/index.html.twig`: the admin's form "Limits over all
  projects", as it was on the Dashboard.
- The words: `Queue::setOverAll()`'s refusal, `cockpit_check`'s
  description and the comment of `CockpitLimits` name the Projects page.
- `templates/_icons.html.twig` and `public/styleguide.html`: the icon
  `gear`.
- Tests: `SettingsPagesTest` (new); `QueuePagesTest`, `ActionsTest`,
  `McpTest`, `QueueTest`, `ReachTest`, `NavTest`, `PagesTest`,
  `MembersTest`, `SeatLimitTest`.
- Documents: `README.md` (the pages' table: Dashboard, Queue, the new row
  Settings, Projects; the sentence on TICKET-80; the two places under the
  queue), `docs/design.md` (the decision of 2026-12-30, a note under the
  decision of 2026-12-15, the open question 6a), `docs/supervisor-api.md`
  (where an admin sets the limits over all projects).
- The version was not changed.

### How to check it

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit tests/SettingsPagesTest.php tests/QueuePagesTest.php'
ddev exec 'cd droost-cockpit && php bin/console cockpit:actions' | grep -E 'limits|queue/hold'
```

In the browser, signed in as an admin: a project's bar ends in About,
Settings; Settings has the form Limits; the Queue page has the hold button
and no form of limits; the Dashboard has no form; `/projects` has "Limits
over all projects" under "Add a project". Signed in as a person who is not
an admin, `/projects` has no such form.

**By hand: nothing was checked in a browser in this run.** The run was
built in a git worktree, and the site at `https://droost-cockpit.ddev.site`
serves the main checkout, not the worktree. The Test plan's by-hand list
(the Settings link and its icon at a narrow and a wide window; the Limits
form saved and refused; the Queue page and the Dashboard without the form;
the form on the Projects page, and that it is not there for a person who
is not an admin) is still to be done by a person once this is in the main
checkout. Each of those but how the icon and the pages look is held by a
test above; how the new `gear` icon looks at either width was not looked
at by anyone.
