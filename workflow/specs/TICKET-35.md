# TICKET-35: The supervisor ends a session only when the cockpit itself says it is gone, not on a 404 from ddev's router while the project restarts

## Summary

The supervisor stops a session on any 401, 403, 404 or 409 that a sync
gets, whoever sent it. In attempt 3 of the live run (`docs/live-run.md`)
the agent ran `ddev start` in the running project; while ddev's router
reloaded, a sync got a 404 that did not come from the cockpit, and the
supervisor stopped the session mid-command with "the cockpit ended this
session: the cockpit answered 404". That message is the client's own
stand-in for an answer with no body of the cockpit's: the cockpit itself
always refuses on its API paths with `{"error": "<one line>"}`.

This run makes the supervisor tell the two apart. A refusal is the
cockpit's when its body is a JSON object with a string `error`. Only the
cockpit's own 401, 403, 404 or 409 ends a session. The same status with
any other body (an empty one, a router's plain-text "404 page not found",
an HTML page) is a sync that failed, kept and sent again at the next sync,
as when the cockpit cannot be reached at all today. Raising a question or
an approval follows the same rule, since a router's 404 there today
refuses the agent's question and interrupts its turn.

Left out, by name:

- The supervisor's main loop (`bin/supervisor.mjs`), which exits on a 401
  or 403 when it asks the queue for work. ddev's router answers 404 and
  5xx, not 401 or 403, and no session is lost there.
- A limit on how long a session keeps working while its syncs fail. It is
  the same as losing the network today: the cockpit marks the session
  `silent` after two minutes and a person can stop it.
- Anything in the cockpit. Its answers are already the JSON this relies on.
- Telling the agent not to run `ddev start` in a running project.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where does a sync end the session today? | any 401, 403, 404 or 409, whoever answered | `droost-cockpit/supervisor/lib/session.mjs::if ([401, 403, 404, 409].includes(err.status)) {` |
| what does the client say when the answer has no cockpit body? | a stand-in line with the status, the words of the live run | `droost-cockpit/supervisor/lib/cockpit.mjs::the cockpit answered ${response.status}` |
| what did the live run see? | the session stopped on a router 404 during `ddev start` | `docs/live-run.md::the cockpit ended this session: the cockpit answered 404` |
| how does the cockpit refuse on its API paths? | always one line of JSON with `error` | `droost-cockpit/src/Http/ApiListener.php::Gives the cockpit's APIs their one way of refusing: {"error": "a line"}.` |
| what does the cockpit answer a sync for a session it does not have? | 404 with its JSON error | `droost-cockpit/src/Domain/Sessions.php::no session %d.` |
| what does it answer a sync for a session a person stopped? | 409 with its JSON error | `droost-cockpit/src/Domain/Sessions.php::this session was stopped.` |
| a path the cockpit has no route for? | also its JSON error, so still the cockpit's word | `droost-cockpit/src/Http/ApiListener.php::no such route` |
| what does the contract say the supervisor does on a 409? | ends the session | `docs/supervisor-api.md::and the supervisor ends it.` |
| what happens to a sync that fails today? | what it carried is kept for the next sync | `droost-cockpit/supervisor/lib/session.mjs::Nothing is lost: what was not taken goes with the next sync.` |
| how does raising a request treat a 4xx? | any status under 500 refuses the request and the agent's question | `droost-cockpit/supervisor/lib/session.mjs::the cockpit refused a request:` |
| what does the cockpit do when syncs stop arriving? | marks the session silent after two minutes; it keeps its place | `docs/supervisor-api.md::no sync for two minutes: the supervisor stopped, or lost the network` |
| is there a test of the stopped session? | yes, with a stand-in cockpit that throws a bare status | `droost-cockpit/supervisor/test/session.test.mjs::a session the cockpit stopped ends here too` |
| does the client already tell the cockpit's refusal from another? | no | `none: fromCockpit` |
| does the main loop also stop on a bare status? | yes, on 401 or 403 when it asks for work; left out | `droost-cockpit/supervisor/bin/supervisor.mjs::the seat has been ended.` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A sync answered 404 with a body that is not the cockpit's JSON error (an empty body, or plain text "404 page not found" as ddev's router gives) does not end the session: the agent's turn is not interrupted, the session's status stays as it was, and the supervisor syncs again at its usual interval | `droost-cockpit/supervisor/test/session.test.mjs::does not end the session, and what the failed syncs carried goes once when the cockpit answers again`, `droost-cockpit/supervisor/test/codex.test.mjs::a Codex session goes on through syncs and a question answered 404 by something in front of the cockpit` |
| AC-2 | Once the cockpit answers again, the next sync carries the events, journal lines and acknowledgements the failed syncs carried, each once | `droost-cockpit/supervisor/test/session.test.mjs::does not end the session, and what the failed syncs carried goes once when the cockpit answers again` |
| AC-3 | A sync answered 404 with the cockpit's JSON error (`{"error": "no session 7."}`) ends the session as `stopped`, as today | `droost-cockpit/supervisor/test/session.test.mjs::with the cockpit's own JSON error ends the session as stopped`, `droost-cockpit/supervisor/test/session.test.mjs::a session the cockpit stopped ends here too` |
| AC-4 | 401, 403 and 409 follow the same rule: with the cockpit's JSON error the session ends as `stopped`; with any other body the sync is tried again and the session goes on | `droost-cockpit/supervisor/test/session.test.mjs::with the cockpit's own JSON error ends the session as stopped`, `droost-cockpit/supervisor/test/session.test.mjs::with a body that is not the cockpit's is tried again, and the session goes on` |
| AC-5 | While syncs fail this way, the supervisor's log says that a sync got that status from something other than the cockpit and that it will try again, and does not say "the cockpit ended this session" | `droost-cockpit/supervisor/test/session.test.mjs::does not end the session, and what the failed syncs carried goes once when the cockpit answers again`, `droost-cockpit/supervisor/test/session.test.mjs::with a body that is not the cockpit's is tried again, and the session goes on`, `droost-cockpit/supervisor/test/codex.test.mjs::a Codex session goes on through syncs and a question answered 404 by something in front of the cockpit` |
| AC-6 | A question or an approval whose raising gets a 4xx without the cockpit's JSON error is raised again until the cockpit takes it, and the person's answer reaches the agent; the cockpit's own JSON refusal of a request still denies it and says "the cockpit refused a request" as today | `droost-cockpit/supervisor/test/session.test.mjs::a question and an approval whose raising gets a 404 that is not the cockpit`, `droost-cockpit/supervisor/test/session.test.mjs::own JSON refusal of a request still denies it, and says so`, `droost-cockpit/supervisor/test/codex.test.mjs::a Codex session goes on through syncs and a question answered 404 by something in front of the cockpit` |
| AC-7 | A body counts as the cockpit's only when it is a JSON object whose `error` is a string: a JSON body without `error`, JSON that is not an object, and a body that is not JSON do not count, whatever the status | `droost-cockpit/supervisor/test/cockpit.test.mjs::whose body is a JSON object with a string error is the cockpit's own refusal, with its words`, `droost-cockpit/supervisor/test/cockpit.test.mjs::with any other body is not the cockpit's`, `droost-cockpit/supervisor/test/cockpit.test.mjs::a cockpit that cannot be reached is status 0` |

## Test plan

All in the supervisor's Node tests (`npm test --prefix droost-cockpit/supervisor`).

- `droost-cockpit/supervisor/test/session.test.mjs`: AC-1 to AC-6. At
  least one test runs a real `Cockpit` (from `lib/cockpit.mjs`) over a
  stand-in `fetchImpl` that answers a sync with
  `new Response('404 page not found', { status: 404, headers: { 'Content-Type': 'text/plain' } })`
  a few times and then answers as the cockpit does, so the body decides
  the outcome end to end, the way it did in the live run. The existing
  `FakeCockpit` can throw a `CockpitError` with and without the cockpit's
  body for the rest. The existing test "a session the cockpit stopped ends
  here too" keeps passing with a stand-in that throws the cockpit's own
  409.
- A new `droost-cockpit/supervisor/test/cockpit.test.mjs` (or a block in
  the session tests): AC-7, through `Cockpit` with a stand-in `fetchImpl`
  for each kind of body.

Nothing is looked at by hand. A live `ddev start` under a session is the
fourth live attempt of TICKET-1, not this run.

## Documentation

- `docs/supervisor-api.md`: the line "A session a person stopped answers
  `409`, and the supervisor ends it" says that the supervisor ends a session
  only on the cockpit's own JSON refusal (401, 403, 404 or 409), and that
  the same status with another body, such as ddev's router's 404 while the
  project restarts, is a sync that failed and is sent again; the same for
  raising a request
- `README.md`: the line "A whole droost run under the supervisor" in
  "What is not built" no longer names TICKET-35 among what stopped the runs

## Decisions

- **What counts as the cockpit's own answer: a JSON object with a string
  `error`.** Every refusal on `/work-items/v1` goes through the cockpit's
  `ApiListener`, which answers exactly that, and ddev's router answers
  plain text. Turned down: matching the words (`no session`), since the
  cockpit's 401, 403 and 409 have other words and the words may change;
  a header the cockpit would add, which changes the cockpit and the
  contract for no gain.
- **All four statuses, not only 404.** The ticket names 404. A 401, 403 or
  409 that is not the cockpit's is no more its word than a 404 is, and the
  rule is one test either way.
- **Raising a request follows the same rule.** It is the same mistake one
  function away: a router's 404 there refuses the agent's question and
  interrupts its turn. Turned down: leaving it for a ticket of its own,
  which would cost a run for one condition.
- **No limit on retries.** A failed sync is retried for as long as the
  session runs, as with no network today; the cockpit's `silent` mark and a
  person's stop are what end it. Turned down: giving up after N failures,
  which would bring back the lost session this ticket is about.
- **The log says it, the cockpit is not told.** The failed syncs are the
  supervisor's business and the cockpit cannot be told while it does not
  answer. The log line is said once for each stretch of failures, not on
  every sync.

## Questions for the owner

None.

## Approach

- `droost-cockpit/supervisor/lib/cockpit.mjs`: `CockpitError` gains a
  third field, `fromCockpit`, true when the answer's decoded body is a
  non-null, non-array object whose `error` is a string. `call()` sets it;
  an answer that could not be reached (status 0) is `false`. Keep the
  message as it is.
- `droost-cockpit/supervisor/lib/session.mjs`: in `sync()`, end the
  session only when the status is one of the four and `err.fromCockpit`;
  otherwise log once (until a sync succeeds) and return `false` as for
  status 0. In `ask()`, refuse only when the status is under 500 and
  `err.fromCockpit`; otherwise sleep `syncMs` and try again, as for an
  unreachable cockpit.
- The test's `FakeCockpit` throws `Object.assign(new Error(…), { status })`
  today; make it throw a `CockpitError` and set the field, so the existing
  409 test stays a test of the cockpit's own answer.
- TICKET-36 changes `sendDiff()` in the same file; nothing here touches it.

## Realized

### Why

- The rule sits in the client and in the session's `sync()` and `ask()`,
  which both drivers share, so a Codex session (`lib/codex.mjs`) gets it
  as a Claude Code session does; nothing in either driver changed.
- The client's message for an answer with no cockpit body is unchanged
  (`the cockpit answered 404`). What changed is that the session no longer
  takes it as the cockpit's word.
- A sync that fails with a status and a body that is not the cockpit's is
  logged once until a sync gets through. That holds for a `5xx` without the
  cockpit's JSON too, which before was retried without a word. A sync that
  cannot reach the cockpit at all (status 0) is still retried without a
  log line, as before.
- Raising a request logs once for each request that is turned away this
  way, and is raised again every `syncMs`, as when the cockpit cannot be
  reached. The spec asked for the sync's log line only; the request's is
  the same line for the same reason.

### What

- `droost-cockpit/supervisor/lib/cockpit.mjs`: `isCockpitRefusal()` says a
  decoded body is the cockpit's own refusal when it is a non-null,
  non-array object whose `error` is a string. `CockpitError` carries it as
  `fromCockpit`; an unreachable cockpit is `false`.
- `droost-cockpit/supervisor/lib/session.mjs`: `sync()` ends the session
  only on a 401, 403, 404 or 409 that is `fromCockpit`; any other failure
  keeps what the sync carried and logs "a sync got <status> from something
  other than the cockpit; it will try again" once for each stretch of
  failures. `ask()` refuses a request only on a status under 500 that is
  `fromCockpit`, and otherwise raises it again.
- Tests: `test/cockpit.test.mjs` (new) for what counts as the cockpit's
  body; `test/session.test.mjs` runs a real `Cockpit` over a stand-in fetch
  (`overFetch`) whose syncs and requests a router can answer, and its
  `FakeCockpit` now throws `CockpitError`s, the cockpit's own where it
  refuses; `test/codex.test.mjs` has a Codex session that goes on through a
  router's 404s on its syncs and its question.
- `docs/supervisor-api.md` says when the supervisor ends a session and
  when it sends a sync or a request again; `README.md` no longer names
  TICKET-35 among what stopped the live runs.

### How to check it

```bash
npm test --prefix droost-cockpit/supervisor
```

Taking the `&& err.fromCockpit` out of `sync()` in `lib/session.mjs` makes
the tests that answer a sync with a router's body fail with the session
`stopped`. A live `ddev start` under a session is TICKET-1's fourth
attempt.
