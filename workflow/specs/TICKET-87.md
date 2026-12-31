# TICKET-87: An extension can be for one project: its pages, links and tools are there for the projects it is turned on in

## Summary

The owner said on 2026-12-30: "we should be able to extend out the per
project extensions as well im thinking". That is all he said, and it can be
read three ways. This plan reads how extensions work today, lays the three
out, recommends one as this ticket, and asks him which he meant before
anything is built (Questions for the owner, below). The criteria are
written for the recommended one.

What is so today. An extension is PHP classes in the cockpit's
`extensions/` folder, or a bundle. The cockpit finds each class when it
starts, by what it implements, and has no word for "one extension": the
Extensions page lists classes, socket by socket. Every class is there for
every project. Each socket already hands the extension the project (a link
is handed the project looked at, a ticket's panel and a check the ticket, a
tool the seat, a page its address), so an extension can leave a project
out, but only by naming the project in its own code. Nobody can turn one
on or off for a project without editing PHP and restarting.

The three readings:

| | What it is | What there is toward it | What it costs |
|---|---|---|---|
| A | An admin turns an extension on and off for each project, on a page. Where it is off, its links, pages, panels, checks and tools are not there | each socket is handed the project; nothing keeps a choice, and nothing says which classes are one extension | one new interface for an extension to say so, one table, one rule in a domain service asked at seven places, a form on the Extensions page and three commands. No change to an extension that does not ask for it |
| B | A project's own checkout carries an extension for itself | with the ddev add-on it is already so: that cockpit holds one project, and `.ddev/droost-cockpit/extensions/` is in that project's checkout. A cockpit that holds several projects reads one folder of its own | on a cockpit of several projects, PHP from a project's checkout would run inside the cockpit, where it reaches every project's tickets and seats, and whoever can push a branch to that checkout could change it. PHP cannot keep such code to one project. It is a decision about trust before it is work, and a large one |
| C | More places in a project for an extension to plug into: a section on the project's About (soon Skills) or Settings page, a tab on a ticket | a page under `/p/<project>` with a link in the project's bar, and a panel beside a ticket, are built and tested today. There is no socket on the project's own page | one small interface for each place. But the places are being rebuilt now (TICKET-85 makes Settings, TICKET-90 turns About into Skills), so a socket built today is built on pages about to change |

Recommended, and what the criteria below are for: **A**. It is what the
owner's own cockpit lacks: it holds four projects, and a page made for one
shows in the bar of all four. B is not needed for that cockpit (one folder
serves it) and is already so under the add-on. C is small and better done
after TICKET-85 and TICKET-90 land, as a ticket of its own.

What A is. An extension says it is for projects with one class that gives
its name and its title; every class in that class's namespace is part of
it. Such an extension is off for every project until an admin turns it on,
on the Extensions page or with `cockpit extension:on`. The cockpit itself
keeps the rule: for a project it is off for, it does not ask the
extension's classes for links, panels or checks, answers its pages as not
there, and refuses its tools. An extension that does not say it is for
projects is there for every project, as today.

Left out: an extension carried by a project's checkout on a cockpit of
several projects (B); new sockets on a project's pages (C); components in
a page (TICKET-83 is not built: whether a component follows the switch is
asked below, and is built by whichever of the two tickets lands second);
filtering what a listener hears (the cockpit answers whether the extension
is on for a project, and the listener asks); a tool that turns an
extension on (it is an admin's or the operator's, as letting a person into
a project is); a link from the project's Settings page (TICKET-85 is not
built); an extension of the owner's own cockpit, which its repository
changes.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| what is an extension today? | any class under `CockpitExtension\` in the folder, a service found by what it implements | `docs/extending.md::Any PHP class under the namespace` |
| how are the classes loaded? | the whole folder is one resource of the container, read when the cockpit starts | `droost-cockpit/config/services.yaml::resource: '../extensions/'` |
| how are an extension's pages found? | its `#[Route]`s are read from the same folder | `droost-cockpit/config/routes.yaml::resource: ../extensions/` |
| what is the add-on's `extensions/` folder? | a folder in the project's `.ddev/`, mounted over the cockpit's own, for a cockpit that holds that one project | `docker-compose.droost-cockpit.yaml::./droost-cockpit/extensions:/app/extensions` |
| does installing the add-on again touch it? | no: it is the project's own and is left | `install.yaml::extensions/ is the project's own` |
| which folder does a cockpit standing alone read? | one, beside `compose.yaml`, whatever projects it holds | `compose.yaml::./extensions:/app/extensions` |
| does the cockpit read a project's checkout? | one checkout, read-only, for documents and diffs; never PHP from it | `docker-compose.droost-cockpit.yaml::${DDEV_APPROOT}:/project:ro` |
| is a link's provider handed the project? | yes: the one looked at | `droost-cockpit/src/Extension/NavProviderInterface.php::public function items(?Project $project): iterable` |
| where are the links gathered? | one loop over every provider, in the Twig extension | `droost-cockpit/src/Twig/CockpitExtension.php::foreach ($provider->items($project) as $item)` |
| is a person ever looking at no project? | only when they are in none: the first of theirs is the default | `droost-cockpit/src/Web/Workbench.php::return $mine[0] ?? NULL;` |
| is a dashboard panel drawn for one project? | no: the Dashboard hands every panel no project | `droost-cockpit/src/Controller/DashboardController.php::$html = $panel->render(NULL);` |
| is a ticket's panel handed the ticket? | yes, and the ticket has its project | `droost-cockpit/src/Controller/TicketController.php::$html = $panel->render($ticket);` |
| where are the checks before a ticket starts asked? | one loop in the queue, each handed the ticket | `droost-cockpit/src/Domain/Queue.php::foreach ($this->checks as $check)` |
| where are the health checks asked? | one loop, each handed the seat | `droost-cockpit/src/Domain/Health.php::foreach ($this->checks as $check)` |
| is a seat always bound to a project? | no: a manager's seat may be bound to none | `droost-cockpit/src/Entity/Seat.php::public ?Project $project,` |
| does the cockpit know which provider gave a tool? | no: the catalog keeps the tool by its name and forgets the provider | `droost-cockpit/src/Mcp/Tools.php::$this->catalog[$tool->name] = $tool;` |
| what decides whether a seat has a tool? | only whether it is a manager's | `droost-cockpit/src/Mcp/Tools.php::Whether a seat has a tool.` |
| how does a tool name its project? | an argument called `project`, which the cockpit resolves for the seat | `droost-cockpit/src/Cockpit.php::public function projectFor(Seat $seat, ?string $slug): int` |
| can an extension have a page under a project today? | yes: the stand-in has one, and it is tested | `droost-cockpit/tests/Extension/CalendarController.php::/p/{project}/release-calendar` |
| what does a page say of a project that is not the person's? | "No project", as of one that is not there | `droost-cockpit/src/Controller/WebController.php::No project %s.` |
| is the rule of who sees a project tested for an extension? | yes | `droost-cockpit/tests/ExtensionTest.php::testExtensionIsGivenOnlyProjectsPersonMayUse` |
| what does the Extensions page know of an extension? | each class, and whether it is the cockpit's own, by its namespace | `droost-cockpit/src/Controller/ExtensionController.php::each with whether it is the cockpit's own` |
| can an extension say it is for projects? | no | `none: ForProjectsInterface` |
| is a choice for each project kept anywhere? | no table for it | `none: project_extensions` |
| is there a command that turns one on? | no | `none: extension:on` |
| does the cockpit look at a page's controller before it runs? | no listener does | `none: kernel.controller` |
| is there a socket on a project's own page? | no | `none: ProjectPanelInterface` |
| can a class in the folder add a table of its own? | no: only a bundle | `docs/extending.md::cannot add a table: for that, make a bundle.` |
| how does an admin's action on a page say what else does it? | a command named beside the route, as letting a person in does | `droost-cockpit/src/Controller/ProjectController.php::#[Does(command: 'member:add')]` |
| what will add components? | TICKET-83, not built: an extension adds one with a folder | `workflow/tickets/open/TICKET-83-a-page-holds-components-a-named-block-in-its-markdown-is-dra.md::An extension adds a component by adding a folder` |
| is there a project Settings page? | not yet: TICKET-85 | `workflow/tickets/open/TICKET-85-a-project-has-a-settings-page-and-the-limits-are-set-there.md::A project's bar has Settings` |
| is the project's About page staying? | no: TICKET-90 makes it Skills | `workflow/tickets/open/TICKET-90-a-project-s-about-page-becomes-skills-its-claude-md-or-agent.md::The project's bar has Skills where About was` |

## Approach

- **Saying so.** `Droost\Cockpit\Extension\ForProjectsInterface`: `name()`
  (lower-case letters, digits and dashes; what a command is given) and
  `title()` (what a person reads). The classes in the namespace of the
  class that implements it, and below, are that extension. That holds for
  a folder under `extensions/` and for a bundle alike.
- **The rule.** `Droost\Cockpit\Domain\Extensions`: which extensions are
  for projects, `on($name, $project)`, `projects($name, $actor)`,
  `turnOn()` and `turnOff()` (an admin's or the operator's, refused for
  anyone else), and one method the sockets call to leave out the classes
  of an extension that is off. A table `project_extensions` keeps, for an
  extension's name and a project, whether it is on, who last changed it
  and when. No row is off.
- **The seven places.** The links (the Twig extension), the Dashboard's
  panels, a ticket's panels, the checks before a ticket starts, the health
  checks and the tools each ask the rule before they ask the class. A
  listener on the kernel's controller event answers an extension's page as
  not there before its controller runs.
- **The switch.** On the Extensions page, and `cockpit extension:on
  <name> <project>`, `extension:off` and `extension:list`.

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | An extension that has a class saying it is for projects, with a name and a title, is listed on the Extensions page under its title, marked as for projects, with each of its classes. It is off for every project until it is turned on. An extension with no such class is listed as today, and its links, pages, panels, checks and tools are there for every project as today. | `droost-cockpit/tests/ProjectExtensionTest.php::testExtensionForProjectsIsListedAndOffUntilTurnedOn`, and for the last sentence the tests there were, unchanged: `droost-cockpit/tests/ExtensionTest.php::testPagesShowWhatExtensionsAdd`, `droost-cockpit/tests/ExtensionTest.php::testProviderAddsTool`, `droost-cockpit/tests/KernelTest.php::testMcpAnswersKnownSeat` |
| AC-2 | An admin turns an extension that is for projects on for a project, and off again, on the Extensions page. The page then says, for each project, whether it is on, who last changed that and when. The choice is kept in the database: a cockpit that is started again answers as before. `cockpit extension:on <name> <project>` and `cockpit extension:off <name> <project>` do the same as the operator, and `cockpit extension:list` prints each such extension with the projects it is on for. | `droost-cockpit/tests/ProjectExtensionTest.php::testAdminTurnsItOnAndOffAndTheChoiceIsKept`, `droost-cockpit/tests/CliTest.php::testExtensionIsTurnedOnAndOffForProject` |
| AC-3 | Someone who is not an admin is shown no form to turn an extension on or off, and sees whether it is on only for the projects they may use; a request of theirs to turn one on or off is answered 403 and changes nothing. A name that no extension for projects has is refused with `No extension <name> is for projects.` followed by the names there are, and a project the cockpit does not have with `No project <project>.`; neither changes anything. | `droost-cockpit/tests/ProjectExtensionTest.php::testOnlyAnAdminTurnsItAndWhatIsNotThereIsRefused`, `droost-cockpit/tests/CliTest.php::testExtensionIsTurnedOnAndOffForProject` |
| AC-4 | While a person looks at a project the extension is on for, the links its navigation provider gives are drawn, in the project's bar and in the cockpit's. While they look at a project it is off for, none of its links is in either bar, and its provider is not asked. | `droost-cockpit/tests/ProjectExtensionTest.php::testLinksAreDrawnOnlyForProjectItIsOnFor` |
| AC-5 | A page of the extension whose address names a project answers as it did when the extension is on for that project, and answers 404 with `<Title> is off for <the project's name>.` when it is off, before the extension's controller runs. For a project the person may not use, or one that is not there, it answers 404 with `No project <project>.` whether the extension is on there or off. A page of the extension whose address names no project answers when the extension is on for at least one project the person may use, and otherwise answers 404 with `<Title> is on for none of your projects.` | `droost-cockpit/tests/ProjectExtensionTest.php::testPagesAnswerOnlyWhereItIsOn` |
| AC-6 | The extension's panel beside a ticket is drawn on a ticket of a project it is on for, and on a ticket of a project it is off for it is not drawn and not asked. Its panel on the Dashboard is drawn when the extension is on for at least one project the person may use, and otherwise is not drawn and not asked. | `droost-cockpit/tests/ProjectExtensionTest.php::testPanelsAreDrawnOnlyWhereItIsOn` |
| AC-7 | The extension's check before a ticket starts is not asked for a ticket of a project it is off for: a ticket the check would hold starts there, and the same ticket in a project it is on for is held, with the check's line on the Queue page. Its health check is not asked for a seat bound to a project it is off for, nor, when it is on for no project at all, for a seat bound to none. | `droost-cockpit/tests/ProjectExtensionTest.php::testChecksAreAskedOnlyWhereItIsOn` |
| AC-8 | A seat bound to a project the extension is on for is listed the extension's tools and may call them. A seat bound to a project it is off for is not listed them, and a call is refused with `<tool> is a tool of <Title>, which is off for the project <project>.` A seat bound to no project is listed them when the extension is on for at least one project it reaches; its call that names, in the argument `project`, a project it may use and the extension is off for is refused with the same words; its call that names a project it may not use is answered what the cockpit answers today for a project that seat may not use, whether the extension is on there or off. | `droost-cockpit/tests/ProjectExtensionTest.php::testToolsAreListedAndCalledOnlyWhereItIsOn` |
| AC-9 | The cockpit answers an extension whether it is on for a project (`Extensions::on()`) and which of an actor's projects it is on for (`Extensions::projects()`): never a project the actor may not use. A listener of the extension still hears what happens in every project, on or off. | `droost-cockpit/tests/ProjectExtensionTest.php::testCockpitAnswersWhereItIsOnAndListenerHearsAll` |
| AC-10 | A choice kept for an extension the cockpit no longer has harms nothing: the Extensions page opens and does not list it, `cockpit extension:list` does not print it, and no other page fails. | `droost-cockpit/tests/ProjectExtensionTest.php::testChoiceForExtensionThatIsGoneHarmsNothing` |
| AC-11 | When two extensions give the same name, neither is on for any project, and the Extensions page and `cockpit extension:list` name both classes and say that each needs a name of its own. | `droost-cockpit/tests/ProjectExtensionTest.php::testTwoExtensionsWithOneNameAreBothOff`, `droost-cockpit/tests/CliTest.php::testExtensionIsTurnedOnAndOffForProject` |
| AC-12 | `cockpit actions` exits 0 with the two new actions listed, each naming the command that does the same (`extension:on`, `extension:off`). No MCP tool turns an extension on or off, and the count of the cockpit's tools is what it was. | `droost-cockpit/tests/ActionsTest.php::testTurningExtensionOnOrOffNamesItsCommand`, `droost-cockpit/tests/ActionsTest.php::testCockpitsOwnActionsAreAsInventoried`, `droost-cockpit/tests/KernelTest.php::testMcpAnswersKnownSeat` |

## Test plan

- `droost-cockpit/tests/Extension/Regional/`: a stand-in extension that is
  for projects, in a namespace of its own below the stand-ins there are,
  so those stay for every project: its declaration, a navigation provider,
  a dashboard panel, a ticket panel, a check before a ticket starts, a
  health check, a tool provider, a listener, and a controller with a page
  under `/p/{project}/` and one that names no project. Each records
  whether it was asked.
- `droost-cockpit/tests/ProjectExtensionTest.php`, over the real database,
  two projects, a member of one, a member of both and an admin: one test
  for each criterion from AC-1 to AC-11. AC-2's restart is a second kernel
  over the same database. AC-10 writes a row for a name no extension has.
  AC-11 builds the rule with two declarations of one name.
- `droost-cockpit/tests/ActionsTest.php`: the two new actions, for AC-12.
  `droost-cockpit/tests/CliTest.php`: the three commands.
- The tests there are must pass unchanged, which is the proof of AC-1's
  last sentence: `ExtensionTest`, `NavTest`, `KernelTest` (the count of
  tools) and `McpTest`. The Regional stand-in is off in every one of them.
- By hand in the browser, signed in as an admin with two projects: turn
  the stand-in on for one on the Extensions page, switch between the two
  projects and see its link come and go, open its page under each.

## Documentation

- `docs/extending.md`: a new section, an extension for some projects: how
  one says so, what the cockpit then leaves out for a project it is off
  for at each socket, the two questions an extension asks
  (`Extensions::on()`, `Extensions::projects()`), that a listener asks for
  itself, and that a tool names its project in the argument `project`. A
  line under "Where an extension lives" that the add-on's folder is the
  one project's own, and that a cockpit of several projects reads one
  folder and uses the switch. A row for `Extensions` in the table of
  services.
- `README.md`: the Extensions row in "The pages" (an admin turns an
  extension on for a project there); "Extend it"; the commands, where
  `member:add` is told, gain `extension:on`, `extension:off` and
  `extension:list`; "What is not built" gains two lines: a project's
  checkout does not carry an extension on a cockpit of several projects,
  and a project's own pages have no socket.
- `docs/design.md`: a decision: why the cockpit keeps the switch and not
  each extension, what one extension is (a namespace), why it is off until
  turned on, why a listener is not filtered, and why PHP from a project's
  checkout is not run. "Extension points" in the table of what is new.
- `droost-cockpit/extensions/README.md`: one line that an extension can be
  for some projects, and where that is said.

## Questions for the owner

1. **Which did you mean?** A: an admin turns an extension on for each
   project. B: a project's checkout carries its own extension. C: more
   places in a project for an extension to plug into. Recommended: A as
   this ticket; C as a ticket of its own after TICKET-85 and TICKET-90; B
   not built on a cockpit of several projects, and said so in the README.
   If you meant that a project's `extensions/` folder should also add
   components to a page (TICKET-83), that is TICKET-83's, and it says so
   already.
2. **Where is the switch?** Recommended: on the Extensions page now. A
   project's Settings page (TICKET-85) is the other natural place and is
   not built; a link from it is a small ticket once it is.
3. **Does a component follow the switch?** Recommended: yes: a page of a
   project the extension is off for is refused that extension's
   component, as it is refused one there is none of. Built by whichever of
   TICKET-83 and this ticket lands second, as a ticket of its own.
4. **Off until turned on?** Recommended: yes. An extension changes only
   when its author adds the class that says it is for projects, and from
   then it is in no project until an admin says which. The other way (on
   everywhere until turned off) would put it in each new project unasked.

## Realized

### Why

- The owner answered the plan's questions: reading A (an admin turns an
  extension on and off for each project), the switch on the Extensions
  page, off until turned on. Whether a component in a page follows the
  switch is a later ticket, and nothing here touches components.
- One extension is the namespace of the class that says it is for
  projects. A class is of the nearest such namespace above it, so an
  extension inside another's namespace is its own.
- A turned-off choice keeps its row (`is_on` 0), so the page can say who
  turned it off and when. No row is off.
- Whether an extension is on is read from the database at each question
  and kept nowhere in memory: another process (a command, another worker)
  may have changed it.
- A removed project is left out: an extension is never on for one.
- A tool call is looked at before the tool's own arguments are checked, so
  a seat bound to a project it is off for is told so, whatever it sent.
- Not in the criteria, and built because a call must answer something: a
  seat bound to no project that calls a tool of an extension that is on
  for none of the projects it reaches, and names no project, is refused
  with `<tool> is a tool of <Title>, which is on for none of the projects
  the seat <seat> reaches.`
- Not in the criteria: the health check for a seat bound to no project is
  asked when the extension is on for at least one project that seat
  reaches, which is the tools' rule. AC-7 fixes only the case of no
  project at all, and this answers it the same way.
- A name two extensions give is refused by `turnOn()` with a 409 that
  names both classes. Their classes still belong to their extensions, so
  they are asked about no project.
- The page of an extension is gated for a person signed in. An address of
  such an extension with nobody signed in is answered 404.
- The version was not raised: no gate asked for it, and it is the owner's.

### What

- `src/Extension/ForProjectsInterface.php`: `name()` and `title()`.
- `src/Domain/Extensions.php`: the rule. `declared()`, `clashes()`,
  `of()`, `on()`, `projects()`, `choices()`, `turnOn()`, `turnOff()`, and
  what the sockets ask: `asked()` (a project), `askedFor()` (every project
  of an actor's), `askedOf()` (a seat).
- `src/Entity/ProjectExtension.php` and
  `migrations/Version20261231120000.php`: the table `project_extensions`.
- The seven places: `Twig/CockpitExtension::nav()`,
  `DashboardController::index()`, `TicketController::show()`,
  `Queue::readiness()`, `Health::of()`, `Mcp/Tools` (`has()`, `call()` and
  the provider each tool came from), and `Http/ExtensionGate.php` on the
  kernel's controller event.
- `ExtensionController` and `templates/extension/index.html.twig`: the
  list of extensions for projects, the two forms (`/extensions/on`,
  `/extensions/off`, an admin's), and the line for a name given twice.
- `src/Command/ExtensionOnCommand.php`, `ExtensionOffCommand.php`,
  `ExtensionListCommand.php`.
- Tests: `tests/ProjectExtensionTest.php` with the stand-in
  `tests/Extension/Regional/` and the two that share a name
  (`tests/Extension/TwinA/`, `TwinB/`); one test more in `ActionsTest` and
  one in `CliTest`, two lines in `ActionsTest`'s inventory, and four
  asks in `ReachTest` (the two forms, forbidden to who is no admin, and the
  stand-in's two pages, not there for anyone while it is off).

### How to check it

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit tests/ProjectExtensionTest.php'`
- `ddev cockpit extension:list`, `ddev cockpit extension:on <name> <project>`,
  `ddev cockpit extension:off <name> <project>`, `ddev cockpit actions`.
- **Not checked by hand.** The test plan names a check in the browser,
  signed in as an admin with two projects: turn the stand-in on for one on
  the Extensions page, switch between the two projects and see its link
  come and go, open its page under each. It was not done: this run was
  built in a worktree, and the site under ddev serves the main checkout,
  not the worktree. Nothing of this change was seen in a browser. What the
  check would show is what the tests assert through the same controllers
  and templates (`testAdminTurnsItOnAndOffAndTheChoiceIsKept`,
  `testLinksAreDrawnOnlyForProjectItIsOnFor`,
  `testPagesAnswerOnlyWhereItIsOn`); how the Extensions page looks was
  judged by nobody. The stand-in is in the test container only, so by hand
  it needs a class in `extensions/` that implements
  `ForProjectsInterface`, and the migration run.
