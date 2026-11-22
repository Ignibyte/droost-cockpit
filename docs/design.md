# Design: the cockpit in plain PHP

Written 2026-11-22, with the first version. The owner's direction, in their
words: "look at the Droost cockpit (was written in drupal). Ive changed my
mind I want it written in easy pure PHP via ddev (you can use symfony
components)"; "the goal is to provide codex desktop and claude desktop as
the cockpit and manager of the agent(s). This could be isolated locally or
it can be a remove system (end goal). It should be an MCP server that
basically has knowledge of the project, data, and other things used to run
through tickets as a centralized hive mind. The droost projects use sqlite
for now but this would be a mysql database that owns the tickets. Basically
taking droost up 1 level. My thought is maybe the cockpit lives on droost
itself as an enabled ddev feature".

## What the Drupal cockpit was

Read on 2026-11-22 (`ddev-droost-cockpit` and the `druplit` application it
runs). It is a design-first site builder: a person chats in a web workspace
with one long-lived manager agent, and the manager sends worker agents to
build tickets. Its parts:

| Part | What it did |
|---|---|
| A Drupal site | hosted the pages, the routes, the session login and the ticket and spec entities |
| A store (SQLite) | runs, sessions, events, the agents' mailbox, seats, remote agents |
| A bridge (Rust) and tmux | started `claude` in a terminal for each seat and typed into it |
| A scheduler | relayed mail, watched runs, moved tickets, retired idle seats |
| Two MCP servers | a mailbox for every seat; control tools for the manager |
| `/work-items/v1` | the API droost speaks |
| A remote-agent API | agents on other hosts dialling in |
| Worktrees, snapshots, a design upload, an intake flow | the site-builder features |

## What changed, and why

The desktop app is now the manager and the workspace. That removes the
largest parts of the old system: the chat workspace, the manager agent's
own session, the bridge and tmux, the mailbox between manager and worker,
and the Drupal site that hosted the pages.

| Kept | Where it is now |
|---|---|
| Tickets, five states, moved by a run's events | `tickets`, `ticket_log`; `Tickets::MOVES` |
| `/work-items/v1`, unchanged for droost | `Http/WorkItemsApi.php` |
| Run events stored once each, runs read from them | `events`, `runs`; `Domain/Runs.php` |
| Questions shown to the person, answers recorded | `questions`; `question_list`, `question_answer` |
| Seats with tokens kept as sha256 | `seats` |
| The manager's control tools | the MCP tools |
| Notes a worker leaves for the next one | `knowledge`, for every seat |
| Specs | a knowledge entry of kind `spec` |

| New | |
|---|---|
| The runner | optional, beside the project: a person's own command, started for each ready ticket handed to the agent seat. What the bridge and tmux did, without typing into a terminal |
| Ticket import | droost's Markdown tickets come in with their numbers and states |
| Documents | a project's AGENTS.md, droost wiki and lever file, kept and searched with the entries |

| Dropped | Why |
|---|---|
| The Drupal host, its entities, Views, permissions, recipes | the owner's direction |
| The web workspace and its live stream | the desktop app is the workspace |
| The bridge, tmux and typed triggers | the desktop app starts and steers its own agents, or the runner starts a person's command |
| The mailbox | a ticket handed to a seat, and its log, carry what the mail did |
| Worktrees, snapshots, the design upload | site-builder features, not the ticket hub. Not judged unwanted: not rebuilt yet |
| The remote-agent API | an agent on another host is a seat with a token over HTTP |

## Decisions

**Its own repository, and a ddev add-on.** The owner's thought was that
the cockpit lives on droost as a ddev feature. This directory is a ddev
add-on (`install.yaml` at its root), so a droost project turns it on with
`ddev add-on get`. It is not inside droost/workflow: that library runs in
every project on the project's PHP with one runtime package, and a web
server with a MySQL schema does not belong in what every project installs.
Folding it in later is a `git subtree` and a `droost cockpit` verb; nothing
here stands in the way.

**No runtime packages.** The owner allowed Symfony components. None is
used, for one reason: an add-on copies files into `.ddev/`, and code that
needs `composer install` to run cannot be dropped in that way. The HTTP
face is three routes and the MCP server is a JSON-RPC dispatcher; both are
short. PHPUnit, PHPStan and PHP_CodeSniffer are development packages.

**MySQL of its own, not the project's database.** In the add-on the
cockpit has a `mysql:8.4` container and volume. `ddev snapshot restore`
and `ddev import-db` rewind the site's database, and tickets must not
rewind with it; and the project's database may be MariaDB or PostgreSQL.
The schema keeps JSON in LONGTEXT and gives no TEXT column a default, so
MariaDB 10.6 or later runs it too.

**The MCP server keeps no session.** Each message is answered from the
database and the seat that sent it. So one cockpit serves any number of
desktop apps and agents, PHP's own server is enough locally, and the same
code runs behind nginx. The HTTP endpoint answers a POST with JSON and
opens no stream, which the protocol allows; nothing the cockpit does is
pushed.

**Two roles, and an agent never moves a ticket.** The owner's rule for
droost is that the system keeps the AI in line without making the person
go outside the guard. Here: an agent's seat reads, files, claims and
comments, and a ticket moves only on its run's events (which droost's
gates stand behind) or on a manager's word. The person is not sent to a
terminal for any of it: they say it in their desktop app, which asks them
before a tool that writes. Tools that only read carry `readOnlyHint`, so
the app need not ask for those.

**`done` is a person's.** A run moves its ticket to `review` and no
further, as in droost's solo mode.

**A refusal is the tool's answer.** A move the table does not have, a
manager's tool called from an agent's seat, a ticket that is not there:
each comes back as the tool's text, marked as an error, saying what would
work. A model reads it and does the right thing next. Only a tool or
method that does not exist is a protocol error.

**Seats are made from a terminal.** A token shown in a chat is a token in
a transcript.

**Tokens stay out of committed files.** The add-on writes the agent
seat's token to `.ddev/droost-cockpit/seat.env`, which its own
`.gitignore` covers. ddev's generated `.ddev/.gitignore` does not cover
`.env.web`, which is why that file is not used.

## Two moves the Drupal cockpit did not have

`ready` to `backlog`, and `in_progress` to `ready`. Without the second a
ticket whose run was given up stays `in_progress` with no way back to the
queue.

## What was run

On 2026-11-22, on this machine:

- The released droost (droost/workflow 1.3.2, in the site
  `droost-cms-latest`) filed, listed and showed a ticket through the
  add-on's cockpit. A run started with the same library's checkout
  (`droost workflow:run --ticket=TICKET-1`) relayed its events, and the
  cockpit moved the ticket to `in_progress` and showed the run in its plan
  phase.
- The MCP Inspector (the protocol's own client) listed and called the
  tools over HTTP and over stdio.
- Claude Code, with the cockpit as its only MCP server, read the cockpit
  in one turn, and in another edited a ticket, moved it to ready, handed
  it to the agent's seat and wrote a decision down. The database shows
  each act under the seat that did it.
- Codex (the binary inside the desktop app, 0.154) accepted both
  configurations and started the stdio server, which the seat's "last
  seen" time shows. A model turn could not be run: Codex's sign-in on this
  machine had expired.

- The suite ran on MySQL 8.4 and, once, on MariaDB 11.8.
- The add-on was installed from nothing into a new ddev project, set up,
  removed, and installed over itself in `droost-cms-latest`.
- The runner ran on the host from `ddev cockpit-runner` with a command
  that only writes a file: it ran in the project's directory for the
  ticket handed to the agent seat, and a second runner found nothing to
  start.

Not run: Claude Desktop itself (it is a window; the stdio lines are the
ones Claude Code and the Inspector used), a cockpit on another machine, a
whole droost run through to `review` against the cockpit, and the runner
with a real agent's command.

## The owner's to decide

1. **Where it lives.** A repository of its own, as here, or inside
   droost/workflow.
2. **Starting agents.** The runner is there and off until a person
   starts it. It runs whatever command it is given, so what an unattended
   agent may do is set by that command's own flags. Whether a command
   should ship as the default, and with which permissions, is not decided
   here.
3. **Answers back to the project.** The cockpit records the answer and
   serves it at `/answers`, and nothing takes it into the run. This was
   left unbuilt on purpose. `droost workflow:answer` records a HUMAN's
   decision and droost accepts it only from a terminal. A manager's seat
   is a model acting for the person, so a relay that typed the cockpit's
   answer into that command would let a model's words be recorded as the
   person's whenever the desktop app did not ask them first. Where that
   line sits is the owner's: the relay could require the person's
   desktop app to have asked, or the answer could stay typed in the
   terminal as now.
4. **The site-builder features** of the Drupal cockpit: worktrees,
   snapshots, the design upload and intake. Each could be tools here.
5. **Sign-in for a remote cockpit.** Bearer tokens work for Codex and
   Claude Code. Claude's custom connectors want OAuth.
6. **The Drupal cockpit.** `ddev-droost-cockpit` and `druplit` are
   untouched. The add-on refuses to install beside the old one.
