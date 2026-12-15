# The supervisor and the cockpit

A **supervisor** runs on the machine where an agent works. It hosts the
agent's session (Claude Code, through the Claude Agent SDK), and it dials in
to the cockpit: it never needs an inbound port, so it works beside the
cockpit or on another machine.

It sits in the project's agent seat and sends that seat's bearer token. Every
route here is under `/work-items/v1` and answers JSON; a refusal is
`{"error": "<one line>"}` with 400, 401, 403, 404 or 409.

What it is for: a question the agent asks its human, and a tool call that
needs a person's approval, are raised in the cockpit as **requests**. A
person answers on the cockpit's pages, and the supervisor gives the answer
back to the agent inside the session's own dialog. That is the path droost
already takes a human's answer from, so a hold in a run is released by a
click, and nothing an agent says is taken for the person's word.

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
 "run_budget_usd": 5.0,
 "first_prompt": "Work on ticket TICKET-12: Add a news listing\n\n…"}
```

`first_prompt` is what the agent is told first: the project's own words
(set on its page, or with the `queue_limits` tool), or the cockpit's when
the project has none, with `{ticket}`, `{title}` and `{body}` filled in
from the ticket. It is never empty. A supervisor started with `--prompt`
uses its own words instead.

or, when there is nothing to start, `{"ticket": null, "why": "the queue is
held by Chad: nothing starts until it is released.", "session": null,
"run_budget_usd": null, "first_prompt": null}`. `why` is one line a person can read; the supervisor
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

`run_budget_usd` is what the project lets one session cost. The supervisor
pauses a session that reaches it (or its own `--max-cost`, whichever is
less) for a person to decide; handing it back gives it the same amount again.

The reasons are looked at in that order, and `why` is the first that holds:
the seat's own, then the project's, then the cockpit's over all projects. An
admin sets the limits over all projects on the Dashboard; no seat sets them.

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
"starting", …}}`. The ticket has to be one the seat holds. A supervisor that
asked the queue with `session` has its session already and does not call
this.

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
  beyond the one line that names it.
- `journal` entries are plain speech for a person, two or three sentences;
  `kind` is one of `progress`, `problem`, `workaround`, `decision`,
  `needs-you`, `done`.
- `report` is sent once, as the session ends.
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
- A session a person stopped answers `409`, and the supervisor ends it.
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
| `repeating` | one Bash command five times in a row with no other step between, or one failure three times in a row with the same words | pauses the session, and says why |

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
- It works one session for a checkout at a time, and lets go of a ticket
  whose session started no run. The queue then keeps that ticket back until
  a manager has looked.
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
  touches the agent's session, and can be told not to.
- It sends the working tree's diff for the ticket (`PUT /items/{id}/diff`)
  when a turn ends.
