# TICKET-71: A question says what it is about and gives links to read first, and a ticket's page lists the questions open on it

## Summary

An open question names its ticket by a bare key and offers "the run" or
"<seat>'s session" with no word on what either opens; a ticket's page says
nothing of the questions open on it. On 2026-12-17, answering a plan's hold
on the Questions page, the owner said: "its asking if it looks right which
is great. it has a link to the ticket (which needs to read markdown that
needs a fix. the acceptence criteria not great). We should probably include
a better way to understand the link there. Bonus points if we can link the
ticket itself to open questions at the bottom". Asked whether to build it,
he answered: "Build it".

What is built:

- **A question says what it is about.** Wherever an open question is drawn
  (the Questions page, a run's page, a session's page), the card's body
  begins with one block: `About`, then the ticket as a link whose words are
  its key and its title. A key the cockpit holds no ticket for is words,
  not a link: today it links to a page that is not found.
- **And what to read before answering,** as links that say what they open:
  `Read the spec: <the spec's title>` when the ticket builds a spec the
  cockpit holds, and not otherwise; `The run: its phases and gates`;
  `<seat>'s session: what the agent did`. A run's question links to its own
  run. A session's question links to the ticket's latest run that is
  running or waiting, and to no run when there is none. On a run's own page
  the link to that run is left off, and on a session's own page the link to
  that session.
- **The card's header** keeps the project's name, the badge and when it was
  asked. The bare key and the bare "the run" / "<seat>'s session" leave it.
- **A ticket's page lists the questions open on it,** in a card `Open
  questions` at the bottom of the Ticket tab, under Comments and moves:
  the open requests of the ticket's sessions and the open questions of its
  runs, each with a badge (question or approval), its first words as a link
  to its answer form on the Questions page (`/questions#request-<id>`,
  `/questions#question-<id>`: the forms already carry those ids), who asked
  (the seat, and whether in its session or in the run) and how long ago.
  With none open the card says `No question is open on this ticket.`, as
  Comments and moves says `Nothing yet.`
- **Which of two to answer.** The same hold shows twice for one ticket:
  once from the agent's session, whose answer reaches the agent, and once
  from the run, droost's record of it. A run's question now says so when a
  session on the same ticket waits on a question: `<seat>'s session on this
  ticket is waiting on a question too. If it asks the same thing, answer
  that one: its answer goes to the agent, and this one closes when droost
  records it.`, where "answer that one" is a link to that form.

Left out, by name:

- **Folding the two into one card.** The cockpit holds nothing that says a
  session's question and a run's question are the same hold; it would have
  to compare their words, and it does not guess.
- **The run's spec file.** A run's first event may name a file
  (`workflow/specs/…`) in the project's checkout. The cockpit does not hold
  that file, so nothing links to it. The spec linked is the one the ticket
  builds, on the Specs page.
- **The Dashboard's panel and the "Answered lately" table** are as they
  are.
- **The ticket's page updating by itself** when a question is asked or
  answered: the page has no part that refreshes today, and gets none.
- **The supervisor, the API, the MCP tools and the schema**: nothing of
  them changes. The version is not raised: that is the owner's.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| How does a run's question name its ticket today? | a link whose words are the bare key, made from the run's ticket key whether or not the cockpit holds that ticket | `droost-cockpit/templates/_ui.html.twig::{% if ticket %}· <a class="mono" href="{{ path('cockpit_ticket', {project: q.project.slug, key: ticket}) }}">{{ ticket }}</a>{% endif %}`, `droost-cockpit/src/Domain/Runs.php::public function ticketOf(Question $question): ?string {` |
| What else does it link to? | "the run", with no word on what is there | `droost-cockpit/templates/_ui.html.twig::">the run</a> · asked {{ q.askedAt` |
| And a session's question? | the bare key, and "<seat>'s session" | `droost-cockpit/templates/_ui.html.twig::{{ s.seat.name }}'s session</a> · asked {{ r.askedAt` |
| Where is an open question drawn? | the Questions page (both kinds), a run's page (its own questions), a session's page (its own requests) | `droost-cockpit/templates/question/index.html.twig::{% for r in requests %}{{ ui.request(r, path('cockpit_questions')) }}{% endfor %}`, `droost-cockpit/templates/run/show.html.twig::{{ ui.question(q, path('cockpit_run', {project: project.slug, run: run.runId})) }}`, `droost-cockpit/templates/session/show.html.twig::{% for r in open %}{{ ui.request(r, here) }}{% endfor %}` |
| Do the answer forms have an id to land on? | yes, both, and the Dashboard's panel already links to them | `droost-cockpit/templates/_ui.html.twig::id="question-{{ q.id }}"`, `droost-cockpit/templates/_ui.html.twig::id="request-{{ r.id }}"`, `droost-cockpit/templates/panel/questions.html.twig::{{ path('cockpit_questions') }}#request-{{ r.id }}` |
| Does a landed-on form clear the bars at the top? | yes: the page keeps their height free above what is scrolled to | `droost-cockpit/public/cockpit.css::scroll-padding-top: calc(var(--ck-topbar-height) + var(--ck-projectbar-height) + var(--ck-space-m));` |
| How does the cockpit hold a spec for a ticket? | a ticket names the spec it builds, and its page shows it beside the ticket | `droost-cockpit/src/Entity/Ticket.php::public ?Spec $spec = NULL;`, `droost-cockpit/templates/panel/ticket_spec.html.twig::<a href="{{ path('cockpit_spec', {project: spec.project.slug, spec: spec.slug}) }}">{{ spec.title }}</a>` |
| Can a ticket name a spec that was removed? | no: a spec a ticket builds is refused removal | `droost-cockpit/src/Domain/Specs.php::retire the spec instead, or change what %s first.` |
| Does a run carry a spec the cockpit holds? | no: its first event's payload is kept as the run's levers and may name a file in the checkout; nothing reads it as a spec | `droost-cockpit/src/Domain/Runs.php::$run->levers = $payload;`, `none: levers['spec']` |
| How is a session tied to a ticket, and a run? | each has the ticket's key; a session has no run | `droost-cockpit/src/Entity/AgentSession.php::public ?string $ticketKey,`, `droost-cockpit/src/Entity/Run.php::public ?string $ticketKey,` |
| How are a ticket's runs found, and the ones under way? | by project and key, newest first; "active" is running or waiting | `droost-cockpit/src/Domain/Runs.php::$query->andWhere("r.status IN ('running', 'waiting')");` |
| What does a ticket's page show of its runs and sessions today? | two panels beside it, neither with a question | `droost-cockpit/src/Web/Panel/RunsTicketPanel.php::Beside a ticket: its runs, and the questions they wait on.`, `droost-cockpit/templates/panel/ticket_sessions.html.twig::<div class="card__title">Agent sessions</div>` |
| Is there already a list of a ticket's open questions? | no | `none: ticket-questions`, `none: No question is open on this ticket` |
| How does the ticket's page treat an empty part of its main column? | one muted line | `droost-cockpit/templates/ticket/show.html.twig::{% if shown %}{{ ui.timeline(shown) }}{% else %}<p class="muted">Nothing yet.</p>{% endif %}` |
| Who may open a ticket's page? | only someone in its project: the project is looked up for the person first | `droost-cockpit/src/Controller/TicketController.php::$in = $this->project($project);`, `docs/extending.md::ticket's page, which only someone in its project opens` |
| Whose questions does the Questions page list? | those of the person's projects | `droost-cockpit/src/Controller/QuestionController.php::$mine = $this->workbench->ids();` |
| Which of the two cards releases a hold under the supervisor? | the session's: the supervisor hands that answer back as the result of the agent's own question, and droost takes the human's answer from there | `README.md::result of the agent's own question. That is where droost takes a human's`, `droost-cockpit/templates/_ui.html.twig::Your answer goes into the agent's session as yours. droost takes it as the human's.` |
| What closes a run's question when the answer was given elsewhere? | the project's own record of the answer, which comes back as an event | `droost-cockpit/src/Domain/Runs.php::$found->answeredBy = 'the project';` |
| Is the block of links already a part of the design? | no | `none: question__about` |
| Where is the question shown in the style guide? | one form, with the ticket as a link in a row | `droost-cockpit/public/styleguide.html::site-agent · claude-code asked on <a href="#run">TICKET-12 Add a news listing</a>` |
| Which documents say what the two pages do? | the README's rows for Questions and Tickets | `README.md::answers what an agent's session waits on: a question with its options, or a step that needs approval.`, `README.md::comments, sees its runs, its diff and its history; removes it` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | On the Questions page, an open question of a run whose ticket the cockpit holds has, inside its form, a link to that ticket's page whose words are the ticket's key and then its title; an open request of a session on a ticket has the same. No link in a question's form has a bare key alone as its words | `droost-cockpit/tests/QuestionLinksTest.php::testQuestionNamesItsTicketAndWhatToRead` |
| AC-2 | An open question of a run whose ticket key names no ticket the cockpit holds shows that key as words and has no link to a ticket's page; a question of a run with no ticket names none | `droost-cockpit/tests/QuestionLinksTest.php::testKeyOfNoTicketIsWordsNotLink` |
| AC-3 | A question or request on a ticket that builds a spec has a link to that spec's page whose words are `Read the spec: ` and the spec's title. One on a ticket that builds no spec, on a ticket the cockpit does not hold, or on no ticket has no link to any spec | `droost-cockpit/tests/QuestionLinksTest.php::testQuestionNamesItsTicketAndWhatToRead`, `droost-cockpit/tests/QuestionLinksTest.php::testKeyOfNoTicketIsWordsNotLink` |
| AC-4 | A run's open question, on the Questions page, has a link to its run's page whose words are `The run: its phases and gates`. A session's open request has that link, to the latest run of its ticket that is running or waiting, and has no link to a run when its ticket has none such or it has no ticket | `droost-cockpit/tests/QuestionLinksTest.php::testQuestionNamesItsTicketAndWhatToRead` |
| AC-5 | A session's open request, on the Questions page, has a link to its session's page whose words are the seat's name and then `'s session: what the agent did` | `droost-cockpit/tests/QuestionLinksTest.php::testQuestionNamesItsTicketAndWhatToRead` |
| AC-6 | On a run's own page its open question has no link to that run, and on a session's own page its open request has no link to that session; each still has its link to the ticket | `droost-cockpit/tests/QuestionLinksTest.php::testOwnPageLeavesItsOwnLinkOff` |
| AC-7 | A ticket's page, on its Ticket tab, has after Comments and moves a card headed `Open questions` that lists every open request of the sessions on that ticket and every open question of the runs on that ticket, and nothing else: not an answered one, not one of another ticket of the project, and not one of a ticket with the same key in another project | `droost-cockpit/tests/QuestionLinksTest.php::testTicketPageListsItsOpenQuestions` |
| AC-8 | Each row of that card has the first line of the question (for an approval, its title) as a link to `/questions#request-<id>` for a session's and `/questions#question-<id>` for a run's, and the Questions page has a form with that id; the row names the seat that asked, says `in its session` or `in the run`, and says how long ago it was asked | `droost-cockpit/tests/QuestionLinksTest.php::testTicketPageListsItsOpenQuestions` |
| AC-9 | With no question open on the ticket the card is there and says `No question is open on this ticket.` | `droost-cockpit/tests/QuestionLinksTest.php::testTicketPageListsItsOpenQuestions` |
| AC-10 | A person who is not in the ticket's project is answered 404 for the ticket's page, as before, and sees nothing of its questions | `droost-cockpit/tests/QuestionLinksTest.php::testTicketsQuestionsAreNotShownOutsideItsProject` |
| AC-11 | On the Questions page and on a run's page, a run's open question whose ticket has a session with an open request of the kind question says that the seat's session on this ticket is waiting on a question too, with a link whose words are `answer that one` to `/questions#request-<id>` of the oldest such request. It says nothing of the kind when no session on the ticket waits on a question, when the session waits on an approval only, or when the run has no ticket | `droost-cockpit/tests/QuestionLinksTest.php::testRunsQuestionPointsToTheSessionsQuestion` |
| AC-12 | The block that names the ticket and holds the links is drawn as the design system has it: in the style guide's Question, small and muted above the question's words, its links wrapping onto another row in a narrow pane, at 827 and at 375 pixels wide | manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (Questions, a ticket's page, the style guide) and a local server served with the cockpit's own cockpit.css and cockpit.js: in the style guide's Question and on the Questions page the block was small (14 pixels) and muted above the question's words. At 827 pixels its four parts (About and the ticket, Read the spec, The run, the session) took two rows; at 375 pixels each took a row of its own. At both widths the document's scroll width was the pane's width, and a script found no part of the block with its box outside the pane |

## Test plan

`droost-cockpit/tests/QuestionLinksTest.php`, new, over the pages as a
person signed in sees them (the demo, and scenes of its own):

- AC-1 to AC-5: the Questions page with the demo's run question on
  TICKET-2 (no spec), a session and a request on TICKET-1 (which builds
  News listing and has a run under way), a run on a key no ticket has, and
  a run with no ticket. Each fails against the cockpit as it is.
- AC-6: the run's page and the session's page.
- AC-7 to AC-9: the ticket's page, with a second project that has a ticket
  of the same key and a question of its own, an answered question, and a
  ticket with nothing open.
- AC-10: a member of another project asks for the page.
- AC-11: the run's question with and without a waiting session, and with
  an approval only.

The existing suites (`PagesTest`, `SessionsTest`, `ReachTest`) run
unchanged unless one of them reads the words this ticket moves; any such
line is named in Realized.

By hand, in a browser, on the development cockpit under ddev
(`https://droost-cockpit.ddev.site`) or pages the test kernel rendered:
AC-12 at 827 and 375 pixels, and that a link from the ticket's page lands
on the form.

## Documentation

- `README.md`: the rows for Questions and Tickets in "The pages".
- `docs/design.md`: a decision, dated: what a question links to and why,
  why the two cards of one hold are not folded, what was turned down.
- `droost-cockpit/public/styleguide.html`: the Question shows the block.


## Realized

**Why it was built this way.** The decisions are in `docs/design.md`, "A
question says what it is about, and a ticket lists what is open on it".
What the diff does not show:

- The answer forms already had ids (`question-<id>`, `request-<id>`) and
  the Dashboard's panel already linked to them, so the ticket's page
  needed no new anchor, and the page already keeps the bars' height free
  above what is scrolled to.
- A run's question is stored as its headline and then its words, so "its
  first line" on the ticket's page is the headline when there is one. The
  Dashboard's panel does the same.
- `Reading` is a service of its own and not more of `Runs` or `Sessions`:
  what a question is about is read from both, and neither knows the
  other. It writes nothing and raises no event.
- Each open question now costs a few more reads as it is drawn (the
  ticket, the run, the session's question beside it). The Questions page
  holds at most the open ones; nothing was measured.
- `cockpit_ticket_of()` stays: the Dashboard's panel uses it.
- No existing test read the words that moved: `PagesTest`, `SessionsTest`
  and `ReachTest` pass with no line changed.
- Each new test was run against the cockpit as it was, with `Reading`
  there but nothing using it: all six failed.
- This suite's error page prints the lines of the test that asked, so the
  test of a person outside the project reads the question's words from
  the request and does not write them out, as `ReachTest` does.

**What was built, and where.**

- `droost-cockpit/src/Domain/Reading.php`, new: `about()`, `requests()`,
  `questions()`.
- `droost-cockpit/src/Twig/CockpitExtension.php`: `cockpit_about()`.
- `droost-cockpit/templates/_ui.html.twig`: a macro `about`, used by
  `question` and `request`; their headers lose the bare key and the bare
  "the run" / "<seat>'s session"; the run's question gains the line that
  points to the session's.
- `droost-cockpit/src/Controller/TicketController.php` and
  `droost-cockpit/templates/ticket/show.html.twig`: the card
  `#ticket-questions`.
- `droost-cockpit/public/cockpit.css`: `.question__about`, two rules.
- `droost-cockpit/public/styleguide.html`: the Question shows the block.
- `droost-cockpit/tests/QuestionLinksTest.php`, new: six tests.
- `README.md`, `docs/design.md`, and a row for `Reading` in
  `docs/extending.md`.

**How to check.**

- `ddev exec -d /var/www/html/droost-cockpit vendor/bin/phpunit tests/QuestionLinksTest.php`.
- In the cockpit, with an agent's session waiting on a ticket: on
  Questions the card begins `About <KEY> <title>` and, where they are
  held, `Read the spec: …`, `The run: its phases and gates`, `<seat>'s
  session: what the agent did`. Open the ticket: under Comments and moves,
  `Open questions` lists it; its link lands on the form.

**Not verified.** It was looked at in one browser (the desktop app's
browser pane, Chromium), in the light theme, on pages the test kernel
rendered for the demo and a local server served; not in a running
cockpit, not with a live supervisor's session and droost's hold side by
side, not in Safari or Firefox, not in the dark theme and not with a
screen reader. That the run's question closes once the session's is
answered was read from the code and the README, not watched. In a pane
under the width where the page's two columns become one, the card is
under the comments and above Move and Held by, not the last thing on the
page; that was seen at 827 and 375 pixels and left so. The ticket's page
does not update by itself when a question is asked or answered.
