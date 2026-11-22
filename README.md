# Droost Cockpit

One MySQL database that owns the tickets, the runs and what is known for the
projects droost works on, served to desktop apps and agents as an MCP server.

Claude Desktop or Codex is the cockpit: the person sits there, and through
this server reads the queue, files and orders tickets, hands them to agents,
watches runs and answers the questions agents ask. The agents work in their
projects with droost as before; droost reads its tickets from here and
relays each run's events here.

It is plain PHP with no runtime packages, and it installs into a ddev
project as an add-on. This is version 0.1.0: see
[What is not built](#what-is-not-built) before relying on it.

```
  Claude Desktop / Codex (a manager's seat)          agents in a project (an agent's seat)
            │  MCP: stdio or HTTP                        │  MCP, the same server
            ▼                                            ▼
      ┌───────────────────────── Droost Cockpit ─────────────────────────┐
      │  /mcp                23 tools, 4 prompts, the project's documents │
      │  /work-items/v1      tickets and run events, for droost           │
      │  MySQL               projects, seats, tickets, events, runs,      │
      │                      questions, knowledge, documents              │
      └────────────────────────────────▲──────────────────────────────────┘
                                       │  HTTP, bearer token
                          droost in the project (work_item.provider: droost_cockpit)
```

## Start it in a ddev project

The project needs ddev 1.24 or later. droost is needed only for the last
step.

```bash
ddev add-on get /path/to/droost-cockpit   # this directory, until it is published
ddev restart                              # starts the cockpit's MySQL and its web daemon
ddev cockpit setup                        # the project, a manager's seat, an agent's seat
ddev restart                              # so droost sees its token
ddev cockpit connect                      # what to paste into Claude Desktop and Codex
```

`ddev cockpit setup` can be run again: it adds what is missing and changes
nothing else. It also keeps the project's own account of itself: its files
(AGENTS.md, `droost/wiki`, `droost/droost.yml`) as documents, and, when the
project has droost, what `droost brief` says (Drupal and PHP versions,
custom code, house rules) as the project's facts. `ddev cockpit
project:sync` refreshes both.

To give droost its tickets from the cockpit, add to `droost/droost.yml`:

```yaml
work_item:
  provider: droost_cockpit
  cockpit: { url_env: DROOST_COCKPIT_URL, token_env: DROOST_COCKPIT_TOKEN }
```

The add-on sets both variables in the web container. A project that kept
its tickets as Markdown files brings them in with
`ddev cockpit ticket:import` (default folder `droost/tickets`); each keeps
its number, state and text.

What the add-on adds to the project:

| | |
|---|---|
| `droost-cockpit-db` | a MySQL 8.4 container with its own volume, `droost-cockpit-db-<project>` |
| a web daemon | PHP's own server in the web container, on port 8787 |
| `https://<project>.ddev.site:8787` | the cockpit, through ddev's router (`http://127.0.0.1:8787` inside the container) |
| `ddev cockpit …` | the cockpit's command |
| `ddev cockpit-runner …` | optional: starts an agent for each ticket handed to the agent seat (below) |
| `.ddev/droost-cockpit/` | the cockpit's code, and `seat.env` (ignored by git) with the agent seat's token |

The cockpit has a database of its own, and not a schema in the project's
`db`, because `ddev snapshot restore` and `ddev import-db` put the site's
database back to an earlier state, and the tickets must not go back with it.

Installing it again updates the code and keeps the database and the seat's
token. `ddev add-on remove droost-cockpit` takes the files out and keeps
the database volume, as does `ddev delete`; the volume is removed with
`docker volume rm droost-cockpit-db-<project>`.

## Connect a desktop app

`ddev cockpit connect` prints the lines for each host, filled in for the
project. Over stdio the host starts the server itself, inside the web
container, and needs no token:

```json
{
  "mcpServers": {
    "droost-cockpit": {
      "command": "docker",
      "args": ["exec", "-i", "ddev-<project>-web", "php",
               "/var/www/html/.ddev/droost-cockpit/bin/cockpit", "mcp", "--seat=desk"]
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
streamable HTTP reaches a local one. Claude Desktop's custom connectors are
called from Anthropic's servers, so they need a public https URL; for a
local cockpit, use the stdio lines above.

## Seats

A seat is one party that talks to the cockpit. Its token is 64 hex digits,
shown once when the seat is made and kept only as a sha256.

| Seat | Who | May |
|---|---|---|
| **manager** | a person's desktop app | everything: file, edit and order tickets, move them, hand them to seats, answer questions, add projects. Bound to no project, it sees every project. |
| **agent** | an agent working in one project | read everything in its project, file tickets, comment, take a ready ticket and let go of it, write down what it learned. It does not move a ticket, set a priority or answer a question. |

A ticket moves on its run's events or on a person's word. That is the rule
that keeps an agent in line here, and it costs the person nothing: the
desktop app asks them before a tool that writes, and the tools that only
read are marked so it need not ask.

Seats are made from a terminal (`ddev cockpit seat:add <name>
--role=agent --project=<slug>`), never through a chat, since the token
should not pass through one.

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
| `review` to `done` | a manager, on the person's word. Never a run. |
| `review` to `in_progress`, `done` to `ready`, `ready` to `backlog`, `in_progress` to `ready` | a manager |

Everything that happens to a ticket is in its log with who did it: each
move and its reason, each comment, each claim.

## The tools

Every seat has the ones that read. `cockpit_overview` is where a session
starts.

| | Reads | Writes |
|---|---|---|
| Cockpit | `cockpit_overview`, `seat_list` | |
| Projects | `project_get`, `document_read` | `project_create`\*, `project_update`\* |
| Tickets | `ticket_list`, `ticket_get`, `ticket_mine` | `ticket_create`, `ticket_update`, `ticket_comment`, `ticket_claim`, `ticket_release`, `ticket_move`\*, `ticket_assign`\* |
| Runs | `run_list`, `run_get` | |
| Questions | `question_list` | `question_answer`\* |
| Knowledge | `knowledge_search`, `knowledge_get` | `knowledge_add` |

\* a manager's.

Four prompts appear in the desktop app's menu: `standup` (where things
stand), `triage` (go through the backlog), `review` (walk through finished
work) for a manager, and `work_next` (take the next ticket and build it)
for any seat. Each ends by waiting for the person's word before it changes
anything.

## What the cockpit knows

- **Entries** a seat wrote down with `knowledge_add`: a fact about a
  project, a decision and its reason, a runbook, a spec, a note. For one
  project or for all. An entry is never rewritten by another seat; a newer
  one supersedes it and both stay.
- **Documents**: a project's own files as it last sent them.
- **Facts**: short and structured, on the project (`project_get`): what
  `droost brief` says, and what a manager adds with `project_update`.
- **Runs**: every event droost relayed, and from them where each run is,
  which gates are failing, and how it ended.

`knowledge_search` reads the first two together.

## droost and the cockpit

droost/workflow's `droost_cockpit` provider is the client, and
[docs/cockpit-provider-api.md](docs/cockpit-provider-api.md) is the
contract, copied from droost/workflow and held to it by a test. In cockpit
mode `droost ticket list`, `show` and `new` ask the cockpit, `droost ticket
move` is refused ("move tickets in the cockpit"), and every event a run
writes is posted here.

Six routes are this cockpit's own, which `/v1` allows a server to add:

| Method | Path | |
|---|---|---|
| GET | `/seat` | whose token this is: `{"seat": {name, role, project}}` |
| POST | `/items/{id}/comments` | `{"text": "…"}`: a line on the ticket's log |
| POST | `/items/{id}/release` | `{"reason": "…"}`: the seat lets go of a ticket it holds |
| GET | `/answers` | the answers a person gave here that the project has not taken |
| POST | `/answers/{id}/delivered` | the project took one |
| PUT | `/documents` | `{"documents": [{"path", "body"}], "prune": bool}`: the project's own files |

## Start an agent for a ticket (optional)

A manager hands a ticket to a seat. An agent already in that seat sees it
(`ticket_mine`). To have one started instead, a person runs the runner in a
terminal on the machine where the agent's command is, and keeps it open:

```bash
ddev cockpit-runner --command='claude -p "Build ticket {ticket} with droost."'
```

It sits in the project's agent seat, takes the ready tickets handed to that
seat one at a time, and runs the command for each, in the project's
directory, with `COCKPIT_TICKET` and `COCKPIT_TICKET_TITLE` set. It moves
nothing: the agent runs droost, and the run moves the ticket. A ticket that
is still `ready` when its command ends started no run, so the runner lets
go of it, with why, and no runner starts it again until a person hands it
over again.

The command is the person's, and so is what it lets the agent do. The
runner is the host's PHP (`php .ddev/droost-cockpit/bin/cockpit-runner
--help` for a cockpit that is not under ddev: `--url`, `--token-file`,
`--dir`, `--interval`, `--once`).

## Run it somewhere else

The add-on is one way to run it. The code is `droost-cockpit/`: copy that
directory to a host with PHP 8.3 and `pdo_mysql`, and give it a database.

```bash
export COCKPIT_DB_DSN='mysql:host=…;dbname=cockpit;charset=utf8mb4'
export COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=…
php bin/cockpit migrate
php bin/cockpit project:add my-site
php bin/cockpit seat:add desk --role=manager
php bin/cockpit seat:add my-site-agent --role=agent --project=my-site
```

Serve `public/` with every path sent to `public/index.php`, over https.
Each project then sets `DROOST_COCKPIT_URL` to that origin and
`DROOST_COCKPIT_TOKEN` to its agent seat's token, and each desktop app
uses the HTTP lines `cockpit connect <seat> --url=<origin>` prints. One
cockpit serves any number of projects; a seat sees its own.

MySQL 8 and MariaDB 10.6 or later both run the schema.

## Develop

This directory is itself a ddev project (PHP 8.4, MySQL 8.4).

```bash
ddev start && ddev composer install
ddev exec vendor/bin/phpunit      # over a real database, cockpit_test
ddev exec vendor/bin/phpstan analyse
ddev exec vendor/bin/phpcs
```

The tests empty the `cockpit_test` database and nothing else.
`COCKPIT_TEST_DSN`, `_USER` and `_PASSWORD` name another one.

## What is not built

- **A real agent started by the runner.** The runner was run with a
  command that only writes a file. It has not been run with `claude -p` or
  `codex exec` through a whole ticket.
- **Taking an answer back to the project.** `question_answer` records the
  answer and `/answers` serves it, but droost does not fetch it yet. Until
  it does, the person's answer is typed in the project's terminal
  (`droost workflow:answer`), and the cockpit then shows the question as
  answered.
- **Sign-in for Claude's custom connectors** (OAuth). Bearer tokens only.
- **A web page.** The desktop app is the cockpit; there is no board to
  open in a browser.
- **Specs as their own thing.** A spec is a knowledge entry of kind
  `spec`, and a ticket can name one in `extra`.
- **Deleting.** Nothing is deleted through a tool or the command, apart
  from documents a project no longer has.

See [docs/design.md](docs/design.md) for why it is built this way and what
is still the owner's to decide.
