# The supervisor and the cockpit

A **supervisor** runs on the machine where an agent works. It hosts the
agent's session, with the agent its seat names: Claude Code, through the
Claude Agent SDK, or Codex, through Codex's own app-server (`codex
app-server`). It dials in to the cockpit: it never needs an inbound port, so
it works beside the cockpit or on another machine.

It sits in the project's agent seat and sends that seat's bearer token. Every
route here is under `/work-items/v1` and answers JSON; a refusal is
`{"error": "<one line>"}` with 400, 401, 403, 404 or 409.

What it is for: a question the agent asks its human, and a tool call that
needs a person's approval, are raised in the cockpit as **requests**. A
person answers on the cockpit's pages, and the supervisor gives the answer
back to the agent inside the session's own dialog. That is the path droost
already takes a human's answer from, so a hold in a run is released by a
click, and nothing an agent says is taken for the person's word.

## The seat

### GET /seat

Whose token this is: `{"seat": {"name": "site-agent", "role": "agent",
"project": "site", "agent": "codex", "session_budget_usd": null}}`. `agent` is which agent the seat's
supervisor starts, `claude-code` or `codex`; a seat nobody chose one for
says `claude-code`. An admin chooses it as the seat is made and changes it
on the seat's page, while the seat has no session open and no ticket in
progress; no seat and no MCP tool sets it. A supervisor reads it as it
starts, to know which command it needs.

`session_budget_usd` is what one session of the seat may cost in US
dollars, and `null`, which is no limit, until a person sets it: an admin on
the seat's page, or the operator with `cockpit seat:limit <seat>
<dollars|none>`. No seat and no MCP tool sets it. The supervisor reads it
from the queue's answer, below, with each ticket.

## The queue

### POST /queue/next

How a supervisor (or the runner) gets its work. The seat asks, and the
cockpit decides: the order a person arranged, the project's limits, and
whether a ticket is fit to start.

```json
{"ticket": "TICKET-12",
 "session": {"cwd": "/Users/me/Projects/site", "host": "studio.local",
             "model": "claude-opus-5-5", "permission_mode": "auto"}}
```

Both parts are optional. `ticket` asks for that one ticket only. `session`
has the cockpit open the session with the ticket, in the same step, so the
limit on how many are worked at once holds when two supervisors ask
together. Answers `200`:

```json
{"ticket": {"id": "TICKET-12", "title": "Add a news listing", …},
 "why": "",
 "session": {"id": 7, "status": "starting", …},
 "session_budget_usd": 5.0,
 "first_prompt": "Work on ticket TICKET-12: Add a news listing\n\n…",
 "agent": "claude-code"}
```

`agent` is the agent the seat's supervisor starts now, as in `GET /seat`,
and the session opened with the ticket runs it. The supervisor reads it
here for each ticket, so a change between tickets holds from the next one.

`first_prompt` is what the agent is told first: the project's own words
(set on its page, or with the `queue_limits` tool), or the cockpit's when
the project has none, with `{ticket}`, `{title}` and `{body}` filled in
from the ticket. It is never empty. A supervisor started with `--prompt`
uses its own words instead.

or, when there is nothing to start, `{"ticket": null, "why": "the queue is
held by Chad: nothing starts until it is released.", "session": null,
"session_budget_usd": null, "first_prompt": null, "agent": "claude-code"}`. `why` is one line a person can read; the supervisor
prints it and reports it as the seat's state.

The ticket given is the first **ready** one, in the queue's order, that the
seat holds or nobody holds, and that passes every readiness check; it is the
seat's from then on. No ticket is given when:

- the queue is held;
- the seat hosts an open session, or still holds a ticket in progress;
- as many tickets are being worked as the project allows at once;
- today's sessions have cost what a day may cost (UTC);
- as many tickets are being worked over all projects as the cockpit allows
  at once: "3 tickets are being worked over all projects, and the cockpit
  allows 3 at once.";
- today's sessions over all projects have cost what a day may cost over all
  projects: "today's sessions over all projects have cost $4.10 of the $4.00
  a day may cost over all projects: nothing new starts until tomorrow (UTC),
  or until an admin raises the limit.";
- no ready ticket passes its checks: it has no text, its spec is a draft, a
  ticket it waits on is not done, or an agent took it before and let go of it
  without a run and no manager has looked since.

`session_budget_usd` is what the seat's setting lets one session cost, as
in `GET /seat`, and the session is opened with it as its `budget_usd`. The
supervisor pauses a session that has cost that much for a person to decide
("the work has cost $2.40, over the $2.00 it was given: paused for a person
to decide"); handing it back gives it the same amount again. When it is
`null` there is no limit, and the supervisor never pauses a session for its
cost. It does not hold for a Codex session, whose cost is not known in
dollars: the supervisor says so once in the session's events ("the seat's
limit of $3.00 on one session's cost does not hold for a Codex session:
Codex reports tokens, not dollars, so its cost is not known"), and the
session's `budget_usd` is `null`.

Nothing else limits one session's cost. `run_budget_usd`, the project's
limit on one session's cost, is gone from this answer, from `queue_get` and
from the Queue page, and `queue_limits` given it is refused with where the
limit is set now. The supervisor has no limit of its own either: it
refuses to start when it is given `--max-cost`, and says the same. A
supervisor from before this, which reads `run_budget_usd`, finds none and
holds a session to no limit: the supervisor and the cockpit are one
version.

The reasons are looked at in that order, and `why` is the first that holds:
the seat's own, then the project's, then the cockpit's over all projects. An
admin sets the limits over all projects on the Projects page; no seat sets
them.

The cockpit decides one request at a time over all projects: a request made
while another is being decided, for a seat of any project, waits for it. Of
two seats that ask together with one place left, one is given a ticket and
the other is told the limit is reached.

Only an agent's seat bound to a project may ask (`403` otherwise).

## A session

One agent session: a seat working, usually on one ticket.

| Status | Meaning |
|---|---|
| `starting` | the supervisor is opening it |
| `running` | the agent is working a turn |
| `waiting` | blocked on a request: a question, or an approval |
| `idle` | the turn finished; the session is open for more |
| `paused` | released to a person to work in by hand (`break_glass` says how) |
| `done`, `stopped`, `error` | ended |

### POST /sessions

Opens one.

```json
{"ticket": "TICKET-12", "title": "TICKET-12 Add a news listing",
 "cwd": "/Users/me/Projects/site", "host": "studio.local",
 "model": "claude-opus-5-5", "permission_mode": "auto"}
```

`ticket` may be left out. Answers `201 {"session": {"id": 7, "status":
"starting", "agent": "claude-code", …}}`. The ticket has to be one the seat
holds. A supervisor that asked the queue with `session` has its session
already and does not call this.

A session keeps the agent its seat named when it was opened (`agent`, also
in `session_get`). A Codex session runs in `auto` or `default`:
`permission_mode: "acceptEdits"` is refused (`400`), as a `mode` command is,
and its `budget_usd` is `null`.

### POST /sessions/{id}/sync

The one call the supervisor repeats, every second or two while a session is
open: its heartbeat, what happened since the last call, and what the cockpit
has for it. Everything in the body is optional.

```json
{
  "status": "running",
  "session_id": "0f3c…",            // the agent session's own id, once known
  "model": "claude-opus-5-5",
  "permission_mode": "auto",
  "last_text": "Running the test gate.",
  "cost_usd": 1.42, "narrator_cost_usd": 0.01, "turns": 37,
  "break_glass": "cd /Users/me/Projects/site && claude --resume 0f3c…",
  "cwd": "/Users/me/Projects/site/.worktrees/TICKET-12",
  "events": [
    {"type": "tool", "at": "2026-11-23T02:10:00Z", "summary": "Bash droost workflow:run"},
    {"type": "tool_error", "at": "…", "summary": "Bash failed: …"},
    {"type": "text", "at": "…", "summary": "The pager test fails: 10 items, expected 12."}
  ],
  "journal": [
    {"kind": "problem", "at": "…", "plain": "The test gate failed on the pager. The agent is fixing the page size."}
  ],
  "report": {"headline": "Built and in review.", "markdown": "# Run report…"},
  "ack_commands": [3, 4],
  "ack_answers": [11]
}
```

- `events` are short lines for the page: `type` is one of `text`, `tool`,
  `tool_error`, `result`, `guard`, `message_in`, `mode`, `model`, `error`.
  A `summary` is at most 500 characters. **A tool call's input is not sent**,
  beyond the one line that names it. A Claude Code step is the tool's name
  and what it acts on (`Bash ddev drush cr`, `Edit web/footer.css`). A Codex
  command is `Shell <command>` and a Codex file change `Edit <paths>`, the
  files it touches; a command that failed is a `tool_error`, `Shell
  <command> failed: it ended <code>`, never its output. A Codex turn's
  `result` line ends with the tokens used so far.
- `cost_usd` is what the agent's work has cost. A Codex session sends none,
  and one sent for it is not kept: Codex reports tokens, not dollars, so a
  Codex session adds nothing to a day's cost. `narrator_cost_usd` is the
  journal's.
- `journal` entries are plain speech for a person, two or three sentences;
  `kind` is one of `progress`, `problem`, `workaround`, `decision`,
  `needs-you`, `done`.
- `report` is sent once, as the session ends.
- `cwd` is where the session works, at most 500 characters. The queue opens
  a session with the folder the supervisor asked from, before either knows
  the ticket; a supervisor that then works the ticket somewhere else (its
  worktree) sends the folder here, and the session's page, `session_get`
  and `GET /sessions` say that one from then on. A sync without `cwd`, or
  with an empty one, leaves it as it was.
- `ack_commands` and `ack_answers` name what the supervisor has taken, so the
  cockpit stops sending it.

It answers:

```json
{
  "session": {"id": 7, "status": "running"},
  "commands": [
    {"id": 5, "type": "message", "text": "Use the card component for each item."},
    {"id": 6, "type": "pause", "reason": "I want to look at the migration myself."}
  ],
  "answers": [
    {"request": 11, "kind": "question", "answers": ["Mobile only"],
     "by": "Chad", "by_person": true},
    {"request": 12, "kind": "approval", "decision": "deny",
     "message": "Not on the shared database.", "by": "Chad", "by_person": true}
  ]
}
```

- A command's `type` is `message` (`text`), `pause` (`reason`), `resume`
  (`text`, optional: what the person changed), `stop`, `mode` (`mode`:
  `default`, `acceptEdits` or `auto`; never one that skips permissions) or
  `model` (`model`). A command is sent again on every sync until it is named
  in `ack_commands`.
- An answer to a `question` carries one answer for each of its questions, in
  their order: an option's label, or the person's own words. An answer to an
  `approval` carries `decision` (`allow` or `deny`) and an optional
  `message`. An answer is sent again until named in `ack_answers`.
- A command carries `by`: who asked. `the cockpit` is the cockpit itself,
  which pauses a session it finds going round in a circle (below).
- An answer carries `by`, `by_person` and `from_record`. `from_record` is
  true when the cockpit answered from what a person put on record; nobody
  stepped in then.
- The session in the answer carries `stuck`: `null`, or `{"kind", "detail",
  "since"}`.
- A session a person stopped answers `409`, and the supervisor ends it. The
  supervisor ends a session only on the cockpit's own refusal: a `401`,
  `403`, `404` or `409` whose body is a JSON object with a string `error`.
  The same status with any other body (an empty one, a plain-text page, an
  HTML page), such as the `404` that ddev's router answers while the project
  restarts, is a sync that failed: what it carried is kept and sent again at
  the next sync, and the supervisor's log says once that a sync got that
  status from something other than the cockpit and that it will try again.
  Raising a request follows the same rule: only the cockpit's own refusal
  refuses it, and any other answer under `500` is raised again until the
  cockpit takes it.
- An event's `type` is one of `text`, `tool`, `tool_error`, `result`,
  `guard`, `message_in`, `mode`, `model`, `error`. `person` and `cockpit` are
  written by the cockpit and are dropped from a sync.

### POST /sessions/{id}/requests

Raises a request and puts the session in `waiting`.

A question, as the agent asked it (the words and the option labels unchanged:
droost matches a hold's answer word for word):

```json
{"kind": "question",
 "questions": [{"question": "Should the footer stop being fixed on mobile only, or everywhere?",
                "header": "Footer",
                "options": [{"label": "Mobile only", "description": "…"},
                            {"label": "Everywhere", "description": "…"}],
                "multiSelect": false}]}
```

An approval:

```json
{"kind": "approval", "tool": "Bash", "title": "Run a database update",
 "reason": "Not allowed by the project's settings.",
 "summary": "ddev drush updatedb -y"}
```

Answers `201 {"request": {"id": 11, "status": "open", …}}`. The answer comes
back in a later `sync`. A request is **withdrawn** when the session ends, or
is paused or stopped, before it is answered.

A question whose every part has an answer on record comes back `"status":
"answered", "from_record": true`: the session does not go to `waiting`, and
the answer is in the next `sync` like any other.

### GET /sessions?status=open

The seat's sessions that have not ended, so a supervisor that restarted can
pick its own up again (`"sessions": [{"id", "ticket", "status",
"session_id", "cwd", …}]`).

## Who may answer

A manager: a person signed in, on the cockpit's pages, or the person through
their desktop app (a manager's seat, with `request_answer`). The cockpit
keeps which of the two it was. An agent's seat never may: the answer goes
into the agent's session as the human's. `COCKPIT_PERSON_ONLY_ANSWERS=1`
leaves it to a person signed in alone.

## Answers on record

A person who answers a question may put the answer on record. From then on
the same question, asked in the same project, is answered by the cockpit,
and the session's events say so and who recorded it. A person who finds such
an answer wrong overrules it on the session's page: it comes off the record,
and the agent is sent the right one as a message.

The cockpit compares words; it never judges whether two questions mean the
same. Case and spacing aside, the question has to be the one on record, and
where the agent offers options the recorded answer has to be one of them.
Never answered from the record:

- a question the project's workflow has asked (it reaches the cockpit as a
  run's `question.asked` or `intake.asked` event): a hold, a sign-off and an
  approval of an operator step are a person's each time;
- a question that takes several answers;
- an approval.

A question whose words are near to one on record (small words and
punctuation aside, at least two words and three of every four the same) is
not answered by the cockpit. It comes to a person with the recorded answer
offered beside it, and the supervisor sees an open request and waits on it
as on any other. The request it raised carries `offers` (one for each
question, `null` where there is none); the supervisor need not read it. When
the person gives the offered answer, it arrives as their answer: `by` is the
person, `from_record` is `false`. `from_record` means what it meant: the
cockpit answered and nobody stepped in.

## What the cockpit notices

The cockpit looks at each open session as it syncs, and once a minute at the
ones that do not (`cockpit watch`, run by the container).

| `stuck.kind` | What was seen | What the cockpit does |
|---|---|---|
| `silent` | no sync for two minutes: the supervisor stopped, or lost the network | says so; the session keeps its place until it syncs again or a person stops it |
| `quiet` | in a turn, and no event for 20 minutes (`COCKPIT_QUIET_MINUTES`) | says so; a long command looks the same as one that hangs, so it is left to a person |
| `repeating` | one command (a `Bash` or a `Shell` step) five times in a row with no other step between, or one failure three times in a row with the same words | pauses the session, and says why |

Each is said once: on the session's page, the Queue page, the agent's health
and `session_list`, and as a `SessionStuck` event an extension can listen for
(docs/extending.md). A person's next command clears it, and the cockpit
looks for a circle only in what the agent does after that.

## What the supervisor does besides

These are its own business, and the cockpit only sees their results:

- It looks at its own checkout before it asks for work: a git checkout,
  with no uncommitted changes to tracked files (`--allow-dirty` to start
  anyway), and a command of the person's own that has to succeed
  (`--preflight='…'`). An unfit checkout is reported as the seat's state,
  `blocked`, with the reason, and the queue is not asked.
- It works one session at a time, and lets go of a ticket whose session
  started no run. The queue then keeps that ticket back until a manager has
  looked.
- **One supervisor for a checkout**, unless both use worktrees. One started
  without `--worktrees` holds the checkout from the first time it finds it
  fit until it exits, with the file `cockpit-supervisor.lock` in the
  checkout's git folder (its process id, host and seat). A second one
  started there without `--worktrees` reports `blocked`, with a reason that
  names the first one's seat and says to start both with `--worktrees`, and
  takes a ticket by itself once the first has stopped. A file left by a
  process of the same host that is gone is replaced. A supervisor started
  with `--worktrees` neither holds the checkout nor is held back by it.
- **A worktree for each ticket**, with `--worktrees`: the folder
  `.worktrees/<ticket id>` at the top of the checkout, on the branch
  `cockpit/<ticket id>`, which begins at the checkout's commit (kept in the
  checkout's git config as `branch.cockpit/<ticket id>.cockpit-base`).
  `.worktrees/` goes into the checkout's `.git/info/exclude`. Uncommitted
  changes in the checkout do not stop a ticket and are not in its worktree.
  The session runs in the worktree, in the same subfolder as `--dir` names
  in the checkout. A ticket given again goes on in the worktree it has, and
  a branch without a worktree gets one. The supervisor removes and merges
  nothing. A person's own `--worktree-setup='…'` runs in a new worktree
  before the session starts (with `COCKPIT_TICKET`, `COCKPIT_WORKTREE` and
  `COCKPIT_CHECKOUT`) until it has succeeded once for that worktree, for at
  most fifteen minutes. When the worktree cannot be made or set up, no agent
  starts: the session the queue opened is ended with `status: "error"` and
  an `error` event that says why, and the seat lets go of the ticket.
- A session in a worktree sends its folder as `cwd` in each sync, a
  `result` event that names the folder, the branch and the commit the branch
  began at, and a `break_glass` that changes into the worktree. It is told,
  besides its first words, that it works in that worktree, commits on its
  branch and leaves the checkout's own files and branch alone.
- It runs the session in the permission mode it was given (`auto` unless
  told otherwise), with the project's own settings and hooks loaded, so the
  project's gates and allow rules hold. Whatever those do not allow becomes
  an approval request.
- It refuses a gate run (`droost workflow:run`) when nothing changed since
  the last one, since it would fail the same way and spend a retry.
- **Pause** interrupts the turn and releases the session; `break_glass` is
  the command a person runs to work in it. **Resume** opens it again with
  what the person did in its context.
- It writes the journal with a small, cheap, tool-less model call that never
  touches the agent's session, and can be told not to. The call is made with
  the `claude` command; a Codex seat's supervisor without it writes the
  agent's own words instead.
- **A Codex seat.** It needs `codex` on the PATH, signed in: `codex
  --version` has to succeed, or it refuses to start, and it refuses
  `--mode=acceptEdits` there. It spawns `codex app-server`
  in the folder the session works in and starts a thread with
  `sandbox: "workspace-write"` and `approvalsReviewer: "user"`, whatever the
  person's Codex config says, the cockpit's `auto` as `approvalPolicy:
  "on-request"` and `default` as `"untrusted"`, its supervised note as
  `developerInstructions`, and a dynamic tool named `AskUserQuestion`, with
  Claude Code's input. The first words are the thread's first turn, and the
  session's `session_id` is the thread's id. A call of `AskUserQuestion` is
  raised as a `question` and answered as the tool's result; a command or a
  file change Codex asks to make is an `approval` (`tool`: `Shell` or
  `Edit`), answered `accept` or `decline` (the person's words follow in the
  turn) and `cancel` when withdrawn. Codex's own `request_user_input`, a
  permission-profile request and an MCP elicitation are declined at once,
  each with an `error` event. A `mode` or `model` command holds from the next
  turn. Pause interrupts the turn and ends the process, with `break_glass`
  `cd "<folder>" && codex resume <thread id>`; resume starts a new process
  that resumes the thread; stop interrupts the turn and ends the process.
  A Claude Code seat needs `claude` and does not need `codex`. When the
  queue gives a ticket whose agent's command was not found as the
  supervisor started, no agent starts: the session the queue opened ends
  with `status: "error"` and an `error` event that says why, and the seat
  lets go of the ticket.
- It sends the working tree's diff for the ticket (`PUT /items/{id}/diff`)
  when a turn ends: against `HEAD` in the checkout, and in a worktree against
  the commit the ticket's branch began at, so what the agent committed is in
  it with what it has not, and `base` names that commit. After the changes
  to tracked files come the files the work added that git does not track
  and does not ignore (`git ls-files --others --exclude-standard`, from the
  top of the checkout or the worktree), each read with
  `git diff --no-index -- /dev/null <file>` as a new file with its whole
  text, in git's order. A binary new file, and one over 256 KiB, is named
  with git's line for a binary file and none of its contents; a nested
  repository is left out; nothing is written to the index. Reading stops
  once the diff is past 1 MiB, and a diff past it is sent cut to one byte
  over, so the cockpit keeps the first 1 MiB and marks it cut.
- It sends the spec of the ticket's droost run (`PUT /items/{id}/spec`,
  `{"body", "run"}`) when a turn ends, after the diff. It reads droost's
  record of the run in the folder the session works in, and at the top of
  its checkout when that is another folder: `droost/droost-workflow/run.json`,
  or `.droost-workflow/run.json` as droost named the folder before. When the
  record names the session's ticket (`work_item.id`) and a spec file
  (`spec_path`, from the project's folder or whole), that file's text is
  sent with the run's id (`run_id`). When no run is open, it is the archived
  copy of the ticket's latest run, `history/<run>.spec.md` beside
  `history/<run>.json`, the latest by `started_at`. The cockpit keeps it
  under the ticket's key and answers `{"spec", "revision", "changed"}`; a
  text the cockpit took is not sent again until it changes. Nothing is
  sent, and the session goes on, when the folder has no droost record, when
  the open run is on another ticket or on none, when the path leads outside
  the folder or is a link, and when the file is empty, not UTF-8 text or
  over 1 MiB; a file over 1 MiB is said once, as an `error` event. A
  cockpit that refuses the spec, or does not answer, does not end the
  session: the spec is sent again when the next turn ends. Nothing in the
  folder is written, moved or deleted.
