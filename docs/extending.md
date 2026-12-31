# Extending the cockpit

The cockpit is a Symfony application, and it is extended the way Symfony
applications are: with services that listen for events or implement an
interface. Nothing in the cockpit's own code is edited, so updating the
cockpit never undoes an extension.

The cockpit's own parts use the same sockets. Its navigation links, its
dashboard panels, the panels beside a ticket, its health checks and its MCP
tools each come through the interface an extension would implement. The
**Extensions** page in the cockpit lists what is plugged in, and marks what
is not the cockpit's own.

## Where an extension lives

**A class in the `extensions/` folder.** Any PHP class under the namespace
`CockpitExtension\` in that folder is a service, wired by its constructor
and found by what it implements. No list to add it to.

| How the cockpit runs | The folder |
|---|---|
| The ddev add-on | `.ddev/droost-cockpit/extensions/` in the project |
| `compose.yaml` (standing alone) | `extensions/` beside `compose.yaml` |
| From a checkout | `droost-cockpit/extensions/` |

Restart the cockpit after adding or changing a class (`ddev restart`, or
`docker compose restart cockpit`): it reads the folder when it starts.

The add-on's folder is in the one project's own checkout, and that cockpit
holds that project. A cockpit that holds several projects reads one folder
of its own, whatever the projects: an extension there that is meant for
some of them says so, and an admin turns it on for each (an extension for
some projects, below). The cockpit never runs PHP from a project's
checkout.

`extensions/Release/FreezeListener.php` is the class
`CockpitExtension\Release\FreezeListener`.

**A Symfony bundle**, for an extension that is shared between cockpits or
brings its own templates, routes and entities. Require it with Composer and
add it to `config/bundles.php`, as with any bundle. Its services implement
the same interfaces.

## Listen for what happens

The cockpit sends an event for each thing that happens, after the change is
kept. An event raised inside a larger change (a run's event that moves a
ticket) is sent only once all of it is kept, so a listener never acts on
something that was then undone.

| Event (`Droost\Cockpit\Event\…`) | When | It carries |
|---|---|---|
| `TicketCreated` | a ticket was filed | `ticket`, `actor` |
| `TicketMoving` | a ticket is about to move, and a listener may refuse | `ticket`, `actor`, `from`, `to`, `reason`, `byRun` |
| `TicketMoved` | a ticket moved | the same |
| `TicketChanged` | edited, assigned, claimed, released, or its diff arrived | `ticket`, `actor`, `what`, `detail` |
| `TicketCommented` | a comment | `ticket`, `actor`, `text` |
| `RunEventReceived` | a project relayed a run event the cockpit did not have | `project`, `seat`, `run`, `type`, `payload`, `ticket` |
| `QuestionAsked` | an agent asked its human something | `question` |
| `QuestionAnswered` | it was answered, here or in the project | `question`, `actor` |
| `KnowledgeAdded` | an entry was written down | `entry` |
| `SpecSaved` | a spec got a revision, or its state changed | `spec`, `revision`, `actor` |
| `SeatReported` | a seat said what it is doing (its heartbeat) | `seat`, `changed` (whether its state or its line differ from what it said last; most heartbeats say the same again) |
| `SessionRequested` | an agent's session waits on a person: a question, or a step that needs approval | `request` |
| `SessionRequestAnswered` | that was answered | `request`, `actor` (`Droost\Cockpit\Domain\TheRecord` when the cockpit answered from what a person put on record) |
| `SessionStuck` | the cockpit noticed a session is stuck; sent once | `session`, `kind` (`silent`, `quiet`, `repeating`), `detail`, `paused` |
| `SessionChanged` | an agent's session opened, changed state, ended, or got steps or journal lines (a sync that brings nothing new sends none; one that changes the state and brings lines sends one of each) | `session`, `what` (`opened`, `state`, `ended`, `lines`) |
| `Removed` | a person removed a ticket, a spec, a page (`kind` is `page`, whichever kind of page it is; `scratchpad` and `research` are in the log only for what was removed before those were pages), a to-do (`kind` is `todo`), a seat or a project; never sent for a removal that was refused | `removal` (its `kind`, `name`, `title`, `projectSlug`, `reason`, `note`), `actor` |

`actor` is a `Droost\Cockpit\Domain\ActorInterface`: a seat (a program), a person
signed in, or the operator at the cockpit's own command. `isPerson()` tells
them apart.

```php
<?php

namespace CockpitExtension\Notify;

use Droost\Cockpit\Event\QuestionAsked;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Tells the team's chat that an agent is waiting on an answer.
 */
final class QuestionToChat {

  public function __construct(private readonly HttpClientInterface $http) {}

  #[AsEventListener]
  public function onAsked(QuestionAsked $event): void {
    $this->http->request('POST', 'https://chat.example/hook', [
      'json' => ['text' => 'An agent is waiting: ' . $event->question->question],
    ]);
  }

}
```

(`symfony/http-client` is one of the cockpit's packages, so its
`HttpClientInterface` can be asked for as here. An extension that needs a
package the cockpit does not have is better as a bundle with its own
`composer.json`.)

### Add a rule of your own

`TicketMoving` is sent once the cockpit's own rules allow a move and before
anything is kept. A listener that calls `refuse()` stops the move, and its
reason is what the person or the seat is told: on the page, as an MCP
tool's answer, or as the API's `409`.

```php
#[AsEventListener]
public function onMoving(TicketMoving $event): void {
  if ($event->to === 'done' && $event->actor?->isPerson() !== TRUE) {
    $event->refuse('Here only a person signed in accepts a ticket as done.');
  }
}
```

A run's own move that a listener refuses is written to the ticket's log, and
the run's events are still kept.

### Add a check before a ticket starts

The queue gives an agent a ready ticket only when every readiness check
passes it. A class that implements
`Droost\Cockpit\Extension\ReadinessCheckInterface` is one more check:

```php
<?php

namespace CockpitExtension\Release;

use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\ReadinessCheckInterface;
use Droost\Cockpit\Extension\ReadinessFinding;

/**
 * Nothing but a bug fix starts during a release freeze.
 */
final class FreezeCheck implements ReadinessCheckInterface {

  public function check(Ticket $ticket): ?ReadinessFinding {
    if ($ticket->type === 'bug' || !is_file('/app/var/state/freeze')) {
      return NULL;
    }
    // wait(): it keeps the ticket from starting and will pass by itself, so
    // nobody is told it needs them. fail() is for what a person has to do.
    return ReadinessFinding::wait('The release is frozen.', 'It starts by itself when the freeze is lifted.');
  }

}
```

`NULL` says the check has nothing to say of this ticket. A ticket that fails
stays in the queue and is passed over; the Queue page and `queue_get` show
the finding's line and what to do about it.

## Add MCP tools

Implement `Droost\Cockpit\Extension\ToolProviderInterface`. Each tool says whether it
only reads (a desktop app lets such a tool run without asking) and whether
it is a manager's. To refuse, a tool throws a `CockpitError`: the caller is
told its one line. A tool with the name of an earlier one replaces it.

A seat bound to no project is not always one that reaches every project:
a person's seat (an app they let in, `$seat->owner` set) reaches only the
projects its person is in. Ask `$seat->mayUse($projectId)` before a project
is read, and `Cockpit::scope($seat, $slug)` for the projects a list across
projects is kept to (`NULL` for every project, else an id or a list of
ids).

```php
<?php

namespace CockpitExtension\Release;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\ToolProviderInterface;
use Droost\Cockpit\Mcp\Args;
use Droost\Cockpit\Mcp\Tool;

final class ReleaseTools implements ToolProviderInterface {

  public function tools(): iterable {
    yield new Tool(
      name: 'release_calendar',
      title: 'Release calendar',
      description: 'The dates of the next releases. Read it before promising a date in a ticket.',
      properties: ['after' => ['type' => 'string', 'description' => 'Only releases after this date.']],
      required: [],
      reads: TRUE,
      manager: FALSE,
      run: static fn (Args $args, Seat $seat): array => ['next' => '2026-12-01'],
    );
  }

}
```

A tool with `manager: TRUE` is kept from an agent's seat: it is not listed
for one, and one that calls it by name is refused in the cockpit's words
for a manager's tool, which speak of tickets. `Tool` takes one more
argument, `refusal`, for a tool those words do not fit: the one line an
agent's seat is told instead. `todo_done` gives the rule's own refusal
there, so the tool and the rule say one thing.

## Add to the pages

| Interface (`Droost\Cockpit\Extension\…`) | What it adds |
|---|---|
| `DashboardPanelInterface` | a panel on the dashboard: `id()`, `weight()`, `width()`, `render(?Project)`. A panel is shown as a section that folds, under a heading, with its HTML under it; the section's id is `panel-<id>`. Every panel has the dashboard's whole width, one under another: `width()` is still asked for, so that a panel written with `full`, `half` or `third` loads as it is, and what it answers lays nothing out. A panel that answers `NULL` has no section |
| `DashboardPanelTitleInterface` | beside `DashboardPanelInterface`, optional: `title()` gives the words of the section's heading, shown as text. A panel that does not implement it is headed by its id, with its dashes as spaces and its first letter a capital: `release-note` is "Release note" |
| `TicketPanelInterface` | a panel beside a ticket: `weight()`, `render(Ticket)`; `NULL` to show nothing for that ticket |
| `HealthCheckInterface` | one more thing looked at to say how an agent is: `check(Seat)` answers a `HealthFinding` (ok, warn or danger, and a line), or `NULL` |
| `ReadinessCheckInterface` | one more thing looked at before a ticket starts: `check(Ticket)` answers a `ReadinessFinding` (`pass`, `fail` with what a person does about it, or `wait` for what will pass by itself and needs nobody), or `NULL` |
| `NavProviderInterface` | links in the bars across the top: `items(?Project)` yields `NavItem`s; one whose section is the project's name goes in the project's bar, any other in the cockpit's. A link is drawn as its icon (below) |

**An entry's icon is what a person sees first.** At every width the links
of both bars are their icons alone. An entry's label is still its link's
text, so it is its name for a screen reader, and it is shown in a small
label under the icon on hover and on keyboard focus; a count is a badge on
the icon's corner. A person can turn the names back on with the button in
the cockpit's bar, and their browser keeps the choice; at 1100 pixels and
under the names are then shown with no icon. So give each entry an icon
that tells it from its neighbours, and keep its label short: it is read in
a tooltip, and on a touch screen, where nothing hovers, the icon is all
there is until the names are turned on. A bar with more entries than fit
does not take another row: it scrolls sideways, between two arrows on a
screen with a pointer and under a finger on one without, so an entry far
along a long bar is not seen until the bar is scrolled.

A `NavItem`'s icon is a name from `templates/_icons.html.twig`: `dashboard`,
`tickets`, `queue`, `up`, `down`, `top`, `board`, `runs`, `questions`,
`agents`, `specs`, `knowledge`, `scratchpad`, `research`, `pages`, `todo`,
`vault`, `projects`,
`activity`, `extensions`, `settings`, `skills`, `gear`, `user`, `logout`,
`plus`, `check`,
`x`, `clock`, `alert`, `diff`, `link`, `search`, `chevron-right`,
`chevron-down`, `sun`, `moon`, `menu`, `external`, `edit`, `play`,
`pause`, `refresh`, `copy`, `contrast`, `names`, `default`. The cockpit's
own entries use `dashboard`, `questions`, `agents`,
`pages`, `todo`, `vault`, `projects`, `user`,
`extensions`, `tickets`,
`queue`, `runs`, `specs`, `knowledge`, `skills` and `gear`, each once: two
entries with one icon are hard to tell apart.
A `NavItem` that names none gets `link`. A name the template does not have
draws `default`, a rounded square with a dot, and is never left blank. An
extension cannot add an icon of its own yet.

An entry whose section has a name is in a group of its own in the
cockpit's bar, after a thin rule that carries the name (shown on hover);
the group's list has the name for a screen reader.

A panel's `render()` answers HTML. Use Twig for it (ask for
`Twig\Environment` in the constructor), and the classes in
`public/cockpit.css` so it looks like the rest: `card`, `card__header`,
`card__title`, `card__body`, `table`, `badge`, `stat`, `timeline`. Every
component, with the markup it expects, is on the cockpit's own style guide:
`/styleguide.html`.

**A page of content needs no extension.** A report, a summary, a table
of figures or a chart that a person asked to see is written by a seat
through the tool `page_write`, and the cockpit shows it under **Pages**
at an address of its own on the next request: no class, no restart, no
build. Such a page is content, and only content: Markdown (text, lists,
links and tables) and components, each a fenced block that names a
component and gives its attributes, which the code behind the component
draws when the page is read (a chart, a ticket, a project's tickets in one
state, or one of yours: the next part). It is listed, revised through
`page_rewrite` at a revision with every earlier version kept, and removed
by a person. The README's tools section says how one is written.

| The page is | It is |
|---|---|
| words, tables and charts, written once and revised now and then | content: `page_write` |
| words with a block drawn from what the cockpit holds at the moment it is read (a ticket, a project's tickets in a state, a chart of counts) | content that names a component: `page_write`, with a block marked `component` and a name. One the cockpit does not have is an extension's component (below) |
| drawn whole from what the cockpit holds at the moment it is opened, in a layout of its own | an extension: a controller that reads the services |
| something a person acts on: a form, a button, a filter, a sort | an extension |
| laid out or styled in a way of its own, or holds an image, markup or script | an extension |
| in need of its own storage, its own rules of who sees what, or its own address | an extension: a controller, or a bundle with its own entities |
| a panel on the dashboard or beside a ticket | an extension: `DashboardPanelInterface`, `TicketPanelInterface` |

A page that asks for more than content is refused when it is written:
HTML of any kind, an image, a link to anything but an http, an https or a
mailto address, a kind of chart the cockpit does not draw, a component
there is none of. The refusal says what was found and names this document,
and what follows is the way.

### A component of a page

A component is the code behind a named block of a page. A page names it
in a fenced block whose first line is `component` and then its name, with
its attributes as a JSON object inside the block, and the component draws
what stands there each time the page is read, for whoever reads it. The
cockpit's own are `chart`, `ticket` and `tickets` (`src/Component/`), and
they use the socket described here.

A component is **one folder** under `extensions/` that holds three files:

| File | What it is |
|---|---|
| a class that implements `Droost\Cockpit\Extension\PageComponentInterface` | the code behind. Symfony finds it: there is no list to add it to |
| `<name>.html.twig` | its template, named after the component's `name()`, in the same folder as the class. Twig finds it there: no path is configured |
| `<name>.css` | its stylesheet, if it has styles. The cockpit serves the stylesheets of every component as one sheet, `/pages/components.css`, which the page that shows a page links. Use the design system's variables (`var(--ck-…)`), which follow the theme |

```php
namespace CockpitExtension\Release;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Extension\Given;
use Droost\Cockpit\Extension\PageComponentInterface;

// extensions/Release/ReleaseComponent.php, beside release.html.twig and release.css.
final class ReleaseComponent implements PageComponentInterface {

  public function __construct(private readonly Projects $projects, private readonly Calendar $calendar) {}

  public function name(): string { return 'release'; }

  public function draws(): string { return 'The next release of a project, and when it is.'; }

  public function takes(): array { return ['project' => 'the project\'s slug; needed']; }

  public function example(): string { return '{"project": "demo"}'; }

  public function check(array $attributes): void {
    Given::only($attributes, ['project']);
    Given::word($attributes, 'project', 60);
  }

  public function view(array $attributes, ?ActorInterface $reader): ?array {
    $project = $this->projects->find(Given::word($attributes, 'project', 60));
    if ($reader === NULL || $project === NULL || !$reader->mayUse($project->id)) {
      return NULL;
    }
    return ['next' => $this->calendar->next($project)];
  }

}
```

| Method | What the cockpit does with it |
|---|---|
| `name()` | the name a page gives after `component`: lower case letters, digits and dashes. Of two components with one name the cockpit's own is used, and of two extensions' the first found; the Extensions page says which is not used |
| `draws()`, `takes()`, `example()` | what the tool `page_components` tells a seat that writes a page: what it draws, each attribute and what it is, and the attributes of an example block as JSON |
| `check($attributes)` | called when a page is saved, with the block's JSON object. Throw a `CockpitError` (`CockpitError::invalid('it needs …')`) with the reason alone: the cockpit says which block of the page it is, names the component, adds what `takes()` says, and saves nothing. `Given::only()` refuses an attribute that is not taken and `Given::word()` reads one that is needed. It is not told who is saving and should read nothing a reader may not see: refuse what the block says, never what is so, or a refusal tells a writer of things in a project they are not in |
| `view($attributes, $reader)` | called each time the page is read. Answers the variables the template is drawn with, or `NULL` when there is nothing to show |

**The reader.** `$reader` is the person who is reading (an
`ActorInterface`), or `NULL` when nobody is known to be. A page about
every project is read by everyone, and a page of one project may name
another, so a component asks `$reader->mayUse($projectId)` before it reads
anything of a project, and answers `NULL` when the reader may not: the
page then holds the line "There is nothing to show here." in the
component's place. Answer `NULL` too when the thing is not there, so that
the two cannot be told apart.

**The template** is drawn with what `view()` answered, and always with
`attributes` (what the page gave) and `reader`. Twig escapes every value,
so a word of an attribute that holds markup is drawn as text: do not mark
a value `|raw` unless your own code wrote it. The cockpit's functions and
filters are there (`path()`, `|label`, `|ago`), and so are its classes
(`badge`, `mono`, `muted`).

**It draws only.** A component takes no input from the reader: no form,
no button, no filter. It is drawn at every read and nothing it drew is
kept, so keep `view()` cheap: a page has up to 20 components. It is shared
by every page, and there is no code that belongs to one page. If
`view()` or the template throws, the page holds one line in its place
that says it could not be drawn, the rest of the page is drawn, and the
failure is in the cockpit's log. A page that names a component which is
taken away later is drawn with that block shown as code.

### A source of a chart's figures

A chart may name a `source` in place of its `labels` and `series`: a
named function that answers the figures when the page is read. Implement
`Droost\Cockpit\Extension\PageSourceInterface`; it needs no folder of its
own. `name()` is what a chart gives as `"source"`; `gives()` and `takes()`
are what `page_components` says of it; `check($given)` is called when the
page is saved, with the chart's attributes that are not the chart's own
(`type`, `title`, `unit`, `source`); and `figures($given, $reader)` answers
`['labels' => […], 'series' => [['name' => …, 'values' => […]]]]`, held to
what any chart is held to (1 to 60 labels, 1 to 6 series, a number for
each label), or `NULL` when this reader may not see them. The cockpit's
own is `tickets-by-state` (`src/Component/Source/TicketsByState.php`). A
source's name is looked up among the sources there are and nothing else
is done with it: there is no way for a page to give a query.

**A page of its own** is a controller with a `#[Route]`. Routes in
`extensions/` are found too. Extend
`Droost\Cockpit\Controller\WebController` to get the person signed in, the
project, and form checking; extend `base.html.twig` in its template to get
the shell. A path under `/` needs a person signed in, by the cockpit's
`access_control`.

**Who sees which project.** A person sees the projects they are let into,
and an admin every project. An extension has that rule without code of its
own, when it asks the cockpit and not the database:

| It asks | It is given |
|---|---|
| `WebController::project($slug)` in a page of its own | the project, or a 404 when the person is not in it: the same answer as for a project that is not there. Call it before anything else, a form's check included |
| `WebController::theirs($slug)` | the same, without making the project the one the person looks at |
| `WebController::within($project, 'No … .')` | for a thing reached by its number: a 404 with those words when its project is not the person's |
| `Droost\Cockpit\Web\Workbench::projects()`, `ids()` | the projects the person may use, or their ids; none for a person who is in none |
| `Workbench::project()` | the project they look at, which is one of theirs, or `NULL` |
| `cockpit_projects()` and `cockpit_project()` in Twig | the same two |
| the `?Project` handed to `NavProviderInterface::items()` | a project the person may use, or `NULL` |
| `DashboardPanelInterface::render(NULL)` | `NULL` still means every project: ask `Workbench::projects()` which those are |
| `$actor->mayUse($projectId)` on an `ActorInterface` | whether that person or seat may use the project: the rule itself |
| `cockpit_sees(seat)` in Twig, `Workbench::sees($seat)` | whether the person is shown the seat: an admin every seat, anyone else the seats of their projects |

What an extension reads by itself is not filtered. `Projects::all()`,
`Tickets::entities()` and a Doctrine query answer for every project,
whoever is signed in: a page or a panel that reads that way narrows it to
`Workbench::ids()` itself. A `TicketPanelInterface` panel is shown on a
ticket's page, which only someone in its project opens. A Doctrine query of its
own also finds what was removed, which the services leave out: it asks for
`removedAt IS NULL` on a ticket, a spec, a page, a to-do and a project, and for `live = 1`
on a seat.

## Say what else does what a page does

Whatever a person can do on a page of the cockpit, an agent can do through
an MCP tool or a command, and a check keeps it so. An extension's pages
are held to it as the cockpit's own are: the check reads the router, and a
route in `extensions/` or in a bundle is in the router.

A controller method whose route changes something (it takes a method other
than GET and HEAD) says, beside its `#[Route]`, what does the same, with
`Droost\Cockpit\Extension\Does`:

```php
use Droost\Cockpit\Extension\Does;

#[Route('/p/{project}/release-calendar/freeze', name: 'release_freeze', methods: ['POST'])]
#[Does(tool: 'release_freeze')]
public function freeze(Request $request, string $project): Response {
```

| It says | When |
|---|---|
| `#[Does(tool: 'release_freeze')]` | an MCP tool does the same: one of the cockpit's, or one your `ToolProviderInterface` adds. Several: `tool: ['a', 'b']` |
| `#[Does(command: 'release:freeze')]` | a command does, by the name typed after `cockpit` (the console's `cockpit:release:freeze`) |
| `#[Does(except: 'removing')]` | it stays a person's, or is no page: one of the exceptions below. With a tool beside it (`tool: 'spec_mark', except: 'deciding'`), the tool records the person's word and nothing more |
| `#[Does(ticket: 'TICKET-80')]` | what does the same is still to be decided or built, and that ticket says so |

The exceptions are the cockpit's, in `Droost\Cockpit\Web\Actions::EXCEPTIONS`,
each with its reason: `vault`, `answering`, `deciding`, `credentials`,
`removing`, `told` (what an agent is told in a project is a person's to
change), `browser` (it changes only what a person's browser has open)
and `program` (an address a program calls with a seat's token, not a
page). An extension names one of them and cannot add one: an action of
yours that fits none gets a tool or a command.

`cockpit actions` prints every action of the cockpit it is run in, yours
among them, with what does the same, and exits 1 when one says nothing or
names a tool, a command or an exception that is not there:

```
POST /p/{project}/release-calendar/freeze (route release_freeze,
CockpitExtension\Release\CalendarController::freeze) changes something and
does not say what else does the same. Write a tool or a command that does
it and name it beside the route: …
```

Run it after adding a page. The cockpit's own test suite runs the same
check on the cockpit's routes; it does not load your extension, so the
command is the check for yours. A route that takes only GET is not asked
anything: a GET changes nothing. One that does act on a GET can say so
with `#[Does]`, and is then listed.

## An extension for some projects

An extension is there for every project unless it says otherwise. It says
it is for some projects with one class that implements
`Droost\Cockpit\Extension\ForProjectsInterface`:

```php
<?php

namespace CockpitExtension\Release;

use Droost\Cockpit\Extension\ForProjectsInterface;

final class Release implements ForProjectsInterface {

  public function name(): string {
    return 'release';
  }

  public function title(): string {
    return 'Release calendar';
  }

}
```

`name()` is lower-case letters, digits and dashes: it is what a command is
given and what a choice is kept under. `title()` is what a person reads.
Every class in that class's namespace, and below it, is part of the
extension: here everything under `CockpitExtension\Release\`. In a bundle
it is the same: the namespace of the class that says so.

Such an extension is **off for every project until an admin turns it on**,
on the Extensions page or with `cockpit extension:on <name> <project>`
(`extension:off` turns it off, `extension:list` prints each with the
projects it is on for). The choice is kept in the cockpit's database, by
the extension's name: change the name and it is off everywhere again. Two
extensions that give one name are both off for every project, and the
Extensions page and `extension:list` name the two classes.

The cockpit keeps the rule, with no code in the extension. For a project
the extension is off for:

| Its | The cockpit |
|---|---|
| `NavProviderInterface` | does not ask it while a person looks at that project: none of its links is in either bar |
| pages (a controller with a `#[Route]`) | answers a page whose address has `{project}` with a 404, "<Title> is off for <the project's name>.", before the controller runs. A project that is not the person's is "No project <slug>." as everywhere, on or off. A page whose address names no project answers when the extension is on for at least one project the person may use |
| `TicketPanelInterface` | does not ask it for a ticket of that project |
| `DashboardPanelInterface` | asks it when the extension is on for at least one project the person may use. It is handed `NULL` as every panel is: ask `Extensions::projects()` which projects to speak of |
| `ReadinessCheckInterface` | does not ask it for a ticket of that project: the ticket starts as if the check were not there |
| `HealthCheckInterface` | does not ask it for a seat bound to that project; for a seat bound to no project, it is asked when the extension is on for at least one project the seat reaches |
| `ToolProviderInterface` | does not list its tools for a seat bound to that project, and refuses a call: "<tool> is a tool of <Title>, which is off for the project <slug>." A seat bound to no project is listed them when the extension is on for at least one project it reaches |

**A tool names its project in the argument `project`.** For a seat bound
to no project, that argument is how the cockpit knows which project a call
is of: it resolves it as `Cockpit::projectFor()` does, so a project the
seat may not use is answered as for any tool, and refuses the call when
the extension is off for it. A tool that takes its project under another
name, or works across projects, is not refused for a seat bound to none:
it asks for itself.

What the cockpit does not filter, the extension asks
(`Droost\Cockpit\Domain\Extensions`, by its name):

| It asks | It is given |
|---|---|
| `Extensions::on($name, $project)` | whether it is on for that project |
| `Extensions::projects($name, $actor)` | the projects it is on for among those the actor may use: never one they may not |

**A listener is not filtered.** It hears what happens in every project,
on or off, because a listener may have to: one that tidies up when a
project is removed, one that counts. A listener that should act only where
the extension is on asks `Extensions::on()` with the event's project
(`$event->ticket->project`).

A choice kept for an extension the cockpit no longer has is read by
nothing. A class that is not under the namespace of a
`ForProjectsInterface` class is there for every project, as before.

## Read and change things

Ask for the cockpit's services in a constructor, by class:

| Service (`Droost\Cockpit\Domain\…`) | |
|---|---|
| `Tickets` | file, read, move, edit, comment, hand over; `entity()` and `entities()` give `Ticket` entities |
| `Runs` | runs, their events, questions and answers |
| `Specs` | specs and their revisions. `keep($projectId, $ticketKey, $body, $title, $run, $actor)` keeps a droost run's spec under its ticket's key in lower case and answers `spec`, `revision` and `changed`; `of($ticket)` is the spec to read for a ticket: the one it builds, or else the one kept under its key; `keptFor($spec)` is the ticket a spec is kept for, when that ticket builds no spec it names. A kept spec is found by the ticket's key: `Ticket::$spec` stays NULL, and `SpecCheck` does not hold the ticket for it |
| `Knowledge` | entries and the projects' documents. A project's wiki pages are documents: `Knowledge::isWiki($path)` says whether one is (a Markdown file under one of `Knowledge::WIKI_FOLDERS`), `wikiPages($projectId)` answers a project's, each with its `path`, `title`, `written` and `synced_at`, and `Knowledge::page($path, $body)` reads one's title, the date droost wrote on it and its text without the block at its head. `search()` takes the kind `wiki`, and a document's hit has `title` and `wiki`. A document's `synced_at` is when it was last read or sent, whether or not its text changed |
| `Pages` | the cockpit's long writing in Markdown, which a seat writes through a tool and a person on the page: notes, research and reports (`Pages::KINDS`), a kind being a label. `latest($actor, $projectId, $limit, $kind)` for what an actor reaches, the newest written first, all of it or one kind; `get($id, $actor, $revision)` for one as it stands or as it stood; `write($projectId, $kind, $title, $summary, $source, $content, $actor)`; and `rewrite($id, $revision, $changes, $actor)`, which must be given the revision that was read, changes what `$changes` names (any of `title`, `kind`, `summary`, `source` and `content`, each whole), keeps what the page was as a version, and refuses when the page is no longer at that revision. `version()` and `versions()` read what it was. `carried($from, $id, $actor)` is the page a scratchpad or a piece of research became. Each takes the actor and answers another project's page as one that is not there. Content a page may not hold (HTML, an image, an unsafe link, a component there is none of or one that cannot be drawn from its block) is refused by `PageContent::check()`; `PageContent::html($content, $reader)` draws it for a reader, its components by `PageComponents` (`$cockpit->pages->components`: `all()`, `sources()`, `catalog()`, `stylesheet()`). `on()` says whether this cockpit has Pages. There is no `Scratchpads` and no `Research` service any more, and no `$cockpit->scratchpads` or `$cockpit->research`: an extension that wrote a scratchpad writes a page of kind `note` |
| `Todos` | the to-do list: `listing($actor, $projectId, $tag, $all, $dueWithin)` answers `open`, `done` and `older` for what an actor reaches; `get()`, `add()` and `edit()`; `done()` and `reopen()`, which refuse an actor that is neither a person nor a manager's seat; `Todos::due()` reads a time due. Each takes the actor and answers another project's to-do as one that is not there, and each that depends on the time takes the moment as its last argument, for a test |
| `Seats`, `Projects` | the seats and the projects; `Seats::revoke()` and `Projects::remove()` remove one, a person's only |
| `Members` | who is in a project: `of()`, `add()` and `remove()` (an admin's or the operator's, each an entry in the People log), `projects($actor)` and `ids($actor)` for what an actor may use, `sees()` and `seats()` for the seats they are shown |
| `People` | the people who sign in, their passwords, and the People log |
| `Connectors` | the apps a person lets in to `/mcp` over OAuth: `of($person)` their connections, `end()` one; the rest is the sign-in itself, which no extension needs to call |
| `Health` | how a seat is |
| `Extensions` | which extensions are for projects and where each is on: `on($name, $project)`, `projects($name, $actor)` (never a project the actor may not use), `declared()` (each one's name, title, class and namespace) and `clashes()` (the names two extensions give); `turnOn($name, $slug, $actor)` and `turnOff()`, which refuse whoever is not an admin or the operator. `asked()`, `askedFor()` and `askedOf()` are what the sockets ask before they ask a class |
| `Jira` | Jira as where a project's tickets come from, read and never written: `available()` (whether the environment names an account), `about($project)` (the account's name, the site's host, the Jira project, the last read and why one failed; never the user or the token), `read($project, $keys, $all, $actor)`, a manager's; `set()` and `off()`, an admin's. `Ticket::fromJira()` says whether a ticket is read from Jira; a read raises `TicketChanged` and `TicketMoved`, with no actor, for a ticket Jira changed, and no `TicketCreated` for one it brings in |
| `Queue` | the ready tickets in order with what each check found, the limits, who is at work, and what starts next |
| `Sessions` | agent sessions, what they wait on, and how one is stuck |
| `Reading` | what a question is about: `about($questionOrRequest)` answers its ticket's key, the ticket and its spec when the cockpit holds them (the spec the ticket builds, or else the one kept under the ticket's key, `Specs::of()`), the run, the session, and for a run's question the session's question that waits beside it (`cockpit_about()` in Twig); `requests($ticket)` and `questions($ticket)` are the questions open on a ticket. It does not ask who is looking: narrow to `Workbench::ids()` first, as with any reading across projects |
| `Answers` | the answers on record |
| `Removals` | the Removed log: `latest($actor, $projectIds)`. `Tickets::remove()`, `Specs::remove()`, `Pages::remove()`, `Todos::remove()`, `Seats::revoke()` and `Projects::remove()` refuse any actor that is not a person, so a tool an extension adds cannot remove anything |

Change things through these services and not by writing to the entities:
the rules (who may move a ticket, that a ticket's log is never rewritten,
that a move is one of the table's) are in the services, and so are the
events. `Tickets`, `Specs`, `Pages` and `Todos` refuse an actor who may not
use the project, as if the project were not there; hand them the person signed in
(`WebController::person()`) and the rule holds for your page too. Reading through Doctrine (`EntityManagerInterface`, the entities in
`Droost\Cockpit\Entity`) is fine.

**Data of its own.** A bundle maps its own entities and ships its own
Doctrine migrations; they may refer to the cockpit's entities. A class in
`extensions/` cannot add a table: for that, make a bundle.

## What is not a socket

The cockpit's rules themselves: an agent's seat never moves a ticket, never
answers for a person and never puts an answer on record; `done` is never a
run's; a question the workflow asks is never answered from the record; a
seat sees only its project; a person sees only the projects they are in,
and only an admin says who is in one. An extension adds rules
(`TicketMoving`) and cannot take these away, short of replacing a service,
which is then no longer this cockpit.

**The Vault has no way in.** A person's vault is theirs alone, and an
extension gets nothing of it: no event when an item is added, shown or
removed, no tool, prompt or resource to add to, no panel, no place in the
navigation's counts, and nothing on `Cockpit`. `Domain\Vaults` is not in
the table of services above on purpose. Each of its rules refuses whoever
is not a person signed in (a seat, the operator at the command line), so a
tool or a command an extension adds cannot read, list or remove an item
through it; and what the tables `vaults` and `vault_items` hold is each
value sealed to its vault's key, which only the person's vault password
opens, and the password is kept nowhere. Do not read those tables, do not
map an entity of your own onto them, and do not add a page, a tool or a
listener that asks a person for their vault password: an extension that
does is no longer inside what this cockpit promises its people. A removed
item's row is deleted; nothing an extension keeps should hold a copy.
