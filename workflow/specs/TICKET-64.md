# TICKET-64: To-do is a list a seat keeps for the people: things a person must do or decide, and reminders with a time, that a seat writes and a person crosses off

## Summary

The cockpit gets a to-do list for the people. A to-do is something a person
must do or decide, or a reminder with a time. A seat writes it down, and a
person crosses it off. It is for one project or, with no project, for every
project, as a scratchpad is. Nothing in it belongs to one company or one
tracker.

What is built:

- **A table, `todos`**, by a migration, and an entity `Todo`: the project
  or none, a title (one line, at most 200 characters), a description
  (Markdown, at most 20,000 characters, may be empty), when it is due (UTC,
  may be empty), its tags (at most 10, each one line of at most 40
  characters), who wrote it (`author`) and whether that was a person
  (`by_person`), when it was written and last edited, when and by whom it
  was crossed off (`done_at`, `done_by`, both empty while it is open), and
  when and by whom it was removed.
- **The rules, in `Domain\Todos`**: add, edit, cross off, put back, list,
  read one, remove. Reach is the scratchpads': a person or a seat reaches
  the to-dos of the projects they may use and those of every project, and
  another project's is answered as one that is not there.
- **Crossing off and putting back are a person's**: a person on the page,
  or a manager's seat, which is a person's desktop app acting on their
  word. An agent's seat is refused, in words that say a person crosses it
  off. Crossing off one that is crossed off changes nothing.
- **A time due** is given as an ISO 8601 date and time (with no offset it
  is UTC), as a date alone, or as a number and `m`, `h` or `d` for minutes,
  hours or days from now. The cockpit has no time zone of its own to
  configure: it keeps and shows every time in UTC. So **a date alone is
  09:00 UTC that day.**
- **Removing** follows the scratchpads: a person's only, after a page that
  asks once more; the to-do is hidden and kept, and the removal is a line
  in the Removed log. No seat removes one.
- **Pages** under `/todo`, with `To-do` in the cockpit's bar of links after
  Scratchpad: the list (open, then crossed off in the last seven days, with
  a link that shows all), New, Edit and Remove forms, and a button on each
  row that crosses it off or puts it back. Every form has a CSRF token.
- **A dashboard panel** with the open to-dos that are overdue or due
  within 24 hours, and a link to `/todo`. It is there only when there is
  one to show.
- **Five MCP tools**: `todo_list`, `todo_add` and `todo_edit` for every
  seat; `todo_done` and `todo_reopen` for a manager's seat only.
- **`Mcp\Tool` takes one more argument, optional**: the words an agent's
  seat is told when it calls that manager's tool. With none, the words are
  those every manager's tool has today, which speak of tickets. The two
  to-do tools give the rule's own refusal, so the tool and the rule say one
  thing.

Left out, by name:

- **Reminders that pop up or are sent by mail.** A to-do that is due is
  marked on the page, on the dashboard and in `todo_list`'s answer; nothing
  is sent to anyone.
- **To-dos that come round again.** A to-do is due once.
- **Handing a to-do to one person.** It is for everyone who reaches its
  project.
- **Moving a to-do** to another project. Its project is set when it is
  written.
- **No event for extensions** when a to-do is written, edited or crossed
  off, and the pages' stream does not tell of one. The `Removed` event is
  sent for a removal, as for any other.
- **Search.** `knowledge_search` does not find to-dos.
- **The version** is not raised: that is the owner's.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Is there a to-do list in the cockpit already? | nothing | `none: todo_list`, `none: cockpit_todo` |
| What is the nearest thing, to model it on? | Scratchpads: a domain service that takes the actor, an entity, a controller, pages, tools, removal | `droost-cockpit/src/Domain/Scratchpads.php::public function write(`, `droost-cockpit/src/Controller/ScratchpadController.php::#[Route('/scratchpad')]` |
| How does a rule refuse? | a `CockpitError` with one line and a status: 400 not well formed, 403 may not, 404 not there | `droost-cockpit/src/CockpitError.php::public static function forbidden` |
| How is a manager's seat told from an agent's? | by its role; a manager's is a person's desktop app | `droost-cockpit/src/Entity/Seat.php::public function isManager(): bool`, `droost-cockpit/src/Entity/Seat.php::A manager is a person's desktop app` |
| How is a person told from a seat? | `isPerson()` on the actor | `droost-cockpit/src/Domain/ActorInterface.php::public function isPerson(): bool;` |
| How is a manager-only tool declared? | `'manager' => TRUE` in the catalog; `Tools::has()` keeps it from an agent's seat | `droost-cockpit/src/Mcp/Tools.php::public function has(string $name, Seat $seat): bool` |
| What is an agent's seat told when it calls a manager's tool by name? | one line for every such tool, which speaks of tickets | `droost-cockpit/src/Mcp/Tools.php::A ticket moves on its run` |
| Can a tool say its own words for that? | no: `Tool` has no such argument | `droost-cockpit/src/Mcp/Tool.php::public readonly bool $manager,` |
| Does the cockpit have a time zone to configure? | no: the kernel sets UTC, and times are written and shown in UTC | `droost-cockpit/src/Kernel.php::date_default_timezone_set('UTC');`, `droost-cockpit/src/Support/Time.php::The cockpit's times: UTC`, `none: COCKPIT_TIMEZONE` |
| Is there a clock a test can set? | no: `Time::now()` reads the system's; a rule that depends on now takes the moment as an argument | `droost-cockpit/src/Support/Time.php::public static function now(): \DateTimeImmutable` |
| How is a list of strings kept in a column? | JSON as text | `droost-cockpit/src/Doctrine/JsonTextType.php::JSON kept as text.` |
| How is authorship recorded on a scratchpad? | the actor's name, and whether it was a person | `droost-cockpit/src/Entity/Scratchpad.php::public bool $byPerson` |
| How is a thing removed? | a person's only; hidden and kept; a line in the Removed log by `Removals::record()` | `droost-cockpit/src/Domain/Removals.php::public static function byPerson`, `droost-cockpit/src/Domain/Scratchpads.php::$this->removals->record(Removal::SCRATCHPAD` |
| Does a removal's kind fit `todo`? | the column is 16 characters, and the kinds are a list | `droost-cockpit/src/Entity/Removal.php::#[ORM\Column(length: 16)]`, `droost-cockpit/src/Entity/Removal.php::self::SCRATCHPAD,` |
| How does reach across projects work for a list? | `Members::ids()` for the projects an actor may use; `mayUse()` for one | `droost-cockpit/src/Domain/Members.php::public function ids(ActorInterface $by): array` |
| Where are the cockpit's links? | `CoreNav`, Scratchpad at 40 | `droost-cockpit/src/Web/CoreNav.php::yield new NavItem('Scratchpad', 'cockpit_scratchpad', [], 'scratchpad', '', 40, NULL, 'cockpit_scratchpad');` |
| How is Markdown shown? | the `md` filter, with HTML in it escaped | `droost-cockpit/src/Twig/CockpitExtension.php::'html_input' => 'escape'` |
| How does a form refuse one not sent from its page? | `fromOurForm()` | `droost-cockpit/src/Controller/WebController.php::protected function fromOurForm` |
| Has the dashboard a clean place for it? | yes: every panel is a class that implements one interface and may show nothing | `droost-cockpit/src/Extension/DashboardPanelInterface.php::The panel's HTML, or NULL when it has nothing to show now.`, `droost-cockpit/src/Web/Panel/QuestionsPanel.php::final class QuestionsPanel implements DashboardPanelInterface` |
| Where are the tools registered? | `CoreTools::catalog()` | `droost-cockpit/src/Mcp/CoreTools.php::$tools['scratchpad_list'] = [` |
| Which tests name the tools? | `McpTest` lists the manager's and the ones that read; `KernelTest` counts them | `droost-cockpit/tests/McpTest.php::'ticket_move',`, `droost-cockpit/tests/KernelTest.php::self::assertCount(45,` |
| Does a test hold that no tool removes? | yes, by the tools' names | `droost-cockpit/tests/McpTest.php::testNoToolRemovesAnything` |
| Must a new page be asked in the reach test? | yes: a route it does not ask fails by name | `droost-cockpit/tests/ReachTest.php::add it there` |
| Does a test list the cockpit's bar of links? | yes, in order | `droost-cockpit/tests/PagesTest.php::'Scratchpad',` |
| Which documents name the pages, the tools and the services? | the README's drawing and two tables, and the services table for extensions | `README.md::44 tools, 5 prompts`, `README.md::## The MCP tools`, `docs/extending.md::Scratchpads::remove()` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The migrations make a table `todos` with the columns `id`, `project_id`, `title`, `description`, `due_at`, `tags`, `author`, `by_person`, `created_at`, `updated_at`, `done_at`, `done_by`, `removed_at`, `removed_by`; a to-do added through `Todos::add()` is a row of it, open (`done_at` and `done_by` empty), with the writer's name as `author`, whether the writer is a person, its project or none, its title on one line, and its tags as a list | `droost-cockpit/tests/TodoTest.php::testAddedTodoIsOpenRowByItsWriter` |
| AC-2 | An add or an edit is refused with a `CockpitError` of status 400, in plain words that end by saying nothing was saved, and nothing is kept, when the title is empty, the title is over 200 characters, the description is over 20,000 characters, there are more than 10 tags, a tag is over 40 characters or holds a comma, or the title, the description or a tag is not valid UTF-8; an add into a project that is not there, or that the writer may not use, is refused with status 404 in words that say nothing was saved | `droost-cockpit/tests/TodoTest.php::testEmptyTooLongTooManyOrNotUtf8IsRefused` |
| AC-3 | An edit changes the title, the description, the time due and the tags that are given and records when; one left out stays as it was; an empty time due clears it, and an empty list of tags clears them; who wrote the to-do and when stay, and so does whether and when it was crossed off | `droost-cockpit/tests/TodoTest.php::testEditChangesWhatIsGivenAndKeepsTheRest` |
| AC-4 | A time due is read from an ISO 8601 date and time, which is UTC when it names no offset and is kept as UTC when it names one; from a date alone, which is 09:00 UTC that day; or from a whole number followed by `m`, `h` or `d`, which is that many minutes, hours or days after now. Anything else, a date that does not exist among them, is refused with status 400 in words that name the three forms and say nothing was saved, and nothing is kept | `droost-cockpit/tests/TodoTest.php::testTimeDueIsReadInThreeForms` |
| AC-5 | A person, and a manager's seat, cross a to-do off: `done_at` is the time and `done_by` their name. Crossing off one that is crossed off changes nothing and keeps the first time and name. Putting one back empties both, and putting back an open one changes nothing. An agent's seat that asks either of the rule is refused with status 403 in words that say crossing off is a person's and nothing was saved, and the row is as it was | `droost-cockpit/tests/TodoTest.php::testPersonAndManagerCrossOffAndAgentIsRefused` |
| AC-6 | `Todos::listing()` answers the open to-dos with those that have a time due first, soonest first, then the undated, each by id; the crossed off ones newest crossed off first, only those crossed off in the seven days before the moment asked about unless all are asked for; and `older`, how many crossed off ones were left out. It keeps to one project's and those of every project when a project is named, to those with a tag when a tag is named (whatever its case), and, when a number of minutes is given, to the open ones due at or before the moment plus that many minutes. Each to-do says `overdue`: it is open and its time due is before the moment. None that was removed is listed | `droost-cockpit/tests/TodoTest.php::testListIsOrderedWindowedAndFiltered` |
| AC-7 | A person or a seat lists, reads and edits the to-dos of the projects they may use and those of no project; one of a project they may not use is not listed, and reading, editing, crossing off, putting back or removing it is refused with status 404 in the words for one that is not there; a removed project's to-dos are there for nobody | `droost-cockpit/tests/TodoTest.php::testTodoIsReachedByItsProjectAndNoOther`, `droost-cockpit/tests/ReachTest.php::$ask('cockpit_todo_edit', 'GET', $todo);` |
| AC-8 | A person removes a to-do they reach: it leaves the list, the pages and the tools' answers, its row stays, and the Removed log has a line of kind `todo` with its id, title, project, the person and the reason; a seat that reaches the rule is refused with `Removals::A_PERSONS` and nothing changes | `droost-cockpit/tests/TodoTest.php::testPersonRemovesTodoAndSeatIsRefused`, `droost-cockpit/tests/RemovingTest.php::'a to-do' => fn () => $this->cockpit->todos->remove(1, $seat),` |
| AC-9 | The cockpit's bar of links has `To-do` after Scratchpad, and it is marked the current link on every to-do page | `droost-cockpit/tests/TodoTest.php::testTodoIsInTheBarAndMarkedOnItsPages`, `droost-cockpit/tests/PagesTest.php::'To-do',` |
| AC-10 | `/todo` lists the open to-dos the person reaches in the order of AC-6: each with its title, its description as Markdown with any HTML in it shown as text, its time due with the overdue ones marked, its tags, its project or "every project", and who wrote it; then those crossed off in the last seven days with who crossed each off; and, when older ones were left out, a line that says how many with a link to `/todo?all=1`, which shows them all. With none it says so and still offers New | `droost-cockpit/tests/TodoTest.php::testPageListsOpenThenCrossedOff` |
| AC-11 | Each open to-do on `/todo` has a button that crosses it off as the person signed in, and each crossed off one a button that puts it back; each is a POST with a CSRF token and goes back to `/todo` | `droost-cockpit/tests/TodoTest.php::testPersonCrossesOffAndPutsBack` |
| AC-12 | The New form saves a to-do as the person signed in, for the project they chose among theirs or for every project, with its tags typed as words between commas and its time due in any form of AC-4, and goes to `/todo`; a refusal shows the form again with what was typed and the rule's line, and saves nothing | `droost-cockpit/tests/TodoTest.php::testPersonAddsTodo` |
| AC-13 | The Edit form holds the to-do as it is, saves what was changed, and clears the time due when its box is emptied; a refusal shows the form again with what was typed and the rule's line, and saves nothing | `droost-cockpit/tests/TodoTest.php::testPersonEditsTodo` |
| AC-14 | A to-do that is not there is a 404 on its Edit page, its Remove page, and its cross off and put back addresses; a New, Edit, Remove, cross off or put back form sent without its page's token is refused with status 403 and changes nothing; every to-do page sends a person who is not signed in to `/login` | `droost-cockpit/tests/TodoTest.php::testFormsNeedTheirTokenAndPagesNeedPerson` |
| AC-15 | The dashboard has a panel with the open to-dos the person reaches that are overdue or due within 24 hours, soonest first, the overdue ones marked, and a link to `/todo`; when there is none the panel is not on the dashboard | `droost-cockpit/tests/TodoTest.php::testDashboardShowsWhatIsDueSoon` |
| AC-16 | Every seat has `todo_list`, `todo_add` and `todo_edit`, and `todo_list` says it only reads; a manager's seat also has `todo_done` and `todo_reopen`, and an agent's seat is not shown those. `todo_list` takes `project`, `tag`, `all` and `due_within` and answers `open`, `done` and `older`, each to-do with `id`, `project`, `title`, `description`, `due_at`, `overdue`, `tags`, `author`, `by_person`, `created_at`, `updated_at`, `done`, `done_at` and `done_by`; `todo_add` needs `title` and takes `description`, `due`, `tags` and `project`; `todo_edit` needs `id` and takes `title`, `description`, `due` and `tags`, and an empty `due` clears the time; `todo_done` and `todo_reopen` take `id` | `droost-cockpit/tests/TodoTest.php::testEachSeatHasItsTodoTools`, `droost-cockpit/tests/McpTest.php::'todo_reopen',` |
| AC-17 | Through the tools the refusals of AC-2, AC-4 and AC-7 come back as the tool's answer, in the rule's own words, and nothing changes; an agent's seat that calls `todo_done` or `todo_reopen` by name is refused in the rule's own words of AC-5; a manager's tool that gives no words of its own still refuses an agent's seat in the words it had; no tool removes a to-do | `droost-cockpit/tests/TodoTest.php::testToolsRefuseAsTheRulesDo`, `droost-cockpit/tests/McpTest.php::The words every manager's tool has that gives none of its own.` |

## Test plan

`droost-cockpit/tests/TodoTest.php`, new, over the test database:

- the rules through `Cockpit::$todos`: AC-1 to AC-8, each refusal by its
  status and its words, and "nothing changed" by `everything()`; the order,
  the seven days, `older`, overdue and each form of a time due with a
  moment passed in, so no test waits on the clock;
- the pages through the test browser, signed in as a member: AC-9 to
  AC-15;
- the tools through `Server::handle()`: AC-16 and AC-17.

`droost-cockpit/tests/ReachTest.php`: the six routes are added to `asks()`,
with a to-do of the second project in `Demo::second()` (AC-7, AC-14).
`PagesTest`: the bar's links (AC-9) and the pages in `testEveryPageAnswers`,
with a to-do in `Demo::fill()`. `McpTest`: `todo_list` joins the tools that
read, and `todo_done` and `todo_reopen` the manager's; its test of a
refusal holds the words a manager's tool had (AC-17). `RemovingTest`: the
to-do joins the things that take two requests to remove and that a seat is
refused. `KernelTest`: the count of tools.

Each rule is taken out once, to see a test fail.

By hand: `/todo` and the dashboard in the running cockpit, for how they
look. No criterion rests on it.

## Documentation

- `README.md`: a To-do row in "The pages"; a To-dos row in the tools table
  and what the tools do; the drawing's count of tools and what MySQL
  holds; the Dashboard and Activity rows; what each seat may do; "What is
  not built" says reminders that pop up or are mailed and to-dos that come
  round again are not built.
- `docs/design.md`: a dated decision: why crossing off is a person's, how a
  date alone is read, and what was turned down.
- `docs/extending.md`: `Todos` in the table of services, `Todos::remove()`
  among those that refuse an actor that is not a person, the `Removed`
  event's kinds, and the argument `Tool` gained.

## Realized

**Why it was built this way.** The decisions are in `docs/design.md`, "A
to-do list a seat writes and a person crosses off". What the diff does not
show:

- The clock is an argument. `Time::now()` reads the system's and nothing
  in the cockpit can set it, so `add()`, `edit()`, `done()`, `reopen()`,
  `get()` and `listing()` take the moment last, `NULL` for now. The pages
  and the tools never pass it; the tests do.
- A date alone is 09:00 UTC, and so is every time that names no offset:
  the kernel sets UTC and the cockpit has no time zone to configure.
- `Mcp\Tool` gained `refusal`, optional and last, and `Tools::call()`
  gives it to an agent's seat that calls that manager's tool. Without it
  `todo_done` would have answered an agent's seat in words about tickets
  and runs. No other tool gives one, and `McpTest` now holds the old line
  whole.
- A tag with a comma is refused. The plan's list of refusals did not have
  it; the form takes tags as words between commas, and would have split
  such a tag at the next edit.
- "No to-do" says "Nothing was saved." when the actor asked to change it
  (`entity($id, $by, TRUE)`) and not when they asked to read it, which is
  what a page's 404 shows.
- An agent's seat is told crossing off is a person's before it is told
  whether there is such a to-do: the refusal does not depend on reach.
- Crossing off and putting back do not move `updated_at`.
- The list's `p.removedAt IS NULL` cannot be seen to bite: `Members::ids()`
  already leaves a removed project out, so no test fails with it gone. It
  stays, as the scratchpads' has it. `entity()`'s own check of a removed
  project does bite.
- The page was first six columns wide; in a narrow pane the title had no
  room. The project and the writer went under the title, on one line.
- The Removed log prints the kind `todo` as "to-do".
- `KernelTest` counted 45 tools and counts 50; the README's drawing said
  44 and says 49.

**What was built, and where.**

- `droost-cockpit/src/Entity/Todo.php` and
  `droost-cockpit/migrations/Version20261217023246.php`: the table `todos`
  (`id`, `project_id`, `title` 200, `description` MEDIUMTEXT, `due_at`,
  `tags` JSON as text, `author` 190, `by_person`, `created_at`,
  `updated_at`, `done_at`, `done_by` 190, `removed_at`, `removed_by` 190;
  an index on `done_at`).
- `droost-cockpit/src/Domain/Todos.php`: `add()`, `edit()`, `done()`,
  `reopen()`, `remove()`, `get()`, `entity()`, `listing()`, and the static
  `shape()` and `due()`; on `Cockpit::$todos`. `Removal::TODO`.
- `droost-cockpit/src/Controller/TodoController.php` and
  `droost-cockpit/templates/todo/`: `cockpit_todos` (`GET /todo`, `?all=1`),
  `cockpit_todo_new` (`/todo/new`), `cockpit_todo_edit`
  (`/todo/{id}/edit`), `cockpit_todo_done` (`POST /todo/{id}/done`),
  `cockpit_todo_reopen` (`POST /todo/{id}/reopen`) and
  `cockpit_todo_remove` (`/todo/{id}/remove`). The tokens are `todo` (New
  and Edit), `todo_done`, `todo_reopen` and `remove`.
- `droost-cockpit/src/Web/Panel/TodosPanel.php` and
  `templates/panel/todos.html.twig`: the dashboard's panel, `todos`.
- `droost-cockpit/src/Web/CoreNav.php` and `templates/_icons.html.twig`:
  the link and its icon. `public/cockpit.css`: five rules for the list.
- `droost-cockpit/src/Mcp/CoreTools.php`: `todo_list`, `todo_add`,
  `todo_edit`, `todo_done`, `todo_reopen`. `Mcp/Tool.php` and
  `Mcp/Tools.php`: `refusal`.
- `droost-cockpit/tests/TodoTest.php`, 17 tests; the to-do's routes,
  links, tools and removal added to `ReachTest`, `PagesTest`, `McpTest`,
  `RemovingTest` and `KernelTest`, and a to-do in each of the demo's two
  projects (`tests/Support/Demo.php`).

**How to check it.**

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit tests/TodoTest.php'`,
  or `workflow/bin/workflow ci` for every gate.
- Fifty rules were taken out, one at a time (each length, UTF-8, the
  empty title, the tags' count, length and comma, who crosses off, the
  first time kept, each edge of the seven days and of what is due, overdue,
  reach of one and of the list, what was removed, the date alone's hour,
  the date that does not exist, the offset, the order, each token, the
  escaping, the panel, the link, the manager's tools and their words), and
  `TodoTest` failed for 48. The two it did not fail for change nothing a
  person or a seat can reach: the list's second guard against a removed
  project, above, and a made-up change to putting back an open one that
  wrote nothing.
- In a browser: bring the schema up if the cockpit was running before
  (`ddev exec 'cd droost-cockpit && bin/cockpit cockpit:migrate'` here),
  sign in, open **To-do**, choose New, write one due `1h`, and see it on
  the dashboard; cross it off, put it back, edit it, remove it. The list,
  the list of all, the New, Edit and Remove pages and the dashboard were
  looked at on 2026-12-16 by Claude as the cockpit rendered them in its
  test environment (a person signed in by the test client), served by a
  stand-in server on 127.0.0.1 with the cockpit's stylesheet. They were
  not opened in a signed-in session of the running cockpit, which needs
  the demo password typed.
- A seat: `todo_add` with `due: "2h"`, then `todo_list` with
  `due_within: 180`; from an agent's seat `todo_done` is refused and says
  crossing off is a person's; from a manager's seat it crosses it off.
