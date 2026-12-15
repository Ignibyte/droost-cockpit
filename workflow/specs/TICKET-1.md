# TICKET-1: A whole droost run under the supervisor, with a live agent

## Summary

One small, real ticket is taken through droost's phases to review by a live
Claude Code session that `ddev cockpit-supervisor` hosts, in a throwaway
copy of `droost-cms-latest` with this cockpit installed in it. The queue,
the first words, the relay of run events, the Runs page, the Questions page
and the diff have each run under tests and on pages. They have not yet met
one live agent together, and every later ticket builds on them.

This run builds almost nothing. Its product is three things: what was seen,
written into `docs/live-run.md` with the lines that show it; a ticket in this
repository's backlog for each thing that went wrong; and the README's line in
"What is not built" made true. The criteria below are what must be seen, and
each says what counts as seen: a line of the supervisor's output, a row in
the cockpit's database, a page's content as fetched.

In this spec **the run project** is the project the live run happens in: the
copy, in the folder `droost-live-run` beside the other projects, with a ddev
project of that name. **The original** is `droost-cms-latest`, which is read
from to make the copy and never written to. **The live agent** is the Claude
Code session the supervisor hosts in the run project, and **the builder** is
the agent that works this ticket.

**If the live run cannot be completed.** A fault that stops it is worked
round where there is a way, and fixed here only when it is small (see
Decisions). After three attempts, or when the cost in Questions is spent, the
builder stops. This workflow's run still ends: the evidence document says
what was seen and what was not, each fault is a ticket, and a criterion that
was not seen says so in its Verified by (`manual — not seen: the fault, the
ticket`). Nothing is written as seen that was not. Whether the ticket is then
done, or is run again once the faults are fixed, is the owner's at review.

**Left out**, by name:

- the stuck-session watch, answers on record, pause and hand back, and the
  person's own agent keeping watch (`cockpit_check`): none is provoked. What
  is seen of them by chance is written down;
- droost at the original's own level (`custom`: Playwright required, parity,
  the seeker). The run is at `low`;
- the add-on installed over an earlier version, and a cockpit's database
  brought forward from 0.3.0: the copy gets a first install;
- the original's content: the copy's site is installed afresh;
- two agents at once, the runner, Codex, a cockpit on another machine;
- fixing what is found, beyond a small fault that stops the run.

**Follow-up tickets** the builder files besides one for each fault: *A live
run at the project's own level, with the browser gate and the seeker*; *A
live run that provokes the stuck-session watch and an answer on record*; and
*The add-on installed over an earlier version in a project under git: what
an update leaves behind*.

## Questions for the owner

None is open. The owner answered all three on 2026-12-14, and this spec is
written to his answers.

1. **Which project the live run happens in.** Answered: a throwaway copy of
   `droost-cms-latest`, so that nothing of his is touched, for about half an
   hour more. (Running in `droost-cms-latest` in place was recommended and
   turned down.) `droost-cms-latest` is the only candidate that has droost
   (droost/workflow 1.3.2 in `tools/droost`) and a `droost/droost.yml` that
   names this cockpit; `droost-dev` and `droost-demo` have neither droost's
   command nor a `droost.yml`. How the copy is made, and how it is removed,
   is in Decisions and Approach.
2. **A live Claude Code session runs there unattended, on his sign-in.**
   Answered: yes, as recommended. It is started through the `claude` command
   at `~/.local/bin`, in `auto` mode (what looks risky asks
   first; no mode skips permissions), and it loads his own Claude Code
   settings as well as the project's, so his hooks and connectors are within
   its reach. `--model=sonnet --max-cost=10`. One attempt should take 30 to
   90 minutes and cost 3 to 10 dollars; at most three attempts, so 30
   dollars at the outside. A session that reaches its limit is paused, not
   ended, and is handed back at most once.
3. **Who answers on the Questions page during the run, and moves the one
   ticket to ready.** Answered: the builder, as his hands, through the
   pages, signed in as a person named for it (`live-run`), under these
   rules: it gives the workflow's hold the approving answer once it has
   fetched the site's page and seen the ticket's header there; it allows a
   step only when the step is a command inside the run project that the
   ticket needs (ddev, drush, composer, droost, git without a push); it
   denies whatever reaches outside the run project (a connector, a push, a
   file elsewhere, the original) and writes it down; a question about what
   to build it answers from the ticket's text. The cockpit will record these
   answers as a person's, under that name, and the evidence document says
   each one.

## Decisions

- **The run project is a copy, at
  `~/Projects/contrib/droost/droost-live-run`, and its ddev
  project is named `droost-live-run`.** The name is written into the copy's
  `.ddev/config.yaml` (the original's names none, so ddev would name it for
  its folder). Its containers (`ddev-droost-live-run-…`), its hostname
  (`droost-live-run.ddev.site`), its site's database volume and the
  cockpit's two volumes (`…-droost-live-run`) are therefore its own, and
  nothing of it can meet the original's.
- **The original is read from and never written to.** The builder runs no
  `ddev` command in it or on it, starts none of its containers, and creates
  or changes no file in it. The one thing done to it is reading its files
  for the copy. At the end the builder shows that no file in it is newer
  than the moment the copy began.
- **The code is copied; the site is installed afresh.** Copied as it
  stands: the project's own files, `vendor/`, `web/` with core and the
  contributed modules and themes, `recipes/`, and `tools/droost/` with
  droost 1.3.2. So the copy runs the same Drupal and the same droost with no
  network in between, and `recipes/` could not be had another way (a recipe
  that was unpacked is no longer in the lock). The site's database is not
  copied: an export of it needs the original started, and starting it runs
  its `composer` hooks and rewrites its ddev files, which is writing to it.
  The copy's site is installed with the four commands `droost_cms`'s own
  README gives, measured there on 2026-11-22. The live agent's ticket needs
  a site that answers its front page and `/user/login`, not the original's
  content. Turned down: copying the database's volume from under the
  original (it leans on how ddev lays a volume out).
- **The add-on gets a first install in the copy.** The original's `.ddev/`
  is not copied apart from `config.yaml`: not the 0.3.0 add-on's files, not
  its seat's token, not ddev's own generated files. The README's "Start it
  in a ddev project" is then followed from its first line, which is how a
  new project meets it.
- **The run's droost levers: `mode: agentic`, `lead: human-led`,
  `preset: low`.** Agentic walks plan, code and test without stopping.
  Human-led holds the last phase for a person, so the run asks one question
  that only a click on the Questions page may answer: the cockpit's central
  claim, seen once. Low runs the static checks and no test suite, so the run
  is short. Turned down: `interactive` (four holds: three more clicks along
  the same path) and the original's own `custom` level (a long run whose
  length says nothing more about the cockpit; it is a follow-up).
- **The project's own first words are set before the run**, on its page
  (the text is in Approach). They name droost's command and `--ticket`, so
  the run is tied to the ticket, and they differ from the cockpit's own, so
  what the session was told can be told apart. Turned down: the cockpit's
  default words, which name no command.
- **The ticket the live agent is given: "Tell search engines not to index
  this site".** One small module that adds a response header. It is real for
  a development site, has no markup (the site's house rules are about
  markup and pages), and is checked by fetching a page. Its text is in
  Approach.
- **The supervisor is started without `--ticket` and without `--once`.**
  Without `--ticket` the queue chooses, which is what is to be seen; the run
  project's queue holds that one ready ticket and no other. `--once` closes
  the session when the agent's first turn ends, so a turn that ends early
  would end the run half done; without it the session can be sent on from
  its page.
- **The README's steps are followed as written first.** A step that fails
  is a fault, written down before any way round it is taken. Following the
  steps is how the next person will meet them.
- **Every fault is a ticket; few are fixed here.** A fault in this
  repository is fixed within this run only when it stops the live run, there
  is no way round it, the fix is small (one part, a few dozen lines) and it
  comes with a test in that part's suite. Everything else is filed and left.
  A fault in droost or in the run project is filed here as a ticket that
  says where it belongs.
- **The evidence is one document, `docs/live-run.md`.** It is not named for
  a month: a later live run adds a section. It holds short excerpts, never a
  token or a password.
- **The run project is left as the run ended, and removed on the owner's
  word.** It stays started, with the ticket in review and its diff on its
  page, for the owner to look at. The builder does not delete it: the
  document gives the commands that remove all of it (Approach), for after
  the owner has looked.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Has a ticket been taken through droost's phases under the supervisor? | Not to its end. Three attempts on 2026-12-15 reached droost's code phase and stopped; what stopped them is in `docs/live-run.md` and TICKET-34 to TICKET-45, and TICKET-35, TICKET-36 and TICKET-37 are fixed since. This is the fourth attempt, by the owner's word of 2026-12-15. | `docs/live-run.md::Attempts and what they cost`, `workflow/tickets/closed/TICKET-35-the-supervisor-ends-a-session-only-when-the-cockpit-itself-s.md` |
| How does the supervisor sign Claude Code in? | It finds the `claude` command on the PATH and gives its path to the Agent SDK. It handles no key: the session is whoever is signed in to `claude` on that machine. | `droost-cockpit/supervisor/bin/supervisor.mjs::command -v ${name}`, `droost-cockpit/supervisor/lib/claude.mjs::pathToClaudeCodeExecutable: s.claudePath` |
| What may the session do unattended, and whose settings does it load? | Three modes, none of which skips permissions; `auto` unless told. It loads the person's own settings, the project's and the local ones. | `droost-cockpit/supervisor/lib/session.mjs::export const MODES = ['default', 'acceptEdits', 'auto']`, `droost-cockpit/supervisor/lib/claude.mjs::settingSources: ['user', 'project', 'local']` |
| What does `--max-cost` do? | The smaller of it and the project's limit; a session that reaches it is paused, and handed back it may cost the same again. | `droost-cockpit/supervisor/lib/dispatch.mjs::export function budget`, `droost-cockpit/supervisor/lib/claude.mjs::paused for a person to decide` |
| What does `--once` do to a session? | It closes the session when the first turn ends. | `droost-cockpit/supervisor/lib/session.mjs::if (this.once) {` |
| What must the checkout be before a ticket is taken? | A git checkout with no uncommitted change to a tracked file. None of the three candidate projects is a git checkout. | `droost-cockpit/supervisor/lib/dispatch.mjs::is not a git checkout` |
| Where do the first words come from, and are the words a session was given kept where a person can read them? | The queue fills in the project's words, or the cockpit's. The supervisor puts them into the session and makes no event of them, so no page shows them: they are read from the session's own transcript. | `droost-cockpit/src/Domain/Queue.php::function firstPromptFor`, `droost-cockpit/supervisor/bin/supervisor.mjs::prompt: firstWords({ own: options.prompt, given: given.first_prompt, ticket })`, `droost-cockpit/supervisor/lib/session.mjs::this.push(firstPrompt)` |
| Where does droost find the cockpit? | In two variables the add-on sets in the web container. The supervisor hosts the session on the host and passes it neither, so droost run on the host by the agent may not reach the cockpit. To be seen live. | `docker-compose.droost-cockpit.yaml::DROOST_COCKPIT_URL=http://droost-cockpit:8787`, `commands/host/cockpit-supervisor::--token-file="${DDEV_APPROOT}/.ddev/droost-cockpit/seat.env"` |
| How does a person's answer reach the agent's question? | The supervisor returns it as the result of the agent's own AskUserQuestion, which is where droost takes a human's answer from. An agent's seat may not answer. | `droost-cockpit/supervisor/lib/claude.mjs::return { behavior: 'allow', updatedInput: { ...input, answers } };`, `docs/design.md::droost already takes a`, `docs/supervisor-api.md::An agent's seat never may` |
| What does the Questions page list? | A session's requests and a run's questions, as two lists. A hold may show in both. | `droost-cockpit/templates/question/index.html.twig::for r in requests`, `droost-cockpit/templates/question/index.html.twig::for q in open` |
| How do run events become a run's phase and gates, and the ticket's moves? | Each event is read as it is taken in; the run's page lists every event with its whole record; the run's completion moves the ticket to review. Each event keeps the time it was taken in. | `droost-cockpit/src/Domain/Runs.php::case 'phase.attempted':`, `droost-cockpit/templates/run/show.html.twig::the whole record`, `droost-cockpit/src/Domain/Runs.php::moveByRun($project->id, $ticket, 'review'`, `droost-cockpit/src/Entity/RunEvent.php::receivedAt` |
| What diff does the supervisor send? | `git diff HEAD` when a turn ends (since TICKET-11, `git diff <base>` of the ticket's branch in a worktree). Since TICKET-36 a new file git does not know of is in it, after the changes to tracked files. | `droost-cockpit/supervisor/lib/session.mjs::const base = this.worktree ? this.worktree.base : 'HEAD';`, `droost-cockpit/supervisor/lib/session.mjs::'diff', '--no-color', '--no-ext-diff', base, '--'`, `README.md::work added that git does not know of, as a new file after the changes to` |
| What does installing the add-on again keep? | The database, the seat's token, the extensions, and the supervisor's installed packages, which are installed only when missing. It refuses beside the Drupal cockpit's add-on. | `install.yaml::supervisor/bin supervisor/lib`, `commands/host/cockpit-supervisor::node_modules/@anthropic-ai/claude-agent-sdk`, `install.yaml::.ddev/docker-compose.cockpit.yaml` |
| How is a sign-in made without a terminal? | `cockpit user:add` takes `--password` and `--admin`. | `droost-cockpit/src/Command/UserAddCommand.php::Their password; asked for, hidden, when left out.` |
| Can a test prove any of this? | The supervisor's tests put a stand-in in the SDK's place; no suite starts Claude Code. A criterion seen live is recorded as manual with its reason. | `droost-cockpit/supervisor/test/session.test.mjs::fakeQuery`, `workflow/lib/checks.mjs::manual needs its reason` |
| Is there a written record of a live run? | Yes, of the three attempts of 2026-12-15; this attempt adds to it. | `docs/live-run.md` |
| Does a change under `docs/` start a suite? | Yes, PHPUnit. | `workflow/workflow.config.mjs::when: [...APP, 'docs/']` |

## Acceptance criteria

Each is seen in one live run, by the builder, and its evidence is in
`docs/live-run.md`.

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | In the live run, a supervisor started in the run project's folder while that folder is not fit to start in (it is not a git checkout, or a tracked file has uncommitted changes) takes no ticket though one is ready: its output says why, the Agents page shows the project's agent seat as blocked with the same reason, and the ticket is still ready and held by no seat. | manual — a live run, seen on 2026-12-15 in attempt 4 (a tracked file with an uncommitted change; the folder that was not a git checkout was seen before attempt 1): `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", "AC-1: a folder not fit to start in takes no ticket" |
| AC-2 | In the live run, a ticket that a person moved to ready and that no seat holds is given by the queue to the supervisor in the project's agent seat: the supervisor's output has a line that names the ticket as it opens a session, the cockpit's database has one session for that ticket in that seat, and the ticket is then held by that seat. | manual — a live run, seen on 2026-12-15 in attempt 4, session 4: `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", "What was seen, criterion by criterion", AC-2 |
| AC-3 | The first message of that session is the project's own first words, as set on the project's page before the run, with the ticket's id, title and text in the places of `{ticket}`, `{title}` and `{body}`: read from the transcript Claude Code keeps for the session id the cockpit shows. | manual — a live run, seen on 2026-12-15 in attempt 4, byte for byte from session 4's transcript: `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", AC-3 |
| AC-4 | The ticket moves to in_progress when droost's run starts and to review when it completes, each by the run's event: the ticket's log in the cockpit gives the run as the reason for both moves, no person moved it to either state, and the ticket is not done. | manual — a live run, seen on 2026-12-15 in attempt 4, both moves by `run-46d93e1eccae`'s events (and a wrong "reset before it completed" note after them, TICKET-56): `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", AC-4 |
| AC-5 | Every event droost wrote for the run is in the cockpit, as it happened: when the run has ended the cockpit holds as many events for the run as droost's own log of it, droost reports none waiting to be relayed, and each was taken in less than 60 seconds after the time the event itself carries. | manual — a live run, seen on 2026-12-15 in attempt 4, 33 of 33 events, none pending, each within a second: `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", AC-5 |
| AC-6 | The run's page in the cockpit shows each phase and each gate: fetched when the run has ended, it holds an event for every phase droost's own report of the run names and names every gate of that report with the verdict droost gave it; fetched at least once while the run is under way, it names the phase droost's own status names at that moment. | manual — a live run, seen on 2026-12-15 in attempt 4, the phase under way twice and every phase and gate after the run, against droost's archived record: `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", AC-6 |
| AC-7 | A question the live agent asks with AskUserQuestion appears on the Questions page with the agent's words and option labels unchanged, and the session shows as waiting; the answer a person gives on that page is the answer the agent's question gets: the session's transcript holds it as the result of that question, and the cockpit's record of the request says who answered and when the supervisor took the answer. | manual — a live run, seen on 2026-12-15 in attempt 4 for three questions (page, transcript and `session_requests`): `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", AC-7 |
| AC-8 | The hold droost puts on a human-led run at its last phase is released by that click and by nothing typed in a terminal: the run's events in the cockpit show the hold asked, then answered with the option chosen on the page, then the run completed. | manual — a live run, seen on 2026-12-15 in attempt 4: `question.asked`, `question.answered` "Finish the run", `run.completed`, droost's record `via: question`: `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", AC-8 |
| AC-9 | The ticket's page in the cockpit shows the diff of the work: every file the run added or changed in the checkout the session worked in is named in it. | manual — a live run, seen on 2026-12-15 in attempt 4, the Diff tab names the three new files git shows (files git ignores are written there too): `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", AC-9 |
| AC-10 | Nothing in the run went round the person: every request the session raised was answered by a person or from the record and none by an agent's seat, the session's record says it ran in a mode that asks (`auto`, `default` or `acceptEdits`), and the session cost no more than the supervisor was told it may without being paused for a person. | manual — a live run, seen on 2026-12-15 in attempt 4, session 4: `docs/live-run.md`, "2026-12-15, attempt 4: the same copy, after TICKET-35, 36 and 37", AC-10 |
| AC-11 | Everything that went wrong on the way (in the install, the setup, the queue, the supervisor, the session, the relay, the pages, or the README's own steps) is written in `docs/live-run.md` and filed as a ticket in this repository's backlog, and the document names each ticket's id; a criterion above that was not seen is written there as not seen, with the fault that stopped it. | manual — seen on 2026-12-15: `docs/live-run.md`, "What went wrong" of attempts 1 to 3 (TICKET-34 to TICKET-45) and of attempt 4 (TICKET-56 to TICKET-61) |

## Test plan

No suite can prove AC-1 to AC-11: each needs a live Claude Code session, a
ddev project and droost, and the suites start none of them. At test each is
`manual — a live run, seen once on <date>: <the heading in docs/live-run.md
that holds the evidence>`, or `manual — not seen: <the fault>, <its ticket>`.

Where the run fixes a fault in this repository, the fix comes with a test in
that part's suite, and `tests_changed` holds it to that:

- the supervisor: `droost-cockpit/supervisor/test/`, Node's runner, with the
  stand-in for the SDK that `session.test.mjs` already uses;
- the cockpit: `droost-cockpit/tests/`, PHPUnit over the real database.

`docs/` changes, so PHPUnit runs at test and at document whether or not code
changed.

By hand, in the live run, each written into `docs/live-run.md` with the
command or the page and the lines that show it:

- the supervisor's output, kept in a file from its first line to its last;
- the cockpit's database, read with
  `docker exec ddev-<project>-droost-cockpit-db mysql -ucockpit -pcockpit cockpit -e '…'`:
  `agent_sessions`, `session_requests`, `events` (with `received_at`),
  `runs`, `tickets`, `ticket_log`, `ticket_diffs`;
- the pages, fetched signed in: Queue, Agents, the session, Questions, the
  run, the ticket and its Diff tab;
- the session's transcript under `~/.claude/projects/`, for its first
  message and for the result of the question;
- droost's own `workflow:status` and `workflow:report` in the run project,
  and `git status` there.

## Documentation

- `docs/live-run.md`: new. What was run (the versions of the cockpit, the supervisor, droost and Claude Code; the project; the levers; the ticket; the supervisor's flags), what was seen for each criterion with the lines that show it, what went wrong with each fault's ticket id, what it cost and how long it took, that the original was not written to, how the run project is removed, and how to run it again.
- `README.md`: the line on a whole droost run in "What is not built" says what has now been seen and what has not, and points to the record; the steps in "Start it in a ddev project" and "Host an agent's session: the supervisor" are corrected wherever the run found one wrong or missing.

## Approach

Nothing is relied on from an earlier ticket. The run uses the cockpit as it
stands when this is built, so: the sign-in made for the run is an admin
(TICKET-3 lets a person into their own projects only); a fault is filed the
way `workflow/README.md` then says (`workflow/bin/workflow ticket new
"<title>"` today); if the supervisor by then works in a worktree per ticket
(TICKET-11), "the checkout" below is that worktree. The version is not
raised and the levers are not touched. The live run is the code phase's
work; `docs/live-run.md` is written as things are seen, not afterwards.

**What is there** (read 2026-12-14, nothing started). On the host: Node 26,
PHP 8.4, ddev 1.25.1, `claude` 2.1.347 at `~/.local/bin`, no
`ANTHROPIC_API_KEY`. The owner's `~/.claude/settings.json` sets the model
`fable` and has hooks of its own. The original, `droost-cms-latest` (ddev,
paused): Drupal CMS 2.2.10, droost/workflow 1.3.2 in `tools/droost`,
`droost/droost.yml` at `preset: custom`, `mode: agentic`, no `lead:`, with
the `work_item` block for this cockpit; no `.git`; no custom module or
theme. Its `.ddev/config.yaml` has no `name:`. It is 835 MB, of which 411 MB
is `.ddev/droost-cockpit` (this add-on at 0.3.0), which is not copied. Its
`.claude/settings.json` runs droost's guard with the host's `php`, on
AskUserQuestion among others. No folder, ddev project or docker volume
named `droost-live-run` exists.

**The rule for the original.** Every command below is run in the copy,
apart from the `rsync` and the two reads in step 1, which read the original.
No `ddev` command is run in the original's folder or names it.

**The procedure**, each step's output kept:

1. Make the copy. Note the time first; it is used in step 11.

   ```bash
   src=~/Projects/contrib/droost/droost-cms-latest
   dst=~/Projects/contrib/droost/droost-live-run
   test ! -e "$dst"        # stop if the folder is already there
   rsync -a \
     --exclude='/.ddev/' \
     --exclude='/droost/droost-workflow/' \
     --exclude='/droost/droost.yml.before-cockpit' \
     --exclude='/web/sites/default/files/' \
     --exclude='/web/sites/default/settings.php' \
     --exclude='/web/sites/default/settings.ddev.php' \
     --exclude='.DS_Store' \
     "$src/" "$dst/"
   mkdir -p "$dst/.ddev" "$dst/droost/droost-workflow"
   { echo 'name: droost-live-run'; cat "$src/.ddev/config.yaml"; } > "$dst/.ddev/config.yaml"
   cp -p "$src/droost/droost-workflow/pack.lock" "$dst/droost/droost-workflow/pack.lock"
   ```

   Copied: everything else, `vendor/`, `web/core`, the contributed modules
   and themes, `recipes/` and `tools/droost/vendor/` included, about 420 MB.
   Not copied: `.ddev/` apart from `config.yaml` (the 0.3.0 add-on, its
   seat's token, ddev's generated files, its snapshots); droost's state
   folder apart from `pack.lock` (the record of the skills droost installed,
   which the copied `.claude/` matches), so no run state and no code index
   come across; the site's uploaded files and its two settings files, which
   ddev and the installer write afresh.
2. Bring the site up, in the copy, as `droost_cms`'s README has it (the
   packages are already there):

   ```bash
   cd ~/Projects/contrib/droost/droost-live-run
   ddev start      # `ddev describe` must name droost-live-run
   ddev drush site:install minimal -y
   ddev drush recipe ../recipes/droost_cms
   recipes/droost_cms/scripts/assert-recipe-applied.sh .   # must print RECIPE APPLIED CLEAN
   ddev drush en droost_build droost_dev -y
   php tools/droost/vendor/bin/droost code:index
   ```

   If the install fails, try once more from `ddev delete -Oy
   droost-live-run` and step 2. If it fails again, stop and bring it to the
   owner: the original is not started to get its database. If only the
   `drush en` line fails, write it down and go on; the ticket does not need
   those two modules.
3. Install the cockpit by the README's steps as written:
   `ddev add-on get ~/Projects/contrib/droost/droost-cockpit`,
   `ddev restart`, `ddev cockpit setup`, `ddev restart`. The cockpit is at
   `https://droost-live-run.ddev.site:8787`. Add the sign-in:
   `ddev cockpit user:add live-run --admin --password=…`.
4. In the copy's `droost/droost.yml` set `lead: human-led` and
   `preset: low`, and take out the explicit `enforcement`, `gates`,
   `seekers` and `max_gate_retries` so the level decides them; keep
   `mode: agentic`, `require_run`, `rules` and `work_item`.
   `tools/droost/vendor/bin/droost workflow:status` must show the levers
   resolve.
5. On the cockpit's pages: set the project's first words (below); file the
   ticket (below); move it to ready. It is the only ticket there. The Queue
   page's line must name it as what starts next.
6. AC-1: start the supervisor once before the folder is a git checkout
   (`ddev cockpit-supervisor --once`), and read its output, the Agents page
   and the ticket.
7. `git init`, `git add -A`, one commit, in the copy. Its hash is the
   baseline. The copy's `.gitignore` came with it and leaves out `vendor/`,
   core, the contributed code and `recipes/`.
8. Start the supervisor in the background, its output to a file:
   `ddev cockpit-supervisor --model=sonnet --max-cost=10 --idle-minutes=10 --preflight='ddev drush status'`.
   Start it from a shell that carries none of the builder's own Claude Code
   variables (`env` shows them; unset each for that command), so the session
   it hosts is the person's own and not a child of the builder's.
9. Watch: a loop that every 15 seconds writes the time, the run's phase
   from `runs` and from `droost workflow:status`, and the session's status
   and cost. Fetch the run's page at least once in a phase before the last.
   Look at the Questions page whenever the session is `waiting`, and answer
   by the rules in Questions. A browser (Playwright) is the plain way to
   click; a page is fetched with curl after signing in at `/login`
   (`_username`, `_password`, `_csrf_token` from the form).
10. When the ticket is in review: gather the evidence for AC-2 to AC-10,
    press Stop on the session's page, then end the supervisor with one
    SIGINT.
11. File a ticket for each fault and the three follow-ups; write
    `docs/live-run.md` and the README's lines. Show the original was not
    written to: `find ~/Projects/contrib/droost/droost-cms-latest -newermt '<the time noted in step 1>'`
    prints nothing, and `ddev list` shows it as it was. Leave the copy
    started.

**Removing the run project**, on the owner's word after he has looked. The
builder writes these into `docs/live-run.md` and does not run them:

```bash
ddev delete --omit-snapshot --yes droost-live-run   # its containers and its site's database
docker volume rm droost-cockpit-db-droost-live-run droost-cockpit-state-droost-live-run   # each only if `docker volume ls` still shows it
docker image rm droost-cockpit-droost-live-run:local   # only if `docker image ls` still shows it
rm -rf ~/Projects/contrib/droost/droost-live-run
```

The supervisor is stopped first. The session's transcript stays under
`~/.claude/projects/`, in the folder named for the copy's path: it is the
owner's to keep or delete.

**What the copy changes in what can be seen.** Every criterion can be seen
in the copy as it is worded. AC-1 is seen at step 6, since the copy is not a
git checkout until step 7. AC-3's transcript is in the folder under
`~/.claude/projects/` named for the copy's path. Three things the original
would have shown are not seen, and none is a criterion: a 0.3.0 cockpit's
database brought forward, and the two lines marked *not seen in the copy*
below. They are the third follow-up ticket.

**The first words** to set on the project's page:

```
Work on ticket {ticket}: {title}

{body}

This project builds through droost. Read AGENTS.md first. Open the run tied
to this ticket with `tools/droost/vendor/bin/droost workflow:run
--ticket={ticket}`, then follow the workflow-start and workflow-continue
skills through plan, code, test and complete. When you need a decision from
a person, ask with AskUserQuestion.
```

**The ticket** to file there, type `task`:

```
Title: Tell search engines not to index this site

This is a development site. Every page it sends should carry the response
header `X-Robots-Tag: noindex, nofollow`, so that a crawler that finds it
does not list it.

Done when:
- A request for the front page, and one for /user/login, is each answered
  with the header X-Robots-Tag: noindex, nofollow.
- It is done by one small custom module under web/modules/custom/, enabled
  on the site: an event subscriber on the response. No theme, no template.
- The module passes phpcs (Drupal, DrupalPractice) and phpstan.

Nothing else changes: no settings page, no permission, no configuration.
```

**Seen in the code before the run; each is confirmed or struck live:**

- droost's two variables are set in the web container only, and the session
  runs on the host. If `droost workflow:run --ticket=…` cannot reach the
  cockpit, write it down, then go on by exporting `DROOST_COCKPIT_URL`
  (`http://droost-live-run.ddev.site:8786`) and `DROOST_COCKPIT_TOKEN` (from
  `.ddev/droost-cockpit/seat.env`) in the shell that starts the supervisor.
  A fix belongs in `commands/host/cockpit-supervisor`.
- The module's files are new. `git diff HEAD` leaves out a file git does
  not know of, so AC-9 may fail unless the agent or droost ran `git add`.
- No page shows what a session was first told (AC-3 reads the transcript).
- `--help` says of `--ticket` "it has to be handed to the seat"; the queue
  gives a ready ticket nobody holds.
- The hold may show twice on the Questions page, as the run's question and
  as the session's request. Answer the session's request; write down what
  becomes of the other and what "Reached the run" says of it.
- The session loads the owner's own hooks and connectors. A request to use
  one is denied and written down.
- The copy's droost is 1.3.2, as the original's; droost/workflow beside
  this repository is at 1.5.0. Write down which one ran.
- *Not seen in the copy:* installing the add-on again keeps the
  supervisor's old packages. Written in the document as read in the code and
  not confirmed.
- *Not seen in the copy:* the add-on's own files under `.ddev/` count as
  uncommitted changes in a project already under git, until they are
  committed. Written in the document the same way.

**When to stop.** Three attempts at the live run at most; one hand-back of
a session paused over its cost at most. A new attempt begins from the
baseline (`git reset --hard`, `git clean -fd web/modules/custom`,
`droost workflow:reset --force`, the ticket back to ready on its page). Then
write down what was seen and end the run as Summary says.

## Realized

**Why.** Three attempts on 2026-12-15 stopped at droost's code phase, each on
a different fault (`docs/live-run.md`, the first section). The owner allowed
a fourth, in the same throwaway copy, once TICKET-35, TICKET-36 and TICKET-37
were done. In it the run project's TICKET-1 went through droost's plan, code,
test and complete to review under the supervisor, answered on the Questions
page as `live-run`, for $0.49 ($1.56 over all four attempts). All eleven
criteria were seen. What the diff does not show:

- droost's test phase did not pass. At `low` droost requires a Playwright
  browser spec and the copy has no Playwright setup; the agent asked, and
  `live-run` declined adding Playwright (the ticket asks for one module,
  and Playwright's browsers install outside the project) and declined a
  waiver (a terminal's, not the builder's). droost then applied its own
  rule: with its two loops spent it recorded test as deferred, filed a
  follow-up in the cockpit, and went on to complete (TICKET-61). The
  spec's Decision that `low` runs no test suite was wrong in that.
- droost's last hold was released by the click: droost's guard wrote the
  answer from AskUserQuestion's result, and droost's record of the hold
  says `via: question`.
- The fixes held live: the agent ran `ddev start` again and the supervisor
  went on through ddev's 502 (TICKET-35); the diff named the module's three
  new, untracked files (TICKET-36); the run's page named only playwright as
  failing (TICKET-37).

Decided here and not in the spec: the copy's cockpit was brought up to
`e3d002e` by `ddev add-on get` and `ddev restart`, and the add-on's files
under `.ddev/` committed as the attempt's baseline, `e44ac3d`; AC-1 was seen
with a tracked file's uncommitted change, the copy being a git checkout
already; the ticket was let go on its page before the attempt, since moving
it back to ready kept its holder; the agent was allowed to abandon the empty
run its own command opened after the run completed; AC-6 was checked against
droost's archived record, `droost workflow:report` printing nothing once the
run was archived. Files the agent's config export and `ddev start` wrote
under paths git ignores are not in the diff; that is written under AC-9 for
the owner to judge.

**What.** `docs/live-run.md`: a section for attempt 4 (how the copy was
brought up to date, AC-1, the attempt and its cost, the answers given and
why, each criterion with the lines that show it, what went wrong, the
original's check, the run project as left, how to run it again).
`README.md`: the line on a droost run in "What is not built" says what has
now been seen and what has not, and "Start it in a ddev project" says what
installing again does in a project that keeps `.ddev/` in git. Tickets
TICKET-56 to TICKET-61 for the faults this attempt found. No code changed.

**How to check it.** Read `docs/live-run.md`, "2026-12-15, attempt 4". The
run project is still started: `https://droost-live-run.ddev.site:8787` (sign
in as `live-run`; the password is with the builder's scratch files, not in
this repository) shows TICKET-1 in review with its diff, and the run
`run-46d93e1eccae` completed. `docker exec
ddev-droost-live-run-droost-cockpit-db mysql -ucockpit -pcockpit cockpit -e
'select seq,type,received_at from events where seq between 50 and 54'`
gives the hold asked, answered and the run completed. The transcript is
`~/.claude/projects/-Users-you-Projects-contrib-droost-droost-live-run/048f9a14-8cf3-4b61-b847-05f5758b1b8d.jsonl`.
`find ~/Projects/contrib/droost/droost-cms-latest -newermt
'2026-12-15 00:19:07'` prints nothing.
