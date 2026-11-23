# Droost Cockpit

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
and agents. This is version 0.2.0: see [What is not built](#what-is-not-built)
before relying on it.

```
   you, in a browser            Claude Desktop / Codex            agents and runners,
   (signed in)                  (a manager's seat)                here or elsewhere
        │ pages                       │ MCP                       │ MCP, HTTP
        ▼                             ▼                           ▼
   ┌──────────────────────────── Droost Cockpit ────────────────────────────┐
   │  /                 the pages                                            │
   │  /mcp              29 tools, 4 prompts, the projects' documents         │
   │  /work-items/v1    tickets and run events, for droost                   │
   │  MySQL             projects, people, seats, tickets, events, runs,      │
   │                    questions, specs, knowledge, documents, diffs        │
   └───────────────────────────────▲────────────────────────────────────────┘
                                   │ HTTP, a seat's bearer token
                      droost in the project (work_item.provider: droost_cockpit)
```

## Start it in a ddev project

The project needs ddev 1.24 or later. droost is needed only for the last
step.

```bash
ddev add-on get /path/to/droost-cockpit   # this directory, until it is published
ddev restart                              # builds and starts the cockpit and its MySQL
ddev cockpit setup                        # the project, a sign-in for you, two seats
ddev restart                              # so droost sees its token
ddev cockpit open                         # the pages, at https://<project>.ddev.site:8787
ddev cockpit connect                      # what to paste into Claude Desktop and Codex
```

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
its number, state and text.

What the add-on adds to the project:

| | |
|---|---|
| `droost-cockpit` | the cockpit's own container (FrankenPHP), built from `.ddev/droost-cockpit/` |
| `droost-cockpit-db` | a MySQL 8.4 container with its own volume, `droost-cockpit-db-<project>` |
| `https://<project>.ddev.site:8787` | the cockpit, through ddev's router (`http://droost-cockpit:8787` from the web container) |
| `ddev cockpit …` | the cockpit's command |
| `ddev cockpit-runner …` | optional: starts an agent for each ticket handed to the agent seat (below) |
| `.ddev/droost-cockpit/` | the cockpit's code, `extensions/` (yours), and `seat.env` (ignored by git) with the agent seat's token |

The cockpit has a database of its own, and not a schema in the project's
`db`, because `ddev snapshot restore` and `ddev import-db` put the site's
database back to an earlier state, and the tickets must not go back with it.

Installing it again updates the code and keeps the database, the seat's
token and your extensions. `ddev add-on remove droost-cockpit` takes the
files out and keeps the database volume.

## The pages

| Page | What a person does there |
|---|---|
| **Dashboard** | sees every project's queue, the questions waiting, the runs under way, the agents, and what happened lately |
| **Questions** | answers what agents asked: an option, or their own words. The answer is recorded as a person's |
| **Agents** | sees each seat's health (online, working, idle, stale, offline, blocked), what it holds, its runs; makes a seat and gets its token, once |
| **Activity** | reads the two logs: what happened to tickets, and the run events |
| **Tickets** | the board or the list; files a ticket; on a ticket: reads it, moves it, hands it to a seat, comments, sees its runs, its diff and its history |
| **Runs** | sees each run's phase, attempts and failing gates, and every event with its whole record |
| **Specs** | writes and edits specs; every change is a revision; compares revisions; approves |
| **Knowledge** | searches what seats and people wrote down, the specs and the project's documents; writes an entry |
| **Projects** | a project's facts, documents and seats |
| **Extensions** | what is plugged in to this cockpit |

The pages refresh the parts that change (the board, the runs, the agents)
every few seconds.

**People** sign in with a name and a password. Add one on the cockpit's
host: `ddev cockpit user:add <name>` (`--admin` lets them make seats and
add projects). What a person does on a page is logged under their name.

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
streamable HTTP reaches a local one. Claude Desktop's custom connectors are
called from Anthropic's servers, so they need a public https URL; for a
local cockpit, use the stdio lines above.

## Who may do what

| | Who | May |
|---|---|---|
| **A person** | someone signed in to the pages | everything a manager may, as themselves |
| **A manager's seat** | a person's desktop app | file, edit and order tickets, move them, hand them to seats, answer questions, approve specs, add projects. Bound to no project, it sees every project |
| **An agent's seat** | an agent or a runner in one project | read everything in its project, file tickets, comment, take a ready ticket and let go of it, write specs and entries, say what it is doing, send diffs. It does not move a ticket, set a priority, answer a question or approve a spec |

A ticket moves on its run's events or on a manager's word. That is the rule
that keeps an agent in line here, and it costs the person nothing: they
click, or they say it in their desktop app, which asks them before a tool
that writes.

The cockpit keeps apart what a person did and what a program did on their
behalf. An answer or a spec revision says whether a person signed in gave
it or a seat did, and the project is told which when it takes an answer.

A seat's token is 64 hex digits, shown once and kept only as a sha256.
Make one on the **Agents** page or with `ddev cockpit seat:add`.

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

A ticket's **diff** is the change its work has made to the code, as the
project last sent it: `ddev cockpit ticket:diff <ticket>` reads the
project's checkout, the runner sends it after each command, and
`PUT /work-items/v1/items/{id}/diff` takes one from anywhere. The cockpit
keeps the latest for each ticket, up to 1 MiB. It is `git diff` against a
base, so a new file shows once git knows of it (`git add`).

## The MCP tools

Every seat has the ones that read. `cockpit_overview` is where a session
starts.

| | Reads | Writes |
|---|---|---|
| Cockpit | `cockpit_overview`, `seat_list` | `seat_report` |
| Projects | `project_get`, `document_read` | `project_create`\*, `project_update`\* |
| Tickets | `ticket_list`, `ticket_get`, `ticket_mine`, `ticket_diff` | `ticket_create`, `ticket_update`, `ticket_comment`, `ticket_claim`, `ticket_release`, `ticket_move`\*, `ticket_assign`\* |
| Runs | `run_list`, `run_get` | |
| Questions | `question_list` | `question_answer`\* |
| Specs | `spec_list`, `spec_get` | `spec_save`, `spec_mark`\* |
| Knowledge | `knowledge_search`, `knowledge_get` | `knowledge_add` |

\* a manager's.

Four prompts appear in the desktop app's menu: `standup`, `triage` and
`review` for a manager, and `work_next` for any seat. Each ends by waiting
for the person's word before it changes anything.

## droost and the cockpit

droost/workflow's `droost_cockpit` provider is the client, and
[docs/cockpit-provider-api.md](docs/cockpit-provider-api.md) is the
contract, copied from droost/workflow and held to it by a test. In cockpit
mode `droost ticket list`, `show` and `new` ask the cockpit, `droost ticket
move` is refused ("move tickets in the cockpit"), and every event a run
writes is posted here.

Eight routes under `/work-items/v1` are this cockpit's own, which `/v1`
allows a server to add:

| Method | Path | |
|---|---|---|
| GET | `/seat` | whose token this is |
| POST | `/heartbeat` | `{"state", "note", "about"}`: what the seat is doing |
| POST | `/items/{id}/comments` | `{"text"}`: a line on the ticket's log |
| POST | `/items/{id}/release` | `{"reason"}`: the seat lets go of a ticket it holds |
| PUT | `/items/{id}/diff` | `{"diff", "base", "head"}`: the change the work has made |
| GET | `/answers` | the answers given here that the project has not taken, each with `by_person` |
| POST | `/answers/{id}/delivered` | the project took one |
| PUT | `/documents` | `{"documents": [{"path", "body"}], "prune"}`: the project's own files |

## Start an agent for a ticket (optional)

A manager hands a ticket to a seat. An agent already in that seat sees it
(`ticket_mine`). To have one started instead, a person runs the runner in a
terminal on the machine where the agent's command is, and keeps it open:

```bash
ddev cockpit-runner --command='claude -p "Build ticket {ticket} with droost."'
```

It sits in the project's agent seat (run one runner for a seat, not two),
takes the ready tickets handed to that seat one at a time, and runs the command for each, in the project's
directory. It says what it is doing each tick, and sends the diff when a
command ends. It moves nothing: the agent runs droost, and the run moves the
ticket. A ticket that is still `ready` when its command ends started no
run, so the runner lets go of it, with why.

With `--answer-command` it also passes on the answers people gave on the
Questions page: it runs that command with the answer as one argument,
marks the answer taken when the command succeeds, and runs the ticket's
command again so the agent goes on. Only a person's answers, unless
`--answers=any`. Under ddev give it as
`--answer-command='ddev exec --raw -- droost workflow:answer {answer}'`:
without `--raw`, ddev passes the line through a second shell, which would
read a person's answer as shell. droost decides what it takes: for a hold that waits on a
human it refuses an answer from a program today (see
[What is not built](#what-is-not-built)), and the answer then stays
waiting.

The command is the person's, and so is what it lets the agent do. The
runner needs only PHP on that machine
(`php .ddev/droost-cockpit/bin/cockpit-runner --help` for a cockpit that is
not under ddev).

## Run it on its own

For many projects, or agents on other machines, the cockpit stands alone:

```bash
docker compose up -d --build              # compose.yaml: the cockpit and MySQL
docker compose exec cockpit php bin/cockpit user:add <you> --admin
docker compose exec cockpit php bin/cockpit project:add my-site
docker compose exec cockpit php bin/cockpit seat:add desk --role=manager
docker compose exec cockpit php bin/cockpit seat:add my-site-agent --role=agent --project=my-site
```

It listens on plain HTTP, port 8787, on the machine only. Put a proxy with
TLS in front of it to reach it from elsewhere, and set `TRUSTED_PROXIES`
to that proxy. Each project then sets `DROOST_COCKPIT_URL` to that origin
and `DROOST_COCKPIT_TOKEN` to its agent seat's token; each desktop app uses
the HTTP lines `cockpit connect <seat> --url=<origin>` prints; and each
runner is `cockpit-runner --url=<origin> --token-file=…`.

Without Docker: the code is `droost-cockpit/`. It needs PHP 8.4 with
`pdo_mysql` and `intl`, `composer install --no-dev`, `DATABASE_URL` and
`APP_SECRET` in the environment, `php bin/cockpit migrate`, and a web
server sending every path to `public/index.php`.

MySQL 8 and MariaDB 10.6 or later both run the schema; say which in
`DATABASE_URL`'s `serverVersion`.

## Extend it

Listen for the cockpit's events, add a rule to a ticket's moves, add MCP
tools, dashboard panels, panels beside a ticket, health checks, sidebar
links and pages, without touching the cockpit's code:
[docs/extending.md](docs/extending.md). A class dropped in the
`extensions/` folder is enough for most of it.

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

## What is not built

- **Releasing a run's hold from the Questions page.** An answer given
  there is recorded as a person's and served at `/answers`. droost does not
  fetch it, and for a hold that waits on a human droost takes the answer
  only from its own session dialog or the operator's terminal, so today the
  person still answers there for such a run (the cockpit then shows the
  question as answered). `docs/design.md` says what change in droost would
  let it take the cockpit's answer.
- **A real agent started by the runner** through a whole ticket.
- **Sign-in for Claude's custom connectors** (OAuth). Bearer tokens only.
- **More than a name and a password** for people: no single sign-on, no
  password reset by mail, no per-project permissions (a person signed in
  sees every project).
- **Live streams.** The pages poll every few seconds.
- **Worktrees, snapshots and the design upload** of the Drupal cockpit.
- **Deleting.** Nothing is deleted through a page, a tool or the command,
  apart from documents a project no longer has.

See [docs/design.md](docs/design.md) for why it is built this way and what
is still the owner's to decide.
