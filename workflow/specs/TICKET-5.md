# TICKET-5: The pages update as things happen, without asking every few seconds

## Summary

Today each part of a page that changes fetches the whole page again on a
timer of 5 to 20 seconds and swaps itself in, whether or not anything
changed. The Questions page has no timer at all: a question an agent raises
shows there only when a person reloads it.

This run gives every signed-in page one small stream, `GET /live`. The
cockpit writes down that something changed (which project, which kind of
thing: tickets, runs, questions, agents, sessions, one session's journal)
as it keeps the change, and the stream tells an open page within about a
second. The page then fetches its part exactly as it does today. The stream
says only *that* something changed, never *what*: the words still come from
the page, where the permissions are. A person hears only of projects they
are a member of.

It is server-sent events from PHP itself, held for twenty seconds at a time
and reopened by the browser, in FrankenPHP and in nginx with PHP-FPM alike.
Each open, visible page holds one PHP worker while its stream is held, so
the cockpit holds at most four streams at once (`COCKPIT_LIVE_STREAMS`);
a page that gets none, or sits behind a proxy that holds a stream back,
goes on asking on its timers as today.

Left out, by name:

- **Mercure.** FrankenPHP's hub is not turned on. Why is under Decisions.
- **Content in the stream.** No ticket text, question, event or journal
  line is pushed; a part is still fetched as a page and swapped in whole.
- **Pages that do not refresh today**, apart from Questions: a ticket's own
  page, Specs, Knowledge, Projects, Extensions, Answers on record.
- **What a person opened inside a part.** An opened "the whole record"
  closes when its part is replaced, as it does today.
- **An extension's own topics.** A dashboard panel of an extension updates
  when the dashboard does.
- **The desktop app's side.** `cockpit_check` stays how a manager's seat
  looks; MCP gets no stream.

The builder files two tickets in the backlog for what this leaves:

- The stream through FrankenPHP's Mercure hub, for a cockpit with more open pages than PHP workers.
- A part that updates keeps what a person had opened in it.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| How does a part of a page refresh today? | `cockpit.js` fetches the whole page again for each part on that part's timer, and swaps in the element with the same id. It skips a turn while the tab is hidden or focus or a selection is inside the part. | `droost-cockpit/public/cockpit.js::re-fetch data-refresh-url (default: this page) and swap` |
| Which parts, and how often? | Ten parts: a session every 5 s, a run every 10 s, the dashboard, the agents, an agent, the runs and the queue's two parts every 15 s, the board and the activity every 20 s. | `droost-cockpit/templates/session/show.html.twig::id="session" data-refresh="5"` `droost-cockpit/templates/run/show.html.twig::id="run" data-refresh="10"` `droost-cockpit/templates/ticket/index.html.twig::id="board" data-refresh="20"` |
| Does the Questions page refresh? | No. Its list has an id and no timer, so the ticket's "the pages poll every few seconds" is untrue of the one page it names first. | `droost-cockpit/templates/question/index.html.twig::<div class="stack" id="questions">` |
| Where does the cockpit already know that something is new? | The domain services raise an event for each change, sent only after the change is kept: a question asked, a run event taken in, a session's request, a seat's heartbeat, a ticket filed, moved, changed or commented on. | `droost-cockpit/src/Domain/Unit.php::An event raised inside is sent only once the` `droost-cockpit/src/Domain/Runs.php::new QuestionAsked($question)` `droost-cockpit/src/Domain/Runs.php::new RunEventReceived(` `droost-cockpit/src/Domain/Sessions.php::new SessionRequested($request)` `droost-cockpit/src/Domain/Seats.php::new SeatReported($seat)` |
| Does a supervisor's sync raise an event? | No. A sync arrives every 1.5 s while a session is open, writes steps and journal lines and the session's state, and raises nothing; nor does opening a session. | `droost-cockpit/supervisor/lib/session.mjs::syncMs = 1500` `none: SessionChanged` |
| Does a batch of run events sent twice count as new? | No. An event the cockpit has is skipped by the insert and is not read again. | `droost-cockpit/src/Domain/Runs.php::INSERT IGNORE INTO events` |
| Do all changes come from the web server's process? | No. A desktop app over stdio is `php bin/cockpit mcp` started by `docker exec`, and the once-a-minute watch is a command. Only the database is shared by all three. | `README.md::"/app/bin/cockpit", "mcp", "--seat=desk"` `droost-cockpit/docker/entrypoint.sh::php bin/console cockpit:watch` |
| How is the cockpit served? | As the add-on and standing alone: FrankenPHP with the image's own Caddyfile, unchanged. In this repository's ddev project: nginx with PHP-FPM. | `droost-cockpit/Dockerfile::"--config", "/etc/frankenphp/Caddyfile"` `.ddev/config.yaml::webserver_type: nginx-fpm` `docker-compose.droost-cockpit.yaml::HTTPS_EXPOSE=8787:8787` |
| Is there a stream or a hub already? | Nothing. | `none: text/event-stream` `none: mercure` `none: data-live` |
| Does the framework have a response for this? | Yes: `EventStreamResponse` and `ServerEvent` are in symfony/http-foundation 7.4.23, installed. The installed class sets `X-Accel-Buffering: no` (Symfony's documentation does not list it among the defaults; the code does), and it does not flush under the command line, so a test reads what it wrote. | `droost-cockpit/composer.lock::"name": "symfony/http-foundation"` |
| May a page open a stream to the cockpit under its content security policy? | Yes: `connect-src` falls back to `default-src 'self'`. The policy is set on HTML answers only. | `droost-cockpit/src/Http/PageHeaders.php::default-src 'self'` |
| How do tests reach a page and the database? | Through the kernel with a person signed in, over `cockpit_test`, whose tables are emptied before each test: a new table needs nothing more. | `droost-cockpit/tests/PagesTest.php::testEveryPageAnswers` `droost-cockpit/tests/CockpitTestCase.php::TRUNCATE TABLE` |
| What do the documents say today? | The README says the parts refresh every few seconds, and lists live streams as not built. | `README.md::The pages refresh the parts that change (the board, the runs, the agents)` `README.md::**Live streams.** The pages poll every few seconds.` |

Looked up outside the repository on 2026-12-14, in the image the Dockerfile
builds from (FrankenPHP 1.14.0, PHP 8.4.28, Caddy 2.11.9), in FrankenPHP's
documentation, and in this project's running web container:

- A PHP script that writes `text/event-stream` and flushes reaches the
  client event by event through FrankenPHP: measured, one event a second.
- The image's Caddyfile compresses everything but `/.well-known/mercure`,
  so a PHP stream is gzipped (it still arrives event by event). An answer
  with `Cache-Control: no-transform` is left uncompressed: measured.
- `max_execution_time` is 30 under FrankenPHP and counts time asleep: a
  script that slept 33 seconds was stopped at 30. A stream has to end
  before that.
- FrankenPHP starts twice as many PHP threads as CPUs and no more
  (`max_threads` is the threads started, unless set). ddev's PHP-FPM here
  has `pm.max_children = 8`. A held stream takes one of them.
- Mercure in FrankenPHP is off until the Caddyfile's `mercure` block is
  uncommented and given an issuer and keys. `mercure_publish()` "is only
  available in the web server and workers"; a command publishes through
  the hub's POST endpoint with a signed token.
- ddev's nginx passes `X-Accel-Buffering` through and does not gzip
  `text/event-stream`; the router's generated configuration for this
  project has no buffering or compression middleware. A stream through the
  router itself was not tried in planning: AC-10 is that check.

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | `GET /live?topics=<names, comma-separated>&since=<cursor>` answers a person signed in with `text/event-stream`: first a `hello` event, then a `changed` event each time it finds something, and it ends by itself when its hold (twenty seconds as shipped) is over. Someone not signed in is sent to the sign-in page, as from any page. |  `droost-cockpit/tests/LiveTest.php::testStreamSaysHelloAndEnds`, `droost-cockpit/tests/LiveTest.php::testStrangerGetsNoStream` |
| AC-2 | When an agent's question is raised, by a run's `question.asked` event or by a supervised session's request, a stream for `questions` asked with a cursor from before it sends a `changed` event that names `questions` and has a later cursor as its id. Asked again with that later cursor, it sends no `changed` event. |  `droost-cockpit/tests/LiveTest.php::testQuestionRaisedMovesTheCursor` |
| AC-3 | A stream that is already held when the question is raised sends that `changed` event within its hold, without being asked again. |  `droost-cockpit/tests/LiveTest.php::testHeldStreamHearsQuestion` |
| AC-4 | When a run event the cockpit did not have is taken in at `POST /work-items/v1/events`, a stream for `runs` is told `runs`. A batch that holds only events the cockpit already has tells nothing. |  `droost-cockpit/tests/LiveTest.php::testRunEventIsToldOnceAndDuplicateNever` |
| AC-5 | The other kinds are told the same way: `tickets` when a ticket is filed, moved, changed or commented on; `questions` also when one is answered; `agents` when a seat's heartbeat says another state or another line than its last, and nothing when it says the same; `sessions` when a session opens, changes state, is found stuck or ends; `journal:<session id>` when a sync brings that session a step or a journal line, and nothing for a sync that brings none. |  `droost-cockpit/tests/LiveTest.php::testEachKindOfChangeNamesItsTopic` |
| AC-6 | A stream tells a person only of projects they are a member of. A change in another project sends them nothing; with `project=<slug>` a stream tells of that project alone, and for a project the person is not in it is refused with the same status as that project's pages; a person taken out of a project is told nothing of it from then on, by a stream already held or by their next; a change bound to no project (a seat of every project) is told to an admin only. |  `droost-cockpit/tests/LiveTest.php::testStreamKeepsToThePersonsProjects`, `droost-cockpit/tests/LiveTest.php::testPersonTakenOutHearsNoMore` |
| AC-7 | A `changed` event holds the topics' names and a cursor and nothing else: no word of a ticket, a question, a run event or a journal line, and no project's name, is anywhere in the stream. |  `droost-cockpit/tests/LiveTest.php::testStreamCarriesNoWords` |
| AC-8 | At most `COCKPIT_LIVE_STREAMS` streams are held at once, 4 unless it is set. One more is answered 503 with a line that says the page goes on asking; a stream that ends gives its place back; set to 0, every stream is answered 503. |  `droost-cockpit/tests/LiveTest.php::testNoMoreStreamsThanTheCockpitAllows` |
| AC-9 | Every part that refreshes today (the dashboard, the board, both parts of the queue, the runs, a run, the agents, an agent, a session, the activity) keeps its `data-refresh` seconds and names the topics it shows in `data-live`; a run's page names `runs`; the Questions page's list, which does not refresh today, gets `data-refresh="15"` and names `questions` and `sessions`; and every signed-in page names the stream's address and the cursor it was rendered at. |  `droost-cockpit/tests/PagesTest.php::testPartsNameWhatTheyShow` |
| AC-10 | Looked at by a person in a browser, with the cockpit served by FrankenPHP as the add-on runs it behind ddev's router, and again in this repository's ddev project: a question an agent raises appears on an open Questions page, and a run's event on that run's open page, within about two seconds, while the network panel shows one held request to `/live` and no request for the page in between; and while that request is held, the same person's other pages and forms answer without waiting for it. |  manual — only a browser runs cockpit.js and only a live server holds a request; the builder saw it in this repository's ddev project and checked FrankenPHP outside ddev's router with curl, and the add-on behind ddev's router is the owner's to look at |
| AC-11 | Looked at by a person in a browser's network panel: with the stream refused (`COCKPIT_LIVE_STREAMS=0`), or when no `hello` reaches the page within five seconds of its asking, each part asks on its own `data-refresh` seconds as today; while a stream is live, a part asks on its own only once a minute; a hidden tab holds no stream. |  manual — only a browser's own timers and EventSource show when a part asks; the builder saw it in this repository's ddev project |
| AC-12 | Looked at by a person in a browser: an update does not take a person's work away. A part is not replaced while their focus or selection is in it, and what they typed or chose in a form inside it is still there after it is replaced. |  manual — focus, selection and typing are a person's, in a browser; the builder saw it in this repository's ddev project |

## Test plan

**PHPUnit**, a new `droost-cockpit/tests/LiveTest.php` over the real
database, the way `RunsTest` and `PagesTest` are written. The stream is
read without a browser in two ways:

- *Through the kernel.* Signed in with `loginUser()`, `GET /live` with the
  hold set to zero for the test environment: the stream looks once and
  ends. `EventStreamResponse` does not flush under the command line, so
  the browser kit's captured body (`getInternalResponse()->getContent()`)
  is the whole stream, and a test asserts its events line by line.
- *Through the service, held.* The service that makes a stream's events
  takes the thing it waits with between looks. A test gives it one that
  raises a question the first time it is called, and asserts the next
  look yields `changed`. That is the proof that an event reaches a stream
  already open (AC-3), with no second process.

| Criterion | Test |
|---|---|
| AC-1 | `testAStreamSaysHelloAndEnds`, `testAStrangerGetsNoStream` |
| AC-2 | `testAQuestionRaisedMovesTheCursor` (a run's event, then a session's request) |
| AC-3 | `testAHeldStreamHearsAQuestion` |
| AC-4 | `testARunEventIsToldOnceAndADuplicateNever` |
| AC-5 | `testEachKindOfChangeNamesItsTopic` (a data provider: the change, the topic expected, or none) |
| AC-6 | `testAStreamKeepsToThePersonsProjects` (two projects, a member of one, an admin, a seat of every project), `testAPersonTakenOutHearsNoMore` (held, as AC-3: the wait takes the person out and then changes a ticket) |
| AC-7 | `testAStreamCarriesNoWords` (a ticket title, a question and a journal line that must not be in the body) |
| AC-8 | `testNoMoreStreamsThanTheCockpitAllows` (the places taken from a second database connection; then one freed; then the limit at 0) |
| AC-9 | in `PagesTest`: `testPartsNameWhatTheyShow` over the demo's pages |

No change to the supervisor or the workflow, so their suites have nothing
new.

**By hand**, because only a browser runs `cockpit.js` and only a live
server holds a request (AC-10, AC-11, AC-12). Reload hard first: the
script's address carries the version, which this run does not raise.

1. This repository's ddev project (`https://droost-cockpit.ddev.site`,
   `chad` / `cockpit`, after `tests/Support/seed-dev.php`). Open Questions
   and a run's page with the network panel showing. Post a `question.asked`
   event and then another run event with the agent seat's token to
   `/work-items/v1/events` (shaped as `CockpitTestCase::event()` shapes
   one). Both show within about two seconds; the panel shows `/live` held
   and one fetch of the page after each event, none between. Click through
   other pages meanwhile: none waits.
2. The same in a project that has the add-on, after installing this
   checkout into it (`droost-cms-latest` beside this repository has it), at
   `https://<project>.ddev.site:8787`: FrankenPHP behind ddev's router.
3. Fallback: start the cockpit with `COCKPIT_LIVE_STREAMS=0`; `/live`
   answers 503 once and the parts ask on their own seconds. Then with
   streams on, watch a part ask once a minute, and hide the tab: the
   request to `/live` ends and none follows until the tab shows again.
4. Forms: on Questions, type half an answer and click outside the form;
   raise another question. The new one appears and the half answer is
   still there. Keep the cursor in the answer and raise a third: the part
   waits until the cursor leaves.

## Documentation

- `README.md`: the paragraph under "The pages" that says the parts refresh every few seconds now says they are told as things happen, and what a page does when it gets no stream; the "Live streams" line in "What is not built" becomes what is still not built (a hub; content in the stream); "Run it on its own" gains `COCKPIT_LIVE_STREAMS` and what one open page costs
- `docs/design.md`: a decision, "The pages are told, and still ask": why a small stream from PHP and a table of changes, why not Mercure, why a page still asks once a minute
- `docs/extending.md`: the new event `SessionChanged` in the table of events, and what `SeatReported` now carries

## Decisions

**Server-sent events from PHP itself, twenty seconds at a time.** One
address, `/live`, answers with `text/event-stream`, looks at the database
once a second, and ends after twenty seconds; the browser's `EventSource`
opens it again by itself and says where it was. It is the same code in
FrankenPHP, in PHP-FPM and on any other server, so what is developed here
is what the add-on runs. Twenty seconds is under FrankenPHP's thirty; it
also means the sign-in and the person's projects are checked again three
times a minute, and a page that was closed frees its worker soon.

Turned down:

- *Mercure.* It is the right tool for many subscribers, and it costs no
  PHP worker. It was turned down for this run for four reasons found in the
  code and the documentation. Changes are kept by three kinds of process
  (the web server, `cockpit mcp` over stdio, the watch), and
  `mercure_publish()` exists only in the first, so the other two would
  publish over HTTP with a signed token: two ways to publish and keys to
  keep. This repository's ddev project is nginx with PHP-FPM and has no
  hub, so the live path could not be run where the cockpit is developed
  without another container. A cockpit run without Docker has no hub
  either. And who may hear of a project would sit in a token the browser
  holds until it expires, where TICKET-3 wants a person taken out of a
  project to stop hearing of it. The table of changes this run adds is what
  a hub would publish from; that is the first follow-up ticket.
- *A long poll that answers once and closes.* It passes any proxy, but it
  costs a request for every change and the page must do its own
  reconnecting. An event stream answers many changes in one hold, and
  `EventSource` reconnects and resumes for free. A proxy that holds a
  stream back is handled by the fallback, which the ticket asks for anyway.
- *Pushing the content.* Rendering a part into the stream would put a
  ticket's or a question's words where the per-project check is not, and
  would be a second way to render every part.

**The stream says that something changed, and the page asks what.** A
`changed` event names topics and a cursor. The page refetches the parts
that show those topics, through the routes and templates it uses today.
Nothing about how a part is rendered or who may see it changes, and a
person without a stream sees the same pages.

**"New" is decided where the change is kept.** The services' own events
are listened to, and each writes a row (project, topic) to a small table
after the change is kept, so a page told to look finds the change there.
The table is the cursor: its highest id. The database is used because it
is the one thing the web server, the commands and the stdio server share.
Rows older than an hour are removed as new ones are written.

**A session gets an event.** A supervisor's sync raises nothing today, so
there is nothing to listen to. This run adds one event, `SessionChanged`
(a session opened, changed state, ended, or a sync kept steps or journal
lines), in the way of the others, which an extension may listen to as
well. The journal has a topic of its own, `journal:<session id>`, so that
a sync every 1.5 seconds refreshes the one open session page and not every
page of the project.

**A heartbeat that says the same tells no page.** The runner and an idle
supervisor report every twenty seconds. Telling every page each time would
be the polling this ticket removes. `SeatReported` says whether the state
or the line differs from the last, and only then is `agents` told.

**A page still asks once a minute while it has a stream.** "Three minutes
ago", and a seat going from online to idle to stale, change with the clock
and with no event. The minute also catches a change whose signal was lost.
Without a stream the parts ask on their own seconds, as today.

**At most four streams, and a switch.** A held stream takes a PHP worker
and a database connection. ddev's PHP-FPM has eight workers, FrankenPHP
two for each CPU, and a browser allows six connections to a plain-HTTP
origin. Four leaves room for the supervisor, droost and the desktop app,
which matter more than a page being a few seconds fresher. A page beyond
the limit, and every page when `COCKPIT_LIVE_STREAMS=0`, asks as today. A
hidden tab holds no stream.

**A page decides it has a stream by hearing `hello` within five seconds.**
A proxy that buffers lets the request open and holds the events back. The
page cannot tell that from a quiet cockpit unless the stream speaks first,
so it does. No `hello` in five seconds: the page closes the stream and
asks on its timers until it is next shown.

**The Questions page gets a timer too.** It has none today, so "by asking
as it does today" would leave it never refreshing behind a bad proxy. Its
list gets fifteen seconds as the fallback. Because its forms are now
inside a part that is replaced, what a person typed or chose is carried
over to the fresh copy.

**Who hears what is asked again each time something is sent.** A person's
projects are read when the stream opens and again before each `changed`
event, so a person taken out of a project hears nothing more of it, even
from a stream already held. TICKET-3 has a membership change hold from the
person's next request; a held stream is one long request, and this keeps
it to the same rule. It costs one query, and only when there is something
to send. A change bound to no project is told to admins only, as TICKET-3
shows a seat of every project to admins only.

## Questions for the owner

None.

## Approach

It relies on TICKET-3, whose plan names these: `$actor->mayUse($projectId)`
is the one rule (an admin or a member), `Members::projects($by)` and
`Workbench::projects()` list a person's projects, and a project's pages
answer 404 to a person who is not in, with the words of a project that is
not there. Use what TICKET-3 built, under the names it ended with; do not
write a second membership rule. `/live?project=` for a project that is not
theirs answers that same 404. If TICKET-3 is not built, AC-6 cannot be met
and this run waits.

**The table and its service.** An entity `Change` (table `changes`: `id`,
`project_id` nullable, `topic` varchar 64, `at`), a migration made with
`doctrine:migrations:diff`, and `Domain\Changes`:

- `note(?Project, string $topic)`: one row, written with DBAL after the
  change is kept; also deletes rows older than an hour.
- `cursor()`: the highest id, 0 when there is none.
- `since(int $cursor, ?array $projectIds, bool $unbound, array $topics)`:
  the distinct topics among rows after the cursor in those projects
  (`NULL` for every project; `$unbound` adds rows with no project), and
  the highest id it looked at. A cursor ahead of the table's is treated as
  the table's.

Add `Changes` to `Cockpit` only if a second caller needs it.

**What notes a change.** One listener class with `#[AsEventListener]`
methods:

| Event | Topic |
|---|---|
| `TicketCreated`, `TicketMoved`, `TicketChanged`, `TicketCommented` | `tickets` |
| `RunEventReceived` | `runs` |
| `QuestionAsked`, `QuestionAnswered`, `SessionRequested`, `SessionRequestAnswered` | `questions` |
| `SeatReported`, when it says it changed | `agents` |
| `SessionStuck`; `SessionChanged` for opened, a state, ended | `sessions` |
| `SessionChanged` for steps or journal lines kept | `journal:<id>` |

`SessionChanged` is new (`src/Event/`): raise it through `Unit::raise` in
`Sessions::open`, in `sync` (compare the status before and after; `record()`
already answers how many lines it kept), in `command`, and where a session
is flagged or stopped. `SeatReported` gains a readonly `changed`, set in
`Seats::report` by comparing state and note before they are overwritten.
A batch of a hundred run events raises a hundred events: write the distinct
(project, topic) pairs once for each kept unit if the hundred inserts show
in a profile, not before.

**The stream.** `Controller\LiveController`, route `/live`, under the
`main` firewall like every page. It reads the person (so the lazy token is
loaded before the answer is sent), the person's projects, `project`,
`topics` (keep only `tickets`, `runs`, `questions`, `agents`, `sessions`
and `journal:<digits>`), and the cursor: the `Last-Event-ID` header if
there is one, else `since`, else `cursor()`. It answers with Symfony's
`EventStreamResponse`, retry 1000, and adds `Cache-Control: no-cache,
no-transform` so Caddy does not compress it.

```
retry: 1000
id: 412
event: hello
data: {}

id: 418
event: changed
data: {"topics":["questions"]}
```

The events come from a generator in a service (so a test can drive it):
`hello`, then until the hold is over: `since()`, a `changed` event if it
found topics, wait a second. The hold (20) and the wait are constructor
arguments bound in `services.yaml`; `when@test` sets the hold to 0. Inside
the hold use DBAL only: the entity manager would answer from memory. That
goes for membership too: before a `changed` event is sent, the person's
projects are read afresh (a DBAL query, or the person refreshed first),
and topics from a project they are no longer in are dropped.

Things that bite:

- **The session.** Symfony saves and releases the session before it sends
  a response, which is what lets the person's other pages through. Reading
  the session or the user inside the generator starts it again and locks
  every other request of that browser for twenty seconds. Do not call
  `Workbench::remember()` from this controller.
- **The limit.** A place is a MySQL named lock taken with `GET_LOCK(name,
  0)` on the stream's own connection, tried for 1 to N, and released in a
  `finally`; the server frees it if the worker dies. Named locks are
  server-wide: put a hash of the database's name in the lock's name, or
  the tests and the development site share places. The same connection may
  take a lock twice, so the test fills the places from a second PDO
  connection, as `CockpitTestCase::setUp()` already opens one. MariaDB has
  the same function.
- **PHP-FPM buffers 4096 bytes** in ddev; `EventStreamResponse` closes the
  buffers and flushes on every event outside the command line. Do not add
  an `ob_` call of your own: it breaks the test's capture.

**The pages.** `base.html.twig` puts `data-live-url` (with `project=` on a
page under `/p/{project}`) and `data-live-cursor` (a Twig function over
`Changes::cursor()`) on `<body>` for a person signed in. Each part gets
`data-live`:

| Part | Topics |
|---|---|
| `#dashboard` | `tickets runs questions agents sessions` |
| `#board` | `tickets` |
| `#queue-now`, `#queue-list` | `tickets sessions` |
| `#runs` | `runs` |
| `#run` | `runs questions` |
| `#agents`, `#agent` | `agents sessions tickets runs` |
| `#session` | `sessions questions journal:<its id>` |
| `#activity` | `tickets runs` |
| `#questions` (new: `data-refresh="15"`) | `questions sessions` |

**`cockpit.js`.** One `EventSource` for the page, made from the body's
address, the topics of every `[data-live]` part and the cursor. Keep the
existing `refresh(id)` and its timers; add:

- *Live or not.* Live from the first `hello` that arrives within five
  seconds of opening or reopening, until an error that leaves the source
  closed (a 503, a sign-in page) or five seconds with no `hello` after a
  reconnect. While live, `schedule()` uses 60 seconds for a part that has
  `data-live`; otherwise the part's own seconds.
- *On `changed`.* Refresh each part whose topics meet the event's. A
  refresh already under way for that part is followed by one more, not
  several. Remember the event's id.
- *Hidden and shown.* Close the source when the tab is hidden; when shown,
  refresh as today and open it again with `since=` the remembered id.
- *Forms.* Before a swap, collect the fields in the part whose value or
  checked state differs from its default, by form id and field name; after
  the swap, put them into the same fields of the fresh copy. Focus or a
  selection inside still holds the swap back; try again a few seconds
  later without fetching in between.
- Its header comment documents `data-live` beside `data-refresh`.

## Realized

### Why

- **Built over what TICKET-3 and TICKET-4 left.** Who hears what is asked
  through TICKET-3's one rule: before each `changed` event the stream
  refreshes the person (their roles and the projects they were let into)
  and asks `Members::ids()`, which is `mayUse()` over the projects that are
  not removed. No second membership rule was written. `project=` goes
  through `WebController::theirs()`, so a project the person is not in
  answers 404 as its pages do. TICKET-4's removals are told: `Removed` for a
  ticket or a spec notes `tickets`, for a seat `agents`; a project's own
  removal notes nothing, and a removed project's rows are told to nobody
  (`Members::ids()` leaves it out, and `Changes::since()` joins it away as
  well).
- **Where the Approach was bent, and why.** The stream's service is
  `Web\Live` and the listener `Domain\ChangeNotes`; the action is
  `LiveController::listen()`, since `stream()` is a method of Symfony's
  `AbstractController`. A stream's first event has no `id:` line when its
  cursor is 0: Symfony's `ServerEvent` leaves out an id that reads as false,
  and a page with no cursor yet asks from where it was rendered, which is
  the same. The tests are named without the leading "A" the Test plan gave
  them (`testStreamSaysHelloAndEnds`), which Drupal's standard refuses as
  two capitals in a row. `ReachTest` asks `/live` too, as it asks every
  route a person reaches.
- **What `SessionChanged` covers beyond the four the spec named.** A
  person's command writes a line to the session's events, so it raises
  `lines`, and a stop raises `ended` as well. A sync that clears what the
  cockpit noticed (a silent supervisor that came back) raises `state`.
- **What a part keeps.** Fields are matched by the form's id, else its
  place in the part, and the field's name (a box or radio button also by
  its value). Hidden, password and file fields are never carried over: the
  fresh copy's own tokens stand.
- **Not measured before building:** whether a hundred run events in one
  batch, a hundred rows, show in a profile. They are written one by one, as
  the Approach said to until they do.

### What

- `droost-cockpit/src/Entity/Change.php` and
  `droost-cockpit/migrations/Version20261215033117.php`: the `changes`
  table. `droost-cockpit/src/Domain/Changes.php`: `note()`, `cursor()`,
  `since()`, DBAL only, rows older than an hour removed on each write.
- `droost-cockpit/src/Domain/ChangeNotes.php`: one listener for the
  ticket, run, question, session, seat and removal events.
- `droost-cockpit/src/Event/SessionChanged.php` (new, raised in
  `Sessions::open`, `sync` and `command`) and `SeatReported::$changed`
  (set in `Seats::report`); `SessionChanged` is on the Extensions page.
- `droost-cockpit/src/Web/Live.php`: the places (`GET_LOCK` on a name with
  the database's name hashed into it), the topics a page may ask for, and
  the events: `hello`, then a look once a second until the hold ends.
  `droost-cockpit/src/Controller/LiveController.php`: `GET /live`, 503 with
  a line when no place is free, `Cache-Control: no-cache, no-transform`.
  `config/services.yaml`: `COCKPIT_LIVE_STREAMS` (4), the hold (20 s) and
  the wait (1 s), the hold 0 under test; `.env` names the variable.
- `base.html.twig`: `data-live-url` (with `project=` under a project) and
  `data-live-cursor` for a person signed in, from two Twig functions. Each
  part that refreshes names its topics in `data-live`; the Questions list
  gained `data-refresh="15"`.
- `droost-cockpit/public/cockpit.js`: one `EventSource` for the page, live
  from a `hello` within five seconds until the source is closed for good
  or a reconnect hears no `hello`; on `changed` it fetches the parts whose
  topics meet the event's, one more after one under way; while live a part
  asks on its own once a minute; a hidden tab closes the source; a swap
  waits while focus or a selection is in the part and is tried again every
  three seconds without fetching; what was typed or chosen is put into the
  fresh copy.
- Tests: `droost-cockpit/tests/LiveTest.php`;
  `PagesTest::testPartsNameWhatTheyShow`; `ReachTest` asks `/live`. Each
  rule was taken out once to see its test fail (the refresh of the person,
  the heartbeat that says the same).
- Filed: TICKET-19 (the stream through FrankenPHP's Mercure hub) and
  TICKET-20 (a part that updates keeps what a person had opened in it).

### How to check it

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "LiveTest|PagesTest|ReachTest"'
```

By hand, after a hard reload (the script's address carries the version,
which this run did not raise): at `https://droost-cockpit.ddev.site`,
signed in as `chad`, open Questions and a run's page with the network
panel open, and post a `question.asked` and then another event to
`/work-items/v1/events` with the agent seat's token. What the builder saw
there, on 2026-12-15, in Chromium:

- The Questions page showed a raised question with one fetch of the page
  and nothing between; a run's page showed a new event 0.7 s after it was
  posted. While `/live` was held, `/agents` answered in 0.04 s.
- Half an answer typed and an option chosen stayed after the list was
  replaced. With the cursor in the answer, the list was fetched but not
  replaced; it was replaced 1.6 s after the cursor left, with no second
  fetch.
- With every place held from another database connection, `/live` was
  answered 503 once, not asked again, and the run's part asked every 10 s.
  While live, the Questions list asked on its own once a minute. Hidden,
  the page closed its stream; shown, it fetched its parts and opened one.
- The image the add-on builds (FrankenPHP 1.x, its own Caddyfile), run
  beside ddev on a scratch database and asked with curl: the stream came
  event by event, not compressed though gzip was asked for, and another
  page answered in 0.04 s while it was held. Not looked at: that image as
  the add-on runs it behind ddev's router, in a browser (AC-10's first
  half); that is the owner's at review.
