# TICKET-75: A session's cost limit is a setting of the agent's seat, with no limit unless one is set

## Summary

The owner said on 2026-12-17: "we shouldnt concern ourselves with amount of
tokens a run can use. But we should leave that as an agent settings". So
what one session may cost becomes a setting of the agent's seat, empty
until someone sets it, and empty means no limit.

**The setting.** An agent's seat gets "One session may cost", an amount of
US dollars or nothing. An admin reads and changes it on the seat's page,
where the agent its supervisor starts is already chosen, and the operator
with a new command, `cockpit seat:limit <seat> <dollars|none>`, held to the
same rule. It is read through `seat_list` and `cockpit seat:list` too. No
MCP tool sets it: like the seat's agent, it is an admin's, and what an
admin alone does on a page is done by a command. A change holds from the
next session the queue opens for the seat; a session already open keeps
what it was opened with.

**How the supervisor learns it.** The queue's answer (`POST /queue/next`)
carries `session_budget_usd`, the seat's setting, and opens the session
with it. The supervisor pauses a session that has cost that much, in the
words used today, and a person who hands it back gives it the same amount
again, as today. With nothing set the supervisor has no limit and never
pauses a session for its cost.

**What becomes of the other two.** Both are removed, because the ticket
asks that a session of a seat with no limit is never paused for its cost,
and either one kept would pause it:

- `--max-cost` is no longer a flag. A supervisor started with it refuses
  to start and says where the limit is set now. It is refused and not
  ignored, so nobody believes a limit holds that does not.
- The project's limit on one session's cost goes: its field on the Queue
  page, `run_budget_usd` in `queue_get` and in the queue's answer, and the
  column, which a migration drops. `queue_limits` given `run_budget_usd`
  is refused with a line that names the seat's setting. A project's value
  is not carried to its seats: the ticket says the setting is empty until
  a person sets it.

**A Codex seat.** Its cost is not known in dollars, so a limit set on it
cannot hold. It may still be set (the seat's agent can change), and the
seat's page, the command and the session's events each say that it does
not hold, as the session's events say of the project's limit today.

Left out: the limits on what a day may cost, per project and over all
projects, which stay exactly as they are; a limit in tokens; carrying a
project's old value to its seats; a tool that sets the limit; and
`docs/live-run.md`, which is a record of runs made with `--max-cost` and
stays as it was written.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where does the supervisor take a limit today? | from its own `--max-cost` and the queue's `run_budget_usd`, the smaller of the two | `droost-cockpit/supervisor/bin/supervisor.mjs::budget(options['max-cost'] ? Number(options['max-cost']) : undefined, given.run_budget_usd)` |
| how are the two combined? | `budget(own, queues)` takes the smaller that is an amount | `droost-cockpit/supervisor/lib/dispatch.mjs::export function budget(own, queues)` |
| where is a session paused for its cost, and in what words? | when a turn ends at or over the limit | `droost-cockpit/supervisor/lib/claude.mjs::it was given: paused for a person to decide` |
| what does handing back a session over its cost do? | it may cost the same amount again | `droost-cockpit/supervisor/lib/session.mjs::this.maxCostUsd = this.costUsd + this.budgetStep` |
| what is said today when a limit cannot hold for Codex? | one line in the session's events, of the project's limit | `droost-cockpit/supervisor/lib/session.mjs::on one session's cost does not hold for a Codex session` |
| is `--max-cost` refused in a Codex seat today? | yes, as the supervisor starts | `droost-cockpit/supervisor/bin/supervisor.mjs::--max-cost is a limit in dollars it cannot keep` |
| where is the project's limit kept? | a column of the project | `droost-cockpit/src/Entity/Project.php::public ?float $runBudgetUsd = NULL` |
| where does the queue give it to the supervisor and the session? | in `next`, as it opens the session | `droost-cockpit/src/Domain/Queue.php::'run_budget_usd' => $project->runBudgetUsd` |
| where is it set? | `setLimits`, from the Queue page and `queue_limits` | `droost-cockpit/src/Controller/QueueController.php::'run_budget_usd' => self::amount(self::field($request, 'run_budget_usd'))` |
| what does a session keep of its limit? | `budgetUsd`, never for Codex | `droost-cockpit/src/Domain/Sessions.php::$session->budgetUsd = $session->agent === Seat::CODEX ? NULL : $budgetUsd` |
| what settings does a seat have today, and who changes them? | the agent its supervisor starts; an admin, or the operator | `droost-cockpit/src/Domain/Seats.php::only an admin chooses which agent a seat` |
| where is that set on the seat's page? | a form in "About it" | `droost-cockpit/templates/agent/show.html.twig::cockpit_agent_agent` |
| what command does the same? | `cockpit seat:agent` | `droost-cockpit/src/Command/SeatAgentCommand.php::cockpit:seat:agent` |
| what must a new action on a page declare? | a tool, a command, an exception or a ticket, and the test's inventory lists it | `droost-cockpit/tests/ActionsTest.php::'cockpit_agent_agent' =>` |
| does a seat have a limit on cost already? | no | `none: sessionBudgetUsd` |
| is there a `seat:limit` command already? | no | `none: seat:limit` |
| what do the documents say of it today? | the README's limits table and the supervisor's contract name the project's limit and `--max-cost` | `docs/supervisor-api.md::or its own` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A seat that nobody set a limit on has none: its page says "no limit" for what one session may cost, `seat_list` gives its `session_budget_usd` as null, and the queue's answer to it has `session_budget_usd` null and a session whose `budget_usd` is null | `droost-cockpit/tests/SeatLimitTest.php::testSeatHasNoLimitUntilOneIsSet` |
| AC-2 | An admin sets what one session may cost on an agent's seat's page; the page then shows the amount, the queue's next answer to that seat has it as `session_budget_usd` and opens the session with it as `budget_usd`, and saving the field empty, or 0, takes the limit away again | `droost-cockpit/tests/SeatLimitTest.php::testAdminSetsAndClearsTheLimitOnTheSeatsPage` |
| AC-3 | `cockpit seat:limit <seat> <dollars>` sets the limit and `cockpit seat:limit <seat> none` takes it away, each saying in one line what now holds, and `cockpit seat:list` shows each agent's seat's limit | `droost-cockpit/tests/SeatLimitTest.php::testCommandSetsAndClearsTheLimit` |
| AC-4 | A value that is not an amount of money ("five", a negative number, more than 100000) is refused on the page and by the command with one line that says what is allowed, and the setting is as it was; a manager's seat and a seat that is not there are refused; a person who is not an admin, and a seat, are refused by the rule and on the page | `droost-cockpit/tests/SeatLimitTest.php::testWhatIsNoAmountAndWhoMayNotAreRefused` |
| AC-5 | The project has no limit on one session's cost any more: the Queue page has no field for it, a project's limits in `queue_get` have no `run_budget_usd`, the queue's answer has none, the `projects` table has no `run_budget_usd` column, and `queue_limits` given `run_budget_usd` is refused with a line that says the limit is the seat's and names `cockpit seat:limit` | `droost-cockpit/tests/SeatLimitTest.php::testProjectHasNoLimitOnOneSessionsCost` |
| AC-6 | A supervisor started with `--max-cost` refuses to start, exits with an error and says in one line that the limit is the seat's and where it is set; its `--help` no longer offers the flag | `droost-cockpit/supervisor/test/dispatch.test.mjs::--max-cost is refused as the supervisor starts, in any seat, with where the limit is set now, and --help does not offer it` |
| AC-7 | The supervisor takes the limit from `session_budget_usd` in the queue's answer: a session that has cost that much is paused with the line "the work has cost $…, over the $… it was given: paused for a person to decide", and with none in the answer a session is not paused for its cost whatever it has cost | `droost-cockpit/supervisor/test/session.test.mjs::a session is paused at its seat\'s limit in the words used before, and with no limit it is never paused for its cost`, `droost-cockpit/supervisor/test/dispatch.test.mjs::a session may cost what its seat\'s setting says in the queue\'s answer, and with none there is no limit` |
| AC-8 | A seat that starts Codex and has a limit says the limit cannot hold: on its page, in what the command prints as it is set, and once in the session's events ("the seat's limit of $… on one session's cost does not hold for a Codex session: Codex reports tokens, not dollars, so its cost is not known"); the session is opened with no `budget_usd` | `droost-cockpit/tests/SeatLimitTest.php::testCodexSeatSaysItsLimitCannotHold`, `droost-cockpit/supervisor/test/codex.test.mjs::says once that the seat\'s limit on one session\'s cost does not hold` |
| AC-9 | What a day may cost is as it was: `queue_limits` and the Queue page still set a project's `day_budget_usd`, and the queue still gives no ticket once today's sessions have cost it | `droost-cockpit/tests/SeatLimitTest.php::testWhatDayMayCostIsAsItWas` |
| AC-10 | The page's new action declares the command that does the same: the route that sets a seat's limit is in the action check's inventory with `seat:limit`, and `cockpit actions` prints it | `droost-cockpit/tests/SeatLimitTest.php::testPagesActionNamesItsCommand`, `droost-cockpit/tests/ActionsTest.php::cockpit_agent_limit` |
| AC-11 | The README's section on limits and `docs/supervisor-api.md` say the limit on one session's cost is the seat's, name `session_budget_usd` and `seat:limit`, and say that `--max-cost` and the project's limit are gone; neither still describes `run_budget_usd` as something the cockpit answers | `droost-cockpit/tests/SeatLimitTest.php::testDocumentsSayTheLimitIsTheSeats` |

## Test plan

- `droost-cockpit/tests/SeatLimitTest.php` (new, PHPUnit): AC-1 to AC-5 and
  AC-8 to AC-11. The rule (`Seats::setSessionBudget`), the page's form in
  the browser, the command, `seat_list`, the queue's answer and the
  session it opens, the refusals, the Queue page without the field,
  `queue_limits` refusing `run_budget_usd`, the column gone, and what the
  documents say.
- `droost-cockpit/tests/ActionsTest.php`: the inventory gets the new route.
- `droost-cockpit/tests/QueueTest.php`, `QueuePagesTest.php`,
  `SeatAgentTest.php`, `MembersTest.php`: the places that set or read the
  project's `run_budget_usd` are brought to the seat's setting.
- `droost-cockpit/supervisor/test/dispatch.test.mjs`: AC-6 (the refusal as
  it starts, `--help`) and AC-7's reading of the queue's answer.
- `droost-cockpit/supervisor/test/session.test.mjs` and `codex.test.mjs`:
  AC-7 (paused at the limit; never without one) and AC-8's line.
- By hand, in a browser: nothing the tests cannot read. The seat's page is
  a form and a line of text.

## Documentation

- `README.md`: the limits section (the project's table loses "One session
  may cost"; the seat's setting, where it is set and what no setting
  means); the supervisor's section and the Codex section, where
  `--max-cost` is named; the Queue page's row in "The pages"; the list of
  what an admin does by a command
- `docs/supervisor-api.md`: `session_budget_usd` in the queue's answer in
  place of `run_budget_usd`, what the supervisor does with it, and that
  `--max-cost` is refused
- `docs/design.md`: why the limit is the seat's, why the other two were
  removed and not kept, and what was turned down

## Realized

**Why it is built this way.** The ticket leaves one thing to the plan: what
becomes of `--max-cost` and of the project's limit. Both are removed. Its
second criterion says a session of a seat with no limit is never paused for
its cost, and either of the two kept, in whichever order of precedence,
would pause one. Each is refused where it used to be given, with where the
limit is set now, and neither is taken and ignored: a limit somebody
believes in and that does not hold is worse than none. The setting is an
admin's, set on the seat's page or by a command and by no tool, because
that is how the seat's other setting (its agent) already is, and the
action check (TICKET-76) names the command beside the page's route.

**What was built, and where.**

- `Seat::$sessionBudgetUsd` (`seats.session_budget_usd`), NULL until set;
  `Project::$runBudgetUsd` and its column are gone. One migration,
  `Version20261218190000`, adds the one and drops the other; a project's
  value is not carried to its seats. It goes back the other way.
- `Seats::setSessionBudget()` is the rule: an admin or the operator, an
  agent's seat, a number of US dollars from 0 to 100000, where 0 and
  nothing are no limit. `Seats::budgetLine()` is the one line the page and
  the command both say, with the Codex sentence when the seat starts
  Codex.
- The seat's page (`templates/agent/show.html.twig`) shows "One session
  may cost" to everyone who sees the seat and gives an admin the form;
  `POST /agents/{name}/limit` (`AgentController::limit`) declares
  `#[Does(command: 'seat:limit')]`.
- `cockpit seat:limit <seat> <dollars|none>` (`SeatLimitCommand`);
  `cockpit seat:list`, `seat_list` and `GET /seat` show the setting.
- `Queue::next()` answers `session_budget_usd`, the seat's, and
  `Sessions::open()` opens the session with it (never for Codex).
  `Queue::setLimits()` refuses `run_budget_usd`, and `Mcp\Tools` refuses
  it as an argument of `queue_limits` with the same line, ahead of its
  list of what the tool takes. The Queue page has no field for it.
- The supervisor: `--max-cost` is refused as it starts, before the seat is
  asked for (`bin/supervisor.mjs`, `NO_MAX_COST` in `lib/dispatch.mjs`);
  `budget()` reads the one number the queue gave; the Codex line speaks of
  the seat's limit (`lib/session.mjs`). The words a session is paused with
  are untouched (`lib/claude.mjs`).
- The ddev command's usage line (`commands/host/cockpit-supervisor`) no
  longer offers `--max-cost`.

**How to check it.**

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter SeatLimitTest'`
  and `npm test --prefix droost-cockpit/supervisor`.
- In a cockpit, after `ddev cockpit migrate`: as an admin open an agent's
  seat under Agents, save "One session may cost" as 5, and read it back
  with `ddev cockpit seat:list`; `ddev cockpit seat:limit <seat> none`
  takes it away. `ddev cockpit-supervisor --max-cost=5` refuses to start.

**What a person should know.**

- The development database was not migrated in this run: the tests use
  their own. A cockpit serves errors from this code until its migration
  has run, and the workflow's relay to the development cockpit said so
  (503) from the code phase on; the run's events wait in `events.jsonl`.
- A project's limit on one session's cost, where one was set, is dropped
  by the migration and not copied anywhere.
- No test starts a real supervisor that is given a ticket: that the
  script hands `budget(given.session_budget_usd)` to the session is read
  from the script's text, and the pause itself is tested on the session.
- The version is not raised. The supervisor and the cockpit change
  together here: a supervisor from before reads `run_budget_usd`, finds
  none, and holds a session to no limit.
- `docs/live-run.md` still names `--max-cost=10`: it is the record of
  runs made with it.
