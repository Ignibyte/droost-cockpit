# Design: the cockpit as a Symfony application

Version 0.2, written 2026-11-22. It replaces the first version of the same
day, which was plain PHP with no packages and no pages.

## The owner's direction

First (0.1): "look at the Droost cockpit (was written in drupal). Ive
changed my mind I want it written in easy pure PHP via ddev (you can use
symfony components)"; "the goal is to provide codex desktop and claude
desktop as the cockpit and manager of the agent(s) … It should be an MCP
server … a mysql database that owns the tickets … maybe the cockpit lives
on droost itself as an enabled ddev feature".

Then, having seen 0.1: "im thinking maybe we make this more official with
some libraries from symfony and use it? Including its ORM, twig etc. … It
would carry over a gin-like theme (we could use the gin css as a base). And
what i'd want is basically an ability to have 'agents' either locally or
remotely in which you could view their health etc. I would not want a built
in system in which you chat with the agent manager that is claude and codex
app. But the cockpit is the website side of things in which you can view
the overall picture, logs, agents etc. One thing in particular i'd like to
be able to see the tickets being ran, answer the questions there, change
and edit the specs, decide on things, see diffs maybe etc etc. The cockpit
can run inside the drupal app itself or stand alone when you are using
multiple agents."

And: "not in Drupal. But i would like to allow the users to extend its
functionality without overwriting its core system. Maybe symfony event
dispatching etc."

## What the Drupal cockpit was

Read on 2026-11-22 (`ddev-droost-cockpit` and the `druplit` application it
runs). A design-first site builder: a person chats in a web workspace with
one long-lived manager agent, and the manager sends worker agents to build
tickets. A Drupal site hosted the pages and the ticket and spec entities; a
SQLite store held runs, sessions, events and the agents' mailbox; a Rust
bridge and tmux started `claude` in a terminal for each seat and typed into
it; a scheduler relayed mail and watched runs; two MCP servers; a
`/work-items/v1` API; worktrees, snapshots, a design upload and an intake
flow.

Measured the same day: about 35,000 lines of Drupal modules and 33,500 of a
framework-free library. Its chat workspace is one module of about 16,000
lines, and five of the other modules depend on it. Tickets and specs do
not.

## What this is

The Drupal cockpit's pages without its chat and its terminal bridge, on a
data model that droost already speaks to.

| From the Drupal cockpit | Here |
|---|---|
| Tickets, five states, moved by a run's events | `Ticket`, `TicketLog`; `Domain\Tickets` |
| `/work-items/v1`, unchanged for droost | `Controller\Api\WorkItemsController` |
| Run events kept once each, runs read from them | `RunEvent`, `Run`; `Domain\Runs` |
| Questions shown to the person and answered | `Question`; the Questions page, `question_answer` |
| Seats with tokens kept as sha256 | `Seat`; `Domain\Seats` |
| Specs | `Spec`, `SpecRevision`; `Domain\Specs` |
| The manager's control tools | the MCP tools |
| Pages for a person | Twig pages, a Gin-like stylesheet |

| New here | |
|---|---|
| A person is an actor beside a seat | `Domain\ActorInterface`: a `Seat`, a `User`, or the `Operator` at the command line |
| Agent health | `Domain\Health` and its checks; a seat's heartbeat |
| A ticket's diff | `TicketDiff`, sent by the project |
| Extension points | events, and five interfaces; an extension is for every project, or for the projects an admin turns it on for (`docs/extending.md`) |
| The runner | optional, beside the project: a person's own command, started for each ready ticket handed to the agent seat |

| Dropped | Why |
|---|---|
| Drupal as the host | the owner's direction |
| The chat workspace and its live stream | the desktop app is where the person talks |
| The bridge, tmux and typed triggers | the desktop app starts and steers its own agents, or the runner starts a person's command |
| The mailbox | a ticket handed to a seat, and its log, carry what the mail did |
| A worktree with a site of its own, snapshots, the design upload | all three wanted (2026-12-15): a worktree for each ticket is built as files and a branch; a site for each worktree, a snapshot as a ticket starts and files on a ticket are tickets of their own |

## Decisions

**Symfony, with its ORM and Twig.** Symfony 7.4 (the long-term release),
Doctrine ORM 3, Twig, the Security component for people signing in, and
Doctrine Migrations for the schema. Drupal is built on the same components,
so the concepts are the ones a Drupal developer knows: services, events,
Twig.

**Entities hold the data and services hold the rules.** Each table is a
Doctrine entity with public properties, and nothing but the services in
`Domain\` changes one: who may move a ticket, that a move is one of the
table's, that a log is never rewritten. A page and an MCP tool call the
same service method, so a rule holds for a click as it does for an agent.
Three statements are SQL and not the ORM's query language, each for a
reason written beside it: storing a run event while skipping a duplicate,
and the two full-text searches.

**What is kept together, and events after.** `Domain\Unit` runs a change in
a transaction and sends its events only when the outermost change is kept.
A listener never acts on a change that was then undone.

**Extension by Symfony's own means.** Events for what happens; one event
(`TicketMoving`) that a listener may refuse, for a rule of the owner's own;
and interfaces found by autoconfiguration for MCP tools, dashboard panels,
panels beside a ticket, health checks and navigation links. The cockpit's own
tools, panels, checks and links come through the same interfaces, and a
test plugs a stand-in extension into each. A class in `extensions/` is
enough; a bundle is for what needs packages, templates or tables.

**A person, a manager's seat, an agent's seat.** The owner's rule for droost
is that the system keeps the AI in line without making the person go
outside the guard. An agent's seat never moves a ticket, answers a
question or approves a spec. A person does, by a click, which is inside
the guard: no terminal. A manager's seat (the desktop app) may too, on the
person's word, and the cockpit keeps apart which it was: an answer and a
spec revision each say whether a person signed in gave it or a seat did.

**Its own container.** A Symfony application has packages, so it cannot be
dropped into `.ddev/` as files and run on the project's PHP, as 0.1 was.
The add-on builds an image (FrankenPHP, PHP 8.4) from the code it copies in,
and the same image stands alone (`compose.yaml`). The project's PHP version
no longer matters.

**MySQL of its own, not the project's database.** `ddev snapshot restore`
and `ddev import-db` rewind the site's database, and tickets must not
rewind with it; and the project's database may be MariaDB or PostgreSQL.
JSON is kept in long text columns (`json_text`), so MariaDB 10.6 or later
runs the schema too and an object's keys come back in the order they were
sent.

**The MCP server keeps no session.** Each message is answered from the
database and the seat that sent it. Over stdio, a long-lived process, the
entity manager is cleared before each message.

**What an agent wrote is never markup.** Ticket text, comments, specs and
entries are Markdown rendered with HTML shown as text and unsafe links
dropped. A test puts a script, an image handler and a `javascript:` link
through the pages.

**Forms.** Plain HTML forms with Symfony's CSRF tokens, and the domain
services' own refusals shown as the message. Symfony's Form component is
not used: the rules are in the services, and a second set of validation
rules in form types would be a second place for them.

**Gin's look, not Gin's CSS files.** Gin's stylesheet is written for
Drupal's markup. `public/cockpit.css` carries Gin's tokens (colours, radii,
spacing, type) and its shapes (cards, pills, the dark mode), written for
this markup. Gin is GPL-2.0-or-later, as this is.

**Links across the top, not down the side.** The cockpit is mostly read in
a pane beside a conversation in a desktop app, where a column of links
would take a quarter of the width. So the links are two bars: the
cockpit's own (Dashboard, Questions, Agents, Scratchpad,
Projects, Extensions, and People for an admin: a link that answers 403 is not shown),
and under it the current project's (Tickets, Queue, Runs,
Specs, Knowledge, Skills, Settings), with the project's name or the switch at its
start. A bar wider than the pane scrolls sideways and fades at the edge
that has more; nothing opens or collapses. Where a page is (its
breadcrumb) is a line above its title.

**The links are icons on a wide screen** (2026-12-17). With Scratchpad,
To-do, Vault and an extension's pages, the cockpit's bar of names was
longer than most panes and scrolled. The owner asked for icons only, if
possible. The bars stay across the top: the decision above stands, and a
rail down the side would take from a narrow pane what the icons give back.

- *Each link is its icon in a square, above 1100 pixels.* Its name is
  still its text, hidden from sight only, so a screen reader is told what
  it was told before; no `title` names a link, since a title is not shown
  to a keyboard. On hover and on focus the name is a label under the icon,
  drawn by the stylesheet alone.
- *A bar of icons does not scroll.* A scrolling bar would cut the labels
  off at its edge. Icons take a fraction of the width their names did; a
  bar with more icons than fit takes a second row.
- *A section keeps its rule, which now carries its name.* The rule is an
  element of its own with the name as its `title`, hidden from a screen
  reader, which has the list's `aria-label`.
- *One thing is now kept in the browser:* whether the names are on
  (`cockpit.links` in `localStorage`, as the theme is kept). A button
  beside the theme's turns them on, and the bars are then as they were. A
  second inline script, allowed by its hash, applies it before the first
  paint. It is not on the account: it is about a screen, not a person.
- *A narrow pane is as it was:* names, no icons, scrolling. Icons with no
  hover are a guess, and a pane beside a conversation is where the cockpit
  is mostly read.
- *An unknown icon name draws a default icon.* It drew a dot, which beside
  a name was enough and alone is not.
- Turned down: a rail down the side; a label drawn by the script (the
  stylesheet does it, so it works before the script loads); the names
  growing out of the icon in the bar (the links after it move under the
  pointer); `aria-label` on each link in place of its text (the count is
  then not part of the name); the choice kept on the account.

**The links are icons at every width** (2026-12-17, TICKET-70). The
decision above kept a pane of 1100 pixels and under as names. The owner
reads the cockpit in a pane 827 pixels wide, so he saw no icons, and asked
for them there too. What the decision above says of a wide screen now
holds at every width, and "A narrow pane is as it was" holds only once the
names are turned on.

- *The icons' rules are under no width.* They are the same rules, taken
  out of their media block. The button that turns the names on is shown
  at every width, since there is now always something to turn on.
- *With the names on, a narrow pane is what it was:* names with no icon,
  scrolling, faded at the edge with more. Nobody who liked it loses it.
- *A list of links may break across rows.* A bar of icons wrapped, but
  each list in it was one piece: on a wide screen that never showed, and
  in a pane 375 pixels wide a list of seven icons ran off the page.
- *At 640 pixels and under the cockpit's icons are a row of their own,*
  under the brand and the tools. Beside them, at 375 pixels, they had a
  third of the pane: two icons to a row.
- *There, the bars scroll away with the page.* At 375 pixels they are
  188 pixels high with a mouse and 278 for a finger, and a pane does not
  give that much of itself to links: the rule a short pane already had. A label at the pane's edge is cut there, so it does not
  widen the page.
- Turned down again: a bar of icons that scrolls sideways (it cuts the
  labels off, and a label that escapes the bar needs a script or a
  layout trick that a fade at the edge then hides); the name growing in
  the bar. Turned down: the lists drawn as `display: contents` so the
  icons flow as one run, which saves a row on a phone and risks the
  lists' names for a screen reader in older browsers.

**A bar of links is one row that scrolls, with arrows** (2026-12-17,
TICKET-77). The two decisions above let a bar with more icons than fit
take another row. The owner asked instead for "an < and > in the top when
the icons get small overflow. Have enough padding and the arrows only show
up during hover maybe? also the icon should be droost symbol". What the
decisions above say of a bar that wraps and of a list that breaks no
longer holds; the rest of them does.

- *One row, at every width, names on or off.* The rules that let a bar
  wrap and a list break are gone, and the bar's own rule, which always
  scrolled a bar of names, now scrolls a bar of icons too.
- *The labels are kept by giving the row's box room for them.* A box that
  scrolls cuts off what hangs out of it, which is why a scrolling bar of
  icons was turned down twice. The row's box now reaches 2.25rem under its
  bar and up to 1.5rem past each end, by padding and an equal negative
  margin, so the bar is no higher and no wider, and the labels are inside
  the box. The box takes no click in that room (`pointer-events: none` on
  it, `auto` on what is in it), so the project's bar and the page under
  the bars are pressed as before. The label of a row's first link begins
  at its icon and that of its last ends at its icon, so neither hangs
  past the row's end.
- *The arrows stand beside the row, not over it.* They are two buttons in
  the bar, before and after the `nav`, each 1.5rem wide. Laid over the
  links they would give the row 3rem more and cover a link, which the
  owner's "enough padding" rules out. While the row scrolls both keep
  their place, so the links do not shift as one comes and goes.
- *An arrow is seen under the pointer or the focus, and only with more
  past its edge.* It is hidden from sight by `opacity`, so Tab still
  reaches it, and a bar's `:hover` and `:focus-within` show it. The script
  takes `hidden` off both while the row is wider than its place, and
  measures that with both away, since they take room from the row and a
  row that only just fits would otherwise have them or not by what it had
  before. The one with no link past its edge has `aria-disabled="true"`
  and is not seen; if it holds the focus as the row reaches its end it
  stays, dimmed, until the focus moves on, so the focus is never on
  nothing.
- *A press moves the row by four fifths of what is seen of it,* and no
  less than 48 pixels. A press made while the row still glides goes on
  from where the last was headed. The stylesheet's rule for reduced motion
  does not reach a scroll the script asks for, so the script asks the
  browser itself and then moves at once.
- *On a screen with no hover the arrows are not drawn.* A finger scrolls
  the row and the fade says there is more; two arrows nobody can bring out
  would only take 3rem from a phone's row. The keyboard loses nothing: a
  link that takes the focus is scrolled into view.
- *At 640 pixels and under the cockpit's icons keep the row of their own*
  that the decision above gave them, with their arrows. Beside the brand
  and the tools the row would show two icons in a pane 375 pixels wide. A
  line of no height breaks the bar after the brand and the tools. The
  bars still scroll away with the page there, as decided above; they are
  now 121 pixels high with a mouse and 141 for a finger, where they were
  188 and 278.
- *With the names on in so narrow a pane the row has little room:* at 375
  pixels with a mouse, 55 pixels between its arrows, where it had 107
  before the arrows. The names stayed beside the brand and the tools there,
  as decided above, until TICKET-78 gave them the row the icons have
  (below).
- *The mark is the Droost symbol.* `public/droost-symbol.png` is the
  Droost project's logo, a drop with a rocket in it: `logo.png` in the
  project's repository on drupal.org, taken from the copy with the white
  taken out that the project's website's theme carries
  (`logo-transparent.png`), cut to the picture's edges and scaled to 96
  pixels. Both repositories say GPL-2.0-or-later in their `composer.json`,
  as this one does. It is the mark in the bar and on the sign-in page and
  the tab's icon; the gauge drawn for the cockpit and `favicon.svg` are
  gone. It is a PNG because the project has no vector of it, and none was
  drawn here.
- Turned down: arrows laid over the row's ends; arrows always seen (the
  owner asked for hover); the start arrow giving up its place while the
  row is at its start, which shifts the links as the row begins to move;
  a label drawn by the script; a new icon for "<" (it is `chevron-right`,
  turned round).

**With the names on, the narrowest pane gives them the row the icons
have** (2026-12-18, TICKET-78). Found while building the arrows and left
for a decision of its own: with the names on, at 640 pixels and under and
with a mouse, the cockpit's row of names stood beside the brand and the
tools with an arrow at each end. At 375 pixels that left it 55 pixels,
one name or part of one, and a person pressed through the bar a name at a
time.

- *The names get a row of their own there, as the icons have.* At 640
  pixels and under, names on or off, the cockpit's bar breaks once after
  the brand and the tools, and the links and their two arrows are the row
  under it, the pane wide. At 375 pixels with a mouse the row of names is
  about 279 pixels between its arrows: two whole names and most of a
  third. The project's bar has nothing beside its row and is as it was.
- *The same five rules, said again.* The icons' rules in that block are
  left word for word and the names' stand beside them, each under the
  names on. So with the names off nothing changes at any width or height,
  and above 640 pixels nothing changes with them on: a test holds the two
  sets to each other, and fails for a rule in the block that places a bar
  and has no twin.
- *The bars scroll away with the page there, names on too.* They are
  three rows again, and a pane that narrow does not give that much of
  itself to links: the answer the icons already had.
- *Nothing but the row's place changes.* The arrows, the fade at the edge
  with more, the script, the markup and each link's name are untouched,
  and on a screen with no hover, where no arrow is drawn, the row simply
  has the pane's width.
- *Turned down: drawing no arrows at 640 pixels and under.* It gives the
  row back the 107 pixels it had before the arrows, which is one name and
  part of another at 375 pixels, and the owner asked for the arrows.
- *Turned down: arrows that lie over the row's ends.* They cover a link,
  which is why TICKET-77 turned them down, and leave the same 107 pixels.
- *Turned down: taking the brand or the tools away.* The tools hold the
  button that turns the names off again.
- *Turned down: names on a second row.* A bar's links are one row at
  every width (TICKET-77).

**The Tickets page opens on the list** (2026-12-17, TICKET-79). The owner:
"lets default tickets to the list format btw." The address that names no
view was the board; it is the list, so the bar's Tickets link, the crumbs
and the redirect after a ticket is removed all land on the list.

- *The board has an address of its own*, `?view=board`, which its tab
  leads to. `?view=list` is still the list, so a link or a bookmark that
  names it is right as it was, and the links to a state's tickets on the
  Dashboard and on a project's page still say it. A view the page does not
  have is the list.
- *No view is remembered.* The address alone decides, so a view named in
  it always wins over the default, and a link sent to someone opens what
  the sender saw. The filter form carries the board's view along when it
  is sent from the board.
- *The list does not update itself*, as the board does. That was so
  before; it is now true of the page a person lands on first.
- Turned down: a preference or a local storage key for the last view
  (nothing asked for it, and it would make one address two pages).

**A third log, for people** (2026-12-14). A password changed on a page had
to be logged, and neither log could hold it: a ticket-log row must have a
ticket, and a run event is a run's. So `person_log` is a table of its own
with the ticket log's shape (when, who did it, whether a person did, what
kind, about whom), read by `Domain\People` and shown as the third tab of
Activity, which is the lower part of the Agents page, to everyone signed in, so a person sees what was done to their own
sign-in without asking an admin. It has a kind, so later kinds can join
it. It holds no password and no hash. `cockpit user:password` writes to it
too, as `operator`: a log of password changes that missed the ones made at
the host would have its hole where nobody is signed in. Turned down: a
ticket-log row without a ticket, which every reader of that log would have
to step round; and one general log for everything that is not about a
ticket, whose shape is for the run that first needs it (deleting) to
choose.

**The cockpit makes the password an admin hands on** (2026-12-14). On the
People page an admin does not type a new password for someone: the cockpit
makes one from random bytes, shows it on the answer to that request and
keeps only its hash, as it does with a seat's token and `setup`'s first
password. It is never put in the session, so no later page has it. Turned
down: a field for the admin to type one, since they would pick one they
can remember, which is one others can guess, and "shown once" would be a
promise about something the admin already knows. An admin does not reset
their own: their account page changes it and asks for the one they have,
and the button would be a way round that question. The person is not made
to choose a new one at their next sign-in; the page that shows the
password tells the admin to ask them to (TICKET-13 would make them).

**A changed password ends the person's other sign-ins** (2026-12-14).
Symfony signs a session out when the person's hash is no longer the one
the session was opened with, and the cockpit relies on that and holds it
with tests: it is the point of changing a password someone else may know.
The browser that made the change keeps its session, because the request
that changes the hash writes the new one into it. So `User` must not
implement `EquatableInterface` without comparing the hash, and
`Domain\People` changes the entity the sign-in holds.

**A person sees the projects they are in** (2026-12-14). `project_members`
holds who was let into which project, by whom and when, and the rule is one
method: `User::mayUse()` answers yes for an admin, and for anyone else when
they have a row for the project. It was the question a seat was already
asked, so the pages, the services and the Lookout had the gate in place
and only the person's answer changed.

- *In or not in.* A member does in the project all a person does. Turned
  down: roles inside a project, a second set of rules beside manager and
  agent that nobody asked for.
- *An admin is in every project without a row.* A new project has no
  member, and someone has to reach it to let people in; an admin already
  adds projects and makes seats. Turned down: an owner for each project.
- *Not in it means 404, never 403.* A 403 says the project is there. A page
  under the project's slug, a thing reached by its number (a session, a
  request, a question, an entry, an answer on record) and a form all answer
  as for something the cockpit does not have, in the same words, and the
  form changes nothing. The page asks about the project before it looks at
  the form's token, so the answer is 404 with or without one. What only an
  admin does (make a seat, add a project, say who is in one) keeps its 403:
  it says nothing of a project.
- *Asked in the services too.* `Tickets` and `Specs` refuse an actor who
  may not use the project (`Members::within()`), with the refusal for a
  project that is not there. A page gate alone is one forgotten call away
  from a leak. Lists are narrowed where they are read: the list methods
  take the ids of the person's projects, and an empty list finds nothing.
- *People who were there are let into every project that was there.* The
  migration adds those rows, said to be let in by `cockpit`. Turned down:
  starting with nobody in, which locks every person who is no admin out on
  update; and making everyone an admin, which hands out the making of
  seats. From then on a new person is in no project and a new project has
  no member, and `cockpit user:add` and the Dashboard say what to do.
- *It holds from the next request.* The person is read from the database
  on each request and their rows with them, so nobody signs in again. The
  session keeps the person's own columns and not their rows.
- *A seat bound to no project is an admin's to see.* What it holds, runs
  and did spans every project, and its health is worked out by checks that
  are not told who is looking. A person is shown a seat when they may use
  its project; any other seat's page is 404 and its name is words, not a
  link.
- *What a seat reaches is not a person's.* A seat reaches what it is bound
  to, whoever is in the project. So a manager's seat bound to no project
  still reaches every project, and is an admin's to hand out; tying a seat
  to a person is a ticket of its own.
- *The log does not leak.* Letting in and taking out are entries of the
  People log, with their project. One is shown to the admins and to that
  project's members, because its line names the project. A password's
  entry is of no project and is read by everyone, as before.
- *Extensions keep their interfaces.* A panel is still handed `NULL` for
  every project, and asks `Workbench::projects()` which those are. The
  project handed to a navigation provider or given by `cockpit_project()`
  is one the person may use.
- *An entry written for every project stays everyone's.* It belongs to no
  project, so it is no project's secret.

Members are kept on the project's Settings page (its About page until
2026-12-30), where an admin asks who is in it, and with `cockpit member:add`, `member:remove` and `member:list`.

**Removed means hidden, and nothing is erased** (2026-12-15). A person
removes a ticket, a spec, a seat or a project. Each row is kept and marked
(`removed_at`, `removed_by`; a seat's `revoked_at`, `revoked_by`), and every
read in `Domain\` leaves a marked row out, so it is on no page, in no list,
search, tool answer or `/work-items/v1` answer, and its page is 404. The
schema's foreign keys would have let the rows go, and said what would go
with them: a ticket's log and its diff; a seat's sessions, with every
answer a person gave in them; a spec's revisions; a project's everything,
run events included. A log is never rewritten, so no row is deleted.
Turned down: deleting the rows and keeping a copy of what mattered, which
is a second record to keep right, and a ticket deleted would come back at
the next `ticket:import`.

- *What each one means.* A removed ticket's id is taken for good, since a
  run, an event and a session name a ticket by its id: `ticket:import` skips
  its number and the next number only rises. Its runs and sessions stay on
  their pages, as the record of work done; run events that arrive for it
  later are stored and move nothing. Its own log gets a last line and is
  hidden with it. A spec, a seat and a project free their names, which is
  how a person starts again after a mistake: the unique indexes are over the
  name and a `live` column that is 1 while the row is live and NULL once
  removed, and a unique index does not compare NULLs. A removed project
  hides all it holds and ends its seats; its tickets are not marked one by
  one.
- *Retire stays.* A retired spec is still on its page and comes back from
  it. Removing is for the one made by mistake. Turned down: erasing a spec,
  the one thing a person could then destroy in two clicks.
- *Work under way refuses.* A ticket in progress or with an open session, a
  ticket another waits on, a spec a ticket builds, a seat with an open
  session or a ticket in progress, and a project with either, are refused,
  and the refusal says what to do first. "At work" is the ticket's state and
  the session's, never the run's, which reads `running` for good once its
  process died. A held ticket that is not in progress is let go of.
- *A seat does not remove.* A manager's seat does what its person says, and
  the desktop app asks before a tool that writes, once or not at all. Only a
  page can promise that the person was asked once more. So there is no tool,
  and the rule itself refuses an actor that is not a person
  (`Removals::byPerson()`), which holds for a tool an extension adds too.
  Anyone in a project removes its tickets and specs, as they move and edit
  them; an admin removes a seat and a project, as an admin makes them. The
  operator keeps `seat:revoke`, held to the same rules.
- *The question is a page.* The cockpit's `data-confirm` is a JavaScript
  dialog, and with scripts off it asks nothing. Removing takes two requests:
  a link to a page that names what goes and what stays, and the form on that
  page, with a token of its own. The seat's page lost its one-click *End the
  seat*. A project's page that asks is under `/projects/<slug>/remove`, not
  under the project's own pages, so anyone who is not an admin is forbidden
  it, whatever slug they ask for.
- *A log of removals.* A spec, a seat or a project removed has no ticket to
  be logged on, and a removed ticket's log is hidden with it. So there is a
  fourth log, `removals`, never rewritten, which keeps the thing's name and
  its project's slug as text. An admin reads every line; anyone else the
  lines about the tickets, specs and seats of the projects they are in. One
  `Removed` event, carrying the line, tells extensions of all four kinds.

**The pages are told, and still ask** (2026-12-15). Each part of a page
that changes used to fetch the page again every 5 to 20 seconds, whether
or not anything had changed, and the Questions page did not refresh at
all. Now every page listens to one stream, `GET /live`: server-sent events
from PHP itself, held twenty seconds and opened again by the browser from
where it was. It says only that something of a kind changed (`tickets`,
`runs`, `questions`, `agents`, `sessions`, `journal:<a session's id>`),
with a cursor, and the page fetches the parts that show it through the
routes and templates it already had. Nothing about who may see a part
moved; a page without a stream is the page it was.

- *A table of changes.* The services' own events are listened to
  (`Domain\ChangeNotes`), each writing a row, a project and a topic, to
  `changes` once the change is kept. The database is the one thing the
  web server, `cockpit mcp` over stdio and the watch share, so a change
  made by any of them reaches a page. The highest id is the cursor. Rows
  older than an hour are removed as new ones are written. A supervisor's
  sync raised no event, so there is one, `SessionChanged`; its lines are
  told on the session's own topic, so a sync every second or two fetches
  that session's page and no other. `SeatReported` says whether the state
  or the line differ from the last, and a heartbeat that says the same
  tells no page.
- *Who hears what is asked again.* A person's projects are read afresh
  (the person refreshed, then `Members::ids()`, the one rule) before each
  `changed` event, so a person taken out of a project hears no more of it,
  even from a stream already held. A seat of every project is told to
  admins only, as only an admin is shown one. A removed project is told to
  nobody.
- *Twenty seconds, at most four.* A held stream takes a PHP worker and a
  database connection: ddev's PHP-FPM has eight, FrankenPHP two for each
  CPU, and the supervisor, droost and the desktop apps matter more than a
  page being a few seconds fresher. A place is a MySQL named lock, freed by
  the server if the worker dies. Twenty seconds is under FrankenPHP's
  thirty, and a closed page frees its worker soon.
- *Hello first.* A proxy that buffers lets the request open and holds the
  events back, which looks like a quiet cockpit. The stream speaks at
  once, and a page that hears no `hello` in five seconds asks on its own
  seconds until it is next shown.
- *Still once a minute.* "Three minutes ago" and a seat going stale change
  with the clock and with no event, and the minute catches a signal that
  was lost.
- *The session is let go of.* Symfony saves the person's session before
  the answer is sent, and nothing inside the stream reads it, so a held
  stream holds up none of the person's other pages.

Turned down: *Mercure*, FrankenPHP's hub, which costs no PHP worker and is
the right tool for many pages. `mercure_publish()` exists only in the web
server, so the stdio server and the watch would publish over HTTP with a
signed token, keys to keep; this repository's ddev project (nginx with
PHP-FPM) and a cockpit without Docker have no hub, so the live path could
not run where the cockpit is developed; and who may hear of a project
would sit in a token the browser keeps until it expires, where a person
taken out must stop hearing at once. The table is what a hub would publish
from. *A long poll* that answers once and closes passes any proxy but costs
a request for each change, and the page would reconnect by itself. *The
content in the stream*: a second way to render every part, with the words
where the per-project check is not.

**Limits over all projects, and one lock for every request for work**
(2026-12-15). Each project had its own queue and limits, so nothing kept
the whole cockpit to a number of agents or a day's cost. Now there are two
limits over all projects: how many tickets are worked at once, and what a
day may cost. An admin sets them on the Dashboard, which says each
project's queue in one line with its two numbers, and the totals once.
(Since 2026-12-30 the form is on the Projects page, and the Dashboard keeps
the numbers: "A project has a Settings page", below.)

- *One row in the database* (`cockpit_limits`), not the environment where
  the cockpit's other settings are: a day's limit that is reached has to be
  raised by a click, without a terminal and without starting the container
  again.
- *The lock is that row.* Every request for work locks it first, whether or
  not a limit is set, in place of the project's row. One lock, always
  taken, has no order to get wrong and no moment at which a limit just set
  is missed; requests in two projects no longer run side by side, and each
  is a few statements. The totals are counted only while a limit over all
  projects is set. The row is made, where it is missing, before the
  transaction opens, so the lock stays its first statement. Turned down:
  locking every project's row, and a named database lock, which is not let
  go of when a transaction ends.
- *An admin's alone.* Not a seat's, a manager's included: a project's
  limits can be loosened by the person's desktop app, and the limit over
  all projects is the one no program lifts. No command and no tool sets
  it; the rule is `Queue::setOverAll()`, so either later is small.
- *The projects' own numbers, added up.* Being worked and today's cost mean
  over all projects what they mean in one, so the Dashboard's totals are
  the sum of what the Queue pages show, and only the projects the cockpit
  still lists count.
- *The nearest reason is said.* The seat's own, then the project's, then
  the cockpit's: a member can act on their project's reason, and the
  cockpit's is an admin's. Every sentence there was stays as it was.
- *The numbers to everyone.* A person who is not an admin sees the limits
  and the two totals, and nothing of what makes them up outside their own
  projects: the sentence that says why their project starts nothing has to
  carry those numbers.

Turned down: *one queue over all projects*. A seat is bound to one project,
so an order between projects would decide only which project gets the last
free place under the cockpit's limit. That place goes to the first seat
that asks; a person steers it with the projects' own limits, or by holding
a queue.

**A connector signs in as a person** (2026-12-15). Claude's custom
connectors, and Claude Code, can sign in to `/mcp` over OAuth. A person
signs in on the cockpit's own page with the name and password they have,
is asked once whether to let the app in, and the app's tokens then open a
manager's seat that is that person's.

- *The cockpit is its own authorization server, written here, with no OAuth
  library.* `Domain\Connectors` holds the rules; `/oauth/authorize` is a
  page, `/oauth/token` and the two metadata documents under `/.well-known/`
  answer without a session. Turned down: `league/oauth2-server` and its
  bundle. They cover the code, PKCE and refresh tokens, a few hundred lines
  against one table, and not what MCP adds (the two metadata documents,
  client documents, `resource`, `iss`); they bring several packages, signed
  tokens the cockpit cannot end before they expire without keeping a list
  anyway, and a key pair to make, keep and replace.
- *An app is known by its client document* (a Client ID Metadata
  Document), read from its client address when a person signs in, with no
  redirect followed, five seconds and 64 KiB at most, and never from a
  private address (`NoPrivateNetworkHttpClient`; `symfony/http-client` is
  the one package this added). Nothing is cached and no app is kept in a
  table. Turned down: dynamic client registration, which the current
  revision of MCP deprecates and which is an address where anyone could
  make the cockpit write rows; and a client id typed into Claude's dialog,
  which is pasting again.
- *The hosts let in are a setting.* `COCKPIT_CONNECTOR_HOSTS`, `claude.ai
  claude.com` unless it is set; a request naming another host is refused on
  the page before the person is asked, and the cockpit makes no request
  there. Turned down: reading whatever address a request names, which
  would let a crafted link ask a person to let a stranger's app in, and
  point the cockpit's requests wherever a stranger liked. An `Origin` from
  one of these hosts passes `/mcp`'s check on to the token check.
- *A seat that is a person's.* A seat gets an owner. The person's yes makes
  a *connection* (this person let this app in, on this device) under a
  manager's seat of that person and that app, bound to no project; signing
  in again finds the seat, so its history stays in one place. `mayUse()` of
  a seat with an owner is its owner's, asked at each request, so a person
  taken out of a project takes their app out at its next request, and a
  project they are not in reads as one the cockpit does not have. It adds a
  project only for an admin, and it has no token of its own: none opens it,
  and none is given to it. What it does is a seat's deed (`by_person`
  false). Turned down: a seat for each project, chosen at the yes, which
  would be as many sign-ins as projects.
- *Tokens.* A code, an access token and a refresh token are each 64 hex
  digits from `random_bytes()`, handed out once and kept as a sha256. A
  code is good for a minute and once; an access token for an hour, and only
  at `/mcp` (`/work-items/v1` never asks for one); a refresh token is
  replaced each time it is used and is good for 30 days after. A code or a
  refresh token that comes back a second time ends its connection: one of
  the two who hold it should not, and the cockpit cannot tell which. PKCE
  is S256 only, and a redirect address is compared letter for letter but
  for a loopback address's port.
- *Ending.* The person ends a connection on their account page; ending the
  seat (an admin, on its page or with `seat:revoke`) ends all of its
  connections. A changed password ends none: the list is on the page where
  it is changed. Letting an app in and ending a connection are entries in
  the People log, which names the app and the seat and never a secret.
- *The cockpit says its address as the request named it*, as the trusted
  proxy vouches, in the 401 and both documents. No setting for a public
  address.

Left out: scopes (one kind of permission, a person's seat), OpenID
Connect, revocation and introspection addresses, apps in another site's
page (no CORS), a cockpit under a path, and OAuth for `/work-items/v1`.
Claude reaches a connector only from Anthropic's servers, at a public
https address on port 443, so a local cockpit still needs the stdio lines
or a tunnel.

**The cockpit holds its own tickets, and the files stay the truth**
(2026-12-15). This repository's workflow keeps its tickets as files and
relays every run to a cockpit, where they are the project `droost-cockpit`.

- *The workflow writes droost's run events.* Its log is
  `droost.run-event/1`, with droost's payloads: `preset` and `enforcement`
  on `run.started` (`cockpit-workflow`, so its runs are told from droost's,
  and `off`), droost's phase report on `phase.attempted` (each gate's
  verdict as its `status`, its reason as its `summary`), an `outcome` object
  on `run.completed`, `archived_run_id` on `run.reset`. The cockpit's
  reading of events did not change. Turned down: the cockpit learning a
  second schema (the contract document is held to droost's copy, and every
  reader of events would have two shapes to know for ever), and the log
  keeping its own schema while the relay translates (the log and the
  cockpit's record would differ). A hold is not relayed as a question: the
  workflow takes no answer from a cockpit, so a yes given there would
  release nothing.
- *The files are the truth and the cockpit a mirror.* The workflow works
  from a plain checkout with no cockpit; a ticket's move is part of the
  commit that reviews the change; the cockpit that would hold the queue is
  the one a run changes; and a cockpit that cannot be reached must never
  hold a run, which a queue read from it would. What it costs: a person's
  ready, done, new ticket and new words reach the cockpit only when
  `ticket:import --update` is run, and its board is behind until then; what
  a person does to these tickets in the cockpit is put back by the next
  `--update`; a run given up leaves its ticket in progress there until
  then; and each checkout relays its own log, with its own `cockpit.env`.
- *A person's moves reach the mirror through `ticket:import --update`*, at
  the cockpit's command line, where the actor is the operator. `--update`
  sets the file's state as it is, not through the table of moves, and asks
  no listener: the file is the truth, and a mirror that missed a step must
  still be made true. It is off unless given, for a project whose tickets
  live in the cockpit. A file's `priority` and `waits_on` are read as the
  workflow means them: the cockpit's priority is 100 less the file's, so a
  file that names none (100 to the workflow) is 0, and a place a person
  gave in the queue gives way to the file's order. Turned down: the
  workflow sending tickets over HTTP with the seat's token, or an event
  that moves a ticket to ready or done, either of which would have an
  agent's seat do the one thing the cockpit never lets it.
- *The address and the token are in `workflow/state/cockpit.env`*, as the
  `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN` droost reads, in the file
  `cockpit setup --env-file` writes, in a folder git ignores. Turned down:
  the levers (they cannot change during a run, and a token is not for git),
  and environment variables (one set in a shell follows a person into every
  checkout, and into the workflow's own tests).
- *The relay is droost's, in Node* (`workflow/lib/relay.mjs`): the log is
  the outbox, a cursor file the whole state, and the first failure stops
  the relay for that command, so a cockpit that is down costs one wait of
  at most 5 seconds.
- *The development cockpit holds it*, beside the demo. A re-seed empties
  it, and that loses only what was written in the cockpit alone (comments
  on these tickets): the tickets are files, the events a log, and the
  README's commands bring both back.

**The gates on a push run under ddev, through one command that reads the
levers** (2026-12-15). `workflow ci` runs every command the levers name
under `gates`, whatever changed, and `versions_agree`; the CI file starts
this directory's own ddev project on GitHub's runner and calls that one
command.

- *ddev on the runner*, so a push is checked by the same PHP 8.4 image, the
  same MySQL 8.4 and the same `ddev exec` lines as a developer's machine.
  Turned down: PHP and a MySQL service without ddev, which start sooner but
  would write the gates a second time, would need `.env.test`'s host `db`
  changed, and would check another build of PHP than the one the gates
  pass on here.
- *One command that reads the levers.* A gate added to the levers runs on
  the next push, and a test fails if the CI file writes a gate's command
  itself. Turned down: one step for each gate in the CI file (a new gate
  would not run on a push until someone remembered the file), and a script
  that both the levers and the CI file call (the levers would no longer say
  what a gate runs).
- *Every command, every push.* `when` is measured from a run's base commit,
  which a push lacks, and "skipped" on a push would read as green. A push
  that changes only a document pays for the whole check.
- *`versions_agree` and no other check.* It reads the checkout alone; the
  others judge a run's spec against its diff.
- *A failing gate does not stop the others*, and the log shows all a failing
  command printed, so one push shows everything that is wrong.
- *What a release will hold is tested here*: every entry `install.yaml`
  copies is tracked by git, and the cockpit's `Dockerfile` copies nothing
  `install.yaml` leaves behind (`AddOnTest`). An install of the add-on into
  a new ddev project on every push is TICKET-48.

**A gate is failing when its verdict is not one known not to fail**
(2026-12-15). `Runs::NOT_FAILING` holds `passed`, `reported`, `waived`,
`skipped`, `skipped-no-site` and `off`; every other verdict is failing, and
a gate with none is left out. Of droost's eight verdicts that names
`failed`, `error-tool-missing` and `error-tool-failed`, the three its
`GateStatus::blocksAdvance()` stops a phase on; of the workflow's four,
`failed` and `did_not_run`. The live run of 2026-12-15 read eight gates as
failing where two could not run, one passed and six were off.

- *An unknown verdict is failing, named with its own word.* A verdict a
  later droost adds that blocks then shows as failing at once, and one that
  does not block shows as failing until the list learns it, which is the
  safe side. Turned down: a list of the failing words, under which a new
  blocking verdict would read as fine.
- *Each gate's status is read, not the report's `tally` or `advance`.* The
  workflow's report has no labelled flag and a tally of its own, and
  `advance` is the phase's, not a gate's; one rule reads both writers.
- *A labelled pass is not failing.* It is a pass that examined nothing, and
  is counted as "passed measuring nothing", droost's own words.
- *The attempt's line counts what did not fail.* It names the failing gates
  and counts the rest by verdict, in the order passed, passed measuring
  nothing, reported, waived, skipped, skipped-no-site, off, as droost's
  summary line does: `failing phpcs, phpstan; 1 passed, 6 off`, or `no gate
  failed; 2 passed, 1 skipped`. It says `every gate passed` only when every
  gate passed and none was labelled, and `no gates` when the report held
  none. Six gates that are off are one count; the whole record names them.
- *No migration.* The line is made when it is read, so every stored event
  reads by this rule at once. The failing gates stored on a run are
  replaced at its next attempt, and the pages and the seat's health show
  them only for a run under way. Turned down: a migration re-reading each
  run's last attempt, for the few runs under way at the upgrade.

**A Scratchpad beside Knowledge, and its editor kept in the cockpit**
(2026-12-16). A seat that writes up where a piece of work stands, or lays
out a comparison for a person to read and correct, had nowhere to put it.
A knowledge entry is short and is never rewritten; a spec is what gets
built, and a change to it wants a person's approval; a comment is a line in
a ticket's log. A scratchpad is the fourth thing: long (up to 500,000
characters), for one project or for all, rewritten in place by a seat or a
person, and the newest one is the current scratchpad, which the Scratchpad
link opens. The owner asked for it in the cockpit itself and not in an
extension, with nothing in it that belongs to one company or one tracker.

- *One table, `scratchpads`, and one service, `Domain\Scratchpads`.* Who
  first wrote it (`author`), who last did (`updated_by`) and whether that
  was a person (`by_person`) are kept as a spec's revision keeps them.
  Reach is the cockpit's: the service takes the actor, a person or a seat,
  and another project's scratchpad is answered as one that is not there, in
  the same words. The pages are under `/scratchpad` and not under a
  project, since the current one may be about every project; the link is
  in the cockpit's bar, after Activity.
- *A rewrite names the revision that was read.* A seat and a person edit
  the same text, and the second to save would replace the first's words
  unseen. `revision` counts the writes; `scratchpad_get` and the Edit form
  carry it, and a rewrite that names another is refused with a 409 that
  says which revision it is at and by whom, and that nothing was saved.
  The row is read `FOR UPDATE` inside the unit, so of two rewrites that
  arrive together one waits and is then refused. The Edit form shown again
  after a refusal keeps what was typed and the revision it was opened at,
  so sending it again is refused again. Turned down: a hash of the text as
  the token (a longer value to carry, and it says nothing a person can
  read); the time of the last change (two writes in one second); keeping
  every revision as a spec does (a 500,000-character document rewritten
  through a working day is not what a history is for); merging two
  rewrites.
- *Newest written, not newest changed.* The current scratchpad is the one
  with the highest id. Rewriting an older one does not bring it to the
  front: correcting last week's comparison should not replace today's
  status on the page a person opens.
- *Removing is as for a spec.* A person's, from a page that asks once
  more; the row is kept and marked, and the Removed log has a line of kind
  `scratchpad` with its number. No tool removes one. A removal of a
  scratchpad of no project is read on the log by an admin, as a seat's of
  no project is.
- *Lengths are refused, not cut.* A title over 120 characters, a summary
  over 400, a source line over 255, a body over 500,000 and anything that
  is not valid UTF-8 are refused with nothing saved, where `Knowledge` cuts
  a title at 255: a document cut short without a word is worse than one
  sent again. Characters are counted, and a form's two-character line end
  counts, and is kept, as one.
- *The editor is TOAST UI Editor 3.2.2 (MIT), kept under
  `public/toastui-editor/`.* A long document in a bare box is hard to
  write; the editor gives a toolbar and a preview beside the Markdown. Its
  script, its two stylesheets and a note of where each came from, with its
  sha256 and the licence, are in the repository and served by the cockpit:
  the pages' Content-Security-Policy allows scripts and styles from the
  cockpit alone, and was not changed for it. `public/scratchpad-editor.js`
  starts it, since the policy allows no inline script but the theme's, and
  starts it with `usageStatistics: false`: by default the editor reports
  its use to Google Analytics, and the policy would stop that request even
  if the option were dropped. The folder is not `public/vendor/` because
  the repository ignores every folder of that name.
- *The form is the textarea.* The editor takes the box's place when its
  script runs and copies its Markdown back into the box on every change
  and on submit, so what is posted is the box, with scripts on or off, and
  the rule and its refusals are one. It opens as Markdown, so opening a
  scratchpad does not rewrite its text. The editor's own preview shows
  HTML in the text as markup, after its sanitiser; the saved page shows it
  as text, as every page does.
- Turned down: loading the editor from its maker's CDN (another site in
  the policy, and a page that works only with the network); the npm
  package, which needs eight ProseMirror packages beside it and a build
  the cockpit does not have; a preview drawn by the server as the person
  types, which is a request for every pause in typing; writing an editor.

**Research beside the Scratchpad, in parts that are always there**
(2026-12-17, TICKET-72). The owner: "We should have a research area. This
is similar to scratchpad but needs to be when asked to research". A
scratchpad holds anything, so a reader cannot tell a finding from a note,
nor what in it was checked. A piece of research is read later, by someone
who decides something on it, and they need the question, where the answer
came from, how sure it is and how old it is, in the same place every time.

- *Built as a scratchpad is, and not as a kind of scratchpad.* One table,
  `research`, one entity, `ResearchPiece`, and one service,
  `Domain\Research`, with the scratchpad's rules word for word where they
  apply: for one project or for every project, reached by whoever may use
  its project and answered to anyone else as one that is not there, who
  wrote it and who last did, a `revision` that a rewrite must name, lengths
  refused and not cut, removed by a person from a page that asks once
  more, with a line of kind `research` in the Removed log, and by no tool.
  Turned down: a `kind` column on `scratchpads`. Every reader of that
  table would have to leave research out, the Scratchpad's "current" one
  could become a piece of research, and turning research off would mean
  hiding rows of a table that is on.
- *The parts are columns.* The question, the sources, what is verified,
  what is only inferred, how old the data is, the decisions left open and
  the findings are each a column, and the page draws all seven headings in
  one order from `Research::PARTS`. An empty part keeps its heading and a
  line that begins "Missing." and says what is not there; a tool's answer
  names the empty ones in `missing`. Turned down: one Markdown text whose
  headings the page looks for. A heading spelt another way would read as a
  missing part, and a seat would be told to format a document where it can
  be asked for a field. A title and the question are needed, since a piece
  with no question is a scratchpad; every other part may be empty, because
  research with no source written down is better kept and marked than
  refused and lost.
- *Verified and inferred are two parts, not a mark on each line.* What
  the reader needs first is which of the two a claim is, and two parts say
  it without a notation a seat has to keep to.
- *No current piece.* The Scratchpad's link opens the newest one, since a
  scratchpad says where work stands now. Research is looked up: the link
  opens the list, newest written first, each with its question and how old
  its data is, and `research_get` needs an id.
- *A rewrite changes the parts it names.* `scratchpad_rewrite` takes the
  whole text. A piece has eight parts, and a seat that corrects one should
  not send, and risk changing, the other seven: a part left out stays as
  it was. The revision is the piece's, not a part's, so a rewrite of one
  part is still refused when another part changed since it was read.
- *The Scratchpad's editor, on the findings alone.* The form loads the
  same files and the same script, `public/scratchpad-editor.js`, which
  takes the one box that carries its attribute. The other parts are plain
  boxes of Markdown: they are short, and seven editors on one form is a
  page nobody can scroll. Nothing was added under `public/`.
- *Turned off by a lever in the environment.* The ticket asks for a
  module that can be on or off. The cockpit has no modules: what it lets
  be turned off is a line of its environment, as `COCKPIT_LIVE_STREAMS`
  and `COCKPIT_PERSON_ONLY_ANSWERS` are, so Research got one,
  `COCKPIT_RESEARCH`, on unless it is 0. Off, each of its pages answers
  "not found", `CoreNav` yields no link and `Mcp\ResearchTools` yields no
  tool, so a call to one is a call to a tool that is not there. The table,
  its rows and the service are untouched, and an extension that asks for
  `Domain\Research` still gets it. The tools are in a provider of their
  own, beside `CoreTools`, so that the switch is one line in one place.
  Turned down: a settings page and a switch for each person or project
  (the cockpit has neither a settings table nor a page for one, and
  TICKET-74 asks for modules a project turns on, which is where a switch
  kept in the database belongs); leaving the migration out when it is off
  (the schema would then depend on a setting).
- Left out, as for a scratchpad: research in `knowledge_search`, an event
  for one that was written, the text a part had before a rewrite. A piece
  is not tied to a ticket.

**Code behind a page: a named block is drawn by a component, from a
folder of its own** (2026-12-30, TICKET-83). The owner asked for "code
behind", after ASP.NET, with Drupal's single directory components as the
model: a page's Markdown names a component and gives it attributes, and
PHP behind it draws what stands there. The cockpit is Symfony with Twig,
so it is that shape and not Drupal's SDC.

- *A fenced block, and not a tag.* The owner's first thought was a tag
  (`<user …>`), and he said a fenced block is fine "if we needed and it
  made sense". It is needed twice over. A page refuses HTML of any kind
  when it is saved, and a tag is HTML to the parser: letting one tag
  through means a list of allowed tags, which is what the rule below
  turned down. And the editor, in its WYSIWYG mode, hands a tag it does
  not know to the browser's parser and keeps only what is inside it, so
  the tag and its attributes are gone at the next save; a fenced block's
  first line is its language to the editor, kept whole there and back
  (run in a browser with the editor as vendored: the text came back the
  same). A fenced block is also what a chart already is, so no page that
  is written changes: `chart` alone stays, and is the chart component.
  The attributes are a JSON object, as a chart's figures are, and not a
  syntax of their own. Turned down: a tag; a shortcode in a line
  (`[[ticket …]]`), which the parser does not know and a pattern would
  have to find, inside code too; attributes on the block's first line,
  which is one line and has no place for a list.
- *The code is in files, and a page holds a name.* A component is a class
  (`Extension\PageComponentInterface`) found by its tag, as every other
  socket is. `Domain\PageComponents` keeps them by name, and a block's
  name is a key of that list and nothing else. A chart's `source` is the
  same: a named function (`Extension\PageSourceInterface`), looked up
  among the sources there are. So nothing a page holds is run: SQL or PHP
  written as a source is a name there is none of, refused when the page
  is saved and shown as code if a row holds it all the same. Turned down:
  a query in a page (a seat writing SQL that runs with the cockpit's
  reach, for every reader); a template in a page, which the decision
  below turned down and this one does not undo.
- *One folder: the class, its template, its stylesheet.* That is the part
  of the single directory component that carries over. The template is
  `<name>.html.twig` beside the class, found by a Twig loader that asks
  the list where the component of that name lives
  (`Twig\ComponentLoader`), so an extension configures no path; the
  stylesheet is `<name>.css` beside it, and the cockpit serves every
  component's as one sheet (`/pages/components.css`), since a folder
  under `src/` or `extensions/` is not under `public/` and the pages'
  policy allows a stylesheet of the cockpit's own and no other. Turned
  down: Symfony UX's Twig components (a dependency and an attribute
  syntax in templates, for what three methods do); a stylesheet tag in
  each component's output (a page with ten tickets would link it ten
  times); a schema file for the attributes, as SDC has (`check()` in PHP
  says the same and can say why).
- *The chart moved onto the socket.* `Domain\Chart` still checks the
  figures and writes the drawing. What draws it in a page is now
  `Component\Chart\ChartComponent`, in a folder with its template and
  the styles that were in `cockpit.css`, moved as they were, so a chart
  has the colours it had. The cockpit's own component uses the socket an
  extension does, as its panels and tools do, and an extension's
  component that takes the name of one of the cockpit's own is not used:
  a page that says `chart` must not be redrawn by whatever was installed.
- *A component is handed who is reading.* Until now what drew a page was
  handed its content alone, which was right while content was the same
  for everyone. A component reads what is so, and a page about every
  project is read by people who are not in the project a block names. So
  `PageContent::html()` takes the reader, the `page_content` filter gives
  it the person signed in, and a component asks `mayUse()` before it
  reads. Where the reader may not see it, the place holds one line,
  "There is nothing to show here.", the same line as for a thing that is
  not there: a different line would tell a reader that the ticket exists.
  For the same reason `check()` is not told who is saving and refuses
  only what the block says: a refusal for a project or a ticket that is
  not there would tell a writer what is in a project they are not in.
  Turned down: hiding the whole page from a reader who may not see one
  block; drawing with the writer's reach (a page would show a seat's
  project to everyone who reads it).
- *Shared, and draws only.* A component belongs to no one page, and it
  takes no input: no form, no filter, no button. A page with behaviour
  of its own is still an extension's page, with a controller, a form and
  a CSRF token. Turned down for this version: a code-behind file for one
  page (code a seat could then ask for by writing a page, with nowhere
  to review it); a component in a sentence or a table cell; components
  in a ticket, a comment, a spec or a knowledge entry, which the `md`
  filter draws and which stay as they are; a component for a person.
- *Drawn at every read, and nothing kept.* A count that was right when
  the page was saved is the thing this is for replacing. So an earlier
  version of a page is drawn with what is so now, and `page_get` answers
  the block as it was written. `PageContent::check()` now reads the
  content with the parser and no longer draws it: a component draws when
  a page is read, for its reader, and never when it is saved. A
  component that fails leaves one line and a line in the log, and the
  rest of the page is drawn; a row that names a component which is gone
  shows the block as code.
- *Twenty a page, and how a refusal names a block.* The limit that was
  20 charts is 20 components, charts among them: each is a read of the
  database at every read of the page. A refused chart is still said by
  its number among the page's charts, in the words it always had; any
  other component by its number among the page's component blocks, with
  its name and what it takes.
- *What this changes in the decision below.* A page is still content a
  seat writes and never code: it holds a name and attributes, and the
  cockpit's own template still draws every page. What is no longer so is
  that a page's content is the same for everyone and fixed when it is
  written, and that anything drawn from what the cockpit holds must be
  an extension's page: a block of it can now be a component.

**A page is content a seat writes, and never code** (2026-12-17,
TICKET-73). The owner: "We need a page functionality in which you can
create pages in code using whatever the user needs. Reports etc". Until
now a new page was code: a controller and a template in the application,
or an extension that is built and installed. That is right for a page
with behaviour and far too much for a report asked for this afternoon,
which landed in the Scratchpad: one stream of working notes, with no
address a person would keep and no chart.

- *Content, drawn by the cockpit.* A page is a row: a title and its
  content, written through `page_write` and shown at `/pages/<id>` on the
  next request. There is nothing to build because nothing of the page is
  code: the cockpit's own template draws every one. Turned down: a page
  as a Twig template or a file a seat writes into the application. A
  template is code that runs in the cockpit with the cockpit's reach, a
  file needs a deploy or a shared disk, and neither is listed, revised at
  a revision or removed as everything else a seat writes is.
- *Markdown and chart blocks, and not a list of typed blocks.* The
  content is one Markdown text, as a scratchpad's is: a table of figures
  is a Markdown table, and a chart is a fenced block marked `chart`. A
  seat already writes Markdown, a person can read the source, and one
  text is one thing to revise at a revision. Turned down: content as a
  JSON list of blocks (text, table, chart), which makes every paragraph a
  structure and gives a seat a format to get wrong.
- *What a page may hold is refused when it is written, and not only made
  safe when it is drawn.* A page is written by an agent and shown to a
  person signed in, on the cockpit's own origin, so script in one would
  act as that person. Three layers keep it out, and each is enough for
  script by itself. `Domain\PageContent::check()` parses the content with
  the parser it is drawn with and refuses HTML of any kind, an image, and
  a link to anything but an http, an https or a mailto address or one
  with no scheme; it reads the parser's own nodes, so what stands inside
  code is text and is kept, and a tag spelt in a way a pattern would miss
  is still the parser's HTML node. `PageContent::html()` draws with the
  settings the `md` filter has, HTML shown as text and an unsafe link
  given no address, so a row written past the rules draws nothing live.
  And every page is sent with the policy that runs only the cockpit's own
  scripts. The ticket asks that a page which asks for more is refused and
  told that an extension is the way, which the second and third layers
  alone would not do: they would show the markup as text and say nothing.
  All HTML is refused, a `<br>` included, and not a list of dangerous
  tags: a list is what an attacker reads for the tag it left out, and a
  seat that is refused a `<br>` is told so and writes a line break.
- *Images are refused.* The ticket names text, tables and charts. An
  image is a request the reader's browser makes to an address a seat
  chose: from elsewhere the policy would not show it, and from the
  cockpit itself it is a request made as the person. A row that holds one
  all the same is drawn as the words that describe it.
- *A chart is figures, and the cockpit draws it.* A seat gives
  `{"type", "title", "labels", "series", "unit"}` and never a drawing.
  `Domain\Chart` checks the figures (a bar or a line chart, 1 to 60
  labels, 1 to 6 series, one number for each label, nothing else in it)
  and writes the SVG: every element is the cockpit's and every word is
  escaped. The drawing names no colour. Each series has a class,
  `chart__s1` to `chart__s6`, and `cockpit.css` gives each one of the
  design system's variables, which are `light-dark()` values, so the
  chart follows the theme with nothing drawn twice. Under the drawing is
  a table of the same figures, always shown: a reader who cannot see the
  drawing, or who wants the number, has every figure, and the drawing's
  label says where they are. Turned down: a charting library in the
  browser (a script, and a second copy of the colours); an SVG a seat
  writes (markup from an agent, which is what is refused); a chart drawn
  from a Markdown table above it (which table, and which column, is a
  convention a seat has to keep to); more kinds of chart before anybody
  has asked for one. A chart the cockpit cannot draw is refused when the
  page is written, by its number on the page, with the reason; another
  kind is told that an extension is the way.
- *Every version is kept, whole.* The ticket asks that earlier versions
  are kept, which a scratchpad and a piece of research do not do. Each
  write and each rewrite adds a row to `page_versions`, never rewritten,
  as `spec_revisions` is; the `pages` row holds the page as it stands, so
  the list and a read need no join. An earlier version is read through
  `page_get` with its `revision` and at `/pages/<id>/versions/<n>`.
  Turned down: keeping the difference between two versions (a version
  could then be read only through every one before it).
- *A person reads and removes; a seat writes.* The ticket asks for a tool
  that writes and a tool that revises, so there is no form: a person who
  wants a page changed says so to the seat that wrote it. Removing is a
  person's, from a page that asks once more, with a line of kind `page`
  in the Removed log, and by no tool, as for everything else.
- *The rest is research's, word for word:* for one project or for every
  project, reached by whoever may use its project and answered to anyone
  else as one that is not there, a `revision` that a rewrite must name,
  lengths refused and not cut, a link in the bar that opens the list, and
  a lever in the environment, `COCKPIT_PAGES`, that turns the addresses,
  the link and the tools off and leaves the rows.
- Left out: a form for a person, images, a third kind of chart, two
  versions compared, pages in `knowledge_search`, an event for one that
  was written, a page as a dashboard panel.

**A to-do list a seat writes and a person crosses off** (2026-12-16). An
agent that finds something only a person can do (a decision, a sign-in, a
call to make, a thing to look at on Thursday) had nowhere to leave it that
the person would see and tick. A question waits on an answer inside a run;
a ticket is work for an agent; a scratchpad is a document. A to-do is a
line: a title, a description in Markdown, a time it is due, tags, for one
project or for all. The owner asked for it in the cockpit itself, with
nothing in it that belongs to one company or one tracker.

- *Crossing off is a person's.* A to-do says what a person has yet to do,
  and it says so only while nobody else can tick it. An agent that could
  cross off what it wrote would cross off what it believed was done, and
  the list would become the agent's account of the person's day.
  `Todos::done()` and `reopen()` take a person, on the page, or a
  manager's seat, which is a person's desktop app and asks them before a
  tool that writes; an agent's seat is refused with a 403 that says so and
  tells it what it may do instead: leave it open and say what it did in the
  description. `todo_done` and `todo_reopen` are manager's tools, so an
  agent's seat is not shown them. Turned down: letting the seat that wrote
  a to-do cross it off; a third state, "the agent says it is done", for a
  person to confirm (a description says that already).
- *A manager's tool may say its own refusal.* An agent's seat that called
  a manager's tool was told one line, about tickets and runs. `Tool` takes
  an optional `refusal`; the two to-do tools give the rule's words, and
  every other tool is refused as it was.
- *Crossed off once.* Crossing off one that is crossed off changes
  nothing and keeps the first time and name, so a click sent twice, or a
  desktop app that repeats a call, does not rewrite when it was done.
  Putting back empties both. Neither counts as an edit: `updated_at` is
  for the words, the time due and the tags.
- *Every time is UTC, and a date alone is 09:00 UTC.* The cockpit sets UTC
  at its kernel, writes and shows every time in UTC, and has no time zone
  to configure. A time due that names an offset is that moment, kept as
  UTC; one that names none is UTC. A date alone has to mean some hour, and
  midnight would mark a to-do overdue through the whole day it is due, so
  it is 09:00, the morning of that day. A number and `m`, `h`
  or `d` counts from now. Anything else ("tomorrow", `31/12/2026`, a date
  that does not exist) is refused with the three forms named: a guessed
  date is worse than none. Turned down: a time zone for the cockpit or for
  each person, which is its own piece of work and would change every time
  on every page; reading free words.
- *The list keeps seven days of what was crossed off.* The open ones come
  with those that have a time first, soonest first, then the undated; the
  crossed off ones newest first, the last seven days' unless all are asked
  for, with a count of the rest, so the page and a tool's answer stay short
  and nothing is hidden without a word. "Overdue" is open and past its
  time, and is worked out when it is asked, not kept.
- *Tags are a list on the row.* At most ten, each one line of at most 40
  characters, kept as JSON text; the same tag twice, whatever its case, is
  one. A tag holds no comma, because the form takes tags as words between
  commas and would split it at the next edit. Turned down: a table of
  tags, for a filter over a list this short.
- *Lengths are refused, not cut*, as a scratchpad's are: a title over 200
  characters, a description over 20,000, and anything that is not valid
  UTF-8. Each refusal says nothing was saved.
- *Reach, removing and the pages follow the scratchpads.* The service
  takes the actor; another project's to-do is one that is not there. A
  person removes one from a page that asks once more, the row is kept, and
  the Removed log has a line of kind `todo`. The pages are under `/todo`,
  with the link after Scratchpad. Crossing off is a form with a token of
  its own on each row, never a link.
- *The dashboard shows what is due soon, or nothing.* A panel lists the
  open to-dos that are overdue or due within 24 hours and links to the
  page; with none it is not there, so a cockpit that uses no to-dos looks
  as it did. It has no button: the dashboard refreshes itself, and a form
  in it would be replaced under the pointer.
- Not built: reminders that pop up or are mailed, to-dos that come round
  again, a to-do for one person. The README says so.

**A Vault that is a person's alone, where removing is deleting**
(2026-12-16). A person who works with agents has passwords and keys to keep
near the work, and the one place they must not be is where an agent can
read them: a scratchpad, a to-do, a ticket and an entry are all read by
seats. The owner asked for a Vault in the cockpit itself, with nothing in
it that belongs to one company. Its cryptography was designed and tested
in another product of the owner's, and is carried over function by
function; nothing in it is new, and all of it is libsodium.

- *The cryptography, in five lines.* Each vault has a key pair. Adding an
  item seals its name and value to the public key (`crypto_box_seal`), so
  adding needs no password. The private key is kept locked
  (`crypto_secretbox`) under a key made from the vault password with
  Argon2id (`crypto_pwhash`, at libsodium's moderate cost: 3 passes over
  256 MiB), and the salt and the cost are in the row beside it, so a later
  version can raise the cost at the next change of password. Showing an
  item unlocks the private key for that one request; nothing unlocked is
  kept in a session, a cookie, a cache, a file or a log, and the keys are
  zeroed (`sodium_memzero`) once used. The password is never stored.
- *What is not encrypted:* an item's name and its dates, so the list is
  drawn without the password. The page says not to put a secret in a name.
  The name is sealed in beside the value as well, so a sealed value moved
  under another name in the table does not open as that name.
- *A person's alone.* Every rule of `Domain\Vaults` takes whoever asks and
  refuses all but a `User`, a person signed in, before it reads anything.
  `isPerson()` would not do: the operator at the command line answers it
  TRUE. A manager's seat is refused though it is a person's desktop app,
  and so is a person's own connector: a program that can show a value can
  be asked to by whatever it reads. An admin is a person like any other
  here: another person's item is "no such item in your vault", in the
  words an id nobody has gets, and whether it exists is not theirs to
  learn. `Vaults` is not on `Cockpit`, which is what the tools, the API and
  the commands hold; only `VaultController` calls it. There is no MCP tool,
  prompt or resource, no command, no API route, no event, no dashboard
  panel and no entry in a search, and `VaultTest` holds each of those.
- *Removing here is deleting.* Everywhere else what a person removes is
  hidden and kept, so a mistake can be put right and a log can say what
  was there. A secret a person removed must be gone: a kept row is a kept
  secret, and the person was told it left. `Vaults::remove()` deletes the
  row, for the vault password, and does not go through `Removals`: the
  Removed log would otherwise hold the item's name for everyone who reads
  it. What MySQL's own files (its undo and binary logs) and a backup still
  hold after that is the sealed bytes, and is outside the cockpit.
- *No line in any log.* The logs under Activity, on the Agents page, are
  read by other people,
  and the people's log shows its entries of no project to everyone. An
  item's name is its person's as much as its value is, so adding, showing
  and removing write nothing anywhere. Turned down: a log of the person's
  own, which is a list of names and times a thief of the database would
  read first.
- *Five wrong passwords, then a minute.* The count and the time to wait
  until are columns of the vault's row, so they outlive a restart and are
  one vault's, not one address's. A try reads the row `FOR UPDATE` in its
  own transaction and keeps the count before it refuses, so two requests at
  once are tried one after the other and neither is free; a refusal thrown
  inside the unit would have undone the count with it. During the wait
  nothing is tried and nothing is counted, and the right password is told
  how many seconds are left. A minute is short on purpose: Argon2id is
  what makes guessing slow, and a long lock would let anyone who can reach
  the form keep a person out of their own vault.
- *The password is asked every time.* Nothing remembers that a vault was
  just opened. Each Show and each Remove is a POST with the vault password
  and a token of its own, and the value is in the answer to that POST: not
  in an address, not in a redirect, not in a flash, which the session
  would keep until the next page. A refusal is drawn in the same answer
  for the same reason. Every answer under `/vault` is sent with
  `Cache-Control: no-store`, the redirect to sign in among them.
- *Traces.* Each parameter that carries a vault password, a value or a key
  is marked `#[\SensitiveParameter]`, so the page PHP draws for an error
  while the cockpit is being developed, and a trace in a log, name the
  parameter and not what it held. Doctrine's log of queries holds what is
  written to the tables, which is the sealed bytes and the names.
- *A value is text.* It is kept exactly as given, up to 16,384 bytes, and
  must be valid UTF-8, which the design carried over did not ask: there a
  value that was not would have been changed as it was sealed, and here it
  is refused instead. A name is one line of at most 120 characters, and
  one vault has it once, whatever its case.
- *A vault password is 12 to 1024 characters*, typed twice, and is not the
  sign-in password: a password that opens the pages is typed often and on
  shared screens, and resetting it must not open the vault. Changing the
  vault password locks the same private key again under a new salt, so the
  items are not touched.
- Turned down: unlocking for a while, with the key in the session (the
  one thing the design exists to avoid); one key for the whole cockpit, in
  its environment (whoever runs the cockpit could then read every vault,
  and so could anything that reads its settings); encrypting the names (a
  list that needs the password is a vault that is unlocked to be looked
  at); a manager's tool that shows a value after the person says yes in
  their desktop app (the value would then be in a conversation, and in
  whatever keeps it); recovery by an admin or by a second key (a second
  way in); hiding a removed item and keeping its row.
- Not built: recovery, sharing, export and import, a second factor,
  editing in place. The README says so.

**A one-time sign-in link, made on the host and nowhere else**
(2026-12-17). The owner works with an agent that drives the browser for
them. A build of the cockpit signs everyone out, and the agent must not be
given the person's password to sign them back in. Drupal has had the
answer for years: `drush uli`. `cockpit user:login <name>` is the same
thing here.

- *It is the host's alone.* Whoever runs a command on the host can set
  anyone's password already (`cockpit user:password`), so a link gives the
  host nothing it lacked. Anywhere else it would be a new way in: a page
  that makes one lets an admin be anyone without a trace in that person's
  password, and a tool that makes one lets a seat become a person, which
  is the line the cockpit draws everywhere. So the rule
  (`Domain\LoginLinks`) is not on `Cockpit`, takes the operator and
  refuses every other actor, and a test reads the source for who names it.
- *How it is kept and used up.* The token is 32 random bytes. The table
  `login_links` holds its SHA-256, whose it is, and three times: made,
  runs out (five minutes after), used. A fast hash is right here: the
  token is random and whole, not a password a person chose. A link is
  taken by one `UPDATE` that sets `used_at` where it is empty and the link
  has not run out, and the count of rows it changed says who won: two
  requests at once cannot both sign in. Making a link deletes the
  person's earlier ones.
- *It signs in as the form does.* The route hands the person to Symfony's
  own sign-in (`Security::login()`) on the form's firewall, so the
  session's id is renewed and every listener of a sign-in hears it, the
  one that notes the time among them. Nothing about a session opened by a
  link differs from one opened by a password, and a changed password ends
  it as it ends the others.
- *One sentence for three failures.* Used, run out and never made are not
  told apart, so the answer says nothing about which tokens exist. The
  tries are counted by the sign-in form's own limiter, by address: a link
  names nobody until it works.
- *The token is the address, so the address is kept out of what the
  cockpit writes.* Symfony's router logs each request's address and
  parameters. A processor on every logger cuts the address after
  `/login/once/` and takes the token of the link being asked out of
  whatever else holds it, an error's words among them. The answers say
  `no-store` and `no-referrer`. The people's log says a link was made and
  used, and holds neither the token nor its hash. What the cockpit cannot
  reach, it says: a web server's access log and the browser's history keep
  the address, of a link that is by then used up or five minutes from
  running out.
- *`--open` opens where the browser is.* The command gives the link to
  `open`, `xdg-open` or the program `COCKPIT_BROWSER` names, and prints no
  token. Under the ddev add-on it runs in a container, which has none, so
  the add-on's host command takes the link from the container and opens it
  on the host.
- Turned down: Symfony's own login links (`login_link`), which sign the
  person's name and a time into the address and keep nothing, so a link
  cannot be ended by a newer one or be seen to have been used, and works
  until it runs out unless every use is counted in a cache; a link in a
  POST's body (it must open from a terminal and a browser's address bar);
  a link that lasts as long as a person chooses, or lands on a page they
  name (an address to send someone to is one more thing to get wrong);
  keeping the token to print it again.
- Not built: a link a person asks for on a page or is mailed, a second
  factor. The README says so.

**The patch releases that close what a dependency audit named**
(2026-12-17). A dependency scan named eleven advisories in the lock file,
and `composer audit --locked` named more: 62 advisories over 16 packages,
ten of them high. One command moved the lock file,
`composer update "symfony/*" twig/twig league/commonmark --with-dependencies`,
and after it the audit names none. 46 packages moved; none was added or
removed.

- *Nothing that is required changed.* Every Symfony component stays in
  `7.4.*`, Twig in 3 and commonmark in `^2.10`. The project's Composer
  setting `bump-after-update` wrote `^2.10.14` for commonmark after the
  update; that line was put back and the lock file's hash with it, so
  `composer.json` is what it was and `composer validate` still finds the
  lock file its own. Raising a floor is a choice about what is required,
  and this was a patch update.
- *`league/commonmark` is named in the command.* It is required by name,
  so an update of `symfony/*` and Twig with their dependencies does not
  reach it, and its three advisories would have stayed.
- *The sixteen packages the audit named*, with what each left, what it
  reached, and what that closed. An advisory is named by its CVE, or by
  Packagist's own number where it has none; one CVE can be named under two
  packages, and the audit counts it under each.

| Package | From | To | Advisories closed |
|---|---|---|---|
| `league/commonmark` | 2.10.7 | 2.10.14 | 3 (2 medium, 1 low): PKSA-2bmm-q557-5vc9, PKSA-m1cp-gj4q-vmzp, PKSA-r8hh-2rbv-9n38 |
| `symfony/browser-kit` | 7.4.23 | 7.4.27 | 2 (1 high, 1 medium): CVE-2026-149651, CVE-2026-151723 |
| `symfony/cache` | 7.4.23 | 7.4.27 | 2 (2 high): CVE-2026-149635, CVE-2026-149637 |
| `symfony/doctrine-bridge` | 7.4.22 | 7.4.26 | 1 (1 medium): CVE-2026-133759 |
| `symfony/dom-crawler` | 7.4.22 | 7.4.27 | 1 (1 low): CVE-2026-151724 |
| `symfony/error-handler` | 7.4.22 | 7.4.27 | 1 (1 medium): CVE-2026-149630 |
| `symfony/framework-bundle` | 7.4.23 | 7.4.27 | 4 (3 medium, 1 low): CVE-2026-133745, CVE-2026-133747, CVE-2026-133762, CVE-2026-149621 |
| `symfony/http-client` | 7.4.26 | 7.4.27 | 7 (6 medium, 1 low): CVE-2026-149624, CVE-2026-149625, CVE-2026-149626, CVE-2026-149634, CVE-2026-149651, CVE-2026-149652, CVE-2026-151737 |
| `symfony/http-foundation` | 7.4.23 | 7.4.27 | 8 (3 high, 4 medium, 1 low): CVE-2026-149601, CVE-2026-149602, CVE-2026-149603, CVE-2026-149622, CVE-2026-149628, CVE-2026-150267, CVE-2026-151222, CVE-2026-151726 |
| `symfony/http-kernel` | 7.4.23 | 7.4.27 | 7 (2 high, 5 medium): CVE-2026-133743, CVE-2026-149617, CVE-2026-149618, CVE-2026-149623, CVE-2026-149630, CVE-2026-149636, CVE-2026-149646 |
| `symfony/monolog-bridge` | 7.4.22 | 7.4.27 | 1 (1 medium): CVE-2026-149630 |
| `symfony/routing` | 7.4.23 | 7.4.27 | 5 (4 medium, 1 low): CVE-2026-133746, CVE-2026-133754, CVE-2026-149619, CVE-2026-149620, CVE-2026-149621 |
| `symfony/security-bundle` | 7.4.23 | 7.4.27 | 4 (1 high, 3 medium): CVE-2026-149612, CVE-2026-149632, CVE-2026-149649, CVE-2026-149650 |
| `symfony/security-core` | 7.4.23 | 7.4.27 | 3 (2 medium, 1 low): CVE-2026-133753, CVE-2026-149612, CVE-2026-149627 |
| `symfony/security-http` | 7.4.23 | 7.4.27 | 4 (1 high, 3 medium): CVE-2026-134790, CVE-2026-149629, CVE-2026-149632, CVE-2026-151728 |
| `twig/twig` | 3.30.0 | 3.31.1 | 9 (4 medium, 5 low): CVE-2026-133763, CVE-2026-133764, CVE-2026-133765, CVE-2026-133766, CVE-2026-133767, CVE-2026-133768, CVE-2026-133770, CVE-2026-133771, CVE-2026-133772 |

- *The other thirty moved with them*, as dependencies or as `symfony/*`,
  and closed nothing the audit named:

  - `doctrine/collections` 3.1.0 to 3.1.1
  - `masterminds/html5` 2.12.0 to 2.13.0
  - `monolog/monolog` 3.13.0 to 3.14.0
  - `symfony/asset` 7.4.8 to 7.4.27
  - `symfony/config` 7.4.23 to 7.4.27
  - `symfony/console` 7.4.23 to 7.4.27
  - `symfony/css-selector` 7.4.22 to 7.4.26
  - `symfony/dependency-injection` 7.4.23 to 7.4.27
  - `symfony/dotenv` 7.4.18 to 7.4.27
  - `symfony/filesystem` 7.4.23 to 7.4.27
  - `symfony/finder` 7.4.23 to 7.4.27
  - `symfony/password-hasher` 7.4.8 to 7.4.25
  - `symfony/polyfill-intl-grapheme` 1.43.3 to 1.44.1
  - `symfony/polyfill-mbstring` 1.43.3 to 1.44.1
  - `symfony/polyfill-php83` 1.43.0 to 1.44.1
  - `symfony/polyfill-php86` 1.43.0 to 1.44.1
  - `symfony/process` 7.4.22 to 7.4.27
  - `symfony/property-access` 7.4.23 to 7.4.27
  - `symfony/property-info` 7.4.23 to 7.4.27
  - `symfony/rate-limiter` 7.4.23 to 7.4.26
  - `symfony/runtime` 7.4.23 to 7.4.26
  - `symfony/security-csrf` 7.4.8 to 7.4.25
  - `symfony/stopwatch` 7.4.8 to 7.4.25
  - `symfony/string` 7.4.22 to 7.4.27
  - `symfony/twig-bridge` 7.4.22 to 7.4.26
  - `symfony/twig-bundle` 7.4.21 to 7.4.26
  - `symfony/type-info` 7.4.23 to 7.4.26
  - `symfony/var-dumper` 7.4.22 to 7.4.26
  - `symfony/var-exporter` 7.4.22 to 7.4.27
  - `symfony/yaml` 7.4.23 to 7.4.27

- *`config/reference.php` changed with them.* Symfony writes that file
  itself when the cache is warmed, from the configuration its bundles
  declare; the new releases declare some arrays' keys less exactly. It is
  kept as they write it, since the next warm-up would write it again.
- *A test holds the floor* (`DependenciesTest`): each of the sixteen is
  locked at or above the first release its advisories do not name, the
  families stay in their branches, and the lock file is the lock of this
  `composer.json`. The audit itself asks Packagist for today's advisories
  and is run by hand: `ddev exec -d /var/www/html/droost-cockpit composer audit --locked`.
- *Which eleven the scan meant is not known here.* The scan's own numbers
  were not at hand; it named packages the audit names too, and it is the
  scan run again that says none of the eleven is left.

**A form goes back only to a path of the cockpit, and the ticket form
asks the network for nothing** (2026-12-17). A code scan named two
findings: an open redirect in `WebController::back()` and a request
forgery from the server in the ticket form. One was real in one form; the
other is a false alarm. Both are now held by `BackTest`.

- *`back()` let a tab through.* A form may name the page to go back to
  in `_back`, and the rule was: a string that starts with `/`, not with
  `//`, with no backslash. `/<tab>/host` passes that, Symfony puts it in
  the `Location` header as it is, and a browser takes tabs and newlines
  out of an address before it reads it (the URL standard), which leaves
  `//host`: another site. Nothing of the cockpit's own writes such a
  `_back`; a page elsewhere that got a person to send a form could not
  either, without the form's token. It was closed all the same: a rule
  that says "never another site" should not rest on the token.
- *The rule now*: the path starts with one `/`, and holds no backslash
  and no control character (anything under a space, and DEL); and none of
  a slash, a backslash or a control character written with a percent sign
  (`%2f`, `%5c`, `%00` to `%1f`, `%7f`, in either case). Anything else goes
  to the route the controller names. An encoded slash is still a path of
  the cockpit to a browser; it is refused so that the rule does not rest
  on whatever stands in front of the cockpit leaving it encoded. The cost
  is that a page whose own address holds `%2f` is not gone back to, and
  the named route is; no page of the cockpit puts one in `_back`.
- *The ticket form asks for no address.* It reads `spec` from the query
  on a GET, to mark one option of the list of specs it draws; on a POST
  the field is looked up as a spec's slug in the database, and an address
  there is "no spec". The one place under `src` with an HTTP client is
  `Connectors::document()`, which reads an app's client document on the
  page where a connector asks to sign in, and nothing a ticket's form
  calls is near it. The other thing that leaves PHP is `git diff` in the
  project's checkout, against a base that is never an option, and it asks
  no network. What the scan followed from `spec` to a request is not
  known: the scan's own trace was not at hand. The likeliest reading is
  that it took a value from the query that reaches a controller's
  `render` or redirect for one that reaches a fetch.
- *The scan was not run again here.* The tests are the answer to give it:
  the first finding is fixed, the second is marked as answered with the
  reason above.

**Every action a page offers says what else does the same** (2026-12-18,
TICKET-76). The owner: "everything in the control plane should be
controlled by you". An action that exists only as a button is one an agent
cannot take, and nobody notices the gap when a page is added. So the gap
is made to fail.

- *A declaration beside the route, not a guess from names.* Each
  controller method whose route changes something carries `#[Does]`: a
  tool, a command, an exception, or the ticket it waits on. `Web\Actions`
  reads the router and the declarations. Turned down: matching route names
  to tool names (`cockpit_ticket_move` to `ticket_move` works until the
  first that does not, and a match proves nothing about what the tool
  does); one map file apart from the controllers (a new route is written
  in one file and forgotten in the other, and an extension cannot edit the
  cockpit's map); reading the templates for forms (a form is drawn in more
  than one place, and the route is the one thing each action has once).
- *A route that takes more than GET is an action.* The check cannot see a
  GET that acts. The rule that a GET changes nothing covers that, and the
  one that does, the one-time sign-in link, declares itself.
- *The Vault and the API are excepted by their controllers, whole.* The
  Vault's code is not touched by anything that is not the Vault, a
  declaration included, and a route added to it is the exception without
  saying so: nothing of the Vault ever gets a tool. Nothing under
  `Controller\Api` is a page.
- *The exceptions are one list with reasons, and none may be unused.* The
  ticket named three: the Vault, answering as the person, and approving a
  plan or marking a ticket done. The owner's word for the run added what
  the cockpit already held to: credentials and removing. Two more are not
  a person's at all and had to be said so that nothing is skipped in
  silence: `browser` (turning to another project keeps nothing) and
  `program` (the API). An exception no action uses fails the check.
- *A tool that records a person's word is named with its exception.*
  `request_answer`, `question_answer`, `spec_mark` and `ticket_move` are
  as they were. The action names the tool and `answering` or `deciding`:
  the tool carries what the person said, and what stays theirs is said
  beside it.
- *What an admin alone does is a command's, not a tool's.* Making a seat,
  its token, its agent, removing it, who is in a project and a person's
  password each have a rule that takes an admin or the operator. A tool
  would have to say which seats are an admin's, which is a decision about
  what a seat is and not about this check. The commands were there but
  for one, `seat:agent`, which is new; the rule it calls is unchanged.
- *Two tools.* `request_overrule` and `ticket_diff_read` do what only a
  page did, each a manager's and each through the rule the page calls
  (`Sessions::overrule()`, `Checkout::diff()` and `Tickets::putDiff()`),
  so each refuses what its page refuses.
- *One action waits on a ticket.* The limits over all projects are "the
  one no program lifts" (above). Giving them a tool or a command would
  undo that, so the action names TICKET-80, where the owner decides, and a
  test fails when that ticket is no longer open.
- *The same check in three places.* A test runs it on the cockpit's
  routes and holds the whole inventory as one table, so a declaration
  that changes shows in review. `cockpit actions` runs it in any cockpit,
  with its extensions' routes: the test suite does not load an extension.
  A tool that a line of the environment turned off (`COCKPIT_RESEARCH=0`)
  is said to be off, and is not a failure.

**What one session may cost is the seat's (2026-12-18, TICKET-75).** The
owner's words: "we shouldnt concern ourselves with amount of tokens a run
can use. But we should leave that as an agent settings". There were two
limits on one session's cost, the project's (`run_budget_usd`, on the Queue
page) and the supervisor's own `--max-cost`, and the smaller held. Now
there is one, a setting of the agent's seat, empty until a person sets it,
and empty is no limit.

- *On the seat, because the cost follows the agent.* What a session may
  spend depends on which agent does the work and who pays for it, not on
  the project the ticket is in. The seat already says which agent its
  supervisor starts, and the limit is set beside that, by the same people:
  an admin on the seat's page, the operator with `cockpit seat:limit`. No
  tool sets it, for the reason no tool chooses a seat's agent (*What an
  admin alone does is a command's*, above).
- *Both of the others are removed, not kept beside it.* The ticket asks
  that a session of a seat with no limit is never paused for its cost.
  Either of the two kept, whether it overruled the seat's setting or was
  overruled by it, would pause such a session, and three places to look
  for one number is how two of them come to disagree.
- *Refused, not ignored.* A supervisor given `--max-cost` does not start,
  and `queue_limits` given `run_budget_usd` sets nothing; each says where
  the limit is set now. Taking the value and doing nothing with it would
  leave someone believing a limit holds.
- *Nothing is carried over.* The migration drops the project's column and
  gives no seat its project's value: the setting is empty until a person
  sets it, and a limit nobody chose for that seat is what the owner asked
  to be rid of.
- *The queue still carries it.* The supervisor learns the limit from the
  queue's answer (`session_budget_usd`), read as the session is opened,
  as it learned the project's. So a change holds from the seat's next
  session without the supervisor being restarted, an open session keeps
  what it was opened with, and setting it does not wait on the seat being
  idle, as changing its agent does.
- *A Codex seat keeps a limit that cannot hold, and says so.* Refusing to
  set one would make the setting depend on the seat's agent, which an
  admin can change the next minute. It is kept, and the seat's page, the
  command and the session's events each say it does not hold.
- *Turned down:* a limit in tokens (the owner's words are that the
  cockpit is not to concern itself with them); the limit as a field of
  the supervisor's own configuration, which only the person at that
  machine could read; a cockpit-wide default for new seats, which is a
  limit nobody chose again.
- What a day may cost, per project and over all projects, is untouched:
  those stop new work from starting and pause nothing.

**Jira as a ticket source the cockpit reads itself** (TICKET-74,
2026-12-17). A project may take its tickets from Jira. The cockpit asks
Jira itself, and only reads.

- *The account is the environment's, the project holds a name.* An
  account is three lines, `COCKPIT_JIRA_<NAME>_SITE`, `_USER` and
  `_TOKEN`, in the real environment or the uncommitted `.env.local`. They
  are read each time Jira is asked and kept nowhere. A project's row holds
  the account's name and the Jira project's key, and who set them. So a
  copy of the database, a page, a tool's answer and a log hold no secret,
  and no form, tool or command has a field a token could be typed into.
  *Turned down:* the token in the database, sealed or not (the key to
  unseal it would sit beside it); a file path in the environment (one more
  thing to keep readable by the right user, for nothing the lines do not
  do); the person's vault, which no seat, tool or command reads, on
  purpose.
- *The site is part of the account.* A token is sent only to the host the
  operator wrote beside it. No page, tool or command names a site, so a
  seat, a manager or an admin on a page cannot point the cockpit at a host
  and have it send a token there, or use the cockpit to ask an address of
  its own choosing. An admin chooses among the names the environment
  gives. The site must be `https://` and a host and nothing more; a
  redirect is not followed, since it would carry the Authorization header
  to wherever Jira's answer names; and the client that asks is Symfony's
  `NoPrivateNetworkHttpClient`, which resolves the host and refuses a
  loopback, link-local or private address, so a mistaken or a rebound
  name does not reach the cockpit's own network. A Jira on a private
  network is therefore not read: that is said under What is not built.
- *There is no cockpit-wide switch.* Research and Pages have a line that
  turns them off; this has no cockpit-wide line, because the account's
  lines are already one: with none, no project can read Jira, and no
  setting, tool or line of Jira is shown. With one, each project is off
  until an admin turns it on. One fewer line that can disagree with the
  others.
- *Only an admin turns it on.* Where a project's tickets come from decides
  what every seat in it works on and which account's reach is used. A
  manager reads; an agent's seat does neither.
- *The Jira project's key is the ticket prefix.* A ticket keeps its own
  key, which is what a run names, what a branch and a worktree are called
  after and what a person says. A mapping from one key to another would
  be one more thing to get wrong, so the keys must agree, and a project is
  added with that prefix.
- *Only GET.* The search (`/rest/api/3/search/jql`, by page token) and the
  issue endpoint. The cockpit has no code that sends Jira anything else,
  and a test holds every request a read makes to that. The account needs
  read access only.
- *A command, a tool and a button; no daemon.* The cockpit has no process
  that runs by itself, and this does not add one: whoever runs it puts
  `cockpit jira:read` on a timer. A later read asks for what Jira updated
  since the last one, as a length of time (`updated >= -Nm`) and not a
  date, because Jira reads a date in the asking account's time zone; ten
  minutes are added for two clocks that disagree. `--all` asks for
  everything again.
- *Jira's words, the cockpit's work.* Title, type and text are Jira's and
  are set at each read; editing them here would be undone by the next
  read, so it is refused and the refusal says where to edit. Filing is
  refused too: a number given out here could be given out by Jira later.
  The state is Jira's at the two ends and the cockpit's in the middle.
  Jira's kind of status (to do, in progress, done) sets the state when the
  ticket is new and when that kind changes; between changes, a manager's
  `ready` and a run's `in_progress` and `review` stand, because Jira has
  no word for "a person said build it" or "the gates passed". Done is
  Jira's alone: a manager's move into or out of `done` is refused, so the
  cockpit never says done for a ticket Jira holds open, and the other
  moves are made, so a run on such a ticket works as on any other. *Turned
  down:* refusing every move (no run could report), and following Jira's
  status at every read (a run's review would be put back to in progress
  ten minutes later).
- *A ticket the cockpit had is taken over, never duplicated.* A project
  that mirrored its tickets in by hand keeps their comments, log, runs
  and diff. Its state moves only when Jira is further on. A ticket removed
  here stays removed.
- *A failed read changes nothing and says so in the cockpit's words.* What
  an HTTP client says of a failure can hold the address and the headers,
  and a server's answer can repeat what it was sent. So neither is ever
  repeated: the line is "Jira at <host>" and what happened, from the
  status alone. It is kept on the project, shown on its tickets page until
  a read succeeds, and logged as a warning.
- *Turned off, the tickets are ordinary.* The marks of where a ticket came
  from stay in its row, and count only while its project reads Jira, so
  turning it on again takes the tickets up where they were. The ticket's
  log still says `jira` for what a read did.

**One kind of long writing: Pages.** Decided by the owner on 2026-12-30
(TICKET-82). The cockpit kept three kinds of long writing apart, in the
order they were built: scratchpads, research and pages, each with a table,
a service, a page and four tools. What follows replaces what the decisions
above say of scratchpads and of research as things of their own, and of a
page as something only a seat writes.

- *Why one.* The three differed by accident. A person could edit a
  scratchpad and a piece of research and not a page; only a page kept its
  versions and drew a chart; research had seven fields where the others
  had one body. A seat chose among twelve tools and three places for one
  act, and a person looked under three links for one piece of writing.
- *Why Pages, and not a new name.* "Document" was the first thought, and
  is taken: a project's own files are its documents, with a table and the
  tool `document_read`. Pages already kept every version and held content
  to a rule, so they took the other two in, and the `page_` tools stayed.
  Turned down: Notes, as a new name for all three (more to rename, and one
  more word), and Scratchpad for everything.
- *A kind is a label.* `note`, `research` and `report`. It narrows the
  list and tells a seat what it is writing, and no rule turns on it: any
  page has a summary and a source line, keeps its versions, and draws a
  chart. Research's parts are headings a new piece starts with. Turned
  down: the page saying which headings a piece lacks, which would have
  made the kind a rule again.
- *The old tools are removed, not kept beside the new.* Two sets of tools
  for one store is what this ends. A seat that calls `scratchpad_write` is
  told there is no such tool, and `page_write` needs a `kind`, so a caller
  written for the old page tool is told what is missing and is not left
  writing reports by default. The cost is that whatever drives a cockpit
  with the old names is changed before the cockpit is upgraded.
- *One rule for what a page holds.* Scratchpads and research took any
  Markdown and drew HTML as text; pages refused HTML and images when they
  were saved. Pages' rule holds for all, so a refusal comes when the words
  are written and not as something missing on the page. A row that was
  carried is not checked by the migration, which changes nobody's words:
  it is drawn with nothing live, and held to the rule at its next save.
- *Carried, then dropped, in one migration.* The migration copies every
  scratchpad and every piece of research into the pages, counts them, and
  drops the two tables only when the counts agree; a row is copied once,
  so it can be run again after it stopped. Keeping the tables beside the
  pages was turned down: two places that look like the truth. A carried
  page says what it was (`carried_from`), so the address a person kept
  (`/scratchpad/14`) leads to it. It has one version, since neither table
  kept an earlier one. Going back makes the two tables again, empty.
- *The newest written first is by the day it was written.* A carried page
  gets a new id and keeps its dates, so the list is ordered by when a page
  was first written and not by its id.
- *No current scratchpad.* The Scratchpad page opened on the newest one,
  and `scratchpad_get` with no id read it. The newest note is first in the
  list of notes, which is where `/scratchpad` leads.
- *One switch.* `COCKPIT_PAGES` turns off the pages, the tools and the old
  addresses. `COCKPIT_RESEARCH` is no longer read.

**Activity is part of the Agents page** (2026-12-30). The owner asked for
Activity below the agents. It had a page and a link of its own; it is the
lower part of the Agents page now, the four logs under the table of
agents, and the bar has one link fewer. What agents did is read beside
which agents there are.

- *The address is the Agents page's, with the two words Activity read.*
  `/agents?log=runs&project=harbour#activity`: `log` chooses the log,
  `project` narrows it, and `#activity`, the part's own name, puts it in
  view, so a tab or the choice of project lands on the part and not at
  the top of the page. Turned down: tabs that change the log with a
  script and keep no address, since a log could then not be linked to,
  reloaded or read with scripts off; and words of their own
  (`activity_log`), since no other part of the page reads `log` or
  `project`.
- *The choice of project narrows the logs, never the agents.* The table
  shows the seats the person is shown, whatever the address names. One
  choice that changed both was turned down: the table has no such choice
  today, and a seat of every project is of no one project.
- *The log is a part of its own.* The table updates itself every 15
  seconds and the log (`activity-log`) every 20, as each did; the tabs
  and the choice of project are outside both, so a person choosing is not
  interrupted. Each part asks for the page's own address, so it keeps the
  log and the project.
- *`/activity` leads there, for good.* It answers 301 to
  `/agents#activity`, as the addresses scratchpads and research had do,
  and carries a `log` the page has and the `project` it was asked with. It
  shows nobody a log. Turned down: answering "not found", which breaks an
  address a person kept for no gain.
- *Who sees what did not change.* The logs are read from the same
  services with the same arguments: a person's own projects, the People
  log's lines of no project, the Removed lines that are theirs to read. A
  project in the address that is not the person's is read as none named.
- *No way to fold it shut, and nothing shortened.* The page is as long as
  the two were together.

**A project has a Settings page, and its limits are set there**
(2026-12-30, TICKET-85). The owner: "limits should be per project settings
(it was on the top layer and i asked to go with settings but lets not do
global settings per project)", and of a project's pages, "Need a settings
here". Each project has a page, Settings, at `/p/{project}/settings`, the
last link of its bar. The form of the project's two limits is on it and
posts to `/p/{project}/settings/limits`. No rule changed: `Queue::setLimits()`
and `Queue::setOverAll()` take and refuse what they did, in the sentences
they had, from whoever set them before, and the tool `queue_limits` is as
it was. One sentence names a new place: a seat that asks to set the limits
over all projects is told an admin sets them on the Projects page.

- *The cockpit has no Settings page.* What a Settings page holds is one
  project's. `/settings` is not found, and the cockpit's own bar has no
  such link.
- *The limits over all projects stay, on the Projects page.* An admin sets
  them at `/projects`, under the form that adds a project: it is the one
  page about every project. The form moved as it was, and so did its
  address (`POST /limits`) and its rule; TICKET-80 is still the owner's to
  decide. The Dashboard has no form any more and keeps the numbers: each
  project's two, and the totals once. Turned down: removing those limits
  (it undoes the decision of 2026-12-15 that one limit is the one no
  program lifts, and cannot be seen to be wrong until a day costs too
  much), and putting them on each project's Settings page for an admin
  (the owner's own words: no global settings per project).
- *One form in one place.* The Queue page no longer sets the limits. It
  says them, says how many are being worked and what today has cost
  against them, and links to Settings. Turned down: the form on both
  pages.
- *Holding the queue stays on the Queue page*, at an address of its own
  (`POST /p/{project}/queue/hold`): it is something a person does while
  running the queue, not a number they set. The address the two shared
  (`POST /p/{project}/queue/limits`) is gone with no redirect: it was a
  form's, and nobody keeps a link to one.
- *A page of cards.* Settings is a stack of cards, each a block of its
  template with its own form (`settings_limits`, and `settings_more` for
  what comes after). This ticket took none of the settings About holds.
  TICKET-90 moves them there, each as a card: what an agent is told
  first, the project's name, where its code is and what it is, who is in
  it, where its tickets are read from, and the link that removes the
  project. Settings has an icon of its own (`gear`): the bar's rule is that
  no two links draw the same shape, and About keeps `settings` until
  TICKET-90 gives it another.

**About is Skills: what an agent is told, with an edit a person puts into
the project** (2026-12-30, TICKET-90). The owner: "About should show
editable version of the CLAUDE.md or AGENTS.md. It shoudl then show all the
claude hooks and skills. Rename this to Skills. Most of this stuff on this
page can be removed and/or moved into a settings. We dont need dashboard
info here at all". The link About in a project's bar is Skills, at
`/p/{project}/skills`, and `/p/{project}` leads there for good. The page
holds three things: the project's `AGENTS.md` and `CLAUDE.md` as it last
sent them, each with a box for an edit; the hooks in its
`.claude/settings.json`; and its skills and commands.

- *The cockpit keeps an edit, and a person puts it into the checkout.* The
  file is in the project's checkout, which the cockpit reads and has never
  written to. An edit is a row (`document_edits`): the whole text, who
  saved it, when, the sha256 of the file's text it was written against,
  and what became of it. It reaches the file by a command the person runs
  where the checkout is, `cockpit project:edited <project> AGENTS.md >
  AGENTS.md`, which prints the edit and writes nothing: the person's shell
  writes the file, `git diff` shows it, a person commits it. When the
  project next sends the file with exactly the edit's text, the edit is
  marked as in the project (`Knowledge::putDocument()`, so a sync and a
  seat's `PUT /documents` both do it). The cost is that an edit is two
  steps and is not live when Save is pressed, and the page says so until
  then. In return, nothing reaches an agent that a person with the
  checkout did not put there, every edit says who wanted it, and the
  change is seen as a diff before and after it lands.
- *Turned down: the cockpit writes the file where it runs beside the
  checkout.* It needs the add-on's mount made writable, does nothing for a
  cockpit on another machine, and makes a signed-in browser session a way
  to change every agent's instructions with no one looking at a diff.
- *Turned down: the supervisor writes the edit as an uncommitted change.*
  A supervisor takes no work in a checkout with uncommitted changes to
  tracked files, so the edit would block the seat it was meant for; with
  `--worktrees` the change is in no ticket's worktree and no agent reads
  it; and it would be the first thing the cockpit tells a supervisor to do
  to a project's files.
- *Turned down: a page that is read-only, with a copy button.* Nothing is
  edited, nothing says who wanted which change, and the words are lost
  with the browser tab.
- *Only a person writes or withdraws an edit.* What an agent is told is
  the most valuable thing in a project to change without being seen, so it
  is not an agent's to change: `DocumentEdits` refuses every actor that is
  not a person, there is no tool for either, and the two actions are the
  exception `told` of the check of actions. Any person in the project may:
  being in a project is yes or no. An agent is told the file, never the
  edit: `document_read` and the Knowledge page answer the file as the
  project sent it.
- *One edit waits for a file.* A later save replaces the one that waits,
  and is refused when the form it came from was opened before that one was
  saved, naming who saved it, with what was typed left in the box. An edit
  that the project's file moved under still waits, and its lines are shown
  against the file as it is now: it is the whole text the person wants,
  not a patch.
- *The hooks and skills are read from what the project sends.* The
  cockpit's container may have no checkout, and what the project sent is
  what every other page shows. `cockpit project:sync` sends three more
  kinds of file: `.claude/settings.json`, each skill's `SKILL.md`, and
  each `.md` under `.claude/commands/`; no other file under `.claude`, and
  nothing there that is reached through a symlink, which may lead out of
  the project. The settings file is kept whole as a document, as any file
  is, and the page lists its hooks alone: its other settings are not what
  the page is for. A file that is not JSON, or whose hooks are not laid
  out as hooks are, is said to be unreadable and lists none. Left out:
  hooks and skills that are not the project's (a person's own `~/.claude`,
  a plugin's, `.claude/settings.local.json`), and changing any of them on
  the page.
- *What About held that is a setting is on Settings*, each as a card: the
  project's name, where its code is and what it is; what an agent is told
  first; its facts, to read; who is in it; where its tickets are read
  from; and the link that removes it. Their forms post under
  `/p/{project}/settings/` and land on Settings again; no rule changed.
  The addresses they had under `/p/{project}/` are gone with no redirect,
  as a form's are. Removed from the page, since another page says each:
  the tickets counted by state (the Projects list, the Tickets page), the
  list of documents (Knowledge), the seats (Agents).
- *Skills has an icon of its own* (`skills`). `settings`, which About
  drew, is no link's now.

**Each section of the Dashboard folds, and no two share a row**
(2026-12-30, TICKET-84). The owner asked for sections that fold and for no
50/50 grids: five of the six panels asked for half the page, and the tables
in them had half the room. Each panel is now a section under a heading, one
under another at the whole width, and the browser's own `details` folds it:
the heading is reached by Tab, answers Enter and Space, and folds with
scripts off. The script only remembers.

- *The fold is kept in the browser, by person.* The cockpit keeps two
  choices of this kind already, the theme and the links' names, and both
  are in `localStorage`. Which sections are shut is the same kind of thing:
  how one screen is drawn, and nothing another seat or person reads. It is
  a list of ids under `cockpit.fold.<username>`, so two people who sign in
  in one browser do not change each other's Dashboard, and nothing is sent
  to the cockpit when a section is folded. Turned down: the person's
  record, which would need a column, a migration, a route that writes and
  its place among what each kind of caller may reach, to remember which
  boxes are shut. What is lost: a fold does not follow a person to another
  browser, as the theme does not.
- *Shut before paint.* The page's script is deferred, so a section kept
  shut would be drawn open first. A third inline script, printed after the
  sections and allowed by its hash as the other two are, shuts them as the
  page is read.
- *A title is a second interface.* A panel's HTML is its own, several
  cards or a card with no title, so the heading cannot be read out of it.
  A new method on `DashboardPanelInterface` would stop every extension's
  panel from loading, against "Extensions keep their interfaces".
  `DashboardPanelTitleInterface` has the one method, the cockpit's own
  panels implement it, and a panel that does not is headed by its id made
  readable.
- *`width()` stays and lays nothing out.* Taking it out of the interface
  is harmless to a class that still has it, but the interface and the
  extensions in use would then disagree for no gain. The cockpit's own
  panels answer `full`. The grids inside a section (the two totals over
  all projects, a project's five states) stay: they wrap by the width they
  have.
- *The focus on a heading does not hold the refresh.* A refresh waits
  while the focus is inside the part, so that what a person is typing is
  not taken from under them. A click on a heading leaves the focus on it,
  and would have held the Dashboard still until the person clicked
  elsewhere. A heading is not something being worked in: the swap goes on,
  and the focus is put back on the same heading. The fresh copy is sent
  open, so it is folded as the page is before the two are compared: a
  folded section is still refreshed, and stays folded.
- *The Dashboard has no limits form to fold.* TICKET-85, the same day, took
  the form of the limits over all projects to the Projects page, so every
  section of the Dashboard is a panel's.

**A wiki page is a document, told by its path** (2026-12-30, TICKET-89).
The owner said the Knowledge page should show a project's wiki and showed
nothing. Nothing had ever been read on his cockpit: the files reach it only
when `cockpit project:sync` is run. What was missing in the cockpit was
that a wiki page, once read, was one path in a list among every other file.

- *A rule on the path, and no thing of its own.* A wiki page is a document
  whose path is a Markdown file under `droost/wiki/` or `docs/wiki/`
  (`Knowledge::isWiki()`). It has the documents' table, address and tool,
  and no migration: its title and the date droost wrote on it are read from
  its text when it is listed or opened. Turned down: a table of wiki pages,
  which would be a second copy of the same file to keep in step; and a
  column for the title, which a reading through `PUT /documents` would also
  have to fill.
- *Both folders.* `droost/wiki/` is where droost writes a wiki now;
  `docs/wiki/` is where two of the owner's projects still have theirs. A
  file there that is no Markdown stays among the other documents.
- *The block at a page's head is not drawn, and `document_read` still
  gives it.* droost writes a block between `---` lines: the title, the
  date, and each file the page was written from with its hash, which on
  some pages is dozens of lines. The page gives the title and the date and
  draws the text. A block that is not YAML is left out all the same and
  names nothing, so the page opens by its first heading or its path. A seat
  reads the file whole, as the project has it. A document that is no wiki
  page is drawn as it was.
- *A hit stays `kind: document`.* A seat that reads documents from a search
  keeps working; `title` and `wiki` are added to the hit. `wiki` is a kind
  to ask for, not a kind a hit has. Turned down: a hit of kind `wiki`,
  which a caller that asks for documents would no longer be given.
- *A document's time is when it was read.* It used to move only when the
  text changed, so a page read an hour ago and unchanged for a month said a
  month, and nothing told a wiki that is current from one nobody reads any
  more. `synced_at` now moves at each reading, by the command or by
  `PUT /documents`; what counts as changed is as it was.
- *The cockpit reads a folder from its command line only.* Whoever runs
  the command names the folder. A manager's seat can set a project's
  "Where its code is" with `project_update`, so a page, a tool or a timer
  that read the folder that field names would let a seat choose a folder
  of the machine to read. Keeping a wiki current is a timer of whoever
  runs the cockpit. Turned down for now: reading a branch with git
  (`--ref`), which is a ticket of its own if the difference shows.

- **Who keeps a run's spec: the cockpit keeps a copy** (2026-12-30,
  TICKET-88). The owner: "specs not showing on projects", and "im not
  seeing any specs anywhere. i think that droost may remove them or is that
  a thing we decide?" It is a thing we decide. droost removes nothing: it
  writes a run's spec to a file in the project's checkout, in a folder git
  ignores (`droost/droost-workflow`), and moves it to `history` there when
  the run is over. It sends the cockpit the run's events, and no event
  holds a spec's text. His cockpit held the runs of four projects and no
  spec, and his disk held 52 specs. The one way a spec was lost was taking
  down the worktree it was in. The owner chose that the cockpit keeps a
  copy.
  - *droost keeps its file.* The run reads its spec there, so nothing in
    the checkout is written, moved or deleted. The cockpit's is a copy,
    and it outlives the worktree.
  - *Turned down: droost keeps it and the page says so.* Nothing to build
    but words, and the Specs page stays empty for every project droost
    works on, a run's spec is read by opening a file in the checkout that
    ran it, and it is gone with its worktree.
  - *Named for the ticket.* The spec's short name is the ticket's key in
    lower case, so a ticket has one spec however many runs it has, each
    change a revision whose note names the run. A name from the run's id
    was turned down: a spec for every run, and no way from a ticket to
    "its spec". The same text sent again adds no revision, so a supervisor
    may send at every turn's end and `spec:read` may be run twice.
  - *Found by its name, and it does not hold the queue.* The ticket is not
    made to build the kept spec (`Ticket::$spec` stays empty). A spec a
    seat writes is a draft, and a ready ticket that builds a draft is held
    until a person approves it; a run's spec is written by the run that is
    already working the ticket, so holding the ticket for it would stop
    the run's own ticket, and every ticket a second run is wanted on. The
    owner chose this. The ticket's page, its questions and the spec's page
    find the pair by the name. A ticket that names a spec it builds shows
    that one.
  - *Approving it sends nothing to droost.* The yes a run waits for is the
    answer to its plan hold, on the Questions page. A kept spec that a
    person approved is a draft again when the run sends a changed one, as
    with any new revision.
  - *Three ways in.* The supervisor sends the spec of its session's ticket
    when a turn ends, as it sends the diff, and a refusal does not end the
    session. `cockpit spec:read <project> <dir>` reads the open run and
    every archived run, the oldest first: for the runs that are over and
    for a run no supervisor hosts. `PUT /work-items/v1/items/{id}/spec`
    takes one from anywhere. No new MCP tool: `spec_save` writes a
    revision already.
  - *`spec:read` a second time adds nothing.* A ticket run twice has two
    texts, and the first is no longer the spec's text once the second is
    kept. So an earlier run's text that is already a revision is left, and
    the latest run's text is what the spec ends at.
  - *What is read is held to the folder.* A spec's path that leads out of
    the project's folder, and a link, are not read, by the supervisor or
    by the command; a file over 1 MiB or not UTF-8 text is not sent.
  - *Not built: droost sending it.* A run started by hand with no
    supervisor sends only events. droost calling the address when its plan
    passes and when a run is archived is a change to droost/workflow and
    the contract, and is a ticket in the backlog (TICKET-91).

**An extension can be for some projects, and the cockpit keeps the
switch** (2026-12-31, TICKET-87). The owner asked that extensions reach
"per project". A cockpit of several projects reads one `extensions/`
folder, and every class in it was there for every project: a page made for
one project had its link in the bar of all of them.

- *One extension is a namespace.* The cockpit had no word for one
  extension: it finds classes by what they implement. A class that
  implements `ForProjectsInterface` gives a name and a title, and every
  class in its namespace and below is that extension. A list of classes in
  a file, and an attribute on each class, were turned down: both can leave
  a class out, and a class left out would be there for every project
  without anyone seeing why.
- *The cockpit keeps the switch, not each extension.* Every socket was
  already handed the project (a link the project looked at, a panel and a
  check the ticket, a tool the seat), so an extension could leave a project
  out in its own code. Then each extension would write the rule again, and
  an admin could change nothing without editing PHP. `Domain\Extensions`
  is asked at seven places before the class is: the links, the Dashboard's
  panels, a ticket's panels, the checks before a ticket starts, the health
  checks, the tools, and the kernel's controller event for the pages. The
  choice is a row in `project_extensions`, by the extension's name.
- *Off until turned on.* An extension changes only when its author adds
  the class that says it is for projects, and from then it is in no project
  until an admin says which. On everywhere until turned off was turned
  down: it would put the extension in each new project unasked.
- *Where there is no one project.* The Dashboard hands a panel no project,
  a page may name none, and a manager's seat may be bound to none. There
  the extension is asked when it is on for at least one project the person
  or the seat may use. A tool called by a seat bound to none is held to
  the project it names in the argument `project`, the name the cockpit's
  own tools use; a project the seat may not use is answered as for any
  tool, before the switch is looked at, so the refusal never says that an
  extension is on in a project the seat cannot see.
- *A listener is not filtered.* Symfony calls a listener, not the cockpit,
  and an event has no one place its project is read from. A listener may
  also need every project (one that tidies up after a project is removed).
  It asks `Extensions::on()` for itself.
- *An admin's, or the operator's, and no tool's.* As letting a person into
  a project is: the Extensions page and `cockpit extension:on` and
  `extension:off`. The rule refuses every other actor.
- *PHP from a project's checkout is not run.* The other reading of the
  owner's words was that a project's checkout carries an extension for
  itself. With the add-on it already does: that cockpit holds one project.
  On a cockpit of several, such code would run inside the cockpit, where
  PHP cannot keep it to one project: it would reach every project's
  tickets and seats, and whoever can push a branch to that checkout could
  change it. That is a decision about trust before it is work, and it was
  not taken.
- *Left for later.* A socket on a project's own pages (its Settings and
  Skills pages are being built), a link to the switch from a project's
  Settings page, and whether a component in a page (TICKET-83) follows
  the switch.

**Coding standard.** Drupal's, as the other droost packages use, though the
framework is Symfony: one standard across droost.

## The supervisor

The owner had built the same idea before, for a team: a control plane whose
supervisor hosts each agent's Claude Code session through the Agent SDK.
Read on 2026-11-22, it settled what the first two versions here had left
open, and this takes its design (not its code):

- **An answer reaches a run through the session's own dialog.** The SDK's
  `canUseTool` fires for the agent's `AskUserQuestion` and for any step the
  project's settings do not allow. The supervisor raises it, waits, and
  returns the person's answer as that tool's result. droost already takes a
  human's answer from the session's dialog, so droost needs no change.
- **What an unattended agent may do** is the project's own allow rules and a
  permission mode that still asks; never one that skips permissions.
- **Break glass**: pause releases the session, a person works in it with
  `claude --resume`, and resume hands it back.
- **A journal in plain words**, a report, the cost, and how often a person
  was needed.
- **A guard against blind retries** of a gate run.

What is different here, on purpose:

| The earlier control plane | The cockpit |
|---|---|
| State in local files; one person's machine | State in the cockpit's database; the supervisor dials in over HTTP, from the same machine or another |
| Answers and approvals from the command line; the web page may not reach an agent | Answers and approvals on a page, by a person signed in, from anywhere |
| "Relay, don't decide" is an instruction to the model that relays | An agent's seat never answers, and the cockpit keeps whether a person signed in or their desktop app gave the answer: the rule is the code's |
| A tool call's input is kept in the run's files | Only the one line that names a step leaves the agent's machine |
| A run over its budget is something a person notices | A seat's limit on one session's cost, when someone set one, pauses the session for a person |

### The queue, readiness, a stuck session, answers on record

Four more ideas came from that control plane's plan for a team, where they
were written down and not yet built. They are built here (2026-11-23), each
as the smallest thing that keeps a person in charge:

- **A queue.** `ready` already was the person's approval, so the queue is
  the ready tickets in an order a person arranges. The cockpit, not the
  supervisor, decides what starts: `POST /queue/next` gives a seat one
  ticket and opens its session in the same step, under a lock on the
  cockpit's one row of limits (on the project until 2026-12-15), so the
  limits hold when two ask at once. The limits are few: hold
  the queue, how many at once and what a day may cost (and, until
  2026-12-18, what one session may cost, which is the seat's now: *What one
  session may cost is the seat's*, below). Why
  nothing starts is always a sentence a person can read.
- **Readiness.** Two halves, because two parties can see different things.
  The cockpit checks the ticket (it says what is wanted, its spec is
  approved, what it waits on is done, no agent gave it up). The supervisor
  checks its checkout (git, no uncommitted work, a command of the person's
  own). A ticket that fails is passed over and says what it is missing; it
  does not hold up the ones behind it. `ReadinessCheckInterface` lets an
  extension add a check.
- **A stuck session.** Three signs, and only one acts: a session going round
  in a circle is paused, because a pause loses nothing and a circle spends
  money. A quiet session is only flagged: a long test run looks the same as
  a command that hangs, and stopping the first would be worse than leaving
  the second. One command over and over is counted for Bash alone: one file
  is rightly edited many times.
- **Answers on record.** The earlier plan had the manager model class a
  question as a fact, a choice or a hard-to-undo step, and answer the facts
  itself. Here no model classes anything. A person puts an answer on record
  by ticking a box as they give it, and the cockpit gives it to the same
  words only. The class that must stay a person's is found from data the
  cockpit already has: a question the workflow asked arrives with the run's
  events, and is never answered or recorded this way. A wrong answer is
  overruled on the session's page, counted, and taken off the record; that
  count is what says whether the record can be trusted with more.
- **A near question is offered the answer, never given it** (2026-12-15).
  Few questions are asked twice in the same words, so the record alone
  saved little. A question whose words are near to one on record now comes
  to the person with that answer offered beside it: both questions, the
  answer, who recorded it and the words each has that the other lacks, and
  one button that gives it as the person's own answer. Near is a rule a
  person can read: lower case, split at anything that is not a letter or a
  digit, these small words set aside (a, an, the, is, are, be, do, does,
  did, should, would, could, can, will, shall, may, which, what, I, we,
  you, it, me, us, my, our, your, this, that, these, those, of, for, at,
  by), and then at least two words shared and at least three of every four
  words either has. None of the small words has an opposite or says no, so
  "not", "on" and "off" stay words and show as a difference. Where several
  are near, the one that shares the most is offered, and of equals the
  latest recorded; where the agent offers options, only an answer among
  them. Nothing is offered to a question the workflow asked or one near to
  it, to a question that takes several answers, or to an approval.
  Turned down: giving the answer by itself to a near question, since one
  word swapped (new and old, on and off) can turn a question round and no
  rule over words can tell; a person who allowed it would be agreeing to
  wordings they never saw. Turned down: a model or embeddings judging
  likeness, a judgement nobody can read, from a service the cockpit does not
  call, that changes when the model does. Turned down: counting changed
  letters, which puts "old" and "new" three apart. The line and the list
  are constants in the code, changed in a run of their own. An offer taken
  is the person's answer, not the record's: the supervisor sees a person
  answered, and the session counts a person stepping in. Each answer on
  record counts its offers taken, turned down, and taken and later said to
  be wrong, apart from Given and Overruled; an offered answer found wrong
  counts against it and stays on record for its own words, and what went on
  record for the asked words as it was given comes off. Those counts are
  what a later decision to let an answer be given by itself to near
  questions would rest on.
- **A question says what it is about, and a ticket lists what is open on
  it** (2026-12-17, TICKET-71). Answering a plan's hold, the owner found a
  bare key and "the run" beside the question and had to open each to learn
  what it was: "We should probably include a better way to understand the
  link there. Bonus points if we can link the ticket itself to open
  questions at the bottom". An open question, wherever it is drawn, now
  begins with what it is about: the ticket as a link whose words are its
  key and title, then links that say what they open: *Read the spec* with
  the spec's title, *The run: its phases and gates*, and the seat's
  *session: what the agent did*.
  - *Only what the cockpit holds is linked.* The spec is the one the
    ticket builds, on the Specs page. A run's first event may name a spec
    file in the project's checkout; on 2026-12-17 the cockpit did not hold
    that file, so nothing linked to it. Since 2026-12-30 it keeps a copy
    under the ticket's key once the spec is sent, and a ticket that builds
    no spec links to that one ("Who keeps a run's spec", below, TICKET-88).
    A key no ticket has (a run of a project whose
    tickets live elsewhere) is words: it used to be a link to a page that
    was not found.
  - *A session has no run of its own in the cockpit,* only a ticket. Its
    question links to that ticket's latest run that is running or waiting,
    and to none when there is none: an ended run is not what the agent is
    asking about.
  - *A page does not link to itself:* a run's page leaves the run off, a
    session's page the session.
  - *A ticket's page lists the questions open on it,* under its comments:
    its sessions' requests and its runs' questions, each a link to its
    answer form on the Questions page, by the ids those forms already had.
    It is read by `Reading`, which asks for one project's ticket and is
    shown on a page only someone in that project opens. The answer forms
    stay on the Questions page: a second place to answer would be a
    second place to keep in step.
  - *One hold, two cards, and the cockpit says which to answer.* Under a
    supervisor the agent asks its human in its session and droost records
    the hold in the run, so both are open at once. The session's answer is
    the one that reaches the agent; the run's closes when droost records
    it. The run's card now says that a session on the ticket is waiting on
    a question too, and links to it.
  - Turned down: folding the two into one card. Nothing the cockpit holds
    says they are the same hold, so it would have to compare their words,
    and a session may be asking something else while the run's question
    is open. Turned down: hiding the run's question while a session
    waits, for the same reason, and because under the runner it is the
    only one. Turned down: the answer form on the ticket's page.

### A worktree for each ticket

**Worktrees, snapshots and the design upload are all wanted; the worktree
is built first, as files and a branch** (2026-12-15). The queue's "Tickets
at once" let two agents work at once, and both worked in one checkout: the
second started whenever the first had not yet changed a tracked file, and
from then on their work was mixed. A supervisor started with `--worktrees`
works each ticket in `.worktrees/<ticket id>` of the checkout, on the
branch `cockpit/<ticket id>` from the checkout's commit, and the diff is
everything on that branch against the commit it began at. A snapshot of
the site's database as a ticket starts, and files on a ticket for the agent
that works it, are wanted as tickets of their own; going back to a snapshot
stays a person's command, since it destroys what came after.

- **The worktree is the supervisor's, not the cockpit's.** The cockpit's
  container has the project read-only and may be on another machine; the
  supervisor runs on the host, in the checkout. The Drupal cockpit made
  worktrees from inside its own container, as the seat user, in a detached
  tmux job; none of that carries over. The cockpit only hears where a
  session works: `cwd` in the sync, since the queue opens the session with
  the ticket in one step, before the supervisor knows which ticket it is.
  Turned down: asking the queue without a session and opening one
  afterwards, which gives up the one step that makes "Tickets at once" hold.
- **Files and a branch, not a site.** Under ddev the web container serves
  the checkout, there is one database, and git in the container cannot
  read a worktree the host made, so droost, which runs there, cannot work a
  ticket from one yet. So `--worktrees` is asked for, and off by default.
  Turned down: on by default, since a droost run in a Drupal site would
  fail in it; a setting of the project on the Queue page, a column and a
  page for what only the machine with the checkout can do.
- **Inside the checkout, under the Drupal cockpit's names.** ddev mounts
  the project's folder into the web container, so a command there can be
  pointed at a worktree's files, and the site for each worktree, when it is
  built, needs them there. `.worktrees/` goes into `.git/info/exclude`, so no
  tracked file changes. Turned down: a folder beside the project, which no
  container would have; a path of the person's choosing.
- **Kept, never merged or removed by the supervisor.** A ticket taken again
  goes on in its worktree. Landing a branch (the Drupal cockpit's `land`
  took a database dump, merged, ran the gates and undid all three on
  failure) is a ticket of its own; until then a person merges and removes
  with git. The commit a branch began at is kept in the checkout's git
  config, where it outlives the worktree.
- **The person's own command makes a worktree fit** (`--worktree-setup`),
  as `--preflight` checks a checkout: the supervisor knows nothing of
  composer, npm or a settings file. It runs until it has succeeded once for
  a worktree, for fifteen minutes at most. A worktree that cannot be made
  or set up ends the queue's session as an error and the seat lets go, so
  the queue's own rule keeps the ticket back until a manager has looked;
  nothing is tried again and again.
- **One checkout, one supervisor, unless both use worktrees.** A supervisor
  without worktrees holds the checkout with a file in its git folder.
  Turned down: the cockpit refusing by host and folder, a queue rule made
  of a path the cockpit cannot see.
- **No relative-path worktrees.** git 2.48 can write a worktree's links
  relative, which would let git in the container read one, but it marks the
  repository with an extension an older git refuses to open at all.

One thing changed on the way: a ready ticket nobody holds is now given to
the first agent that asks. Before, the supervisor took only tickets handed
to its seat. Handing a ticket to a seat still works, and still means that
seat and no other.

### Codex under the supervisor

**A seat says which agent its supervisor starts, Claude Code or Codex, and a
Codex session is hosted through Codex's own app-server** (2026-12-15). Read
in the Codex installed here (codex-cli 0.154.0, its help and the protocol
`codex app-server generate-ts` writes) and in Codex's documentation, nobody
signed in:

- **The app-server, not `codex exec` or an SDK.** `codex app-server`
  speaks JSON-RPC over stdio, and an approval of a command or a file change
  is the server's request to its client, which waits for the answer: the
  one way Codex lets a host answer for it. `codex exec` sets an approval
  policy up front and asks nobody, or sends approvals to Codex's own
  reviewer, a model; that is why the runner cannot relay a question.
  Turned down: `@openai/codex-sdk`, which runs the CLI over JSON lines and
  cannot answer an approval, and a package for JSON-RPC, since the protocol
  is JSON lines over a child's stdio and the supervisor keeps its one
  package. The app-server is marked experimental in Codex's own help, and
  so are the dynamic tools: a Codex that changes them fails its sessions
  with an error that says what it refused, and the supervisor prints the
  Codex version it found.
- **Questions come through a tool the supervisor gives the thread, named
  `AskUserQuestion` and taking Claude Code's input.** The cockpit's first
  words, the supervised note and droost's skills already say "ask with
  AskUserQuestion", so the request raised is the `question` it is for
  Claude Code, and the record, its offers and droost's word-for-word match
  carry over. Turned down: Codex's own `request_user_input`, which its
  default mode has only behind a feature under development, and which its
  instructions keep to optional questions; reading a turn that ends with a
  question as a question, which is guessing (such a turn leaves the
  session idle, and a message from the page answers it); an MCP server of
  the supervisor's, a second protocol for one tool.
- **The seat holds the choice, in a column of its own** (`agent`). The
  free-text `host` describes a seat for a person and says `droost` for every
  seat setup made; reading it would start whatever someone once typed. An
  admin sets it, as an admin makes seats, and a change waits until the seat
  holds no open session and no ticket in progress, as removing one does.
  The supervisor reads it from the queue's answer for each ticket, and a
  session keeps the agent it was opened with. Turned down: an `--agent`
  flag, which could disagree with the seat and make the cockpit's page
  wrong.
- **The modes map onto Codex's, and none skips anything.** The supervisor
  always passes `sandbox: workspace-write` and `approvalsReviewer: user`,
  whatever the person's Codex config says, so a config with
  `danger-full-access` or `auto_review` does not reach a hosted session.
  `auto` is `on-request`, `default` is `untrusted`. `acceptEdits` has no
  match, since the sandbox already lets Codex change files in its folder,
  so it is refused rather than given a meaning it does not have. An allowed
  approval is `accept` and a denied one `decline`; `acceptForSession` and
  rule amendments are never sent, since the person approved one step.
- **Pause ends the `codex` process; hand back starts a new one.** A person
  works by hand with `codex resume <thread>` in another process, so the
  thread an app-server held in memory would not have their turns; a new
  process and `thread/resume` read the thread as it now is, its tool
  included.
- **Cost: tokens, said; nothing counted.** Codex reports tokens with each
  turn, not dollars. The supervisor sends no cost, says the tokens in each
  turn's end line and says once in the session's events that the seat's
  limit on one session does not hold (until 2026-12-18 it was the project's
  limit, and `--max-cost` was refused in a Codex seat as a limit it cannot
  keep; the flag is gone for every seat now); the day's cost does not count the session, as it
  does not count the runner's. Turned down for now: Codex's
  `estimatedUsageUsdMicros`, given only on some sign-ins and not seen
  (TICKET-53); giving a Codex seat no ticket in a project with a cost limit,
  which the owner did not choose.
- **The journal stays Claude's small model call** where `claude` is on the
  machine, and is the agent's own words where it is not. Turned down:
  writing it with Codex, a second paid call nobody counts.
- **The environment and the network are the person's Codex config.** By
  Codex's default its commands see the supervisor's whole environment, as
  Claude Code's do, so droost reaches the cockpit with the variables the
  README says to export, and the README says how to keep other secrets out.
  Turned down: the supervisor setting `shell_environment_policy` or network
  access itself, which would differ from the person's own Codex and from
  Claude Code.
- **One cockpit side, two agents.** The sync, requests, commands, the pause
  loop, the diff and the report stay one class; what talks to the agent is
  a driver, Claude Code's or Codex's. Two things do not hold for Codex, and
  its session's page says so: the gate guard, since the supervisor sees a
  Codex command only once it has run unless Codex asks first (TICKET-54),
  and a droost hold released by a click, since droost takes that answer
  from Claude Code's dialog (TICKET-52).

### New files in a ticket's diff

**The supervisor's diff holds the files the work added that git does not
track** (2026-12-15). In the live run of 2026-12-15 the agent never added
its new module to git, and the ticket's Diff tab named only `composer.json`
and `composer.lock`. The runner's diff and `ticket:diff` are left as they
are for now (TICKET-55).

- **Read one by one against `/dev/null`, not through the index.** Each new
  file is `git diff --no-index -- /dev/null <file>`, run from the top of the
  checkout so that it is named as the tracked files are, its name after `--`
  so that it is never read as an option. git writes it in the same form as
  the rest of the diff, with its mode, a link's target and git's own test
  for binary, and writes nothing to the index or the object store. Turned
  down: `git add --intent-to-add`, which changes the person's index, so
  their next `git status` and `git commit -a` would differ; a copy of the
  index in a temporary file under `GIT_INDEX_FILE`, which leaves the index
  alone in one process but needs a temporary file, an environment for git
  and a second way to handle a large file, for nothing the person sees.
- **Ignored files stay out.** The files are `git ls-files --others
  --exclude-standard`, what `git status` shows: not what `.gitignore`,
  `.git/info/exclude` or the person's global excludes name. So `vendor/`,
  a build folder and another ticket's worktree under `.worktrees/` (in
  `.git/info/exclude` already) never fill the diff. A nested repository,
  which git lists as a folder, is left out.
- **A new file over 256 KiB is named as binary, with none of its text**,
  as git itself treats a file past `core.bigFileThreshold`, and the cockpit
  already shows such a file by its name. The size is looked at before the
  file is read, so a file of gigabytes is never read, and 256 KiB is a
  quarter of what the cockpit keeps, so one generated file or dump cannot
  push every other new file out. Turned down: the first part of a large
  file, which is not a valid diff without a cockpit change to say it was
  cut.
- **After the tracked changes, until the diff is past 1 MiB.** The changes
  to existing files, what a person most needs, survive the cut, and many
  small untracked files (a dependency folder nobody ignored) cost at most
  what fits.

## Two moves the Drupal cockpit did not have

`ready` to `backlog`, and `in_progress` to `ready`. Without the second a
ticket whose run was given up stays `in_progress` with no way back to the
queue.

## The owner's to decide

1. ~~Whether a manager's seat may answer for the person.~~ Decided on
   2026-11-23: yes, it is how the cockpit works. A person's desktop app
   gives their answer, and the cockpit keeps that it came through a seat.
   That rests on the model relaying what the person said and nothing else;
   `COCKPIT_PERSON_ONLY_ANSWERS=1` is there for whoever will not rest on it.
2. ~~What an agent is first told.~~ Decided on 2026-11-23: a setting of
   the project, with the cockpit's own words where a project has none, so
   it is never empty. The cockpit's words name no command and no path
   (droost is not installed at one path in every project): they say to
   follow the project's `AGENTS.md` and, where it uses droost, to start
   the workflow for the ticket. The runner still runs whatever command it
   is given.
2a. ~~Whether a ready ticket nobody holds starts by itself.~~ Decided on
   2026-11-23: yes. Ready is the person's word to build it, and the first
   free agent takes it. From ready on, a ticket's text is a manager's to
   change, so what starts is what the person approved.
2b. ~~Whether a quiet session is paused.~~ Decided on 2026-11-23: no, it
   is flagged. A pause saves no money (a quiet session takes no turns) and
   frees no agent (a paused session keeps its seat), and it would cut off
   a long command that was fine. What was missing is someone looking: the
   person's own agent does, with `cockpit_check`, when asked and by
   itself.
3. ~~**Where it lives.** A repository of its own, as here, or beside
   droost/workflow.~~ Decided on 2026-12-15: a repository of its own,
   `Ignibyte/droost-cockpit`, public, as droost/workflow is. The builder
   publishes, and the first release is 0.4.0, the version the README
   named (TICKET-47). `ddev add-on get Ignibyte/droost-cockpit` installs the
   latest release; a checkout is installed by its path.
4. ~~**People.** Whether projects need their own members.~~ Decided on
   2026-12-14: yes. A person sees the projects they are let into; an admin
   is in every project and says who is in each ("A person sees the
   projects they are in", above). A manager's seat bound to no project
   keeps reaching every project, and the people a cockpit had were let
   into every project it had. On a page since 2026-12-14: a person changes
   their own password, an admin lists the people and resets one's password,
   and an admin lets a person into a project and takes one out. Still open:
   how people are added besides the command line. Adding a person, removing
   one, and making one an admin are the command's alone.
5. ~~**Sign-in for a remote cockpit's MCP.**~~ Decided on 2026-12-15:
   the cockpit is its own OAuth authorization server for `/mcp`, and an
   app a person lets in signs in as them, into a seat of theirs that
   reaches their projects ("A connector signs in as a person", above). Only
   Anthropic's apps are let in unless `COCKPIT_CONNECTOR_HOSTS` says
   otherwise, and every person signed in may let one in. Bearer tokens work
   as before.
6. ~~**The site-builder features** of the Drupal cockpit: worktrees,
   snapshots, the design upload and intake.~~ Decided on 2026-12-15: all
   three are wanted. A worktree for each ticket is built, as files and a
   branch ("A worktree for each ticket", above); a site for each worktree,
   landing a worktree, a snapshot of the site's database as a ticket starts
   and files on a ticket are tickets of their own. The intake flow was not
   asked about.
6a. **Whether a program may set the limits over all projects.** An admin
   sets them on the Projects page, and no tool and no command does, by the
   decision of 2026-12-15. It is the one action of a page that nothing
   else does and that is no exception: TICKET-80.
7. **The Drupal cockpit.** `ddev-droost-cockpit` and `druplit` are
   untouched. The add-on refuses to install beside the old one.
