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
"starting", …}}`. The ticket has to be one the seat holds.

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
- A session a person stopped answers `409`, and the supervisor ends it.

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

Answers `201 {"request": {"id": 11}}`. The answer comes back in a later
`sync`. A request is **withdrawn** when the session ends, or is paused or
stopped, before it is answered.

### GET /sessions?status=open

The seat's sessions that have not ended, so a supervisor that restarted can
pick its own up again (`"sessions": [{"id", "ticket", "status",
"session_id", "cwd", …}]`).

## Who may answer

A request is answered on the cockpit's pages by a person signed in. A
manager's seat (a desktop app) may not, unless the cockpit is told it may
(`COCKPIT_SEATS_MAY_ANSWER=1`): the answer goes into the agent's session as
the human's, so by default only a human gives it. An agent's seat never may.

## What the supervisor does besides

These are its own business, and the cockpit only sees their results:

- It takes the ready tickets handed to its seat, one session for a checkout
  at a time, and lets go of a ticket whose session started no run.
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
