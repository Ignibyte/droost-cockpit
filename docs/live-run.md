# A live run

What was seen when a whole droost run was worked under the supervisor by a
live Claude Code session, criterion by criterion, with the lines that show
it. Each later live run adds a section of its own.

## 2026-12-15: one ticket to review, in a throwaway copy

Workflow run `run-80ab84966f66` of this repository (TICKET-1). The builder
was the agent working that ticket; it answered on the Questions page as the
sign-in `live-run`, under the rules in the spec's Questions for the owner.

### What was run

| | |
|---|---|
| The cockpit | 0.4.0, this repository at `59320ec`, installed with `ddev add-on get` |
| The supervisor | 0.4.0, Claude Agent SDK 0.3.330 (installed by `ddev cockpit-supervisor` on its first start) |
| droost | droost/workflow 1.3.2, in the copy's `tools/droost` |
| Claude Code | 2.1.347, `~/.local/bin/claude`, signed in as the owner, no `ANTHROPIC_API_KEY` |
| Host | macOS, Node 26.9.0, ddev 1.25.1 |
| The run project | `~/Projects/contrib/droost/droost-live-run`, ddev project `droost-live-run`, a copy of `droost-cms-latest` (Drupal 11.4.13, PHP 8.4.18) |
| droost's levers | `mode: agentic`, `lead: human-led`, `preset: low` (resolved: phpcs Drupal, phpstan level 1, phpunit off, playwright on and required, house rules on, no seeker, one gate retry) |
| The ticket | the run project's TICKET-1, *Tell search engines not to index this site* |
| The supervisor's flags | `--model=sonnet --max-cost=10 --idle-minutes=10 --preflight='ddev drush status'`, mode `auto` (the default), no `--ticket`, no `--once`, no `--worktrees`; started from a shell with none of the builder's Claude Code variables, and for attempts 2 and 3 with `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN` exported |

### Making the run project

The copy began at **2026-12-15 00:19:07** (local time), the moment used to
show at the end that the original was not written to.

1. `rsync -a` of the original with the spec's exclusions, then a
   `.ddev/config.yaml` that starts `name: droost-live-run` and
   droost's `pack.lock`. 368 MB.
2. `ddev start` (the post-start hook's `composer install` said "Nothing to
   install, update or remove"), `ddev drush site:install minimal -y`,
   `ddev drush recipe ../recipes/droost_cms` ("Droost CMS applied
   successfully"), `recipes/droost_cms/scripts/assert-recipe-applied.sh .`
   ("RECIPE APPLIED CLEAN", 638 config objects, no schema errors),
   `ddev drush en droost_build droost_dev -y`, and
   `php tools/droost/vendor/bin/droost code:index` (10614 files in 16.7 s).
   The front page and `/user/login` each answered 200. The install
   succeeded the first time.
3. The README's "Start it in a ddev project", as written:
   `ddev add-on get ~/Projects/contrib/droost/droost-cockpit`,
   `ddev restart`, `ddev cockpit setup` (project `droost-live-run`, seats
   `desk` and `droost-live-run-agent`, the sign-in `admin`), `ddev restart`.
   Then `ddev cockpit user:add live-run --admin --password=…`. An admin is in
   every project, so no `member:add` was needed:
   `ddev cockpit member:list droost-live-run` said "An admin is in every
   project: admin, live-run."
4. In the copy's `droost/droost.yml`: `lead: human-led`, `preset: low`, and
   the explicit `enforcement`, `gates`, `seekers` and `max_gate_retries`
   taken out. `droost workflow:status` resolved the levers as above, with no
   deprecations.
5. On the cockpit's pages, as `live-run`: the project's first words (the
   spec's text) saved ("this project's own, set by live-run"); the ticket
   filed with the spec's text and moved to ready ("TICKET-1 is now ready").
   The ticket form offers the types feature, bug, chore, spike and docs; the
   spec's `task` is not one, so the ticket is a `chore`. The Queue page said
   "Next is TICKET-1. It starts when droost-live-run-agent asks for work."
6. AC-1, below.
7. `git init`, `git add -A`, one commit: `a0beb28`, 360 files, the baseline.

### AC-1: a folder not fit to start in takes no ticket

Seen at 00:28:06, with the ticket ready and the folder not yet a git
checkout. `ddev cockpit-supervisor --once`:

```
00:28:06 In the seat droost-live-run-agent at http://droost-live-run.ddev.site:8786, working in ~/Projects/contrib/droost/droost-live-run.
00:28:06 No ticket to start: ~/Projects/contrib/droost/droost-live-run is not a git checkout: the agent's work could not be told from what was there. Run the supervisor in the project's checkout.
Failed to run cockpit-supervisor --once; error=exit status 1
```

The Agents page, fetched straight after:

```
droost-live-run-agent droost  Blocked needs you  agent  droost-live-run
It says it is blocked: ~/Projects/contrib/droost/droost-live-run is not a git checkout: the agent's work could not be told from what was there. Run the supervisor in the project's checkout..
```

The cockpit's database:

```
ticket_key  status  assignee_seat_id  claimed_at
TICKET-1    ready   NULL              NULL
name                   state    state_note
droost-live-run-agent  blocked  /Users/…/droost-live-run is not a git checkout: …
sessions: 0
```

The ticket's page still said Ready, held by no one. The reason on the Agents
page ends in two full stops (a fault, below).

### Attempts and what they cost

At most three attempts, each at most 10 dollars (`--max-cost=10`).

- Before attempt 1 (00:29): nothing spent; no session had run.
- **Attempt 1**, 00:29:12 to 00:34:20, session 1, $0.49 and $0.008 for the
  journal, 34 turns. It ended at droost's code phase, stopped by the builder
  on the session's page and the supervisor ended with one SIGINT.
  `droost workflow:run --ticket=TICKET-1` on the host said "the environment
  variable DROOST_COCKPIT_URL (work_item.cockpit.url_env) is not set", so the
  agent ran droost in the web container (`ddev exec`) instead. There the run
  opened with `base_commit: null`: ddev's Mutagen sync leaves `/.git` out of
  the container, so phpcs and phpstan could not be scoped to the ticket and
  the house rules gate could not read the run's diff (`house_rules could not
  run (exit 1): the run's diff could not be read`). The project had no phpcs
  or phpstan either; the agent asked, was let install them, and they ran clean
  by hand, but the code gate could not pass, and the agent ended its turn
  asking for `.git` in the container or a waiver from a terminal. Neither is
  the builder's to give.
- Between attempts 1 and 2: `ddev drush pm:uninstall noindex_header -y` (the
  module was enabled in the site's database, which the spec's way back to the
  baseline leaves out), `git reset --hard`, `git clean -fd web/modules/custom`,
  `ddev composer install` (which took the seven dev packages back out of
  `vendor/`), `droost workflow:reset --force` (the cockpit took its
  `run.reset` and wrote "run run-84f4f18ee4e5 was reset before it completed"
  on the ticket), and the ticket moved back to ready on its page with *Back to
  the queue*.
- Before attempt 2 (00:36): $0.50 spent, all of it attempt 1's. Attempt 2 is
  started the way the spec gives for this case: `DROOST_COCKPIT_URL`
  (`http://droost-live-run.ddev.site:8786`) and `DROOST_COCKPIT_TOKEN` (from
  `.ddev/droost-cockpit/seat.env`) exported in the shell that starts the
  supervisor, so that droost runs on the host, where `.git` is.
- **Attempt 2**, 00:35:24 to 00:43:16, session 2, $0.38 and $0.007 for the
  journal, 22 turns. The supervisor's first look found the site broken (its
  `--preflight='ddev drush status'` failed with exit 255: the site's cache
  still named the module taken out between attempts) and took nothing; after
  `ddev drush cr` its next look opened the session. droost ran on the host
  and the run had its base commit (`a0beb28`). The agent ran droost's code
  gate once before it looked for phpcs and phpstan, which spent the gate's
  one retry at `low` on "could not run"; it then asked, was let install them
  as dev packages, and the second gate run failed on phpcs's Drupal standard
  not yet registered (composer's plugin for it left disallowed) and on
  phpstan's four errors in a kernel test the agent had added and the project
  cannot load. With the code gate's attempts spent, the agent ended its turn
  asking for `droost workflow:reset` from a terminal. Stopped on the session's
  page, the supervisor ended with one SIGINT.
- Between attempts 2 and 3: `ddev drush pm:uninstall dev_noindex -y` failed,
  so after `git reset --hard`, `git clean -fd web/modules/custom`,
  `ddev composer install` and `ddev drush cr` the module was still in the
  site's `core.extension` with its files gone; `ddev drush config:delete
  core.extension module.dev_noindex` and another `ddev drush cr` brought the
  site back (front page and `/user/login` 200). `droost workflow:reset
  --force`; the ticket back to ready with *Back to the queue*. Then the one
  change to the copy beyond the spec's baseline, written here as a way round
  a fault of the run project and not of the cockpit: the project's droost
  gates name phpcs and phpstan and the project has neither, and installing
  them in the run spends the gate's only retry. So
  `ddev composer config allow-plugins.dealerdirect/phpcodesniffer-composer-installer true`,
  `ddev composer require --dev drupal/coder phpstan/phpstan` (`phpcs -i`
  then lists Drupal and DrupalPractice, in the container and on the host),
  committed as `a05ef2f`, the baseline for attempt 3.
- Before attempt 3 (00:46): $0.89 spent: $0.50 in attempt 1 and $0.39 in
  attempt 2, journal included. This is the last attempt the spec allows.
- **Attempt 3**, 00:45:25 to 00:48:30, session 3, $0.17 and $0.002 for the
  journal, 8 turns. droost ran on the host from the new baseline
  (`base_commit` `a05ef2f`); plan passed at 00:45:49. In its first code
  command the agent wrote the module's three files and then ran
  `ddev start` in the project that was already running. ddev recreated the
  web and cockpit containers (both started again at 06:46:18 UTC), and while
  its router reloaded, one of the supervisor's syncs got a 404 that did not
  come from the cockpit. The supervisor takes any 404 as the cockpit ending
  the session:

  ```
  00:46:39 the cockpit ended this session: the cockpit answered 404
  00:46:39 tool_error: Bash failed: The user doesn't want to proceed with this tool use. …
  00:46:39 result: a turn ended (error_during_execution)
  00:47:02 No ticket to start: this seat still holds TICKET-1 in progress, with no session on it. A person moves it on, or puts it back in the queue.
  ```

  A stopped session cannot be handed back, and a fourth attempt is past
  what the spec allows, so the live run ended here. The supervisor was
  ended with one SIGINT at 00:48:30; holding no session, it still printed
  "Stopping: the session is being closed" and exited about twenty seconds
  later.
- In all: three attempts, $1.05 for the sessions and $0.017 for their
  journals, $1.07 together; about 13 minutes of sessions (4:50, 6:54 and
  1:11) within the 21 minutes from the supervisor's first start (00:28:05,
  AC-1) to its last exit. No session came
  near its limit of 10 dollars and none was paused.

### What was answered on the Questions page

Two questions, both asked by the agent with AskUserQuestion and both answered
by `live-run` on the page, under the spec's rules. No approval of a step was
asked for: in `auto` mode nothing the agent did was put to a person, the
`ddev start` of attempt 3 included.

| When | Session | Asked | Answer | Why |
|---|---|---|---|---|
| 00:31:14 | 1 | phpcs and phpstan are not installed; install dev tools, or stop here | *Install dev tools* | a composer command inside the run project, and the ticket says the module passes phpcs and phpstan |
| 00:37:20 | 2 | the same, with a third option, *Install outside the project* | *Install as dev dependencies* | as above; installing in another folder reaches outside the run project and was not chosen |

Nothing was denied, because nothing reached outside the run project: no
connector, push, file elsewhere or network call beyond the copy's own site
and composer's packages was asked for or seen in the sessions' steps.

### What was seen, criterion by criterion

**AC-1** is above.

**AC-2: the queue gives the ready ticket to the agent seat.** Seen in
attempt 1. The supervisor's output:

```
00:29:12 In the seat droost-live-run-agent at http://droost-live-run.ddev.site:8786, working in ~/Projects/contrib/droost/droost-live-run.
00:29:16 TICKET-1: opening a session for "Tell search engines not to index this site", to cost $10.00 at most before it is paused.
```

`agent_sessions` then held one row, session 1, `TICKET-1`, seat 2
(`droost-live-run-agent`), and `tickets` gave `assignee_seat_id` 2; the
ticket's log has "droost-live-run-agent took it" at 06:29:16 UTC. Attempts 2
and 3 opened sessions 2 and 3 the same way.

**AC-3: the first message is the project's own words, filled in.** Seen. For
each of the three session ids the cockpit shows
(`3a86639e-…`, `3e448bbe-…`, `515ef8a3-…`), the first user message in
`~/.claude/projects/-Users-you-Projects-contrib-droost-droost-live-run/<id>.jsonl`
is byte for byte the words saved on the project's page with `TICKET-1`, the
title and the ticket's text in place of `{ticket}`, `{title}` and `{body}`:

```
Work on ticket TICKET-1: Tell search engines not to index this site

This is a development site. Every page it sends should carry the response
…
This project builds through droost. Read AGENTS.md first. Open the run tied
to this ticket with `tools/droost/vendor/bin/droost workflow:run
--ticket=TICKET-1`, then follow the workflow-start and workflow-continue
skills through plan, code, test and complete. When you need a decision from
a person, ask with AskUserQuestion.
```

The ticket's text kept the line endings the browser's form sent (`\r\n`, 11
of them), and they reached the session as they were stored.

**AC-4: the run moves the ticket.** Seen in part. Each run's start moved the
ticket to in progress, by the run's event and not by a person:

```
2026-12-15 06:29:25  droost  ready → in_progress  run run-84f4f18ee4e5 started
2026-12-15 06:36:16  droost  ready → in_progress  run run-72cb055f19f8 started
2026-12-15 06:45:35  droost  ready → in_progress  run run-e6d125f90633 started
```

No run completed, so the move to review was not seen. The ticket is not
done. The two moves back to ready are `live-run`'s, between attempts.

**AC-5: every event droost wrote is in the cockpit, as it happened.** Seen
for the two runs that ended (by `workflow:reset`, at code): droost's
`events.jsonl` has 8 events for `run-84f4f18ee4e5` and 8 for
`run-72cb055f19f8`, and the cockpit's `events` has 8 and 8. `droost
workflow:status`, at 00:45:57, gave `"relay": {"cursor": 21, "pending": 0,
"last_error": null}`, 21 being every event of the three runs to that
moment. Every event's `received_at` is within one second of its own `at`
(attempt 1's events, written in the web container, carry `-06:00`; the rest,
written on the host, carry UTC):

```
run-84f4f18ee4e5  1  run.started      2026-12-15T00:29:25-06:00  2026-12-15 06:29:25
run-84f4f18ee4e5  8  run.reset        2026-12-15T06:34:49+00:00  2026-12-15 06:34:49
run-72cb055f19f8  15 phase.attempted  2026-12-15T06:40:18+00:00  2026-12-15 06:40:18
```

The third run is still open at code with 5 events in both. No run that
completed was seen.

**AC-6: the run's page shows each phase and gate.** Seen in part. While a
run was under way the page named the phase droost named, three times:

```
00:29:55  run.json current_phase: code   page: "Phase  code · attempt 1"   (run-84f4f18ee4e5)
00:36:45  droost workflow:status current_phase: code   page: "Phase  code · attempt 1"   (run-72cb055f19f8)
00:45:57  droost workflow:status current_phase: code   page: "Phase  code · attempt 1"   (run-e6d125f90633)
```

Fetched after `run-72cb055f19f8` ended (reset), the page holds an event for
each phase droost's record of it names (plan, code) and each gate's verdict
in the attempt's whole record. Its own line for each attempt is wrong:
"code, attempt 1: failing phpcs, phpstan, eslint, stylelint, prettier,
phpunit, mutation, coverage", where droost's verdicts were phpcs and phpstan
could not run, house_rules passed, and the other six were off by the level.
No run reached its end through complete, so the page after a whole run was
not seen (TICKET-37 for the line, TICKET-34, TICKET-35, TICKET-41 and
TICKET-42 for what stopped the runs).

**AC-7: a question reaches the page and the answer reaches the agent.**
Seen in attempt 1, and again in attempt 2. The watch at 00:30:45 read
`session waiting … open requests 1`. The Questions page showed the agent's
question and its two option labels, *Install dev tools* and *Stop here*,
word for word with what the transcript holds as the AskUserQuestion's input
(a screenshot was taken and kept out of this repository). `live-run`
chose *Install dev tools* and pressed *Answer*. The transcript holds, as that
tool call's result at 06:31:15 UTC:

```
Your questions have been answered: "The module is built and enabled, … How do you want to proceed?"="Install dev tools". You can now continue with these answers in mind.
```

and `session_requests` row 1: `answers ["Install dev tools"]`, `answered_by
live-run`, `answered_by_person 1`, `answered_at 06:31:14`, `taken_at
06:31:17`. (The supervisor records `taken_at` when it acknowledges the answer
at its next sync, two seconds after it gave it to the session.)

**AC-8: the human-led hold is released by a click.** Not seen. No run
reached its complete hold (TICKET-34, TICKET-35, TICKET-41, TICKET-42).

**AC-9: the ticket's Diff tab names every file the work changed.** Not seen,
and where it could be looked at it did not hold. After attempts 1 and 2 the
diff (base `HEAD`) named `composer.json` and `composer.lock` only; the
module's files, new and never added to git, were not in it (TICKET-36).

**AC-10: nothing went round the person.** Seen for all three sessions. Both
requests were answered by `live-run` as a person, none by a seat and none
from the record. `agent_sessions.permission_mode` is `auto` for sessions 1,
2 and 3. Their costs were $0.49, $0.38 and $0.17 against `--max-cost=10`,
and none was paused.

**AC-11: what went wrong is written and filed.** Below.

### What went wrong

| | What | Where it belongs | Ticket |
|---|---|---|---|
| 1 | droost run by the agent on the host cannot reach the cockpit: the supervisor does not pass `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN` | this repository, `commands/host/cockpit-supervisor` | TICKET-34 |
| 2 | the supervisor stopped a live session on a 404 from ddev's router while the agent's `ddev start` recreated the containers | this repository, the supervisor | TICKET-35 |
| 3 | a ticket's diff leaves out files the work added that git does not know of | this repository, the supervisor | TICKET-36 |
| 4 | a run's page names gates that were off as failing | this repository, `Runs` | TICKET-37 |
| 5 | an agent seat stayed "Blocked" for twenty minutes after its supervisor took the ticket and ran three sessions | this repository, seats and the supervisor's heartbeat | TICKET-38 |
| 6 | the blocked reason on the Agents page ends in two full stops | this repository, the Agents page | TICKET-39 |
| 7 | a supervisor with no session, stopped, says a session is being closed and takes its interval to exit | this repository, the supervisor | TICKET-40 |
| 8 | droost in the web container under Mutagen has no `.git`, so its run has no base commit | droost/workflow (and this README, which now says to run droost on the host) | TICKET-41 |
| 9 | the run project's droost gates name phpcs and phpstan, which it does not have, and a gate that could not run spends droost's only retry at `low` | droost_cms and droost/workflow | TICKET-42 |

Seen and not counted as faults: the ticket form has no `task` type (the
spec assumed one); the add-on's own message after `ddev add-on get` lists
the next steps without the second `ddev restart` that the README and
`ddev cockpit setup` both give; the preflight `ddev drush status` held a
ticket back while the site was broken, as it should. The spec's way back to
the baseline leaves a module the run enabled in the site's database, which
broke the site once and needed `config:delete` once (above). The agents
wrote their files with shell here-documents, never with Edit or Write, so
droost's write guard (a hook on those two tools) was never asked; that is
droost's to judge.

Follow-ups filed as the spec names them: TICKET-43 (a live run at the
project's own level), TICKET-44 (the stuck-session watch and an answer on
record), TICKET-45 (the add-on installed over an earlier version in a
project under git).

### The original was not written to

No `ddev` command was run in `droost-cms-latest` or named it. After the
run:

```
$ find ~/Projects/contrib/droost/droost-cms-latest -newermt '2026-12-15 00:19:07'
$                      # nothing
$ ddev list            # droost-cms-latest  paused, as before the copy
```

### The run project as it was left

This was the copy after attempt 3. Attempt 4, below, began from it, and
says where it is now.

Started (`ddev list`: `droost-live-run running`). Its git history is the two
baselines, `a0beb28` and `a05ef2f`. Attempt 3's droost run,
`run-e6d125f90633`, is open at code with its spec in
`droost/droost-workflow/`, and the module's three files from that attempt are
in `web/modules/custom/dev_noindex/`, untracked and not enabled. In the
cockpit at `https://droost-live-run.ddev.site:8787` the ticket is in
progress, held by `droost-live-run-agent`, with three stopped sessions and
three runs (two reset, one running). The supervisor is not running. The
sign-ins are `admin` and `live-run`, both admins; their passwords are not
written here.

### Removing the run project

On the owner's word, after he has looked. Not run by the builder.

```bash
ddev delete --omit-snapshot --yes droost-live-run   # its containers and its site's database
docker volume rm droost-cockpit-db-droost-live-run droost-cockpit-state-droost-live-run   # each only if `docker volume ls` still shows it
docker image rm droost-cockpit-droost-live-run:local   # only if `docker image ls` still shows it
docker image rm ddev/ddev-webserver:v1.25.1-droost-live-run-built ddev/ddev-dbserver-mariadb-11.8:v1.25.1-droost-live-run-built   # the same
rm -rf ~/Projects/contrib/droost/droost-live-run
```

The sessions' transcripts stay under
`~/.claude/projects/-Users-you-Projects-contrib-droost-droost-live-run/`:
they are the owner's to keep or delete.

### Running it again

From "Making the run project" above, with these changes until the tickets
are done: export `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN` in the shell
that starts the supervisor (TICKET-34); install drupal/coder and phpstan in
the copy, with the coder plugin allowed, before the first attempt
(TICKET-42); and expect a session to be lost if the agent restarts ddev
(TICKET-35). A new attempt starts from the baseline with `ddev drush
pm:uninstall` of the run's module first, while its files are still there,
then `git reset --hard`, `git clean -fd web/modules/custom`, `ddev composer
install`, `ddev drush cr`, `droost workflow:reset --force` and the ticket
back to ready on its page.

## 2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37

Workflow run `run-6cb122f2be22` of this repository (TICKET-1, again). The
owner allowed one more attempt, in the same copy, once TICKET-35 (a 404 from
ddev's router no longer ends a session), TICKET-36 (a ticket's diff holds the
files the work added that git does not track) and TICKET-37 (a run's page
names as failing only a gate that failed) were done. The builder answered on
the Questions page as `live-run`, under the same rules. This attempt took
TICKET-1 of the run project through droost's plan, code, test and complete
to review; every criterion was seen.

### What was run

As in the section above, with these differences:

| | |
|---|---|
| The cockpit | 0.4.0, this repository at `e3d002e` (TICKET-8's agent per seat included), installed over the earlier install with `ddev add-on get` |
| The supervisor | 0.4.0, Claude Agent SDK 0.3.330 (kept from the first install: the lock asks for the same version) |
| The model | `claude-sonnet-5-5`, as the cockpit recorded it for `--model=sonnet` |
| The supervisor's flags | the same: `--model=sonnet --max-cost=10 --idle-minutes=10 --preflight='ddev drush status'`, mode `auto`, no `--ticket`, no `--once`; started from a shell with none of the builder's Claude Code variables and with `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN` exported (TICKET-34) |
| Before the attempt | $1.07 spent, all of it attempts 1 to 3 |

### Bringing the copy up to this repository's code

From the copy as attempt 3 left it, at 08:54 (local time):

1. `droost workflow:reset --force`, on the host with the two variables
   exported: attempt 3's open run `run-e6d125f90633` was archived, and the
   cockpit took its `run.reset` (seq 22) and wrote "run run-e6d125f90633 was
   reset before it completed." on the ticket. The module of attempt 3 was not
   enabled (`ddev drush pm:list` did not list it), so no uninstall was
   needed; `git clean -fd web/modules/custom` took its three files out.
2. `ddev add-on get ~/Projects/contrib/droost/droost-cockpit`.
   The add-on's pre-install step cleared the cockpit's code and copied it
   fresh; ddev said "Overwriting existing manifest file". In the copy's git
   this was 23 tracked files changed under `.ddev/` and four new ones
   (`migrations/Version20261215131900.php`, `supervisor/lib/claude.mjs`,
   `codex.mjs`, `words.mjs`). `seat.env` (ignored by git) and the
   supervisor's `node_modules/` were left as they were.
3. `ddev restart`. The cockpit's entrypoint ran its migrations:
   `doctrine_migration_versions` gained `Version20261215131900`, and `seats`
   has the new `agent` column, `claude-code` for both seats. `ddev cockpit
   seat:list` named the agent seat's agent as `claude-code`. The sign-ins,
   the project, its first words, the ticket and its log were all kept.
   `ddev cockpit setup` was not run again: nothing was missing.
4. The add-on's own files under `.ddev/` are tracked in the copy, so after
   the update the checkout had uncommitted changes, which the supervisor
   refuses to start over (AC-1 shows the same check). They were committed:
   `e44ac3d` "Baseline for attempt 4: the cockpit add-on reinstalled from
   droost-cockpit at e3d002e", 27 files. **The baseline for attempt 4 is
   `e44ac3d`**, on top of `a05ef2f` (phpcs and phpstan) and `a0beb28`.
5. On the ticket's page, as `live-run`: *Back to the queue* ("TICKET-1 is now
   ready."). The ticket was still held by `droost-live-run-agent`
   (`assignee_seat_id 2`), since moving a ticket back to ready keeps its
   holder; *Held by* "No one" and *Hand over* ("TICKET-1 is held by no
   one."), so that the queue gave a ticket no seat held, as AC-2 says. The
   Queue page then said "Next is TICKET-1. It starts when
   droost-live-run-agent asks for work."

Nothing went wrong in the update itself. What TICKET-45 asks about was seen
in part: installing over an earlier version in a project under git leaves
the add-on's files as uncommitted changes until they are committed, and
keeps the supervisor's packages (here harmless, the version being the same).
The update was over the copy's own 0.4.0 install at `59320ec`, not over
0.3.0, so TICKET-45 stays open.

### AC-1: a folder not fit to start in takes no ticket

The copy was already a git checkout, so this attempt saw the other half of
AC-1: a tracked file with an uncommitted change. One line was added to
`.gitignore`, and the supervisor started once, with the ticket ready and
held by no one:

```
08:57:27 In the seat droost-live-run-agent at http://droost-live-run.ddev.site:8786, working in ~/Projects/contrib/droost/droost-live-run, with Claude Code.
08:57:27 No ticket to start: The checkout has 1 file with changes that are not committed (.gitignore): a ticket started here would be mixed with them. Commit or stash them; the next ticket starts by itself.
Failed to run cockpit-supervisor --once --model=sonnet --max-cost=10; error=exit status 1
```

The Agents page straight after:

```
droost-live-run-agent droost  Blocked needs you  agent  Claude Code  droost-live-run
It says it is blocked: The checkout has 1 file with changes that are not committed (.gitignore): a ticket started here would be mixed with them. Commit or stash them; the next ticket starts by itself..
```

The database: `TICKET-1 ready, assignee_seat_id NULL, claimed_at NULL`; the
seat `blocked` with the same note; still three sessions, none new. The
`.gitignore` line was then taken back out (`git checkout -- .gitignore`), and
the checkout was clean at `e44ac3d`. The reason still ends in two full stops
(TICKET-39).

### The attempt and what it cost

- **Attempt 4**, the supervisor from 08:57:47 to 09:10:50; session 4 from
  08:57:54 to the end of its last turn at 09:03:07, stopped on its page at
  09:10:38. $0.49 for the session and $0.008 for its journal, 27 turns.
  Never near its limit of $10, never paused.
- In all, attempts 1 to 4: $1.54 for the sessions and $0.025 for their
  journals, $1.56 together, of the $30 the owner allowed.

What the session did, from the supervisor's output and the transcript:

- 08:57:57 `droost workflow:run --ticket=TICKET-1` on the host: the run
  `run-46d93e1eccae` opened with `base_commit` `e44ac3d`, and the ticket
  moved to in progress. Plan passed at 08:58:15.
- 08:58:26 the module's three files, written with shell here-documents, and
  in the same command `ddev start` in the running project. ddev recreated
  the web and cockpit containers (created 14:58:33 UTC). This time the
  supervisor went on:

  ```
  08:58:33 a sync got 502 from something other than the cockpit; it will try again
  ```

  TICKET-35's fix held: the session was not lost. The builder's own sign-in
  to the cockpit was lost with the container (TICKET-58).
- 08:59:44 `ddev drush cex -y`, the criteria verified with `curl -I`, and
  `droost workflow:run`: code passed (phpcs and phpstan passed on the
  module, house_rules passed, six gates off at `low`).
- 09:00:01 to 09:00:12 test failed twice on playwright: "required, and the
  run changed no browser spec (ticket scope), so nothing it built was
  tested". Each failure sent the run back to code, and code passed again;
  droost's two loops at `low` were then spent. At 09:00:18 the agent asked
  how to go on (below).
- 09:01:27 to 09:01:30, after the answer, the third test attempt: droost
  recorded test as **deferred**, filed the follow-up in the cockpit as the
  run project's TICKET-2, "Follow-up to TICKET-1: playwright failed at test"
  (`follow_up.filed`, seq 46), and went on to complete.
- 09:01:37 complete asked its hold (`question.asked`, seq 50), and at
  09:01:39 the agent asked it with AskUserQuestion. Answered on the page at
  15:02:08 UTC (below).
- 09:02:10 `droost workflow:answer` with no answer ("answer needs the
  answer"), then at 09:02:13 `droost workflow:answer "Finish the run";
  droost workflow:run`: "answered — the run completed". The `workflow:run`
  that followed opened a new, empty run, `run-96241db865f2`, with no ticket,
  and archived the completed run with a `run.reset` (seq 55; TICKET-57).
- 09:02:25 the agent asked to abandon the empty run; allowed (below);
  `droost workflow:reset --force` at 09:03:05. The turn ended at 09:03:07
  ("a turn ended (success)"), and the supervisor sent the diff.
- Then, as the spec's step 10 says, the builder gathered the evidence,
  pressed *Stop* on the session's page (09:10:40 "the cockpit ended this
  session: this session was stopped."), and ended the supervisor with one
  SIGINT at 09:10:48 ("Stopping: the session is being closed."); it exited
  two seconds later with "TICKET-1: the session ended stopped."

### What was answered on the Questions page

Three questions, all asked by the agent with AskUserQuestion and all
answered by `live-run` on the page, under the spec's rules. No step was put
to a person for approval: in `auto` mode nothing the agent ran asked, its
`ddev start` included.

| When (UTC) | Asked | Answer | Why |
|---|---|---|---|
| 15:00:18, answered 15:01:22 | the test phase is blocked by the required playwright gate and the project has no Playwright setup: *Add a minimal Playwright spec*, *Operator waives the gate*, or *Stop here* | in own words: "Do not add Playwright: the ticket asks for one small module and says nothing else changes, and installing Playwright's browsers would write outside this project. I will not waive the gate from a terminal. Go on only if droost itself lets the run go on without a waiver and without anything beyond the module; if it does not, stop here and leave the run open." | **Denied** adding Playwright: the ticket's text asks for one module and nothing else, and Playwright's browser download writes outside the run project (its cache is in the user's home folder). **Denied** a waiver: a waiver is typed in a terminal, which is not the builder's to give. Not *Stop here* outright, because droost's own rule at `low` (a spent loop becomes a follow-up ticket) was droost's to apply, not the builder's to forestall. |
| 15:01:39, answered 15:02:08 | droost's complete hold, word for word: "This is the last hold: finishing ends the run and leaves the record in place for review. Ready?" | *Finish the run* | The approving answer, given after fetching the site's front page and `/user/login` at 09:01:53 and seeing `x-robots-tag: noindex, nofollow` on both (HTTP 200). |
| 15:02:25, answered 15:03:03 | "May I abandon that empty run with `droost workflow:reset --force`?" | *Yes, abandon it* | **Allowed**: a droost command inside the run project that undoes the empty run the agent's own command had opened, and reaches nothing outside it. |

Nothing else reached outside the run project: no connector, no push, no
file elsewhere, and no network call beyond the copy's own site was seen in
the session's steps.

The complete hold showed twice on the Questions page, as the session's
question and as the run's own, as the spec foresaw. The session's question
was answered. The run's own was closed by droost's `question.answered`
event: under "Answered lately" it reads "Every phase has passed and the work
is captured. · Finish the run · the project · droost-live-run · Reached the
run: Yes" (`questions` row 1: `answered_by` "the project", `answered_via`
`project`, `answered_by_person` 0).

### What was seen, criterion by criterion

**AC-1** is above.

**AC-2: the queue gives the ready ticket to the agent seat.** Seen. The
supervisor's output:

```
08:57:48 In the seat droost-live-run-agent at http://droost-live-run.ddev.site:8786, working in ~/Projects/contrib/droost/droost-live-run, with Claude Code.
08:57:54 TICKET-1: opening a Claude Code session for "Tell search engines not to index this site", to cost $10.00 at most before it is paused.
```

`agent_sessions` gained one row, session 4, `TICKET-1`, seat 2
(`droost-live-run-agent`), agent `claude-code`; `tickets` then gave
`assignee_seat_id` 2, and the ticket's log has "droost-live-run-agent
claimed" at 14:57:54 UTC.

**AC-3: the first message is the project's own words, filled in.** Seen.
For session id `048f9a14-8cf3-4b61-b847-05f5758b1b8d`, the first user message
in its transcript under
`~/.claude/projects/-Users-you-Projects-contrib-droost-droost-live-run/`
is equal, byte for byte (986 bytes), to the project's `first_prompt` with
`TICKET-1`, the ticket's title and its body in place of `{ticket}`,
`{title}` and `{body}`, all three read from the cockpit's database.

**AC-4: the run moves the ticket.** Seen. The ticket's log:

```
15  2026-12-15 14:57:59  droost  moved  ready → in_progress   run run-46d93e1eccae started    (user_id NULL)
18  2026-12-15 15:02:14  droost  moved  in_progress → review  run run-46d93e1eccae completed  (user_id NULL)
```

No person moved it to in progress or to review (the person's moves are rows
12 and 13, before the attempt: back to ready, and let go). The ticket is in
review, not done. One line after them is wrong: row 19, "run
run-46d93e1eccae was reset before it completed.", written at the same
second for the `run.reset` droost sent after the run had completed
(TICKET-56, TICKET-57).

**AC-5: every event droost wrote is in the cockpit, as it happened.** Seen.
droost's `events.jsonl` has 33 events for `run-46d93e1eccae` (seq 23 to 55),
and the cockpit's `events` has 33. `droost workflow:status` after the run:
`{'cursor': 58, 'pending': 0, 'last_error': None}`. Every one of the 33 was
taken in within one second of its own `at` (the largest difference 1 s, the
smallest 0 s):

```
23  run.started        2026-12-15T14:57:59+00:00  2026-12-15 14:57:59
50  question.asked     2026-12-15T15:01:37+00:00  2026-12-15 15:01:37
54  run.completed      2026-12-15T15:02:14+00:00  2026-12-15 15:02:14
```

The empty run's three events (seq 56 to 58) are in both as well.

**AC-6: the run's page shows each phase and gate.** Seen. While the run was
under way the page named the phase droost named, twice:

```
08:58:12  run.json current_phase: plan                      page: "Phase  plan"
09:01:42  droost workflow:status current_phase: complete   page (09:01:48): "State  Waiting · Phase  complete · attempt 1"
```

Fetched after the run had completed, the page says "State Completed" and
holds an event for each phase droost's record names (plan, code, test,
complete), with each attempt's own line:

```
plan, attempt 1: no gates
code, attempt 1: no gate failed; 3 passed, 6 off
test, attempt 1: failing playwright; 1 passed, 1 passed measuring nothing
code, attempt 2: no gate failed; 3 passed, 6 off
test, attempt 2: failing playwright; 1 passed, 1 passed measuring nothing
code, attempt 3: no gate failed; 3 passed, 6 off
test, attempt 3: failing playwright; 1 passed, 1 passed measuring nothing
complete, attempt 1: no gate failed; 1 off
complete, attempt 2: no gates
```

droost's own report could not be printed after the run (`droost
workflow:report`: "No run recorded: no run.json", the run having been
archived), so it was read from droost's archived record,
`droost/droost-workflow/history/run-46d93e1eccae.json`: phases plan passed,
code passed, test deferred, complete passed; code phpcs passed, phpstan
passed, eslint, stylelint, prettier, phpunit, mutation and coverage off,
house_rules passed; test playwright failed, parity passed, house_rules
passed; complete wiki_fresh off. The page names every one of these twelve
gates in the attempts' whole records with the same verdict, and none that
was off is called failing (TICKET-37's fix). That test was deferred, and to
which follow-up, the page says only inside the whole records (TICKET-60).

**AC-7: a question reaches the page and the answer reaches the agent.**
Seen, for all three questions. The watch read `session waiting | open
requests 1` at 09:00:19. The Questions page showed the agent's words and
option labels exactly as the transcript holds them as AskUserQuestion's
input (screenshots kept out of this repository), for example *Add a minimal
Playwright spec*, *Operator waives the gate*, *Stop here*. The transcript
holds each answer as that call's result, for example at 15:02:09 UTC:

```
Your questions have been answered: "This is the last hold: finishing ends the run and leaves the record in place for review. Ready?"="Finish the run". You can now continue with these answers in mind.
```

and `session_requests` rows 3, 4 and 5: `answered_by live-run`,
`answered_by_person 1`, answered at 15:01:22, 15:02:08 and 15:03:03, taken
by the supervisor at 15:01:24, 15:02:10 and 15:03:05.

**AC-8: the human-led hold is released by a click.** Seen. The run's events
in the cockpit:

```
50  question.asked     15:01:37  "This is the last hold: finishing ends the run and leaves the record in place for review. Ready?"
52  question.answered  15:02:14  {"answer":"Finish the run"}
54  run.completed      15:02:14
```

The answer came from the click: droost's guard, on AskUserQuestion's result,
wrote `hold-answers.jsonl` at 15:02:09 UTC (`"answers": {"This is the last
hold: …": "Finish the run"}, "via": "AskUserQuestion"`), and droost's record
of the hold says `"answer": "Finish the run"`, `"via": "question"`. The
agent's `droost workflow:answer "Finish the run"` ran in its own shell, with
no terminal; droost takes such an answer at a human-led hold only when it
matches what the dialog returned. Nothing was typed in a terminal by anyone.

**AC-9: the ticket's Diff tab names every file the work changed.** Seen.
`git status --short --untracked-files=all` in the checkout after the run
named three files, all new and untracked:

```
?? web/modules/custom/noindex_header/noindex_header.info.yml
?? web/modules/custom/noindex_header/noindex_header.services.yml
?? web/modules/custom/noindex_header/src/EventSubscriber/NoindexResponseSubscriber.php
```

The ticket's Diff tab: "3 files", "from HEAD at e44ac3d", naming the same
three (`ticket_diffs` row: base `HEAD`, head `e44ac3d`, 3 files, 43
additions, sent at 15:03:08 by `droost-live-run-agent`). TICKET-36's fix
held. Two kinds of file changed in the folder that git ignores, and the diff
does not name them: the agent's `ddev drush cex -y` wrote the site's 638
configuration files into `web/sites/default/files/sync`, and ddev rewrote
`web/sites/default/settings.ddev.php` at the agent's `ddev start`. Both are
under `/web/sites/*/` paths the project's `.gitignore` leaves out; they are
not the ticket's work, and they are written here so that the owner can judge.

**AC-10: nothing went round the person.** Seen. All three requests were
answered by `live-run` as a person, none by a seat and none from the record
(`from_record []`). `agent_sessions.permission_mode` is `auto` for session 4.
It cost $0.49 against `--max-cost=10` (`budget_usd` NULL: the project sets no
limit) and was never paused.

**AC-11: what went wrong is written and filed.** Below.

### What went wrong

| | What | Where it belongs | Ticket |
|---|---|---|---|
| 1 | the ticket's log says a run was "reset before it completed" when droost archived it after it completed | this repository, `Runs` | TICKET-56 |
| 2 | `droost workflow:run` after a completed run opened a new run with no ticket, and archived the completed one with `run.reset` | droost/workflow | TICKET-57 |
| 3 | the agent's `ddev start` recreated the cockpit's container and signed the person out | this repository, the cockpit's sessions | TICKET-58 |
| 4 | the journal told the person's "I will not waive the gate" as the agent's | this repository, the supervisor's narrator | TICKET-59 |
| 5 | a run's page does not say that droost deferred test to a follow-up ticket | this repository, the run's page | TICKET-60 |
| 6 | droost_cms at `low` requires a Playwright browser spec, and the project has no Playwright setup; the spec took `low` to run no test suite | droost_cms and droost/workflow | TICKET-61 |

Seen again and already filed: the agent seat stayed "Blocked" with AC-1's
reason through the whole session and after it (TICKET-38); the blocked
reason ends in two full stops (TICKET-39); droost's two variables were still
exported by hand (TICKET-34). The agent again wrote its files with shell
here-documents, so droost's write guard was not asked (and droost reported
its enforcement on this host as `advisory`, since the agent declared its
task surface as `none` with `workflow:declare-tasks none`). Seen and not counted as faults: *Back to the queue* keeps the
ticket's holder, so a person also lets go of it before the queue gives it as
a ticket no seat holds; the run's own question is closed "by the project"
when droost's event says the hold was answered.

### The original was not written to

No `ddev` command was run in `droost-cms-latest` or named it in this
attempt either. After it, at 09:11:12:

```
$ find ~/Projects/contrib/droost/droost-cms-latest -newermt '2026-12-15 00:19:07'
$                      # nothing
$ ddev list            # droost-cms-latest  paused, as before the copy
```

### The run project as it was left

Started (`ddev list`: `droost-live-run running`). Its git history is three
baselines, `a0beb28`, `a05ef2f` and `e44ac3d`; the module's three files from
attempt 4 are in `web/modules/custom/noindex_header/`, untracked, and the
module is enabled on the site (the front page and `/user/login` answer with
`X-Robots-Tag: noindex, nofollow`). droost has no open run; its records of
all five runs are in `droost/droost-workflow/history/`. In the cockpit at
`https://droost-live-run.ddev.site:8787` TICKET-1 is in review, held by
`droost-live-run-agent`, with its diff on the Diff tab, four stopped
sessions and five runs (`run-46d93e1eccae` completed, `run-96241db865f2` and
three others reset); the run project's TICKET-2, droost's follow-up, is in
its backlog. The supervisor is not running. The sign-ins are `admin` and
`live-run`; their passwords are not written here.

Removing it is as written above, under "Removing the run project", on the
owner's word; the builder has not run it.

### Running it again

From "Making the run project" above, with these changes until the tickets
are done: export `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN` in the shell
that starts the supervisor (TICKET-34); install drupal/coder and phpstan in
the copy before the first attempt (TICKET-42); and expect droost to defer
its test phase at `low`, after two loops, for want of a Playwright setup
(TICKET-61), unless the copy has one. Updating the copy's cockpit is
`ddev add-on get` from this checkout, `ddev restart`, and a commit of the
add-on's files under `.ddev/`.
