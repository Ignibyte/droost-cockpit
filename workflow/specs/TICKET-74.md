# TICKET-74: Jira as a ticket source the cockpit reads itself: a module a project turns on, off by default

## Summary

The owner said on 2026-12-17: "I feel like even the jira should go in core
and we still have the modules and ability to turn on and off". Today a tool
outside the cockpit copies a Jira ticket in through `ticket:import` and
posts the run's events. This makes reading Jira the cockpit's own, switched
on project by project, and off until someone switches it on.

**The switch is the project's, and the environment's first.** An *account*
is three lines of the cockpit's environment that share a name:
`COCKPIT_JIRA_<NAME>_SITE` (the site's address), `COCKPIT_JIRA_<NAME>_USER`
and `COCKPIT_JIRA_<NAME>_TOKEN`. Whoever runs the cockpit writes them, in
the real environment or in the uncommitted `.env.local`. A project is set
to read Jira by naming an account and the Jira project's key: an admin on
the project's page, or the operator with `cockpit project:jira`. So the
project's setting holds two short words and no secret, and there is no
cockpit-wide `COCKPIT_JIRA` line beside it: a cockpit whose environment
names no account cannot have a project that reads Jira, which is the same
switch with one line fewer.

**Why the site is the environment's and not a field.** The site is tied to
the user and the token that are sent to it. Were it a field on a page, an
admin's account, or a seat acting for one, could point a stored token at a
host of its own choosing. Named in the environment, the token goes only to
the host the operator wrote beside it. The address must be `https://` and a
host and nothing more, redirects are not followed, and the request is made
through Symfony's `NoPrivateNetworkHttpClient`, as an app's client document
already is: a name that leads to a private or loopback address is refused
whatever the operator wrote. A Jira on an internal address is therefore not
read; that is left out, with Jira Data Center, whose API differs.

**What is read, and when.** Jira Cloud's REST API, version 3, with GET
only: the search endpoint for a project's tickets, and the issue endpoint
for tickets named by key. `cockpit jira:read [<project>] [KEY…]` does it,
for an operator or a timer; a manager's tool, `jira_read`, and a button on
the project's tickets page read now. There is no daemon. The first read of
a project asks for every ticket; a later one asks only for what Jira says
was updated since the last read, unless `--all`. A ticket keeps its own
key, so the Jira project's key must be the project's ticket prefix. Its
summary is the title, its description is turned from Jira's document format
into the Markdown `ticket:import` gives, its issue type is its type.

**State.** Jira's status category gives the state: `new` is backlog,
`indeterminate` is in progress, `done` is done. The cockpit's `ready` and
`review` are its own: Jira has no word for "a person said build it" nor for
"the run's gates passed". So a read sets the state when the ticket is new
to the cockpit and when Jira's category has changed since the last read,
and otherwise leaves it: a manager's `ready` and a run's `in_progress` and
`review` stand until Jira moves. A run on a ticket read from Jira is
untouched: its events attach by the key, and it moves its ticket as today.

**Jira is the truth.** The cockpit never writes to Jira. A ticket read
from Jira is not edited here: `ticket_update` and the edit page are refused
with a line that says so, and so is filing a ticket in such a project,
which would take a number Jira may give out later. A manager still moves it
between backlog, ready, in progress and review; into done and out of done
are refused, since Jira says when a ticket is done. Comments, the seat that
holds it, its place in the queue, its spec and its diff are the cockpit's
own and work as before.

**When Jira fails.** Nothing is changed, the project keeps what was read,
and its tickets page says that Jira could not be read, why in the cockpit's
own words, and when it was last read. The words never come from the HTTP
client's error, which can carry the request.

**Turned off again.** The tickets stay, and are ordinary tickets again:
editable, with nothing of Jira said. `ticket:import` and
`/work-items/v1/events` are not touched for a project that does not read
Jira.

Left out: writing anything to Jira; Jira Data Center and a Jira on a
private address; comments, attachments, links, sprints, priorities and
assignees from Jira; one cockpit project reading several Jira projects, or
a Jira project whose key is not capitals and digits; a setting on a page
for the site, the user or the token; a tool that sets a project's account;
reading on a schedule of the cockpit's own; a line in `cockpit_check` when
a read fails.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| how does a ticket from elsewhere come in today? | `ticket:import` reads Markdown files and files each with its number | `droost-cockpit/src/Cli/TicketImport.php::$this->tickets->import($project->id, $ticket['number'], $ticket['title']` |
| what is such a ticket's key? | the project's ticket prefix and the number, so a Jira key fits when the prefix is the Jira project's key | `droost-cockpit/src/Domain/Tickets.php::$key = $project->ticketPrefix . '-' . $number;` |
| is there a way to bring a ticket up to a truth kept elsewhere? | `bringUpToDate`, for files: state set as it is, logged as `import` | `droost-cockpit/src/Domain/Tickets.php::public function bringUpToDate(` |
| how does a run move its ticket? | `moveByRun`, by the event's key, through the table of moves | `droost-cockpit/src/Domain/Runs.php::$this->tickets->moveByRun($project->id, $ticket, 'in_progress', $seat` |
| which moves are there out of review? | done and in progress | `droost-cockpit/src/Domain/Tickets.php::'review' => ['done', 'in_progress'],` |
| where can a ticket be filed besides the page and the tool? | `POST /work-items/v1/items` | `droost-cockpit/src/Controller/Api/WorkItemsController.php::$item = $this->cockpit->tickets->create($project,` |
| does the cockpit ask anything outward already, and how is an internal address kept out? | one request, an app's client document, through `NoPrivateNetworkHttpClient` | `droost-cockpit/config/services.yaml::class: Symfony\Component\HttpClient\NoPrivateNetworkHttpClient` |
| how do tests stand in for the network? | the HTTP client's answers come from a class of the tests | `droost-cockpit/config/packages/framework.yaml::mock_response_factory: Droost\Cockpit\Tests\Support\ClientDocuments` |
| is an HTTP client installed? | yes | `droost-cockpit/composer.json::"symfony/http-client": "7.4.*"` |
| how are the modules so far switched? | a line of the environment for the whole cockpit, bound to a service | `droost-cockpit/src/Domain/Research.php::private readonly bool $researchOn` |
| how do a module's tools go when it is off? | its provider gives none | `droost-cockpit/src/Mcp/PageTools.php::if (!$c->pages->on()) {` |
| what does the action check do with a tool that is switched off? | it is said to be off and does not fail | `droost-cockpit/src/Web/Actions.php::private const SWITCHED = [` |
| where is the inventory of actions pinned? | a constant of the test | `droost-cockpit/tests/ActionsTest.php::private const INVENTORY = [` |
| where are the tools counted? | 60 with the stand-in extension's one | `droost-cockpit/tests/KernelTest.php::self::assertCount(60,` |
| how is an admin's action on a project's page kept to admins? | the project first, then the role | `droost-cockpit/src/Controller/ProjectController.php::$this->denyAccessUnlessGranted('ROLE_ADMIN');` |
| is Markdown drawn safely? | HTML in it is escaped and unsafe links are not drawn | `droost-cockpit/src/Twig/CockpitExtension.php::'html_input' => 'escape',` |
| where may a secret line of the environment live? | `.env.local`, which git ignores; `.env` says to keep none | `droost-cockpit/.gitignore::/.env.local` |
| what is a project's ticket prefix? | capitals and digits, `TICKET` unless said | `droost-cockpit/src/Entity/Project.php::public string $ticketPrefix = 'TICKET';` |
| is anything of Jira in the cockpit already? | nothing | `none: COCKPIT_JIRA` |
| is there a tool or a command that reads it? | no | `none: jira_read` |
| does a project or a ticket say where it comes from? | no | `none: readsJira` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | With no `COCKPIT_JIRA_<NAME>_SITE`, `_USER` and `_TOKEN` lines in the cockpit's environment, no project reads Jira: the project's page, its tickets page and a ticket's page say nothing of Jira, the tool list has no `jira_read` and is as long as before, `cockpit jira:read` says that no project reads Jira and exits 0, and the stand-in for Jira is asked nothing | `droost-cockpit/tests/JiraTest.php::testNothingOfJiraWithoutAnAccount` |
| AC-2 | With an account in the environment, an admin sets a project to read Jira on the project's page by choosing the account's name and giving the Jira project's key, and the operator does with `cockpit project:jira <slug> --account=<name> --project=<KEY>`; the project's page and the command then name the account, the site's host and the Jira project, and `project_get` answers `jira` with the account's name and the Jira project's key | `droost-cockpit/tests/JiraTest.php::testAdminAndOperatorSetProjectToReadJira` |
| AC-3 | Setting a project to read Jira is refused, with a line that says why and nothing changed: for a person who is no admin; for an account the environment does not name with all three lines; for an account whose site is not `https://` and a host and nothing more (`http://`, a path, a query, a user in the address); and for a Jira project key that is not the project's ticket prefix. No form field, tool argument or command option takes a site, a user or a token | `droost-cockpit/tests/JiraTest.php::testSettingIsRefusedAndNothingTakesSecret` |
| AC-4 | `cockpit jira:read <project>` reads the Jira project's tickets from the stand-in: each is in the cockpit under its own key, its summary as its title, its issue type as its type, its description turned into Markdown (a heading, a list, a link, code and strong text read as such, and a script tag in the text is shown as text and does not run), and its state from Jira's status category: `new` backlog, `indeterminate` in_progress, `done` done. The command says how many tickets were new, changed and unchanged | `droost-cockpit/tests/JiraTest.php::testReadBringsTicketsInUnderTheirOwnKeys` |
| AC-5 | A read after the first asks Jira only for the tickets updated since the last read (`--all` asks for every ticket), and changes only what Jira changed: a ticket whose summary, description or type changed in Jira is brought up to it, and the ticket's log says so as `jira`; a ticket a manager made ready, or a run moved to in_progress or review, keeps that state while Jira's status category is the one last read; a ticket Jira now puts in its `done` category is done; a ticket a person removed in the cockpit is not brought back | `droost-cockpit/tests/JiraTest.php::testLaterReadChangesOnlyWhatJiraChanged` |
| AC-6 | `cockpit jira:read <project> <KEY>…`, the manager's tool `jira_read` and the "Read from Jira now" button on the project's tickets page each read from the stand-in and answer with what was read; `jira_read` is not among an agent's seat's tools and is refused when one calls it; a key that is not one of the project's is refused before Jira is asked | `droost-cockpit/tests/JiraTest.php::testCommandToolAndButtonRead` |
| AC-7 | Run events posted to `/work-items/v1/events` for the key of a ticket read from Jira attach to it: `run.started` moves it to in_progress, `run.completed` moves it to review, and the run is listed with that ticket | `droost-cockpit/tests/JiraTest.php::testRunEventsAttachToTicketReadFromJira` |
| AC-8 | A ticket read from Jira says so: its page says it is read from Jira, Jira's own name for its status, when it was last read, and links to it in Jira; `ticket_get` answers `source` with `jira`, the status, the address and `read_at`; and the project's tickets page says which Jira project and site its tickets are read from and when they were last read | `droost-cockpit/tests/JiraTest.php::testTicketAndTicketsPageSayTheyAreReadFromJira` |
| AC-9 | A ticket read from Jira is not edited in the cockpit: `ticket_update` given a title, type, body, priority, extra or waits_on is refused, the ticket's page has no Edit link and the edit address is refused, and nothing is changed; each refusal says the ticket is read from Jira and that Jira is the truth. Filing a ticket in a project that reads Jira is refused the same way: `ticket_create`, the New ticket page and `POST /work-items/v1/items`; and so is `cockpit ticket:import` for that project | `droost-cockpit/tests/JiraTest.php::testTicketReadFromJiraIsNotEditedHere` |
| AC-10 | For a ticket read from Jira, a manager's move into done and a move out of done are refused, by `ticket_move` and on the page, with a line that says Jira says when a ticket is done; the moves between backlog, ready, in_progress and review are made as before; and a comment, handing it to a seat, an agent's claim and release, its place in the queue and its spec work as before | `droost-cockpit/tests/JiraTest.php::testDoneIsJirasAndTheOtherMovesAreMade` |
| AC-11 | The cockpit only reads Jira: every request a read makes is a GET to `https://<the account's site>/rest/api/3/search/jql` or `/rest/api/3/issue/<KEY>`, the user and the token are in the Authorization header and nowhere in the address, and a redirect is not followed: it is a failed read | `droost-cockpit/tests/JiraTest.php::testCockpitOnlyReadsJira` |
| AC-12 | The token and the user are never shown: after reads that succeed, that Jira refuses (401), that fail with a client error whose message carries the Authorization header and the token, and that answer 500 with the token in the body, neither appears in the command's output or error, in `jira_read`'s answer, in `project_get`'s or `ticket_get`'s, on the project's page, its tickets page or a ticket's page, in what the cockpit logs, or in any row of the database; and `cockpit project:jira <slug>` prints the account's name and the site and neither the user nor the token | `droost-cockpit/tests/JiraTest.php::testUserAndTokenAreNeverShown` |
| AC-13 | When Jira cannot be reached, refuses, or answers what is not its list of tickets, the read changes no ticket; the command exits 1 with one line and the tool answers an error; and the project's tickets page says that Jira could not be read, why, when that was and when it was last read. The next read that succeeds takes the line away | `droost-cockpit/tests/JiraTest.php::testFailureChangesNothingAndThePageSaysSo` |
| AC-14 | A request to an address on a private network is not made: an account whose site leads to one fails the read with a line that says so, and the stand-in is not asked; and outside the tests the service that asks Jira is Symfony's `NoPrivateNetworkHttpClient` | `droost-cockpit/tests/JiraTest.php::testAddressOnPrivateNetworkIsNotAsked` |
| AC-15 | Turned off again (`cockpit project:jira <slug> --off`, or on the project's page by an admin), the project's tickets stay, its pages and its tools' answers say nothing of Jira, a ticket that was read from Jira is edited, moved to done and reopened as any other, a ticket can be filed, `cockpit ticket:import` works, and `cockpit jira:read <project>` says the project does not read Jira and asks the stand-in nothing | `droost-cockpit/tests/JiraTest.php::testTurnedOffAgainTheTicketsAreOrdinaryTickets` |
| AC-16 | In a project that does not read Jira, `cockpit ticket:import` and `/work-items/v1/events` do what they did: the tests that hold them pass unchanged | `droost-cockpit/tests/JiraTest.php::testProjectThatDoesNotReadJiraIsAsItWas` |
| AC-17 | The two actions the pages gain declare what else does the same, and the check passes: setting a project's Jira account names the command `project:jira`, and reading now names the tool `jira_read` and the command `jira:read`; with no account in the environment the tool is said to be turned off and the check does not fail | `droost-cockpit/tests/JiraTest.php::testNewActionsDeclareWhatElseDoesTheSame` |
| AC-18 | The README says how an account is given to the cockpit and that it is never stored or shown, how a project turns Jira on and off and who may, what is read and how often, what a ticket read from Jira refuses, and that writing to Jira is not built; `docs/design.md` says why it is built this way | `droost-cockpit/tests/JiraTest.php::testDocumentsSayHowJiraIsReadAndWhatIsNotBuilt` |

## Test plan

A new suite, `droost-cockpit/tests/JiraTest.php`, over the database as the
others are, with a stand-in for Jira's API, `Tests\Support\JiraSite`: a
callable the test configuration gives a `MockHttpClient` as the service
that asks Jira. A test puts issues in it, or tells it to refuse, to fail or
to redirect; it keeps every request's method, address and headers. No test
needs a network or a Jira site. The account's lines are set in `$_SERVER`
for a test and taken away after it, with made-up words for the user and the
token.

- AC-1, AC-15, AC-16: pages, tools and commands with no account, and after
  turning off; the existing `CliTest`, `WorkItemsApiTest` and `RunsTest`
  are not changed.
- AC-2, AC-3: the page as an admin and as a member, the command, the
  refusals.
- AC-4, AC-5, AC-6: reads over the stand-in, the Markdown of a description,
  the states, the later read's question to Jira.
- AC-7: events through the API for a key read from Jira.
- AC-8 to AC-10: the pages, the tools and the API for a ticket read from
  Jira.
- AC-11 to AC-14: what the stand-in was asked; the secret words looked for
  in every output, page, answer, log line and row; failures; a private
  address through a real `NoPrivateNetworkHttpClient` over the stand-in.
- AC-17: `ActionsTest`'s inventory, and the check with and without an
  account. `KernelTest` counts the tools as before.
- AC-18: the documents are read for what they must say.

By hand: nothing. No real Jira site is asked by anything.

## Documentation

- `README.md`: a section "Tickets from Jira" (the account's three lines and
  where they live, how a project turns it on and off and who may, what is
  read, how often and by which command, tool and button, what a ticket read
  from Jira refuses and what it still does, what happens when Jira fails);
  the Projects and Tickets rows of "The pages"; the tools table; the
  commands; "What is not built" (writing to Jira, Data Center, a private
  address)
- `docs/design.md`: the decision: why the account and its site are the
  environment's, why the switch is the project's with no cockpit-wide line,
  the state rule, and what a ticket read from Jira refuses
- `docs/extending.md`: the `Jira` service in "Read and change things"

## Realized

**Why this way.** The ticket asked for Jira as a source the cockpit reads
itself, as a module a project turns on. The cockpit has no modules, so the
switch is the project's own setting, and the cockpit-wide one is whether
its environment names an account at all: with none, nothing of Jira
exists. The account (site, user, token) is three lines of the environment,
read at each use and kept nowhere, and the project holds the account's
name and the Jira project's key. That keeps every secret out of the
database, the repository, the pages and the tools, and it makes the site
something only whoever runs the cockpit writes: no page, tool or command
names a host, so a token is sent nowhere else. Reading is one service
(`Jira`) that a command, a manager's tool and a button call; there is no
daemon, and a timer runs the command. Jira's words (title, type, text)
are Jira's and are refused here; the state is Jira's at both ends (new,
and done) and the cockpit's in the middle (ready, in progress, review),
so runs on such tickets work as before.

**What was built.**

- `droost-cockpit/migrations/Version20261219090000.php`: six columns on
  `projects` (`jira_account`, `jira_project`, `jira_set_by`,
  `jira_read_at`, `jira_failed_at`, `jira_error`) and five on `tickets`
  (`source`, `source_read_at`, `source_status`, `source_category`,
  `source_url`). No table is added, no other is changed, and no version
  number changes with it.
- `droost-cockpit/src/Domain/JiraAccounts.php`: the accounts the
  environment names, the site as the cockpit asks it (`https://` and a
  host, anything else refused without repeating it), and the one place
  the user and the token are read.
- `droost-cockpit/src/Domain/Jira.php`: `available`, `accounts`, `set`
  and `off` (an admin's or the operator's), `about`, `reading`, `read` (a
  manager's) and `line`. Every request is a GET with `max_redirects` 0;
  every failure is a line written there.
- `droost-cockpit/src/Domain/Adf.php`: Jira's document format to Markdown.
- `droost-cockpit/src/Domain/Tickets.php`: `readFromJira` (the only code
  that writes a ticket from a read), the refusals in `create`, `update`
  and `move`, `movesOf` for the page's buttons, and `source` in a
  ticket's shape. `Projects` answers `jira` in a project's shape.
  `Cli/TicketImport.php` refuses a project that reads Jira.
- `droost-cockpit/src/Command/ProjectJiraCommand.php` (`project:jira`)
  and `JiraReadCommand.php` (`jira:read`); `src/Mcp/JiraTools.php`
  (`jira_read`, a manager's, there only with an account).
- `ProjectController::jira` (`POST /p/{project}/jira`, an admin's) and
  `TicketController::jiraRead` (`POST /p/{project}/tickets/jira-read`),
  each declared for the action check; `Web/Actions.php` says `jira_read`
  is turned off when the environment names no account.
- The project's About page (the card *Tickets from Jira*), the tickets
  page (what is read, when, the failure, *Read from Jira now*) and the
  ticket's page (the source line, *Open in Jira*, the moves it has).
- `config/services.yaml`: `cockpit.jira_http`, Symfony's
  `NoPrivateNetworkHttpClient`; in the tests a `MockHttpClient` over
  `tests/Support/JiraSite.php`. `.env` has the three lines as a comment,
  with `example.atlassian.net`.
- `tests/JiraTest.php` (19 tests). Three tests that guard the whole
  cockpit were brought up to it: `ActionsTest` (the two new actions),
  `ReachTest` (the two new routes are asked for a project the person is
  not in) and `BackTest` (the files that may name an HTTP client are now
  `Connectors` and `Jira`).

**Differences from the plan.**

- `ticket_update` refuses a ticket read from Jira whole, apart from the
  spec it builds, as AC-9 says; the README says so.
- A ticket that is new from a read raises no `TicketCreated` (no person
  or seat filed it); `docs/extending.md` says so.
- Once a project is turned off, a ticket's log still says `jira` for what
  a read did, and its row keeps the marks of where it came from; they
  count only while the project reads Jira.
- The framework's developer commands that print the environment
  (`debug:dotenv`, `debug:container --env-vars`) would print an account's
  lines, as they print every line. That is outside what the cockpit
  writes, and the README says not to hold a real token where they are
  run.

**How to check.**

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit tests/JiraTest.php'`
- By hand, with an account of your own in `.env.local`:
  `cockpit project:add <slug> --prefix=<KEY>`, then
  `cockpit project:jira <slug> --account=<name> --project=<KEY>`, then
  `cockpit jira:read <slug>`, and open the project's Tickets page. This
  was not done here: no real Jira site was asked by anything.
