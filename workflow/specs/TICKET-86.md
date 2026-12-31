# TICKET-86: Activity is part of the Agents page, below the agents, and has no link of its own

## Summary

The owner said on 2026-12-30: "lets merge activity under agents below
agents". Activity has a page and a link of its own today. It becomes the
lower part of the Agents page: the table of agents first, as it is, and
under it a part headed Activity with the four logs (Tickets, Run events,
People, Removed), their tabs and the choice of project, each working as on
the page it had. The bar has one link fewer.

The address of a log is the Agents page's with the same two words the
Activity page read: `/agents?log=runs&project=harbour#activity`. The part's
own name in the address, `#activity`, puts it in view. `/activity` stays as
an address that leads there, for good (301, as the addresses scratchpads
and research had do), and carries the log and the project it was asked
with. Every link and every sentence in the cockpit that sent a person to
"Activity" or "the Activity page" is changed to say where the log is now.

Who sees what does not change. The logs are read with the same rules, from
the same services, with the same arguments: a person reads the logs of
their own projects, the People log's lines of no project, and the Removed
log's lines that are theirs to read. The table of agents keeps its own
rule (the seats the person is shown), and the choice of project narrows
the logs only, never the agents.

Left out: nothing a log holds changes, and none is added or taken away.
The Dashboard keeps its panel of what happened lately, and a seat's own
page keeps its card of what that seat did; only the panel's link changes.
The Agents page gets no way to fold the Activity part shut, and the logs
are not shortened: the page is as long as the two were together. No tool,
command or program of the supervisor names the Activity page, so none
changes. The icon `activity` stays in the set, for extensions.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where is the Activity page answered today? | one action, `index`, at `/activity`, for anyone signed in | `droost-cockpit/src/Controller/ActivityController.php::#[Route('/activity', name: 'cockpit_activity', methods: ['GET'])]` |
| which logs does the address choose between? | `runs`, `people` and `removed`; anything else is the ticket log | `droost-cockpit/src/Controller/ActivityController.php::in_array($asked, ['runs', 'people', 'removed'], TRUE) ? $asked : 'tickets'` |
| what does it do with a project that is not the person's? | reads it as none named, and none named means theirs; the People log is not kept to one project | `droost-cockpit/src/Controller/ActivityController.php::A project that is not the person's is read as none named` |
| what is the Removed log given? | the person, the projects they are in, the one project chosen, and 150 | `droost-cockpit/src/Controller/ActivityController.php::$this->cockpit->removals->latest($this->person(), $this->workbench->ids(), $project?->id, 150)` |
| who decides which Removed lines a person reads? | the service, from who reads and the projects they are in | `droost-cockpit/src/Domain/Removals.php::public function latest(ActorInterface $by, array $projects, ?int $in = NULL, int $limit = 50): array` |
| where are the four tabs, and what do they link to? | in the page's `tabs` block, above the body; each links to `cockpit_activity` with `log` and `project` | `droost-cockpit/templates/activity/index.html.twig::href="{{ path('cockpit_activity', {log: 'runs', project: in ? in.slug : ''}) }}">Run events</a>` |
| where does the page say whose log it shows? | in the page's subtitle | `droost-cockpit/templates/activity/index.html.twig::{{ log == 'people' ? 'Everyone who signs in' : (in ? in.name : 'Every project') }}` |
| how is the project chosen? | a form sent with GET that keeps the log in a hidden field | `droost-cockpit/templates/activity/index.html.twig::<input type="hidden" name="log" value="{{ log }}">` |
| which part of the Activity page updates itself? | the card `activity`, every 20 seconds or when tickets or runs change | `droost-cockpit/templates/activity/index.html.twig::id="activity" data-refresh="20" data-live="tickets runs"` |
| what does the Agents page show today? | the seats the person is shown, and nothing else | `droost-cockpit/src/Controller/AgentController.php::return $this->render('agent/index.html.twig', ['seats' => $this->workbench->seats()]);` |
| which seats is a person shown? | those the membership rule says they see | `droost-cockpit/src/Domain/Members.php::return array_values(array_filter($this->seats->all(), fn (Seat $seat): bool => $this->sees($by, $seat)));` |
| which part of the Agents page updates itself? | the card `agents` | `droost-cockpit/templates/agent/index.html.twig::id="agents" data-refresh="15" data-live="agents sessions tickets runs"` |
| can two parts of one page update themselves, with the address's query? | yes: each part with an id asks for the page's own address again and takes its own part from the answer | `droost-cockpit/public/cockpit.js::re-fetch data-refresh-url (default: this page) and swap` |
| does the Agents page read `log` or `project` from its address today? | no | `none: Agents page reads the log from its address` |
| where is the bar's Activity link? | the cockpit's own links, at weight 30 between Agents and Pages | `droost-cockpit/src/Web/CoreNav.php::yield new NavItem('Activity', 'cockpit_activity', [], 'activity', '', 30);` |
| how does an address that moved lead to its new place today? | a redirect that says moved for good | `droost-cockpit/src/Controller/LegacyPageController.php::return $this->redirectToRoute('cockpit_pages', ['kind' => 'note'], Response::HTTP_MOVED_PERMANENTLY);` |
| which pages link to the Activity page? | one besides the bar and the page's own tabs: the Dashboard's panel of what happened lately | `droost-cockpit/templates/panel/activity.html.twig::<a href="{{ path('cockpit_activity') }}">All activity</a>` |
| which messages name Activity after a removal? | four, in the same words: a ticket's | `droost-cockpit/src/Controller/TicketController.php::%s is removed. The Removed log under Activity says so.` |
| the second | a spec's | `droost-cockpit/src/Controller/SpecController.php::The spec %s is removed. The Removed log under Activity says so.` |
| the third | a to-do's | `droost-cockpit/src/Controller/TodoController.php::is removed. The Removed log under Activity says so.` |
| the fourth | a page's | `droost-cockpit/src/Controller/PageController.php::is removed. The Removed log under Activity says so.` |
| what does the page that asks before a removal say? | that the reason goes on the Removed log under Activity | `droost-cockpit/templates/remove/ask.html.twig::It goes on the Removed log under Activity, with your name.` |
| what does a ticket's removal say it leaves? | "the Activity page", among others | `droost-cockpit/src/Controller/TicketController.php::It leaves the board, the list, the queue, the Activity page and the Dashboard` |
| what does a seat's removal say it leaves? | "the Agents page", which will hold the Removed log that names the seat | `droost-cockpit/src/Controller/AgentController.php::It leaves the Agents page and every tool` |
| does a tool, a command or the supervisor name the Activity page? | no: nothing outside the controller, the bar, the panel and the tests names the route, and no file under `src/Mcp` or `supervisor` holds the address | `none: activity page tool` |
| which tests expect Activity in the bar? | five lists of the bar's names: the bar's own test | `droost-cockpit/tests/NavTest.php::'Activity',` |
| and | the shell's test, and the three that check the bar with and without Pages, To-do and Vault | `droost-cockpit/tests/VaultTest.php::$bar = ['Dashboard', 'Questions', 'Agents', 'Activity', 'Pages', 'To-do', 'Vault'];` |
| which tests ask for `/activity` and read the page? | eleven files; they do not follow a redirect, so each asks the new address. The test that every page answers | `droost-cockpit/tests/PagesTest.php::'/activity?log=removed' => 'Nothing has been removed.',` |
| the test of the parts that update | names the part `activity` at `/activity` | `droost-cockpit/tests/PagesTest.php::'/activity' => ['activity' => ['20', 'tickets runs']],` |
| the test of reach | asks the route by name five times and expects 200; and reads the subtitle for "Every project" | `droost-cockpit/tests/ReachTest.php::$ask('cockpit_activity', 'GET', ['project' => $second['slug'], 'log' => 'runs'], [], 200);` |
| the tests of the People log | read `#activity .timeline__item` at `/activity?log=people` | `droost-cockpit/tests/MembersTest.php::return $page->filter('#activity .timeline__item')` |
| the tests of the Removed log | read `/activity?log=removed`, with and without a project | `droost-cockpit/tests/RemovingTest.php::'/activity?log=removed&project=harbour'` |
| what does the README say of the two pages? | a row each in "The pages", and "the Activity page's People log" in three more places | `README.md::the Activity page's People log, which the project's members and the admins` |
| what does the design say of the bar? | it lists the cockpit's own links, Activity among them | `docs/design.md::cockpit's own (Dashboard, Questions, Agents, Activity, Scratchpad,` |
| what does the guide to extending say of the icon? | that the cockpit's own entries use `activity` | `docs/extending.md::own entries use` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The Agents page (`/agents`) shows the table of agents and, below it on the same page, a part headed Activity with the id `activity`, which holds the tabs Tickets, Run events, People and Removed, the choice of project, and the log | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents` |
| AC-2 | With no `log` in its address the Agents page shows the ticket log; with `log=runs` the run events, with `log=people` the People log, with `log=removed` the Removed log; the tab of the log shown is the one marked active; a `log` the page does not have gets the ticket log and refuses nothing | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents` |
| AC-3 | Each log on the Agents page shows the same entries, in the same words and order, that `/activity` showed for the same person, log and project before this change: for the ticket log, the run events and the Removed log those of the person's own projects, or of the one project chosen; for the People log those the person could read, whatever project is named | `droost-cockpit/tests/RemovingTest.php::testEachRemovalIsLineInRemovedLog` (the Removed log's lines, their words and order, with a project and without, and for a person of one project), `droost-cockpit/tests/MembersTest.php::testLettingInAndTakingOutAreInThePeopleLog` and `droost-cockpit/tests/PeopleTest.php::testPasswordChangesAreInThePeopleLog` (the People log, for each reader), `droost-cockpit/tests/ReachTest.php::testNothingOfAnotherProjectIsListedOrFound` (the ticket log and the run events of a person's own projects): each reads from the Agents page what it read from the Activity page, and what it expects is not changed |
| AC-4 | A project named in the address that is not one of the person's is read as none named: the logs are of the person's own projects, the part says "Every project", nothing of the other project is on the page, and the answer is 200 | `droost-cockpit/tests/ReachTest.php::testNothingOfAnotherProjectIsListedOrFound` |
| AC-5 | The choice of project lists "Every project" and the person's own projects and no other, is not shown on the People log, and when sent leads to the Agents page with the log that was shown and the project chosen, at `#activity` | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents`, `droost-cockpit/tests/ReachTest.php::testNothingOfAnotherProjectIsListedOrFound` |
| AC-6 | Each tab's link leads to `/agents` with its log, keeps the project chosen (the People tab names none), and ends in `#activity` | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents` |
| AC-7 | The Activity part says whose log it shows: "Every project", the chosen project's name, or on the People log "Everyone who signs in" | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents` |
| AC-8 | The table of agents is the same whatever `log` and `project` the address names: the seats the person is shown, and no seat they are not shown | `droost-cockpit/tests/ReachTest.php::testNothingOfAnotherProjectIsListedOrFound`, `droost-cockpit/tests/MembersTest.php::testAdminIsInEveryProjectAndOnlyAdminSeesSeatOfNoProject` |
| AC-9 | The cockpit's bar has no Activity link: its own links read Dashboard, Questions, Agents, Pages, To-do, Vault, and with Pages turned off Dashboard, Questions, Agents, To-do, Vault | `droost-cockpit/tests/VaultTest.php::testVaultIsInTheBarAfterTodoAndMarked`, `droost-cockpit/tests/NavTest.php::testEveryLinkKeepsItsNameForScreenReader`, `droost-cockpit/tests/PagesTest.php::testLinksAreTwoBarsAcrossTheTop`, `droost-cockpit/tests/WrittenPageTest.php::testTurnedOffThereIsNoAddressLinkOrToolAndRowsAreKept` (Pages turned off) |
| AC-10 | `/activity` answers a person signed in with 301 to `/agents#activity`; with `log` one of `runs`, `people`, `removed` and with a `project`, the address it leads to carries the same `log` and `project` (`/activity?log=removed&project=harbour` leads to `/agents?log=removed&project=harbour#activity`); a `log` the page does not have is not carried | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents` |
| AC-11 | `/activity` shows nobody a log: signed out it answers as every page of the cockpit does to someone signed out, and signed in it only leads on | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents`, `droost-cockpit/tests/ReachTest.php::testPagesAndFormsOfAnotherProjectAreNotFound` |
| AC-12 | The log on the Agents page is a part that updates itself every 20 seconds and when tickets or runs change, and the table of agents still updates itself every 15 seconds and when agents, sessions, tickets or runs change; each asks for the page with the address's `log` and `project` | `droost-cockpit/tests/PagesTest.php::testPartsNameWhatTheyShow`, `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents` |
| AC-13 | An Agents page with no seat to show still shows the Activity part below the words that say there is no seat | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents` |
| AC-14 | The Dashboard's panel of what happened lately links "All activity" to `/agents#activity` | `droost-cockpit/tests/PagesTest.php::testActivityIsBelowTheAgents` |
| AC-15 | After a ticket, a spec, a to-do or a page is removed the message ends "The Removed log on the Agents page says so."; the page that asks before a removal says "It goes on the Removed log on the Agents page, with your name."; a ticket's says it leaves "the board, the list, the queue, the activity on the Agents page and the Dashboard"; a seat's says "It leaves the list of agents and every tool's list of seats." No page of the cockpit says "the Activity page" or "under Activity" | `droost-cockpit/tests/RemovingTest.php::testRemovalSaysWhereTheRemovedLogIs` |

## Test plan

`droost-cockpit/tests/PagesTest.php`:

- a new test of the merged page, with the demo's person: the table of
  agents comes before `#activity` in the page; the four tabs, their links
  and the active one for each `log` and for a `log` that is not one; the
  form's hidden `log` and where it is sent; the words that say whose log
  it is; the page with no seat to show (AC-1, AC-2, AC-5, AC-6, AC-7,
  AC-13);
- the same test asks `/activity` with each log, with a project, with both
  and with a `log` that is not one, and reads the status and where each
  leads; and asks it signed out (AC-10, AC-11);
- `testEveryPageAnswers` asks the four logs at `/agents?log=…` and looks
  for the same words; the shell's test loses Activity from the bar (AC-9);
- `testPartsNameWhatTheyShow` looks for both parts at `/agents` and at
  `/agents?log=runs` (AC-12);
- the test that no tag an agent wrote is a tag on the page asks `/agents`
  where it asked `/activity`;
- the Dashboard's panel link (AC-14).

`droost-cockpit/tests/ReachTest.php`: the route `cockpit_activity` is asked
and answers 301 to an admin and to a member; `cockpit_agents` is asked with
each `log` and with the second project and answers 200; the person of one
project sees their own projects in the choice, "Every project" in the
Activity part when the address names the other project, more than five
entries, and the same two seats in the table (AC-3, AC-4, AC-8).

`droost-cockpit/tests/NavTest.php`, `VaultTest.php`, `TodoTest.php`,
`WrittenPageTest.php`: the lists of the bar's names lose Activity (AC-9).

`droost-cockpit/tests/PeopleTest.php`, `MembersTest.php`,
`LoginLinkTest.php`, `ConnectorTest.php`, `RemovingTest.php`,
`TodoTest.php`, `WrittenPageTest.php`, `VaultTest.php`: every request of
`/activity…` becomes the same request of `/agents…`, and what each test
reads from the log is not changed. These tests hold today what each person
sees in each log (who was let in, whose password, what was removed, in
which project, and what a person of another project does not see), so
their passing unchanged is the proof of AC-3. `RemovingTest.php` also
reads the new words of the messages and of the page that asks (AC-15),
and a search of the templates and controllers for "the Activity page" and
"under Activity" finds nothing.

By hand in a browser, in a pane 640 pixels wide and at full width: the
Agents page with the Activity part under the table; a tab and the choice
of project each land on the part and not at the top of the page; the tabs
read as tabs inside the page's body; `/activity?log=removed` typed into
the address bar lands on the Removed log.

## Documentation

- `README.md`: in "The pages" the Activity row goes and the Agents row says the page holds the four logs below the agents, with what each log is; the three sentences that say "the Activity page's People log" say where that log is now; the paragraph on the parts of a page that change still names the activity
- `docs/design.md`: a dated entry on why Activity is part of the Agents page, why its address is the Agents page's with `log` and `project`, why `/activity` leads there for good, and that who sees what did not change; the list of the cockpit's own links in "Links across the top" loses Activity; the sentences that say "tab of Activity" and "The Activity page's logs" say where the logs are
- `docs/extending.md`: the sentence on which icons the cockpit's own entries use loses `activity`

## Realized

### Why

- The Activity part is one template of its own
  (`templates/agent/_activity.html.twig`), which the Agents page includes
  after the table or after the words that say there is no seat. The log's
  markup was moved into it as it was, so a log reads as it did.
- The id `activity` is the whole part's (the heading, whose log it is, the
  tabs, the choice of project and the log), since `#activity` in an address
  must land above the tabs. The part that updates itself is the log's card
  inside it, `activity-log`: had the whole part been swapped every 20
  seconds, a person with the choice of project open would lose it. So the
  parts of `/agents` that update are `agents` and `activity-log`.
- Neither part names an address to ask again (`data-refresh-url`):
  `cockpit.js`, which is not changed, asks for the page's own address, which
  holds `log` and `project`.
- A tab's link names a project only when one is chosen: the Tickets tab is
  `/agents#activity` and not `/agents?project=#activity`, which the old
  page's tabs wrote.
- `/activity` carries the `project` as it was asked, whoever asks: whether
  it is one of theirs is the Agents page's to say, by the rule it already
  has. `ActivityController` keeps its name and its route's name
  (`cockpit_activity`) and holds nothing else.
- No style was added. The part uses `stack`, `section-title`, `muted`,
  `tabs` and `form--inline`, which `cockpit.css` has; the page already
  leaves room under the bars for a part named in the address
  (`scroll-padding-top`).
- The owner accepted every recommendation of the plan: the new words of the
  removal messages, the choice of project narrowing the logs only,
  `/activity` answering 301 for good, and the page's length.

### What

- `src/Controller/AgentController.php`: `index` reads `log` and `project`
  as the Activity page did and gives the template the seats and the log.
  The words of what a seat's removal leaves.
- `src/Controller/ActivityController.php`: answers 301 to the Agents page
  at `#activity`, with a `log` the page has and the `project` asked.
- `templates/agent/_activity.html.twig` (new), included by
  `templates/agent/index.html.twig`; `templates/activity/index.html.twig`
  is removed.
- `src/Web/CoreNav.php`: the bar's Activity link is removed.
- `templates/panel/activity.html.twig`: "All activity" links to
  `/agents#activity`.
- `TicketController`, `SpecController`, `TodoController`, `PageController`
  and `templates/remove/ask.html.twig`: the words that say where the
  Removed log is.
- Tests: `PagesTest::testActivityIsBelowTheAgents` and
  `RemovingTest::testRemovalSaysWhereTheRemovedLogIs` are new;
  `ReachTest` asks the old address for 301 and the Agents page with each
  log, and checks the table of agents and the other project's words at six
  addresses; the tests that read a log ask `/agents` where they asked
  `/activity`; the lists and counts of the bar's links are one shorter.
  `MembersTest` reads `#activity .empty` where it read `.empty`, since a
  person shown no seat now has two such notes on the page.
- `README.md`, `docs/design.md`, `docs/extending.md`.

### How to check it

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit tests/PagesTest.php tests/ReachTest.php tests/RemovingTest.php'`.
- Signed in, open `/agents`: the table, then Activity with four tabs. Choose
  Removed, then a project: the address is
  `/agents?log=removed&project=<slug>#activity`. Open
  `/activity?log=removed`: it leads to `/agents?log=removed#activity`. The
  bar has no Activity link, and the Dashboard's "All activity" leads to
  `/agents#activity`.

### Not checked by hand

This run was built in a git worktree, which the development site does not
serve, so no page of it was opened in a browser. The test plan's four
checks by hand were not made and are left for after the merge, in a pane
640 pixels wide and at full width:

- how the Agents page looks with the Activity part under the table;
- that a tab and the choice of project each land on the part and not at
  the top of the page;
- that the tabs read as tabs inside the page's body;
- that `/activity?log=removed` typed into the address bar lands on the
  Removed log.

Also only a browser shows that each part, when it updates itself, keeps the
log and the project of the address (AC-12): the tests prove what the page
gives the script (two parts, their seconds and topics, no other address to
ask), and the script is not changed.
