# Droost Cockpit

[![ci](https://github.com/Ignibyte/droost-cockpit/actions/workflows/ci.yml/badge.svg)](https://github.com/Ignibyte/droost-cockpit/actions/workflows/ci.yml)

One database that owns the tickets, the runs, the specs and what is known
for the projects droost works on. Two faces on it:

- **A website for the people.** The overall picture: the board, the runs
  under way and what is failing in them, the agents and how each is, the
  questions agents are waiting on, the specs and their revisions, the diffs.
  A person answers, approves, edits and decides there.
- **An MCP server for the programs.** Claude Desktop or Codex is the manager
  you talk to; the agents work their tickets through it. There is no chat in
  the cockpit: the desktop app is where you talk.

droost in each project reads its tickets from the cockpit and relays every
run's events to it.

It is a Symfony application (Symfony 7.4, Doctrine ORM, Twig) on MySQL. It
runs beside one project as a ddev add-on, or on its own for many projects
and agents. This is version 0.6.0: see [What is not built](#what-is-not-built)
before relying on it.

```
   you, in a browser            Claude Desktop / Codex            agents and runners,
   (signed in)                  (a manager's seat)                here or elsewhere
        │ pages                       │ MCP                       │ MCP, HTTP
        ▼                             ▼                           ▼
   ┌──────────────────────────── Droost Cockpit ────────────────────────────┐
   │  /                 the pages                                            │
   │  /mcp              53 tools, 5 prompts, the projects' documents         │
   │  /work-items/v1    tickets and run events, for droost                   │
   │  MySQL             projects, people, seats, tickets, events, runs,      │
   │                    questions, specs, knowledge, pages, to-dos,          │
   │                    diffs, and each person's vault, sealed               │
   └───────────────────────────────▲────────────────────────────────────────┘
                                   │ HTTP, a seat's bearer token
                      droost in the project (work_item.provider: droost_cockpit)
```

## Start it in a ddev project

The project needs ddev 1.24 or later. droost is needed only for the last
step.

```bash
ddev add-on get Ignibyte/droost-cockpit   # the latest release
ddev restart                              # builds and starts the cockpit and its MySQL
ddev cockpit setup                        # the project, a sign-in for you, two seats
ddev restart                              # so droost sees its token
ddev cockpit open                         # the pages, at https://<project>.ddev.site:8787
ddev cockpit connect                      # what to paste into Claude Desktop and Codex
```

To install a checkout of this repository instead, such as a branch not
released, name its folder: `ddev add-on get /path/to/droost-cockpit`.

The first `ddev restart` builds the cockpit's image, which takes a few
minutes. `ddev cockpit setup` prints a password for the sign-in `admin`,
once. It can be run again: it adds what is missing and changes nothing else.

To give droost its tickets from the cockpit, add to `droost/droost.yml`:

```yaml
work_item:
  provider: droost_cockpit
  cockpit: { url_env: DROOST_COCKPIT_URL, token_env: DROOST_COCKPIT_TOKEN }
```

The add-on sets both variables in the web container. A project that kept
its tickets as Markdown files brings them in with
`ddev cockpit ticket:import` (default folder `droost/tickets`); each keeps
its number, state and text. A file's `priority` and `waits_on` become the
cockpit's own: lower in the file is sooner in the queue (the cockpit's
priority is 100 less the file's, and 0 for a file that names none), and a
`waits_on` that names a ticket the folder does not have, or that would make
two tickets wait on each other, is said and left out. A ticket the cockpit
already has is left alone; `ddev cockpit ticket:import <folder> --update`
brings it up to its file instead (its title, type, text, state, order and
what it waits on, logged as `import`), for a project whose files are the
truth and the cockpit a mirror of them. Nothing is deleted by an import.

What the add-on adds to the project:

| | |
|---|---|
| `droost-cockpit` | the cockpit's own container (FrankenPHP), built from `.ddev/droost-cockpit/` |
| `droost-cockpit-db` | a MySQL 8.4 container with its own volume, `droost-cockpit-db-<project>` |
| `https://<project>.ddev.site:8787` | the cockpit, through ddev's router (`http://droost-cockpit:8787` from the web container) |
| `ddev cockpit …` | the cockpit's command |
| `ddev cockpit-supervisor …` | optional: hosts an agent's session for each ticket handed to the agent seat (below) |
| `ddev cockpit-runner …` | optional: the plain version, for any command |
| `.ddev/droost-cockpit/` | the cockpit's code, `extensions/` (yours), and `seat.env` (ignored by git) with the agent seat's token |

The cockpit has a database of its own, and not a schema in the project's
`db`, because `ddev snapshot restore` and `ddev import-db` put the site's
database back to an earlier state, and the tickets must not go back with it.

Installing it again updates the code and keeps the database, the seat's
token and your extensions; `ddev restart` then brings the database up to
the new code. In a project that keeps `.ddev/` in git, the add-on's new
files are changes that are not committed, and the supervisor takes no
ticket until they are. `ddev add-on remove droost-cockpit` takes the
files out and keeps the database volume.

## The pages

| Page | What a person does there |
|---|---|
| **Dashboard** | sees the queue of each project they are in in one line, with how many tickets are being worked there and what today has cost there; once, over all projects, the same two numbers against the cockpit's limits; the questions waiting, the open to-dos that are overdue or due within 24 hours when there are any, the runs under way, the agents, and what happened lately. Each of these is a section under a heading, one under another at the page's whole width. A click on a section's heading, or Enter or Space with the focus on it, folds the section shut and opens it again; what is folded is as the person left it the next time they open the Dashboard in that browser, and a folded section goes on being refreshed. It has no form: a limit is set on a project's Settings page, or by an admin on the Projects page |
| **Questions** | answers what an agent's session waits on: a question with its options, or a step that needs approval. Each one says what it is about and what there is to read before answering, in links that say what they open: the ticket by its key and title, *Read the spec* with the spec's title when the ticket builds a spec the cockpit holds or one is kept for it from a droost run, *The run: its phases and gates*, and the seat's *session: what the agent did*. A key the cockpit holds no ticket for is words, not a link. A run's question says so when the agent's session on the same ticket waits on a question too, and links to that one: its answer is the one that reaches the agent. The answer goes into the session as theirs. Ticks *Put my answer on record* to not be asked the same again; **Answers on record** lists those, with how often each was given, overruled, and offered and taken or turned down, and retires one. A question near to one on record shows that question, its answer, who recorded it and the words in which the two differ, and *Give the answer on record* gives it in one step |
| **Agents** | sees each seat's health (online, working, idle, stale, offline, blocked), which agent an agent seat's supervisor starts (Claude Code or Codex), what it holds, its sessions and runs; on a session: its journal, what it asked (with the answer on record offered for a near question), pause and hand back, stop, why the cockpit thinks it is stuck, and *That answer was wrong* for one the record gave or an offered answer a person gave; makes a seat and gets its token, once, and chooses its agent. An admin changes a seat's agent, sets what one session of it may cost, and removes a seat on its page. Below the agents, on the same page, is Activity (`/agents#activity`): the four logs, a tab each, for every project of theirs or the one they choose: what happened to tickets, the run events, the People log: each password that was changed, reset or set, each person let into a project or taken out of one, and each app a person let in and each connection they ended, with who it was about and who did it; and the Removed log: each ticket, spec, scratchpad, piece of research, page, to-do, seat and project removed, in which project, by whom, when and why. The address chooses the log and the project (`/agents?log=removed&project=harbour#activity`), and never the agents shown. Activity has no page and no link of its own: `/activity`, the address it had, leads to this part with the log and the project it was asked with |
| **Pages** | reads the cockpit's long writing in Markdown: notes (a working document: where a piece of work stands, a comparison, a plan to read), research (what was found when something was looked into) and reports (a summary, a table of figures, a chart), which a seat wrote through a tool or a person wrote here. The link opens the list of the pages of their projects and of every project, the newest written first, each with its kind, its summary, its project, who wrote it and its revision; a row of tabs narrows it to one kind (`/pages?kind=note`, `research` or `report`). A page has an address of its own, `/pages/<id>`, which can be linked to, and shows its summary, where its content came from, and its content as it was written: text, lists, links and tables, and each component drawn in the place of the block that names it, for the person who is reading: a chart as a drawing with its figures in a table under it, one ticket, a project's tickets in one state. What that person may not see, a ticket of a project they are not in, is one line that says there is nothing to show. Writes a new page of any kind, one of research starting with research's headings; edits one in place, in an editor with the Markdown on one side and a preview on the other (a plain box of text with scripts off), and is refused, with nothing saved and what was typed still in the form, when someone rewrote it after the form was opened. Every save keeps the version before: under the content the page lists every version it had, and each opens as it stood, marked as an earlier one. Removes one. The addresses scratchpads and research had lead here: `/scratchpad` and `/research` to the list of that kind, and `/scratchpad/<id>` and `/research/<id>` to the page that one was carried to. With `COCKPIT_PAGES=0` the cockpit has no such pages and none of these addresses |
| **To-do** | reads the to-do list: what a seat or a person wrote down for a person to do or decide, and reminders with a time, for one of their projects or for every project. The open ones come first, soonest due first and the undated after them, each with its description as Markdown, its time due in UTC with the overdue ones marked, its tags, its project and who wrote it; then the ones crossed off in the last 7 days, with who crossed each off, and a link that shows the older ones. Writes one down; edits one; crosses one off with a button and puts one back; removes one |
| **Vault** | keeps passwords and other secrets sealed, their own and nobody else's: no other person, an admin included, and no seat, tool or command reads an item or learns the vault password. Sets a vault password the first time, which is its own and not the one they sign in with, at least 12 characters, kept nowhere: lose it and what the vault holds is lost. Then sees their items by name with the date each was added, and never a value; adds one, a name and a value, which is sealed as it is saved and needs no vault password; shows one or removes one by typing the vault password, every time; changes the vault password. A shown value is in the answer to that one request, which no cache keeps. A removed item's row is deleted. A name is not encrypted, so it is no place for a secret |
| **Tickets** | the list, which the page opens on, or the board, a tab away at `?view=board`; files a ticket; on a ticket: reads it, moves it, hands it to a seat, says which tickets it waits on, comments, sees its runs, its diff and its history, and under the comments the questions open on it, from its sessions and its runs: each one's first words, who asked and how long ago, and a link that lands on its answer form on the Questions page, or one line that none is open; removes it. In a project that reads Jira ([Tickets from Jira](#tickets-from-jira)) the page says which Jira project is read and when it last was, has *Read from Jira now* where *New ticket* was, and a ticket has *Open in Jira* where *Edit* was |
| **Queue** | sees in one line what starts next and why, or why nothing does; arranges the ready tickets; sees what each is missing before it may start; holds the queue and releases it; sees how many are being worked and what today has cost against the project's limits, which are set on its Settings page |
| **Skills** | a project's own, where About was in its bar, at `/p/<project>/skills`; `/p/<project>` leads there. Three things and nothing else. What an agent is told in the project: its `AGENTS.md` and its `CLAUDE.md`, those at its root, each as the project last sent it, in a plain box of text. A person changes the text and saves, and the cockpit keeps the edit with who saved it and when; it writes nothing into the project. The page then says the edit is not in the project yet, shows the lines it adds and removes against the project's file, and names the command and the link that give the edit's text ([A project's Skills page](#a-projects-skills-page)). Withdraws a waiting edit, and sees under each file the edits it had and what became of each. Its hooks: those in its `.claude/settings.json`, in the file's order, each with the event it fires on, what it matches, its kind and its command or prompt, and nothing else of that file. Its skills and commands, each with its name and what it says of itself, and a link to the file. The hooks, the skills and the commands are read there and not changed |
| **Settings** | a project's own, the last link of its bar, at `/p/<project>/settings`: a card for each thing that is set. Its two limits, how many of its tickets are worked at once and what a day may cost, and who last changed them. Its name, where its code is and what it is. What an agent is told as it starts a ticket (the cockpit's own words until the project has its own). Its facts, from `droost brief`, to read. Who is in it, each with who let them in and when; an admin lets a person in there and takes one out. When the cockpit's environment names a Jira account, an admin sets there that the project's tickets are read from Jira, or stops it. An admin removes the project from there. What is set there is that project's and no other's; the cockpit has no Settings page for all projects |
| **Runs** | sees each run's phase, attempts and failing gates, and every event with its whole record. A gate is failing when its verdict stops a phase (droost's `failed`, `error-tool-missing` and `error-tool-failed`, the workflow's `failed` and `did_not_run`) or is one the cockpit does not know; one that is `off`, `waived`, `reported`, `skipped-no-site` or `skipped`, or passed, is not. An attempt's line names the failing gates and counts the others by verdict: `code, attempt 1: failing phpcs, phpstan; 1 passed, 6 off` |
| **Specs** | writes and edits specs; every change is a revision; compares revisions; approves; retires one, or removes one made by mistake. A droost run's spec is listed here under its ticket's key once it was kept ([Specs, and diffs](#specs-and-diffs)), and its page names that ticket; with no spec yet the page says where a run's spec comes from and names `spec:read` |
| **Knowledge** | searches what seats and people wrote down, the specs and the project's documents; writes an entry. The project's wiki pages are on a card of their own, "Wiki", each by its title and with when it was read; the project's other files are under "The project's documents". A wiki page opens with its title, its path, when it was read and the date droost wrote on it, and its text as Markdown, without the block droost writes at its head. The search finds a wiki page by its words and names it by its title, and the kind `wiki` finds wiki pages only |
| **Projects** | the projects they are in, each with its tickets counted by state; a project's name opens its Skills page. An admin adds a project there and sets the limits over all projects. What is set for one project is on its Settings page |
| **People** | for an admin: everyone who can sign in, the name they sign in with, whether they are an admin, which projects they are in and when they last signed in; resets someone else's password, which the cockpit makes and shows once |
| **Extensions** | what is plugged in to this cockpit, the components of a page and the sources of a chart among it: each component with its name and its class, marked when it is not the cockpit's own, and marked not used when the cockpit's own has its name. An extension that is for projects is listed under its title with its classes and, for each project, whether it is on, who last changed that and when; an admin turns it on for a project there, and off |
| **Your account** | reached from your name in the top bar: the apps you let in (each connection's app, its seat, when it was let in and last used), and ends one; changes your own password, after giving the one you have |

The links to these pages run across the top, in two bars: the cockpit's
own, and under it the current project's. Nothing stands beside a page, so
it reads well in a narrow pane beside a conversation in a desktop app.

The links are icons, at every width. A link's name is shown under its
icon when the pointer or the keyboard's focus is on it, and is the link's
name for a screen reader throughout. A count, such as the open questions,
is a badge on the icon; the page that is open is marked as before; and a
group with a name (Cockpit, an extension's) comes after a thin rule that
carries the name.

A bar's links are one row. When there are more than fit, the row scrolls
sideways and fades at the edge that has more, and two arrows, "<" and ">",
stand at its two ends, beside the links and never over one. An arrow is
seen while the pointer is over its bar or the keyboard's focus is inside
it, and only when links lie past its edge; a press moves the row by most
of what is seen of it, at once when the system asks for reduced motion.
The arrows are buttons, reached with Tab and worked with Enter or Space;
every link is reached with Tab without them, since a link that takes the
focus is scrolled into view. On a screen with no hover the arrows are not
drawn: a finger scrolls the row. At 640 pixels and under, with the names
on or off, the cockpit's links and their arrows are a row of their own
under the brand and the tools, and the bars scroll away with the page
instead of staying at its top.

The button beside the theme's turns the names back on, and the browser
keeps that choice: it is not a setting of the account, and another browser
starts with icons. With the names on, the row scrolls between its arrows
in the same way; a link is its icon and its name on a screen wider than
1100 pixels, and its name alone at 1100 pixels and under. In a pane 375
pixels wide the row of names shows two whole names at a time, and most of
a third.

The mark in the cockpit's bar, on the sign-in page and on the browser's
tab is the Droost symbol (`public/droost-symbol.png`): the Droost
project's own logo, GPL-2.0-or-later as the cockpit is.

The parts of a page that change (the board, the queue, the runs, a run,
the agents and the activity below them, a session, the questions) are told
as things
happen. Each open page listens to one small stream, `/live`, which says
within about a second that something of a kind it shows changed in one of
your projects, never what; the page then fetches that part again. While it
listens, a part also asks once a minute on its own, for the times on it. A
page that gets no stream (the cockpit holds as many as it allows, or a
proxy holds the stream back) asks on each part's own seconds instead, 5 to
20 as before. A hidden tab listens to nothing. What you typed or chose in a
form inside a part is still there after the part is fetched again, and a
part waits while your cursor or a selection is in it.

**People** sign in with a name and a password. Add one on the cockpit's
host: `ddev cockpit user:add <name>`. What a person does on a page is
logged under their name.

**A person sees the projects they are let into**, and no other. A person
who was just added is in none: an admin lets them into a project on its
Settings page, under *Who is in it*, or on the host with
`ddev cockpit member:add <project> <name>`; `member:remove` takes them out,
and `member:list <project>` prints who is in it and who let each in. Either
holds from the person's next click, without their signing in again. Being
in a project is yes or no: whoever is in it does there everything a person
does. To whoever is not in it the project is not there: its pages answer
404, as a project the cockpit does not have would, and nothing of it is in
a list, a count or a search. Each letting in and taking out is an entry in
the People log on the Agents page, which the project's members and the
admins read.

**An extension can be for some projects.** One that says so is off for
every project until an admin turns it on for one, on the Extensions page
or on the host with `ddev cockpit extension:on <name> <project>`;
`extension:off` turns it off, and `extension:list` prints each such
extension with the projects it is on for. Where it is off, its links are
in no bar, its pages answer 404, its panels are not drawn, its checks are
not asked and its tools are refused. An extension that does not say so is
there for every project.

**An admin** (`user:add <name> --admin`) is in every project without being
let into any, and is the only one who lets people in and out, makes seats,
adds projects, resets passwords, and sees a seat that is bound to no
project. The first person `ddev cockpit setup` makes is one. When a cockpit
that already has people is updated to this version, everyone it has is let
into every project it has, so nobody loses a page they could open.

A person changes their own password on their account page, after giving
the one they have. An admin gives a new one to someone who has lost theirs,
on the **People** page: the cockpit makes the password, shows it on that
answer once and keeps only its hash, and the admin hands it on.
`ddev cockpit user:password <name>` sets one from the host. Each of the
three is an entry in the People log on the Agents page, which everyone
signed in reads: when, whose password, and who did it, never the password.
(A password is of no project. The entries about who was let into a project
are read by that project's members and the admins.) A
changed password signs the person out of every other browser; the one they
changed it in stays signed in. A person whose password an admin reset is
asked by the admin to change it; the cockpit does not make them.

**A one-time sign-in link**, from the host:
`ddev cockpit user:login <name>` prints a link, `/login/once/<token>`,
that signs that person in once, within five minutes, the way `drush uli`
does for Drupal. It is for the person who would rather not type a password,
and for an agent that drives a browser for a person: the agent opens the
cockpit as them and never holds their password. `--open` gives the link to
the host's browser instead and prints no token; `--url=<origin>` says the
address the browser reaches the cockpit at, which the add-on fills in.

The link is as strong as access to the host, and no stronger: whoever can
run the command there can set anyone's password already. So only the
command makes one. No page, MCP tool or API route does, for oneself or for
anyone, and a seat is refused. The token is 32 random bytes, and the
cockpit keeps only its SHA-256. Making a new link for a person ends their
earlier ones. A link that was used, has run out or was never made goes to
the sign-in form, which says one sentence for all three; five of those
from one address and the next waits a quarter of an hour, as five wrong
passwords do. A good link signs the person in exactly as the form does and
goes to the dashboard. It does not open their Vault: the vault password is
asked as before. The People log on the Agents page says a link was made,
for whom, and that it was used, never the token, and the cockpit's own logs
are written with the token taken out. Two places are outside the cockpit
and keep the address: the access log of a web server in front of it, and
the browser's history. By then the link is used up, or runs out within
five minutes.

## Connect a desktop app

`ddev cockpit connect` prints the lines for each host, filled in for the
project. Over stdio the host starts the server itself, inside the cockpit's
container, and needs no token:

```json
{
  "mcpServers": {
    "droost-cockpit": {
      "command": "docker",
      "args": ["exec", "-i", "ddev-<project>-droost-cockpit", "php",
               "/app/bin/cockpit", "mcp", "--seat=desk"]
    }
  }
}
```

- **Claude Desktop:** Settings, Developer, Edit Config
  (`claude_desktop_config.json`), then restart it.
- **Codex (the desktop app and the CLI read one file):**
  `~/.codex/config.toml`, a `[mcp_servers.droost-cockpit]` table with the
  same `command` and `args`.
- **Claude Code:** `claude mcp add droost-cockpit -- docker exec -i …`.

The project has to be running (`ddev start`) for the host to start the
server.

Over HTTP a host posts to `/mcp` with a seat's bearer token. That is how a
cockpit on another machine is reached, and how any host that speaks
streamable HTTP reaches a local one.

### Claude's custom connectors: sign in as yourself

Claude (claude.ai and the desktop app) adds the cockpit as a custom
connector and signs in as a person, with no token pasted anywhere:

1. Settings, Connectors, *Add custom connector*, with
   `https://<the cockpit's address>/mcp`. Keep the sign-in settings Claude
   finds.
2. Claude opens the cockpit's sign-in page; sign in with your own name and
   password.
3. A page of the cockpit's asks whether to let the app in. It names the
   app by the host of its client address, the host your answer goes back
   to, the name the app gives itself (as its own word), and you. Say yes.

The app then has a manager's seat of yours, named from the name you sign
in with (`chad-claude`). It reaches the projects you are in and nothing
else, and what it does is recorded as that seat's. You see your
connections, and end one, on your account page. Claude Code signs in the
same way: `claude mcp add --transport http droost-cockpit
https://<the cockpit's address>/mcp`, then `/mcp` in Claude Code.

The cockpit is its own authorization server, as the Model Context Protocol
asks of one: `/mcp` answers 401 with where to read how to sign in, the two
metadata documents are under `/.well-known/`, a code needs PKCE, an access
token opens `/mcp` for an hour, and a refresh token is replaced each time
it is used. It knows an app by the client document the app publishes at its
client address, and reads that document only from a host
`COCKPIT_CONNECTOR_HOSTS` names: `claude.ai claude.com` unless it is set.
Add a host to let another app in; empty it and no app signs in, and a
seat's token is the only way in. It takes no registration from anyone.

Claude calls a connector from Anthropic's servers, so the cockpit has to be
reachable from the internet, over HTTPS, on port 443: Claude refuses an
address that names another port. The add-on serves the cockpit at
`https://<project>.ddev.site:8787`, on one machine, which Claude cannot
reach. For a local cockpit use the stdio lines above, or open a tunnel
(Cloudflare Tunnel, ngrok) that gives it a public https address on port
443. Claude Code on the same machine signs in without one.

## Who may do what

| | Who | May |
|---|---|---|
| **A person** | someone signed in to the pages | everything a manager may, as themselves, in the projects they are in. An admin is in every project, and also makes seats, adds projects and says who is in each. Their vault is theirs only: no admin, and no seat of any kind, their own app's among them, reaches it |
| **A manager's seat** | a person's desktop app | file, edit and order tickets, move them, hand them to seats, answer questions, approve specs, add projects, cross a to-do off and put one back. Bound to a project, it reaches that one. Bound to no project, it reaches every project |
| **A person's seat** | an app a person let in, such as Claude's custom connector | what a manager's seat may, in the projects its person is in, asked again at each request; it adds a project only when its person is an admin. It has no token of its own: the app signs in as the person. What it does is recorded as the seat's, not as the person's click |
| **An agent's seat** | an agent or a runner in one project | read everything in its project, file tickets and edit them while they are in the backlog, comment, take a ready ticket and let go of it, write specs, entries and pages, write a to-do down and edit one, say what it is doing, send diffs. It does not move a ticket, edit one a person has moved to ready, set a priority, answer a question, approve a spec or cross a to-do off |

A ticket moves on its run's events or on a manager's word. That is the rule
that keeps an agent in line here, and it costs the person nothing: they
click, or they say it in their desktop app, which asks them before a tool
that writes.

The cockpit keeps apart what a person did and what a program did on their
behalf. An answer or a spec revision says whether a person signed in gave
it or a seat did, and the project is told which when it takes an answer.

A seat's token is 64 hex digits, shown once and kept only as a sha256.
Make one on the **Agents** page or with `ddev cockpit seat:add`. An admin
removes a seat on its page, and `ddev cockpit seat:revoke <name>` does the
same at the command line: its token stops working, the tickets it holds are
let go of, and its name is free for a new seat. Neither removes a seat while
a session of it is open or a ticket it holds is in progress.

Removing is a person's, and never a seat's. Anyone in a project removes its
tickets, specs, pages and to-dos, and anyone a page or a to-do of every
project;
an admin removes a seat and a project. Each is removed on
its own page, from a second page that asks once more; no MCP tool removes
anything, and a seat that reaches the rule another way is refused. What is
removed is hidden and kept: it leaves every page, list, search and answer,
and its rows stay in the database. The one exception is an item of a
person's vault, which that person removes on the Vault page for their vault
password: its row is deleted, and the Removed log has no line of it. A ticket's id is never given to another
ticket; a spec's short name, a seat's name and a project's slug are free
again. A ticket others wait on, a ticket in progress or with an open
session, a spec a ticket builds, a seat at work and a project with work
under way are each refused, and the refusal says what to do first.

What a seat with a token reaches is its own, and not a person's: it does
not depend on who is in a project. A person's seat is the one that does:
it reaches what its person reaches, and a project its person is not in is,
to it, a project the cockpit does not have. So give a manager's seat bound
to no project (`desk`, which `setup` makes) only to someone who may see
every project, an admin; anyone else can let an app in as themselves.
For a person who is in some projects, make a manager's seat for each of
those: `ddev cockpit seat:add <name> --role=manager --project=<project>`.
No MCP tool lets a person into a project or takes one out.

## A ticket's life

```
backlog ──► ready ──► in_progress ──► review ──► done
   ▲          │  ▲          │            │         │
   └──────────┘  └──────────┘            │         │
        ▲             ▲                  ▼         │
        │             └───────────── in_progress   │
        └──────────────── ready ◄──────────────────┘
```

| Move | Who |
|---|---|
| filed in `backlog` | anyone |
| `backlog` to `ready` | a manager: the person said build it |
| to `in_progress` | the run, when `droost run --ticket=<id>` starts |
| `in_progress` to `review` | the run, when its last phase ends |
| `review` to `done` | a manager, on the person's word. Never a run |
| `review` to `in_progress`, `done` to `ready`, `ready` to `backlog`, `in_progress` to `ready` | a manager |

Everything that happens to a ticket is in its log with who did it.

## Tickets from Jira

A project can take its tickets from Jira instead of holding them itself.
The cockpit reads Jira itself, with an account of its own, and only reads:
it sends `GET` and nothing else, so nothing done in the cockpit changes
anything in Jira. A project that does not read Jira is exactly as it was,
and a cockpit whose environment names no Jira account shows no setting,
tool or line of Jira at all.

**The account is the environment's.** Whoever runs the cockpit writes three
lines that share a name, in the real environment or in the uncommitted
`.env.local` beside `.env`:

| Line | What it holds |
|---|---|
| `COCKPIT_JIRA_<NAME>_SITE` | the site's address: `https://` and a host, as `https://example.atlassian.net` is, and nothing more |
| `COCKPIT_JIRA_<NAME>_USER` | the Jira account that reads, by its e-mail address |
| `COCKPIT_JIRA_<NAME>_TOKEN` | that account's API token |

`<NAME>` is a letter, then letters and digits, in capitals: `MAIN` makes
the account `main`. There can be several. The three lines are read each
time Jira is asked, and the user and the token are never stored: not in
the database, not in the repository, not in a log, and no page, tool,
command or error says them. No form, tool or command takes a token. Give
the account read access to the Jira projects it is to read and to nothing
more: the cockpit never needs to write.

The site is part of the account so that a token is only ever sent to the
host written beside it. No page, tool or command names a site, so nobody
who uses the cockpit can point it at another host. An address that is not
`https`, or that has a user, a path, a query or a fragment, is refused; a
redirect is not followed; and an address on a private network (a host that
resolves to a loopback, link-local or private address) is not asked.

**A project turns it on.** An admin, on the project's Settings page (the card
*Tickets from Jira*: the account by name, and the Jira project's key), or
whoever runs the cockpit:

```bash
cockpit project:jira <slug> --account=<name> --project=<KEY>
cockpit project:jira <slug> --off
cockpit project:jira <slug>          # says what holds
```

A ticket read from Jira keeps its own key, so the Jira project's key has
to be the project's ticket prefix: add the project with that prefix
(`cockpit project:add <slug> --prefix=<KEY>`). A manager who is no admin,
and a seat, cannot set it. One cockpit project reads one Jira project.

**Reading.** There is no daemon. Three things read, and each does the same:

| | Who | What it reads |
|---|---|---|
| `cockpit jira:read` | whoever runs the cockpit, or a timer | every project that reads Jira |
| `cockpit jira:read <slug> [<KEY-n> …] [--all]` | the same | one project; the tickets named, at most 20; or every ticket again with `--all` |
| the tool `jira_read` | a manager's seat | one project, or the tickets named |
| the button *Read from Jira now* on the project's tickets page | a manager | one project |

The first read of a project asks for every ticket of the Jira project
(`/rest/api/3/search/jql`, a hundred at a time); a later one asks for
those Jira updated since the last read, with ten minutes to spare. A
ticket named by key is asked for by itself (`/rest/api/3/issue/<KEY-n>`).
To keep a project current, run the command on a timer; every ten minutes
is a reasonable default, and no page, tool or run waits on it:

```
*/10 * * * *  cd /path/to/droost-cockpit && php bin/cockpit jira:read
```

The command ends with 1 when a project could not be read.

**What a read brings.** A ticket's title (Jira's summary), its type
(Jira's issue type, as one word), its text (the description, turned from
Jira's document format into Markdown) and its state. Jira has many
statuses and three kinds of them; the kind sets the state:

| Jira's kind of status | State here |
|---|---|
| to do | `backlog` |
| in progress | `in_progress` |
| done | `done` |

The state is set when a ticket is new here and when Jira's kind of status
has changed since the last read. In between it is the cockpit's: a manager
moves a ticket to `ready`, a run moves it to `in_progress` and to
`review`, and those stand until Jira moves the ticket to another kind. A
ticket the cockpit already had under the same key is taken over: it gets
Jira's words, keeps its comments, log, runs and diff, and changes state
only when Jira is further on. A ticket a person removed here is not
brought back. Comments, attachments, links, the assignee and every other
field of Jira are not read.

**Jira is the truth.** A ticket read from Jira says so on its page and in
`ticket_get` and `ticket_list` (`source`: where from, its status in Jira by
name, its address there, when it was last read), and the tickets page says
which Jira project is read and when it last was. Here such a ticket is not
edited: `ticket_update` refuses a title, type, text, priority, extra
fields and what it waits on, the page has *Open in Jira* where *Edit*
was, and each refusal says to change it in Jira. No ticket is filed in a project that reads Jira (`ticket_create`,
the page and `/work-items/v1` refuse, and so does `ticket:import`): file
it in Jira and read. What the cockpit adds stays the cockpit's: a comment,
the seat that holds it, its place in the queue and the spec it builds.

`ticket_move` still moves such a ticket between `backlog`, `ready`,
`in_progress` and `review`, so a person's word starts the work and a run
reports it. It does not move one into `done` or out of `done`: Jira says
when a ticket is done, and when it is open again. A run's own moves are
unchanged, and its events attach to the ticket by its key as for any
other.

**When Jira cannot be read** (it does not answer, refuses the account,
answers what is not its list), nothing is changed: every ticket stays as
it was last read. The read answers one line in the cockpit's own words
(the host and what happened, never what the HTTP client said, which could
carry the request), the project keeps that line, and the tickets page
shows it with when it failed and when Jira was last read, until a read
succeeds. The line is also written to the cockpit's log as a warning.

**Turned off again**, the project's tickets stay and are ordinary tickets
from then on: edited, filed and moved here.

## Agents and their health

Every seat is on the **Agents** page, wherever its program runs. A seat's
health is the worst of what its checks find:

| Check | Finds |
|---|---|
| last seen | online (seen in the last few minutes), idle, stale (hours), offline (a day) |
| what it says | a seat may say it is `working`, `waiting`, `blocked` or `idle`, with a line: the `seat_report` tool, or `POST /work-items/v1/heartbeat`. The runner does each tick |
| its runs | a run that waits on a person; a run whose gates keep failing |
| what it holds | a ready ticket it has held for a while without starting |

## Specs, and diffs

A **spec** is what is to be built, in words. Anyone in the project may write
one or a new revision of one, a seat included; every revision is kept and
says who wrote it. A spec that changes is a draft again, and approving it is
a manager's. A ticket can name the spec it builds.

A project's specs come from three places: a person writes one on the Specs
page, a seat writes one with `spec_save`, and a droost run's spec is kept
when it is sent. droost writes a run's spec to a file in the project's
checkout, in a folder git ignores (`droost/droost-workflow`), and moves it
to `history` there when the run is over; it sends the cockpit the run's
events and not the spec. So the cockpit keeps a copy:

- The supervisor sends the spec of its session's ticket when a turn ends
  ([docs/supervisor-api.md](docs/supervisor-api.md)).
- `ddev cockpit spec:read` in the project, or
  `cockpit spec:read <project> <dir>`, brings in the spec of the open run
  and of every run in `history`, the oldest first. It is how the specs of
  runs that are over get in, and the spec of a run no supervisor hosts. It
  prints a line for each spec it kept and a total, names a run whose ticket
  the project does not hold, and writes nothing in the folder. Run again,
  it adds nothing.
- `PUT /work-items/v1/items/{id}/spec` takes one from anywhere.

A run's spec is kept under its ticket's key in lower case (`emt-477`), so a
ticket has one such spec however many runs it has: each change is a
revision whose note names the run, and the same text sent again adds none.
It is a draft, as every spec a seat writes is. The ticket is not made to
build it: its page and its questions find it by its name, and the queue
does not hold the ticket until it is approved. A ticket that names a spec
it builds shows that one. Approving a kept spec sends nothing to droost:
the yes a run waits for is the answer to its plan hold.

A ticket's **diff** is the change its work has made to the code, as the
project last sent it: `ddev cockpit ticket:diff <ticket>` reads the
project's checkout, the runner sends it after each command, and
`PUT /work-items/v1/items/{id}/diff` takes one from anywhere. The cockpit
keeps the latest for each ticket, up to 1 MiB. It is `git diff` against a
base. The supervisor's diff, sent when a turn ends, also holds each file the
work added that git does not know of, as a new file after the changes to
tracked files; files git ignores are left out, and a binary new file or one
over 256 KiB is named with none of its contents. The runner's diff and
`ticket:diff` show a new file once git knows of it (`git add`).

## A project's documents and its wiki

A project's **documents** are its own files as the cockpit last read them.
Nothing reads them by itself: they reach the cockpit when someone runs

```bash
cockpit project:sync <project> <directory>
```

which reads the project's directory, keeps each file and forgets the ones
that are gone. It reads `AGENTS.md`, `CLAUDE.md`, `README.md`,
`droost/droost.yml` and `droost.yml` at the root, and under `droost/wiki`,
`droost/intake` and `docs`, however deep, each file that ends `.md`,
`.yml`, `.yaml` or `.txt`, is no link and is no larger than 1 MiB. It reads
the files on disk, so what the cockpit shows is the branch the checkout is
on. In a ddev project `ddev cockpit project:sync` runs it for the project's
own folder, and `ddev cockpit setup` (`cockpit setup --dir`) runs it too.
A seat may send the files itself, with `PUT /documents` (below).

A **wiki page** is a document that is a Markdown file under `droost/wiki/`,
where droost writes a project's wiki, or under `docs/wiki/`, where it wrote
one before. The Knowledge page lists the wiki pages apart from the other
documents and names each by the `title` of the block droost writes at its
head, or by its first heading, or by its path. The page of one draws its
text and not that block; `document_read` gives the file whole, the block
included.

Each document says when it was last read, whether or not its text had
changed, so a page that says an hour was read an hour ago. To keep a
project's wiki current the command is run again: by hand, or by a timer of
whoever runs the cockpit. The cockpit has no timer of its own for it.

## A project's Skills page

The page shows what the project last sent, so the project sends it first.
`cockpit project:sync <project> <its directory>` (with the add-on:
`ddev cockpit project:sync`) keeps the project's own files as documents:
`AGENTS.md`, `CLAUDE.md`, `README.md` and droost's lever file at its root,
the text files under `droost/wiki`, `droost/intake` and `docs`, and the
project's Claude files: `.claude/settings.json`, each
`.claude/skills/<name>/SKILL.md` and each `.md` file under
`.claude/commands/`. It keeps no other file under `.claude`
(`settings.local.json` is a person's own) and nothing under `.claude`
that is reached through a symlink. A file that is gone from the project is
gone from the cockpit after the next sync. `.claude/settings.json` is kept
whole, as any document is: the Skills page lists its hooks and nothing else
of it, and the Knowledge page and `document_read` give the file.

**An edit is kept, and a person puts it into the project.** A person in the
project changes `AGENTS.md` or `CLAUDE.md` in the box on the Skills page and
saves. The cockpit keeps the edit: the whole text, who saved it, when, and
which text of the file it was written against. It writes to no checkout, and
an agent is told the file, never the edit: `document_read` and the Knowledge
page go on answering the file as the project sent it. The edit reaches the
file by one command, run where the project's checkout is:

```bash
cockpit project:edited <project> AGENTS.md > AGENTS.md
# with the add-on, in the project:
ddev cockpit project:edited AGENTS.md > AGENTS.md
git diff AGENTS.md      # look at it, then commit it
ddev cockpit project:sync
```

`project:edited` prints the waiting edit's text, byte for byte and nothing
else, and exits 0; it writes no file itself, the shell does. When no edit
waits for the file it prints nothing, says so on stderr and exits 1. The
page's link *download the edit's text* answers the same bytes. Once the
project sends the file with exactly the edit's text, the page says the edit
is in the project and since when, and no edit waits. If the project sends
another text meanwhile, the edit still waits, the page says the project's
file changed after the edit was written, and the lines shown are against the
file as it is now.

A save is refused, and keeps nothing, when the text is the project's file
unchanged, when it is over 1 MiB, when the file is not `AGENTS.md` or
`CLAUDE.md` at the project's root, when the project has not sent that file,
and when another edit of the file was saved after the form was opened: that
refusal names who saved it and leaves what was typed in the box. A later
edit replaces the one that waits; a person in the project withdraws one.
Only a person writes or withdraws an edit: no tool does either, and the rule
refuses a seat.

## The MCP tools

Every seat has the ones that read. A manager's seat starts with
`cockpit_check`: what waits on the person, what each agent is doing and
what each queue does next, in one answer, with `over_all`: the cockpit's
limits over all projects, how many tickets are being worked and what today
has cost over all projects, and why nothing starts when a limit is reached.
Given the time of the last look, it marks what is new and says when nothing
is.

| | Reads | Writes |
|---|---|---|
| Cockpit | `cockpit_check`\*, `cockpit_overview`, `seat_list` | `seat_report` |
| Projects | `project_get`, `document_read` | `project_create`\*, `project_update`\* |
| Tickets | `ticket_list`, `ticket_get`, `ticket_mine`, `ticket_diff` | `ticket_create`, `ticket_update`, `ticket_comment`, `ticket_claim`, `ticket_release`, `ticket_move`\*, `ticket_assign`\*, `ticket_diff_read`\* |
| Runs | `run_list`, `run_get` | |
| Questions | `question_list` | `question_answer`\* |
| Queue | `queue_get` | `queue_place`\*, `queue_limits`\* |
| Sessions | `session_list`, `session_get`, `request_list` | `session_command`\*, `request_answer`\*, `request_overrule`\* |
| Answers on record | `record_list` | `record_save`\* |
| Specs | `spec_list`, `spec_get` | `spec_save`, `spec_mark`\* |
| Knowledge | `knowledge_search`, `knowledge_get` | `knowledge_add` |
| Pages | `page_list`, `page_get`, `page_components` | `page_write`, `page_rewrite` |
| To-dos | `todo_list` | `todo_add`, `todo_edit`, `todo_done`\*, `todo_reopen`\* |
| Jira | | `jira_read`\* |

\* a manager's.

`jira_read` is there only when the cockpit's environment names a Jira
account ([Tickets from Jira](#tickets-from-jira)); it reads Jira and writes
the cockpit's tickets.

`knowledge_search` takes a `kind`: `fact`, `decision`, `runbook` or `note`
for entries of that kind, `spec` for specs, `document` for the projects'
documents, and `wiki` for the documents that are wiki pages. A document's
hit has the kind `document`, its `path`, its `title`, `wiki` (whether it is
a wiki page) and `synced_at` (when it was last read).

A page is the cockpit's long writing: something that is read as a whole and
come back to, where a knowledge entry is short and is superseded. It has a
`kind`, which is a label the list is narrowed by and nothing more: a `note`
(a working document: where a piece of work stands, a comparison, a plan to
read, a handoff), `research` (what a seat found when it was asked to look
into something: the question asked, the sources checked, what is verified,
what is only inferred and the decisions left open, each under a heading of
the content) or a `report` (a summary, a table of figures, a chart). A seat
writes it with `page_write`, from a `kind`, a `title` and its `content`,
and may give a `summary` (the list shows it) and a `source` (where the
content came from and how old that is). The cockpit shows it at an address
of its own (`path` in the answer, `/pages/<id>`) from the next request on:
nothing is rebuilt, deployed or restarted, and nobody edits the cockpit's
code. `page_list` lists the pages a seat reaches without their content, all
of them or those of one `kind`, and `page_get` answers one whole.
`page_rewrite` must be given the `revision` that `page_get` answered, and
any of the `title`, the `kind`, the `summary`, the `source` and the
`content`: what is left out stays, and a rewrite of a page that a person or
another seat rewrote since is refused with nothing saved. A person writes
and edits a page on the Pages page, under the same rules. Every version is
kept: `page_get` lists them in `versions` and reads an earlier one by its
`revision`, and the page shows each at `/pages/<id>/versions/<n>`. No tool
removes a page.

Scratchpads and research were kinds of their own, each with its own tools
(`scratchpad_…`, `research_…`). There are none of those now: every
scratchpad is a page of kind `note` and every piece of research a page of
kind `research`, carried over with its words, its writer and its dates, and
with one version, since neither kept an earlier one.

Pages can be turned off for the whole cockpit: with `COCKPIT_PAGES=0` in
its environment there is no Pages link in the bar, no address of a page and
no `page_` tool for any seat, and a call to one is answered as a call to a
tool that is not there. What was written is kept, and is there again when
the variable is 1 or is not set. `COCKPIT_RESEARCH` is no longer read.

A page's content is Markdown: headings, text, lists, links and tables. A
chart is a fenced block marked `chart` that holds its figures as JSON:

````markdown
```chart
{"type": "bar", "title": "Tickets closed each week", "unit": "tickets",
 "labels": ["Week 1", "Week 2", "Week 3"],
 "series": [{"name": "Bugs", "values": [3, 5, 2]},
            {"name": "Features", "values": [1, 4, 6]}]}
```
````

`type` is `bar` or `line`; there are 1 to 60 `labels` and 1 to 6
`series`, each a `name` and one number for each label; `unit` may be left
out. The cockpit draws the chart itself, as SVG, in the design system's
colours for the light and the dark theme, and puts the same figures under
it as a table, a row for each label and a column for each series, so a
reader who cannot see the drawing has every figure.

A chart is one of a page's **components**. A component is a fenced block
whose first line is the word `component` and then the component's name,
with its attributes as a JSON object inside the block; a block with
nothing inside it gives no attributes. When the page is read, the code
behind the component draws what stands in the block's place, from what is
so at that moment and for the person who is reading. The page holds the
name and the attributes and nothing else: the code is in a file, the
cockpit's or an extension's.

````markdown
```component ticket
{"project": "demo", "key": "TICKET-12"}
```

```component tickets
{"project": "demo", "state": "review"}
```

```component chart
{"type": "bar", "title": "Tickets by state", "unit": "tickets",
 "source": "tickets-by-state", "project": "demo"}
```
````

The cockpit has three. `ticket` takes a `project` (its slug) and a `key`,
and draws the ticket's key, its title and its state, with a link to it.
`tickets` takes a `project` and a `state` (one of the five ticket states),
and draws that project's tickets in that state, each with its key and
title: the first 50, and a line that says how many more there are. `chart`
is the chart above: a block marked `chart` alone, as pages have always
held it, and one marked `component chart` are the same component. In place
of `labels` and `series` a chart may name a `source`, a named function
that answers the figures each time the page is read; any attribute beside
`type`, `title`, `unit` and `source` is then the source's. The cockpit has
one source, `tickets-by-state`, which takes a `project` and answers how
many tickets it has in each state: the page is not rewritten when a ticket
moves, and shows the new counts when it is read again. A source is a name
that is looked up among the sources there are: a `source` that is SQL or
PHP is a name there is no source of, and is refused. `page_components`
lists every component and every source, an extension's among them, with
what each draws and takes and an example block.

A component is handed who is reading, and draws only what that reader may
see. A reader who is not in the project a `ticket`, a `tickets` or a chart
from `tickets-by-state` names is shown one line in its place, "There is
nothing to show here.", and neither a title nor a count; it is the same
line when the project or the ticket is not there, so the page tells
nothing of what a reader may not see. A component draws only: it takes no
input from the reader. It is drawn at every read and nothing it drew is
kept, so an earlier version of a page is drawn with what is so now, and
`page_get` answers a block as it was written. A page has at most 20
components, charts among them.

A page is drawn, and nothing in it runs. When a page is written or
rewritten, the cockpit refuses content that holds HTML of any kind (a
`<script>`, a tag with an `on…=` attribute, any other tag, a comment), an
image, a link to anything but an `http`, an `https` or a `mailto` address
or one with no scheme, a chart it cannot draw (figures that are not
JSON, another `type`, numbers that are not one for each label, a `source`
there is none of, a `source` beside figures of its own), a block that
names a component there is none of, a block that does not hold a JSON
object, an attribute its component does not take or one it needs and
lacks, and a twenty-first component. The refusal names what was found and
says that a page which needs more is an extension (`docs/extending.md`);
for a component it says which block of the page it is, the name it gave,
and the components there are or what that component takes. A chart is said
by its number among the page's charts, any other component by its number
among the page's component blocks, charts counted. What stands inside a
code span or any other fenced block of code is text, and is kept. A row
that names a component which is no longer there is drawn with that block
as the code it is, and a component that fails while it draws leaves one
line that says it could not be drawn, with the rest of the page drawn and
the failure in the cockpit's log. Only a page draws a component: in a
ticket, a comment, a spec or a knowledge entry the block is code. A page holds no secret and no
token, as no ticket, spec or entry does.

A to-do is something a person must do or decide, or a reminder with a
time: a seat writes it down with `todo_add`, and a person crosses it off.
`todo_list` answers `open` (those with a time due first, soonest first,
then the undated), `done` (the ones crossed off in the last 7 days, newest
first; all of them with `all`) and `older`, how many crossed off ones were
left out; `project`, `tag` and `due_within` (minutes from now; 0 for what
is due or overdue now) narrow it. Each to-do has `overdue`: it is open and
its time due is past. A time due (`due`) is a date and time as
`2026-12-31T17:00:00Z`, which is UTC when it names no offset; a date alone
as `2026-12-31`, which is 09:00 UTC that day, since the cockpit keeps every
time in UTC and has no time zone of its own; or a number and `m`, `h` or
`d` for minutes, hours or days from now, as `90m`, `2h`, `3d`. Anything
else is refused, and nothing is saved. `todo_edit` changes what it is
given and keeps the rest; an empty `due` clears the time. `todo_done` and
`todo_reopen` are a manager's, used on the person's word; an agent's seat
that calls one is told that crossing off is a person's.

Five prompts appear in the desktop app's menu: `standup`, `watch`,
`triage` and `review` for a manager, and `work_next` for any seat. Each
ends by waiting for the person's word before it changes anything.

### Your own agent keeps watch

The cockpit notices things (a question, a session going round, a ticket
that may not start) and shows them on its pages, where they wait until
someone looks. The agent in your desktop app looks for you:

- **When you ask.** "How are things going?" is the `standup` prompt: it
  calls `cockpit_check` and tells you what waits on you first.
- **By itself.** The server's instructions tell a manager's seat to look
  again before other cockpit work when some minutes have passed, and to
  speak up only when something new waits on you. The `watch` prompt is one
  such look, and says how to run it on a schedule where the host has one
  (a scheduled task, a routine, an automation or a loop).
- **It only reads.** On a look the agent answers, approves, hands back,
  moves and assigns nothing: it brings it to you.

The four manager's prompts are also **skills** (`droost-cockpit/skills`, a
`SKILL.md` each), for a host that loads a skill by itself when what you say
fits it. `ddev cockpit skills` lists them and says where each host reads
skills; `ddev cockpit skills <folder>` copies them there. The cockpit does
not write into a desktop app's folders itself. A prompt and its skill are
one text, and a test keeps the files as the cockpit writes them.

## Every action has a tool or a command

The cockpit is driven by an agent on a person's behalf more than it is
browsed, and the pages are where the person sees what was done. So
whatever a person can do on a page, an agent can do through an MCP tool or
a command, and a check fails when a page gets an action that nothing else
does.

Each controller method whose route changes something (it takes a method
other than GET) says beside its route what does the same:
`#[Does(tool: 'ticket_move')]`, `#[Does(command: 'seat:add')]`, an
exception by its name, or the ticket it waits on. The check
(`Droost\Cockpit\Web\Actions`) reads every route, an extension's with the
cockpit's own, and fails for one that says nothing, for a tool, a command
or an exception that is not there, and for an exception no action uses. It
is run by the test suite (`ActionsTest`, which also holds the whole list
as one table), and by `ddev cockpit actions`, which prints each action
with what does the same and exits 1 when the check fails:

```
POST      /p/{project}/tickets/{key}/move              tool ticket_move; excepted: deciding
POST      /agents/{name}/agent                         cockpit seat:agent
GET|POST  /todo/{id}/remove                            excepted: removing
```

What an admin alone does on a page is done by a command, at the cockpit's
own command line, and by no tool: making a seat (`seat:add`), giving one a
new token (`seat:token`), choosing the agent its supervisor starts
(`seat:agent`), setting what one session of it may cost (`seat:limit`),
removing one (`seat:revoke`), letting a person into a
project and taking one out (`member:add`, `member:remove`), turning an
extension on and off for a project (`extension:on`, `extension:off`),
saying that a
project's tickets are read from Jira (`project:jira`), and giving a
person a new password (`user:password`). A token and a password are shown
once, where they are made, and never in a tool's answer. Two tools do what
only a page did before: `request_overrule` says, on the person's word, that
an answer from the record was wrong, and `ticket_diff_read` reads a
ticket's diff from the cockpit's own checkout.

The exceptions are one list, in the check, each with its reason:

| Exception | What it covers | Why no tool does it |
|---|---|---|
| `vault` | everything on the Vault page | a person's vault is theirs alone: no tool, command or seat reads it, adds to it, opens an item or removes one |
| `answering` | answering a question or an approval | the answer goes to the agent as the person's own. `request_answer` and `question_answer` record what the person said; deciding the answer for them is no tool's |
| `deciding` | approving a spec, accepting a ticket as done | they are the person's decisions. `spec_mark` and `ticket_move` record their word; no seat decides for them |
| `credentials` | signing in and out, a person's own password, letting an app in, ending its connection | they prove who a person is: a seat that could do them could become a person |
| `removing` | removing a ticket, a spec, a page, a to-do or a project | a person removes, from a page that asks once more; the rule refuses every actor that is not a person |
| `told` | writing an edit of a project's `AGENTS.md` or `CLAUDE.md` on its Skills page, and withdrawing one | what an agent is told is a person's to change: the rule refuses every actor that is not a person, and a person puts the edit into the checkout themselves |
| `browser` | turning to another project | it changes only what that person's browser has open; a tool names its project in each call |
| `program` | `/mcp`, `/work-items/v1`, `/oauth/token` | not a page: a program calls it with a seat's token |

One action waits on a decision and names its ticket in the check: the
limits over all projects, which an admin sets on the Projects page and which
no tool and no command sets (TICKET-80).

The check reads routes, not buttons. A GET that changes something would
pass unseen unless it says so; the one there is, the one-time sign-in
link, does. The cockpit's rule is that a GET changes nothing.

## droost and the cockpit

droost/workflow's `droost_cockpit` provider is the client, and
[docs/cockpit-provider-api.md](docs/cockpit-provider-api.md) is the
contract, copied from droost/workflow and held to it by a test. In cockpit
mode `droost ticket list`, `show` and `new` ask the cockpit, `droost ticket
move` is refused ("move tickets in the cockpit"), and every event a run
writes is posted here.

Nine routes under `/work-items/v1` are this cockpit's own, which `/v1`
allows a server to add (and four more for the supervisor, in
[docs/supervisor-api.md](docs/supervisor-api.md)):

| Method | Path | |
|---|---|---|
| GET | `/seat` | whose token this is |
| POST | `/heartbeat` | `{"state", "note", "about"}`: what the seat is doing |
| POST | `/items/{id}/comments` | `{"text"}`: a line on the ticket's log |
| POST | `/items/{id}/release` | `{"reason"}`: the seat lets go of a ticket it holds |
| PUT | `/items/{id}/diff` | `{"diff", "base", "head"}`: the change the work has made |
| PUT | `/items/{id}/spec` | `{"body", "title", "run"}`: the spec a droost run wrote for the ticket, kept under the ticket's key; answers `{"spec", "revision", "changed"}`. With no `title` it is the body's first heading, or the ticket's key. 404 for a ticket the project does not hold, 400 for an empty body, 413 over 1 MiB |
| GET | `/answers` | the answers given here that the project has not taken, each with `by_person` |
| POST | `/answers/{id}/delivered` | the project took one |
| PUT | `/documents` | `{"documents": [{"path", "body"}], "prune"}`: the project's own files |

## Host an agent's session: the supervisor

A manager moves tickets to ready; that is their word that an agent may
build them. To have an agent work them under the cockpit's eye, a person
runs the supervisor in a terminal on the machine where the agent's command
(`claude`, or `codex` for a Codex seat) is signed in, and keeps it open:

```bash
ddev cockpit-supervisor
```

It asks the cockpit's queue for work (see *The queue*, below). For the
ticket it is given it opens a session in the project's directory with the
agent its seat names: Claude Code, through the Claude Agent SDK, or Codex,
through Codex's own app-server (*A Codex seat*, below). It syncs the session
with the cockpit every second or two. It dials in to the cockpit
and needs no inbound port, so the same command works against a cockpit on
another machine (`node supervisor/bin/supervisor.mjs --url=… --token-file=…
--dir=…`; it needs Node 22 and `npm install --omit=dev` in `supervisor/`). Its tests run on Node 22 and later: `npm test --prefix droost-cockpit/supervisor`, which names `test/*.test.mjs`.

- **What the agent asks its human appears on the Questions page.** A
  question with its options, word for word, or a step that needs approval. A
  person answers there, and the supervisor hands the answer back as the
  result of the agent's own question. That is where droost takes a human's
  answer from, so **a hold in a run is released by a click**, and nothing an
  agent says is taken for the person's word.
- **A manager answers**: a person signed in, on the page, or the person
  through their desktop app (`request_answer`), and the cockpit keeps which
  it was. An agent's seat never may. `COCKPIT_PERSON_ONLY_ANSWERS=1` leaves
  it to a person signed in alone.
- **You are not asked the same thing twice.** Tick *Put my answer on record*
  and the cockpit gives that answer when the same question is asked again in
  that project, and says so in the session's events. What the workflow asks
  (a hold, a sign-off, an approval of an operator step) and a step that
  needs approval are yours each time. The words are compared, never guessed
  at. *That answer was wrong*, on the session's page, takes it off the record
  and tells the agent the right one.
- **A question worded nearly the same is offered the answer, not given it.**
  With case, punctuation and the small words (a, the, do, should, which and
  the rest, listed in `docs/design.md`) set aside, a question that shares at
  least two words and three of every four with one on record still comes to
  you, with the question on record, its answer, who recorded it and the
  words in which the two differ beside it. *Give the answer on record* gives
  it as your answer; with *Put my answer on record* ticked, those words go on
  record too. Nothing near what the workflow asked is offered. Each answer
  on record counts how often its offer was taken, turned down, and taken and
  later found wrong; *That answer was wrong* on an offered answer counts
  against it and leaves it on record for its own words.
- **What an unattended agent may do** is what the project's own Claude Code
  settings allow, plus what the mode clears: `auto` (the default) asks for
  what looks risky, `default` asks for everything else, `acceptEdits` lets
  file changes through. There is no mode that skips permissions. Whatever is
  not allowed becomes an approval on the Questions page.
- **Take it over by hand.** *Pause* on the session's page makes the agent let
  go. The page then shows the command to work in that very session
  (`claude --resume …`), and *Hand it back* returns it to the agent with what
  you changed.
- **The journal** says what the agent is doing in plain words, two or three
  sentences at a time, written by a small separate model call
  (`--no-narrator` turns it off). The session's page also shows each step in
  a line, what a person did, the cost, and a report when it ends. A tool
  call's input is never sent to the cockpit, beyond the line that names it.
- **It will not spend a workflow's attempts on nothing**: a gate run with
  nothing changed since the last one is refused. A session that has cost
  what its seat says one session may cost is paused for you; handed back,
  it may cost the same amount again. A seat has no such limit until
  someone sets one ([The queue](#the-queue)), and the
  supervisor takes none of its own: `--max-cost` is refused as it starts,
  with where the limit is set now.
- **The cockpit notices a session that is stuck** and says so on its page,
  on the Queue page and in the agent's health. One whose supervisor stopped
  syncing is *silent*. One in a turn with no step for 20 minutes is *quiet*:
  it may be a long command, so it is left to you. One that runs the same
  command five times in a row, or fails three times in a row with the same
  words, is *repeating*, and the cockpit pauses it, which costs nothing and
  loses nothing: hand it back with a word on what to do otherwise.

The session runs on this machine, so droost run by the agent runs here
too, not in the web container (where, under ddev's Mutagen sync, there is
no `.git` and a run has no base commit). It reaches the cockpit through
`DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN`, which the add-on sets only
in the web container; until the supervisor passes them on (TICKET-34),
export them in the shell that starts it:

```bash
set -a; . .ddev/droost-cockpit/seat.env; set +a
export DROOST_COCKPIT_URL=http://<project>.ddev.site:8786
ddev cockpit-supervisor
```

What the agent is first told comes with the ticket: the project's own words
(set on its page), or the cockpit's, which name no command and no path and
leave how work is started to the project's `AGENTS.md`. `--prompt` puts one
supervisor's own words in their place.

`--once`, `--ticket=ID`, `--mode`, `--model`, `--prompt`, `--allow-dirty`,
`--preflight`, `--worktrees`, `--worktree-setup` and the rest are in
`--help`. [docs/supervisor-api.md](docs/supervisor-api.md) is the contract
between it and the cockpit.

### A Codex seat

An agent seat says which agent its supervisor starts: Claude Code, unless an
admin chose Codex as the seat was made (on the Agents page, or `cockpit
seat:add --agent=codex`) or on the seat's page. The change waits while the
seat has a session open or a ticket in progress, and holds from the next
ticket the supervisor is given. No MCP tool sets it; `cockpit seat:agent
<seat> <agent>` does, at the command line, held to the same rule.

A supervisor in a Codex seat needs `codex` on the PATH, signed in (`codex
login`): `codex --version` has to succeed, or it refuses to start and says
so. It does not need `claude`; with `claude` there, the journal is written
by the small model call as for Claude Code, and without it the journal is
the agent's own words. It prints the Codex version it found.

What works for a Codex session as for Claude Code:

- **Its questions and approvals reach the Questions page.** The supervisor
  gives the thread a tool named `AskUserQuestion`, with Claude Code's input,
  so a question comes word for word, with its options, and meets the record
  as any other. A command or a file change Codex asks to make is an approval
  that names the command or the files, never their content. Allowed, the
  step runs; denied, it does not, and your words reach the agent. Each
  approval is one step: nothing is allowed for the rest of the session.
- **It never runs unsupervised.** It works in Codex's `workspace-write`
  sandbox, and a person, not Codex's own reviewer, answers every approval,
  whatever your Codex config says. `auto` (the default) asks whenever Codex
  asks to go beyond the sandbox (`on-request`); `default` asks for every
  command Codex does not count safe (`untrusted`). `acceptEdits` has no
  match, since the sandbox already lets Codex change files in its folder,
  and is refused.
- **Pause, hand back and stop.** *Pause* interrupts the turn and shows
  `cd <folder> && codex resume <thread>`; *Hand it back* goes on in that
  thread with what you wrote; *Stop* ends the turn and the `codex` process.
- **The page and the watch.** Each step is a line: what the agent says,
  each command as `Shell <command>`, each file change as `Edit <paths>`, and
  each command that failed. No command's output, file content or variable
  is sent. Its turns are counted, its diff is sent as each turn ends, and one
  `Shell` command five times in a row pauses it.

What does not hold, and its page says so:

- **Its cost is not known.** Codex reports tokens, not dollars: each turn's
  end line says the tokens used, the session adds nothing to a day's cost,
  and its seat's limit on one session's cost does not hold for it: the
  seat's page says so, and the session's events say it once (TICKET-53).
- **The gate guard.** The supervisor sees a Codex command only once it has
  run, unless Codex asks first, so a gate run with nothing changed is not
  refused (TICKET-54).
- **A droost hold released by a click.** droost takes that answer from
  Claude Code's dialog or a person's terminal, not from Codex (TICKET-52).

Codex's own `request_user_input`, a request for more permissions than the
sandbox gives and an MCP server's request for input are declined at once,
each with a line on the session's page.

**Its network and its environment are your Codex config's.** In
`workspace-write` Codex's commands have no network unless your config turns
it on (`[sandbox_workspace_write] network_access = true`), so droost
reaching the cockpit, composer and `ddev` each come to you as an approval
otherwise. By Codex's default (`shell_environment_policy`'s
`ignore_default_excludes = true`) its commands see every variable of the
shell that started the supervisor, names with KEY, SECRET or TOKEN among
them, as Claude Code's do: so `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN`,
exported as above, reach droost, and so does any other secret there. The
seat's token is an agent seat's, which cannot move a ticket or answer a
question. To keep other secrets from the agent, set `ignore_default_excludes
= false` (or an `exclude`) under `[shell_environment_policy]` in your Codex
config and let the two through with `include_only` or `set`. The supervisor
sets neither the network nor the policy.

### A worktree for each ticket

Without it, a supervisor works in the checkout itself, and only one
supervisor does: a second one started in the same checkout shows as
blocked under Agents, names the first one's seat, and takes a ticket by
itself once the first has stopped. To have two agents work at once
("Tickets at once" set to 2), start both with `--worktrees`:

```bash
ddev cockpit-supervisor --worktrees --worktree-setup='composer install'
```

- **Each ticket gets a folder and a branch of its own**: `.worktrees/<ticket
  id>` at the top of the checkout, on the branch `cockpit/<ticket id>`,
  which begins at the commit the checkout is at. The session works there
  (in the same subfolder, when `--dir` names one), is told so, and commits
  on that branch. Its page says *Works in* that folder, its events name the
  branch and the commit it began at, and *Pause* gives the command to work
  in it by hand there. The ticket's diff is everything on the branch since
  that commit, committed or not, and the files the work added there that git
  does not know of.
- **The checkout is left as it was.** Its files, branch and commit do not
  change, `.worktrees/` is left out of its `git status` (through
  `.git/info/exclude`), and changes in it that are not committed do not stop
  a ticket from starting and are not in the worktree.
- **A worktree has the project's tracked files and nothing else**: no
  `vendor/`, no `node_modules/`, nothing git ignores. `--worktree-setup='…'`
  is a command of yours that makes a new worktree fit to work in. It runs in
  the worktree, with `COCKPIT_TICKET`, `COCKPIT_WORKTREE` and
  `COCKPIT_CHECKOUT` set, before the session starts, and again for that
  worktree only until it has succeeded once. When it fails, does not end in
  fifteen minutes, or the worktree cannot be made, no agent starts: the
  session ends as an error that says why, and the seat lets go of the
  ticket, which then waits until a manager has looked.
- **Under ddev a worktree is not a site.** The web container serves the
  checkout, there is one database, and `ddev exec` runs in `/var/www/html`
  wherever it is typed: a command for a worktree's files needs
  `ddev exec -d /var/www/html/.worktrees/<ticket id> …`. git in the
  container cannot read a worktree the host made, so droost, which runs in
  the web container, cannot work a Drupal site's ticket from a worktree yet.
  `--worktrees` suits work that is judged from files, and is off unless
  asked for.
- **A second seat's supervisor**: make an agent seat for the project
  (`ddev cockpit seat:add agent-2 --role=agent --project=<project>`, which
  prints its token once), put `DROOST_COCKPIT_TOKEN=<the token>` in a file
  git ignores, and start the second supervisor with
  `--token-file=<that file>`, which takes the place of the add-on's own.
- **The worktree and its branch stay** when the session ends, however it
  ended, and a ticket given again goes on in what is there. Merging and
  removing are yours, with git:

  ```bash
  git merge cockpit/TICKET-12
  git worktree remove .worktrees/TICKET-12
  git branch -d cockpit/TICKET-12
  ```

### The queue

The ready tickets are the queue. Their order is yours: arrange them on the
**Queue** page (or `queue_place`); a ticket nobody placed comes after the
placed ones, by priority and then number. When a supervisor or a runner asks
for work, the cockpit gives it the first ready ticket that its seat holds or
nobody holds, and that may start:

- **The ticket says what is wanted**: it has text, or builds a spec.
- **Its spec is approved**, not a draft.
- **What it waits on is done.** A ticket's form takes the ids of the tickets
  that come first.
- **No agent took it and let go of it** without a run. Such a ticket waits
  until you have looked: hand it to an agent or place it again.

A ticket that is missing something is passed over, not waited for, and the
page says what it is missing and what to do. An extension adds a check of
its own ([docs/extending.md](docs/extending.md)).

The supervisor looks at its own checkout first, since only it can: the
folder is a git checkout with no uncommitted changes to tracked files (with
`--worktrees` those do not count), no other supervisor without worktrees
works there, and a command of yours succeeds
(`--preflight='ddev drush status'`). When the
checkout is not fit, the agent shows as **blocked** under Agents with the
reason, and nothing is taken from the queue.

Limits, per project, on the project's Settings page (or `queue_limits`).
Holding the queue is a button on the Queue page (or `queue_limits`):

| Limit | What it does |
|---|---|
| Hold the queue | nothing new starts; what is being worked goes on |
| Tickets at once | how many agents work at the same time. An agent never works two; one that left a ticket in progress with no session takes no other until you move that ticket on. Two agents in one checkout need their supervisors started with `--worktrees` (*A worktree for each ticket*, above); without it the second waits |
| A day may cost | when today's sessions have cost this much, nothing new starts until tomorrow (UTC) |

A limit on one session's cost, per agent's seat, on the seat's page under
**Agents** (or `ddev cockpit seat:limit <seat> <dollars>`, and `none` to
take it away):

| Limit | What it does |
|---|---|
| One session may cost | a session of that seat that has cost this much is paused for you, never ended; handed back, it may cost the same again |

A seat has none until someone sets one, and a session of a seat with none
is never paused for its cost. It is an admin's to set, as the seat's agent
is; `seat_list` and `ddev cockpit seat:list` show it, and no MCP tool sets
it. The queue gives it to the supervisor with each ticket
(`session_budget_usd`), so a change holds from the seat's next session
and one that is open keeps what it was opened with. Nothing else limits
one session: a project has no such limit (`queue_limits` given
`run_budget_usd` is refused, and says this), and the supervisor's
`--max-cost` is gone. A limit on a seat that starts Codex cannot hold, and
the seat's page says so.

Cost is known for a supervised Claude Code session. A supervised Codex
session's cost is not counted, since Codex reports tokens, not dollars, and
neither is a run started by the runner.

Limits over all projects, set by an admin on the **Projects** page
(`/projects`):

| Limit | What it does |
|---|---|
| Tickets at once over all projects | when this many are being worked over all projects, no project starts another: "3 tickets are being worked over all projects, and the cockpit allows 3 at once." |
| A day may cost over all projects | when today's sessions over all projects have cost this much, no project starts a ticket: "today's sessions over all projects have cost $4.10 of the $4.00 a day may cost over all projects: nothing new starts until tomorrow (UTC), or until an admin raises the limit." |

0 or nothing is no limit, and until an admin sets one there is none. Being
worked and today's cost mean over all projects what they mean in one: the
Dashboard's totals are the sum of what the Queue pages show. A reached limit
pauses and stops nothing; what is being worked goes on. A project's own
limits hold beside them, and when both keep a ticket from starting, the
project's reason is the one said. A person who is not an admin sees the
limits and the totals as numbers, and nothing of a project they are not in.
No seat sets them, a manager's included, and no command does.

The last free place under the cockpit's limit goes to the first seat that
asks: there is no order between projects. The cockpit decides one request
for work at a time over all projects.

### Or run any command for a ticket: the runner

`ddev cockpit-runner --command='…'` is the plain version, for an agent that
is not Claude Code, or a script. It needs only PHP on that machine.

```bash
ddev cockpit-runner --command='codex exec "Build ticket {ticket} with droost."'
```

It sits in the project's agent seat (run one runner or supervisor for a
seat, not two), asks the queue for a ticket, one at a time, and runs the
command for each, in the project's directory. It says what it
is doing each tick and sends the diff when a command ends. It moves nothing:
the agent runs droost, and the run moves the ticket. A ticket that is still
`ready` when its command ends started no run, so it lets go of it, and the
queue keeps that ticket back until you have looked. It cannot
relay a question: with `--answer-command` it passes a person's answer to a
command of yours (under ddev:
`--answer-command='ddev exec --raw -- droost workflow:answer {answer}'`;
without `--raw`, ddev would read the answer as shell), and droost refuses
that for a hold that waits on a human.

## Run it on its own

For many projects, or agents on other machines, the cockpit stands alone:

```bash
docker compose up -d --build              # compose.yaml: the cockpit and MySQL
docker compose exec cockpit php bin/cockpit user:add <you> --admin
docker compose exec cockpit php bin/cockpit project:add my-site
docker compose exec cockpit php bin/cockpit user:add <someone>            # in no project yet
docker compose exec cockpit php bin/cockpit member:add my-site <someone>
docker compose exec cockpit php bin/cockpit seat:add desk --role=manager
docker compose exec cockpit php bin/cockpit seat:add my-site-agent --role=agent --project=my-site
```

It listens on plain HTTP, port 8787, on the machine only. Put a proxy with
TLS in front of it to reach it from elsewhere, and set `TRUSTED_PROXIES`
to that proxy: the cockpit says its own address (in the 401 of `/mcp` and
the sign-in documents) as the proxy says it was asked by.
`COCKPIT_CONNECTOR_HOSTS` names the hosts whose apps a person may let in
(`claude.ai claude.com` unless it is set; empty for none), and Claude's
custom connectors reach the cockpit only on port 443. Each project then sets `DROOST_COCKPIT_URL` to that origin
and `DROOST_COCKPIT_TOKEN` to its agent seat's token; each desktop app uses
the HTTP lines `cockpit connect <seat> --url=<origin>` prints; and each
runner is `cockpit-runner --url=<origin> --token-file=…`.

Without Docker: the code is `droost-cockpit/`. It needs PHP 8.4 with
`pdo_mysql` and `intl`, `composer install --no-dev`, `DATABASE_URL` and
`APP_SECRET` in the environment, `php bin/cockpit migrate`, and a web
server sending every path to `public/index.php`.

MySQL 8 and MariaDB 10.6 or later both run the schema; say which in
`DATABASE_URL`'s `serverVersion`.

An open page that is told of changes holds one PHP worker and one
database connection for as long as it listens, twenty seconds at a time.
`COCKPIT_LIVE_STREAMS` (4 unless it is set) is how many the cockpit holds
at once; a page beyond it, and every page when it is 0, asks every few
seconds instead. Keep it under the PHP workers the server has (FrankenPHP
starts two for each CPU) less what the supervisor, droost and the desktop
apps need. A proxy in front of the cockpit must pass `text/event-stream`
through as it comes; one that holds it back costs nothing but the pages'
freshness.

## Extend it

Listen for the cockpit's events, add a rule to a ticket's moves, add MCP
tools, dashboard panels, panels beside a ticket, health checks, navigation
links, pages, components of a page and sources of a chart, without
touching the cockpit's code:
[docs/extending.md](docs/extending.md). A class dropped in the
`extensions/` folder is enough for most of it. An extension is there for
every project, unless one class of it says it is for some: then an admin
turns it on for each project, and the cockpit leaves it out everywhere
else.

## Develop

This directory is itself a ddev project (PHP 8.4, MySQL 8.4), serving the
app from `droost-cockpit/public`.

```bash
ddev start && ddev composer install
ddev exec 'cd droost-cockpit && php bin/console doctrine:migrations:migrate -n'
ddev exec 'cd droost-cockpit && php tests/Support/seed-dev.php'   # demo data; sign in as chad / cockpit
ddev exec 'cd droost-cockpit && vendor/bin/phpunit'               # over a real database, cockpit_test
ddev exec 'cd droost-cockpit && vendor/bin/phpstan analyse'
ddev exec 'cd droost-cockpit && vendor/bin/phpcs'
```

The tests empty the `cockpit_test` database and nothing else. Set
`DATABASE_URL` to use another one.

Every change is a ticket taken through plan → code → test → document, each
phase closed by gates (the commands above, the supervisor's tests, and
checks of the spec against the diff): [workflow/README.md](workflow/README.md).
`workflow/bin/workflow next` says what is to be built next; the tickets are
in `workflow/tickets/`.

`workflow/bin/workflow ci` runs every gate here, with no run open: each
command the levers name, whatever changed, and the check that the version
is one number. On a push of a tag, the tag must be that number exactly
(`0.4.0`, not `v0.4.0`). It exits 1 when one of them fails, and prints all of what a
failing command printed. `.github/workflows/ci.yml` runs this one command
on every push and every pull request to
[Ignibyte/droost-cockpit](https://github.com/Ignibyte/droost-cockpit), in
this directory's own ddev project on GitHub's runner, after
`ddev composer install` and `npm ci` for the supervisor.

Every push and pull request also installs the add-on into a new ddev
project, once from the checkout and once from the latest release, and asks
the cockpit's `/health` on port 8787 for ok and the version:
`.github/workflows/install.yml` runs `tests/test.bats` with ddev's own
add-on test action. On a machine with bats-core, bats-assert, bats-file and
bats-support, `bats tests` runs it here (`--filter-tags '!release'` for the
checkout alone). It makes and deletes a ddev project named
`test-droost-cockpit`.

The cockpit holds its own tickets. On the development cockpit they are the
project `droost-cockpit`, beside the demo, and every run of the workflow is
relayed to it, so its board shows the tickets in their states and its Runs
page each run's phase, attempts and failing gates. The files stay the
truth: set it up once, and again after a re-seed (which empties it), with

```bash
mkdir -p workflow/state
ddev exec 'cd droost-cockpit && php bin/cockpit setup droost-cockpit --name="Droost Cockpit" --dir=/var/www/html --env-file=/var/www/html/workflow/state/cockpit.env'
echo 'DROOST_COCKPIT_URL=https://droost-cockpit.ddev.site' >> workflow/state/cockpit.env
ddev exec 'cd droost-cockpit && php bin/cockpit ticket:import droost-cockpit /var/www/html/workflow/tickets --update'
workflow/bin/workflow relay --all
```

`setup` makes the project, its agent seat and the seat's token, which it
writes to `workflow/state/cockpit.env` (ignored by git); run again, it
writes over the old line. An admin sees the project at once; anyone else
is let in on its Settings page or with `cockpit member:add`. After a ticket is
moved or filed in the files, the fourth command brings the cockpit's copy
up to date. Under ddev on macOS the env file can take a moment to appear on
the host after `setup` writes it in the container.

## What is not built

- **A droost run at a project's own level, under the supervisor.** On
  2026-12-15 a live Claude Code session took one ticket of a copy of a
  Drupal project, with droost and this cockpit installed, through droost's
  plan, code, test and complete to review, at droost's `low` level and
  human-led ([docs/live-run.md](docs/live-run.md), attempt 4, after three
  attempts that stopped at code). Seen: a checkout not fit to start in takes
  no ticket, the queue gives the ready ticket to the agent seat, the session
  starts with the project's own words, the run moves the ticket to in
  progress and to review, every event reaches the cockpit within a second,
  the run's page names each phase and gate, the agent's questions are
  answered on the Questions page and reach it, droost's last hold is
  released by a click there, and the ticket's diff names the files the work
  added. Not yet seen: a run at a project's own level, with its browser
  suite and the seeker (TICKET-43; at `low` droost deferred its test phase
  for want of a Playwright setup, TICKET-61); the answers on record and the
  stuck-session watch with a live agent (TICKET-44); and the add-on
  installed over 0.3.0 in a project under git (TICKET-45).
- **Writing an edit into a checkout.** A person's edit of `AGENTS.md` or
  `CLAUDE.md` is kept by the cockpit and put into the project by a person,
  with `cockpit project:edited` ([A project's Skills
  page](#a-projects-skills-page)). The cockpit writes it into no checkout,
  and tells no supervisor to: the add-on mounts the project read-only, and a
  cockpit that stands alone has no checkout. No tool writes an edit.
- **Changing a hook, a skill or a command on a page.** The Skills page reads
  them from what the project sent. Only the two files at a project's root
  have an edit: not a nested `CLAUDE.md`, not a `SKILL.md`, and not a file
  the project does not have. What is not the project's is not shown: a
  person's own `~/.claude`, a plugin's, `.claude/settings.local.json`.
- **Judging what a question means.** An answer on record is given by itself
  to the same words only, and offered to a question whose words are near.
  Nothing judges meaning: a question that means the same in other words
  comes to a person bare, and no model or embedding is asked. Nothing lets
  an answer be given by itself to a near question; the counts of offers
  taken and found wrong are kept for deciding that.
- **One queue over all projects.** Each project has its own queue and its
  own order. The cockpit's limits over all projects hold, and the last free
  place under them goes to the first seat that asks. Every queue is held
  project by project.
- **Other agents under the supervisor.** It hosts Claude Code and Codex.
  Any other agent goes through the runner, which cannot relay a question.
- **A live Codex session.** The Codex host is tested against a stand-in for
  `codex app-server` that speaks the protocol codex-cli 0.154.0 generates;
  no signed-in Codex has run a ticket under the supervisor yet
  (TICKET-51).
- **A connector seen in Claude itself.** Sign-in for Claude's custom
  connectors is built and tested step by step as the specification has it,
  with Claude Code's own client document; a live Claude, calling from
  Anthropic's servers through a public address, has not yet signed in.
- **More of OAuth than a connector needs.** No dynamic client
  registration, no apps registered by hand or client secrets, no scopes, no
  OpenID Connect, no revocation or introspection address, no connecting a
  whole organization at once, no CORS for apps in another site's page, and
  no cockpit served under a path. `/work-items/v1` takes seats' tokens only.
- **More than a name and a password** for people: no single sign-on, no
  password reset by mail (the cockpit sends no mail: an admin resets one on
  the People page), and no sign-in link a person asks for on a page or is
  sent: the one-time link is made on the cockpit's host only, lasts five
  minutes and lands on the dashboard, and neither can be chosen. A person is added, removed or made an admin only on the
  cockpit's host.
- **More than in or not in** a project: no roles inside one. Whoever is in
  a project does there all a person does, and only an admin says who is in.
- **A hub for the pages' stream.** Each listening page holds a PHP worker,
  so a cockpit with more open pages than workers has the rest ask every
  few seconds. FrankenPHP's Mercure hub is not turned on.
- **Content in the stream.** It says that something changed and the page
  fetches the part again: an opened "the whole record" in a part closes
  when the part is replaced.
- **A site for each worktree.** A ticket's worktree is its files and a
  branch: under ddev it has no address, database or settings of its own,
  so a droost run in a Drupal site cannot be worked in one yet.
- **Landing a worktree.** The supervisor never merges a ticket's branch or
  removes its worktree; a person does both with git.
- **droost sending a run's spec itself.** A run a person starts by hand in
  a terminal, with no supervisor, sends its events and nothing else: its
  spec reaches the cockpit when `spec:read` is run. For droost to send it,
  droost/workflow would call `PUT /items/{id}/spec` when its plan passes
  and when the run is archived, which is a change to droost and to the
  contract it shares with the cockpit (TICKET-91).
- **New files in the runner's diff and `ticket:diff`.** Both are
  `git diff` and leave out the files git does not track, which the
  supervisor's diff holds (TICKET-55).
- **A snapshot of the site's database** as a ticket starts, to go back to
  by a person's command.
- **Files on a ticket**: a design a person attaches, given to the agent that
  works it. The Drupal cockpit's design upload and intake flow are not
  rebuilt.
- **Putting back** what was removed, on a page. A removed ticket, spec,
  page, to-do or project is kept, and whoever runs the cockpit can put it
  back in the database; nobody else can yet.
- **A held plan as a question.** A run of this repository's workflow held
  at plan for a person's yes is listed among the run's events; it does not
  show as waiting on the Questions page, and a yes is given with
  `workflow approve`, not there.
- **Writing to Jira.** The cockpit reads Jira and never writes it: a move,
  a comment, a seat or a run here changes nothing there, and a ticket is
  closed in Jira by a person. Not read: comments, attachments, links,
  the assignee, sprints, versions and custom fields. One cockpit project
  reads one Jira project, by its key; a filter or a board cannot be named.
  A ticket that Jira deleted or moved to another project stays here as it
  was last read. Jira Cloud's REST API, version 3, is what is asked: a
  Jira Data Center site is not supported, and a site on a private network
  is refused. Nothing reads by itself: a timer runs `cockpit jira:read`.
  The framework's own developer commands that print the environment
  (`debug:dotenv`, `debug:container --env-vars`) print what the
  environment holds, an account's lines among them: they are for a
  developer's machine, not for a cockpit that holds a real token.
- **A mirror that keeps itself up to date.** What a run does to a ticket
  reaches the cockpit with the run's events. What a person does in the
  files (ready, done, a new ticket, new words) reaches it only when
  `ticket:import --update` is run, and what a person does to these tickets
  in the cockpit is not written back to the files: the next `--update` puts
  the file's state and words back. A run given up leaves its ticket in
  progress in the cockpit until then.
- **Reminders that pop up or are sent by mail.** A to-do that is due is
  marked on the To-do page, on the dashboard and in `todo_list`'s answer.
  Nothing is sent to anyone, no event tells an extension that one was
  written or crossed off, and an open To-do page shows a change when it is
  loaded again.
- **To-dos that come round again.** A to-do is due once; one for every
  week is written down every week.
- **A to-do for one person, or moved to another project.** It is for
  everyone who reaches its project, and its project is set when it is
  written. `knowledge_search` does not find to-dos.
- **A page in a search, a page with an image, and any chart but a bar or
  a line chart.** `knowledge_search` and the Knowledge page find entries,
  specs and documents, and no page. A page shows no image: its editor has
  no image button in its toolbar, a save that holds one is refused, and
  the pages' policy shows an image only from the cockpit itself. The
  cockpit draws two kinds of chart, and the editor's preview shows a chart
  and any other component as the block it is: the page draws it once it is
  saved.
- **Comparing versions, and putting one back.** Two versions of a page are
  not compared, and an earlier one is not put back with one click: whoever
  wants it reads it and saves the page with its words.
- **A page's kind beyond a label.** Nothing holds a page of kind research
  to research's headings once it is written, and the page does not say
  which of them it lacks. A page is not a panel of the dashboard and not
  tied to a ticket.
- **Telling of a page that was written.** No event tells an extension that
  a page was written or rewritten, and the pages' stream does not either:
  an open page shows a rewrite when it is loaded again.
- **A switch on a page.** Pages are turned off for the whole cockpit, by
  `COCKPIT_PAGES`: not on a page, and not for one person or project.
- **A carried page that holds HTML or an image.** A scratchpad or a piece
  of research could hold either, and a page may not. One that was carried
  is kept as it was and drawn with nothing live: the HTML as text, the
  image as the words that describe it. It is held to the rule at its next
  save, which is refused until the HTML or the image is taken out.
- **A component that takes input, or belongs to one page.** A component
  of a page draws only: it has no filter, button or form, and a page that
  needs one is an extension's page. Components are shared: no file of
  code belongs to one page, and none is for one project only. A component
  is a block of a page, not part of a sentence or a table cell, and not
  drawn in a ticket, a comment, a spec or a knowledge entry. What one drew
  is not kept: an earlier version of a page is drawn with what is so now.
  There is no component for a person, and one source of figures,
  `tickets-by-state`.
- **A wiki read from a branch, from a page or by a tool, or edited
  here.** `project:sync` reads the files on disk, so the wiki shown is that
  of the branch the checkout is on: there is no `--ref` that reads another
  branch with git. The cockpit reads a project's folder from its command
  line only: no page, no tool and no timer of its own reads one, and
  `project:sync` needs the directory named, one project at a time. A wiki
  page is not edited on the cockpit: the file is the project's, and the
  cockpit shows what it read.
- **Erasing for good.** Nothing is deleted through a page, a tool or the
  command, apart from documents a project no longer has and an item a
  person removes from their own vault: a removed thing's rows, a project's
  run events among them, stay in the database.
- **Recovery of a lost vault password.** The vault password is kept
  nowhere, and nobody can reset it: not the person, not an admin, not
  whoever runs the cockpit. Lose it and the values in that vault are gone.
  A new password signed in with does not change it.
- **Sharing a vault item.** An item is its person's alone. It cannot be
  shown to another person, a project or a seat, and no admin reads it.
- **A seat or a tool that reads the vault.** There is no MCP tool, prompt
  or resource, no `cockpit` command, no route under `/work-items/v1`, no
  event and no socket for an extension, and there will not be one: an
  agent that needs a secret is given it by its person, outside the vault.
- **More of a vault.** No export or import, no second factor, no editing
  an item in place (remove it and add it again), no folders or search, no
  generator of passwords, and no log of what was added, shown or removed.
  An item's name and dates are not encrypted. The row a removal deletes is
  gone from the cockpit's tables; what MySQL's own files and any backup
  still hold of it is the sealed bytes, outside the cockpit's reach.
- **An extension carried by a project's checkout, on a cockpit of several
  projects.** With the ddev add-on the `extensions/` folder is in the one
  project's checkout, and that cockpit holds that project. A cockpit that
  holds several reads one folder of its own and never PHP from a project's
  checkout: code from a checkout would run inside the cockpit, where it
  reaches every project. An extension there is turned on for the projects
  it is for.
- **A socket on a project's own pages.** An extension adds a page under
  `/p/<project>` with a link in the project's bar, and a panel beside a
  ticket. It cannot add a section to a project's Skills page or a tab to a
  ticket. No tool turns an extension on for a project: that is an admin's,
  or the operator's.

See [docs/design.md](docs/design.md) for why it is built this way and what
is still the owner's to decide.
