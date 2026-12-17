# TICKET-67: The two findings of a code scan are settled: the redirect back to a page and the ticket form are each shown safe by a test, or fixed

## Summary

A code scan named two findings under `droost-cockpit/src`: an open
redirect in `WebController::back()` and a request forgery from the server
in the ticket form of `TicketController`. The ticket took both for false
alarms that no test shows to be false. Read for this plan, one is partly
real.

**The redirect is real in one form, and is fixed.** `back()` sends a
person to the path a form names in `_back` when it is a string that starts
with `/`, does not start with `//` and holds no backslash. A path with a
tab after the first slash, `/<tab>/host`, passes all three, and Symfony
puts it in the `Location` header as it is (tried for this plan: a
`RedirectResponse` keeps a tab, a newline, a carriage return and a NUL
unchanged). A browser takes tabs and newlines out of an address before it
reads it, as the URL standard says, which leaves `//host`: another site.
`//host`, `/\host` and `https://host` are refused today, and nothing holds
that with a test but one line for `https://`.

What is built:

- **`back()` refuses more.** It goes to the page a form names only when
  the path starts with one `/`, has no backslash, has no control character
  (anything under a space, and DEL), and has none of those written with a
  percent sign either: `%2f`, `%5c`, `%00` to `%1f`, `%7f`, in either case.
  Anything else goes to the route the controller names, as today. An
  encoded slash stays a path of the cockpit in a browser; it is refused
  because the ticket asks for it and nothing in front of the cockpit
  should be trusted to leave it encoded.
- **Tests hold it**, through a form that uses `back()`, for each bad form
  and for a good path.

**The request forgery is a false alarm, and a test holds it.** The form
reads `spec` from the query on a GET only to choose an option of a list it
draws; on a POST every field is the form's, and `spec` is looked up as a
spec's slug in the database. The one place under `src` that makes an
outgoing request is `Connectors::document()`, reached only from the page
where a connector asks to sign in, never from a ticket. What the scan
followed cannot be known without the scan; the reason is written in
Realized.

- **A test holds it both ways**: the form is sent with an address in the
  query's `spec` and in every field, and the test's HTTP client is asked
  for nothing; and under `src` only `Connectors.php` names an HTTP client,
  and nothing the ticket form calls names `Connectors`.

Left out, by name:

- **The scan run again.** This run has no scanner. The ticket's last line
  is for the session that started the run, with the reasons written here.
- **The fetch in `Connectors`** itself: the address there is the app's,
  by design, behind a list of hosts and a client that refuses a private
  address. It is not one of the two findings.
- **Any other redirect** in the cockpit (the sign-in's, the connector's
  own `back`): not named by the scan, not changed.
- **The version** is not raised.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What does `back()` let through today? | a string that starts with `/`, not with `//`, with no backslash; a control character is not looked for | `droost-cockpit/src/Controller/WebController.php::if (is_string($to) && str_starts_with($to, '/') && !str_starts_with($to, '//') && !str_contains($to, '\\')) {` |
| Who calls it? | the to-do's, the ticket's, the session's and the question's forms, each with a route to fall back to | `droost-cockpit/src/Controller/TodoController.php::return $this->back($request, 'cockpit_todos');`, `droost-cockpit/src/Controller/QuestionController.php::return $this->back($request, 'cockpit_questions');` |
| What do the cockpit's own forms put in `_back`? | a path the cockpit made with `path()` | `droost-cockpit/templates/todo/index.html.twig::<input type="hidden" name="_back" value="{{ here }}">` |
| Does a test hold that it never leaves the cockpit? | one line, for an `https://` address; none for the other forms | `droost-cockpit/tests/TodoTest.php::'_back' => 'https://example.test/elsewhere'`, `none: BackTest` |
| What does the ticket form do with `spec` from the query? | it is the form's first value for the list of specs, cast to a string; on a POST the field replaces it and is looked up as a slug | `droost-cockpit/src/Controller/TicketController.php::'spec' => (string) $request->query->get('spec'),`, `droost-cockpit/src/Controller/TicketController.php::$this->cockpit->specs->entity($in->id, $values['spec']);`, `droost-cockpit/src/Domain/Specs.php::'slug' => strtolower(trim($slug)),` |
| Where is the list drawn? | options of the project's specs; the value only marks one selected | `droost-cockpit/templates/ticket/form.html.twig::<select class="select" id="spec" name="spec">` |
| What under `src` makes an outgoing request? | `Connectors::document()`, with the client it is given | `droost-cockpit/src/Domain/Connectors.php::$response = $this->http->request('GET', $clientId, [` |
| Who reaches it? | `app()`, from `authorization()`, from the page where a connector asks to sign in | `droost-cockpit/src/Domain/Connectors.php::$document = $this->document($clientId);`, `droost-cockpit/src/Controller/AuthorizeController.php::$asked = $this->cockpit->connectors->authorization($request->query->all(), $origin . '/mcp');` |
| What else under `src` starts something outside PHP? | git, in the project's checkout, for a ticket's diff: `git diff` against a base that is never an option, which asks no network | `droost-cockpit/src/Domain/Checkout.php::nothing that`, `droost-cockpit/src/Domain/Checkout.php::$diff = self::git($dir, 'diff', '--no-color', '--no-ext-diff', $base, '--');` |
| Can a test see whether an outgoing request was made? | yes: the tests' HTTP client keeps every address it was asked for | `droost-cockpit/tests/Support/ClientDocuments.php::public array $asked = [];` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A form that uses `back()`, sent with `_back` of `//host`, `//host/path`, `/\host`, `\\host`, `https://host`, `http://host`, `host/path` or `javascript:alert(1)`, is answered by a redirect to the route the controller names, and never to what `_back` says | `droost-cockpit/tests/BackTest.php::testAnotherSiteIsNeverWhereFormGoesBackTo` |
| AC-2 | The same for a `_back` that starts with `/` and holds a control character anywhere: a tab, a line feed, a carriage return, a NUL, a vertical tab or DEL, among them `/<tab>/host` and `/<line feed>/host` | `droost-cockpit/tests/BackTest.php::testPathWithControlCharacterGoesToTheNamedRoute` |
| AC-3 | The same for a `_back` that starts with `/` and holds a slash, a backslash or a control character written with a percent sign, in either case: `/%2f%2fhost`, `/%2F/host`, `/%5chost`, `/%5Chost`, `/%09/host`, `/%0a/host`, `/%00`, `/%7f` | `droost-cockpit/tests/BackTest.php::testPathWithEncodedSlashOrControlCharacterGoesToTheNamedRoute` |
| AC-4 | A `_back` that is a plain path of the cockpit, with or without a query (`/todo?all=1`, `/questions`), is where the redirect goes, as before | `droost-cockpit/tests/BackTest.php::testPlainPathOfTheCockpitIsWhereTheFormGoesBackTo` |
| AC-5 | For every `_back` of AC-1 to AC-3 the `Location` of the answer starts with one `/` followed by a character that is neither `/` nor a backslash, and holds no control character | `droost-cockpit/tests/BackTest.php::testAnswerIsAlwaysPathOfTheCockpit` |
| AC-6 | The ticket form, asked for with an address as the query's `spec` and sent with an address in `spec` and in every other field, makes no outgoing request: the tests' HTTP client is asked for nothing, a GET draws the form, and a POST with an address as `spec` files no ticket and says there is no such spec | `droost-cockpit/tests/BackTest.php::testTicketFormMakesNoOutgoingRequest` |
| AC-7 | Under `droost-cockpit/src`, `Domain/Connectors.php` is the only file that names an HTTP client, and none of `Controller/TicketController.php`, `Domain/Tickets.php` and `Domain/Specs.php` names `Connectors` or an HTTP client | `droost-cockpit/tests/BackTest.php::testOnlyConnectorsNamesAnHttpClient` |

## Test plan

`droost-cockpit/tests/BackTest.php`, new, over the test database, signed in
as a member.

- A to-do's "Cross off" form, which ends in `back()`, sent once for each
  `_back` of a data provider: AC-1, AC-2, AC-3, AC-5 (the bad forms) and
  AC-4 (the good ones).
- The ticket form of a project, a GET and a POST with addresses, and the
  tests' HTTP client's list of what it was asked: AC-6.
- The source read as text: AC-7.

Each bad form is tried against `back()` as it is today first, to see which
the old rule let through, and Realized says which.

By hand: nothing. No browser is needed: what a browser does with a tab is
the URL standard's, and the rule refuses it before a browser sees it.

## Documentation

- `docs/design.md`: a dated entry among the decisions: what `back()`
  takes and why a tab is refused, and why the ticket form's finding is a
  false alarm.


## Realized

**Why it was built this way.** The decision is in `docs/design.md`, "A
form goes back only to a path of the cockpit, and the ticket form asks the
network for nothing". What the diff does not show:

- **The redirect: real in one form, now fixed.** The tests were written
  first and run against `back()` as it was. `//host`, `/\host`,
  `\\host`, `https://host`, `http://host`, `host/path` and `javascript:`
  were already refused. A path with a control character was not:
  `/<tab>/evil.example` came back as the `Location`, byte for byte. A
  browser takes a tab and a newline out of an address before reading it,
  which leaves `//evil.example`. That last step is the URL standard's and
  was not tried in a browser here. The encoded forms (`/%2f%2fhost`,
  `/%5chost`) also came back as they were sent; to a browser they are
  paths of the cockpit, and they are refused now because the ticket says
  each goes to the named route.
- Every controller that ends in `back()` checks its form's token first,
  so the old rule could be reached only by a form the cockpit itself drew
  for a person who was signed in. It is fixed all the same.
- The rule is two patterns in `back()` and nothing else: no new method,
  no change to a caller or a template. `\A` and `\z` are used, not `^`
  and `$`, since `$` lets a last newline by.
- **The request forgery: a false alarm.** Traced by reading: the ticket
  form's `spec` from the query is cast to a string and given to the
  template, which marks one option of the list of specs selected. On a
  POST each value is the form's own field; `spec` goes to
  `Specs::entity()`, a lookup by slug in the database; the title, type,
  text, priority and `waits_on` go to `Tickets::create()` and `update()`,
  which write rows and raise `TicketChanged`. Under `src` one file names
  an HTTP client, `Domain/Connectors.php`; its fetch is `document()`,
  called by `app()`, called by `authorization()`, called by
  `AuthorizeController` alone. None of `TicketController`, `Tickets` and
  `Specs` names `Connectors`. `Checkout` runs `git diff` for a ticket's
  diff, with a base that a pattern keeps from being an option; that is
  not a request. What the scan followed is not known, and the entry in
  the design document says what was guessed.
- The fetch in `Connectors` takes the app's address from the query of the
  sign-in page by design, behind a list of hosts and a client that
  refuses a private address. It was read, not changed, and is not one of
  the two findings.

**What was built, and where.**

- `droost-cockpit/src/Controller/WebController.php`: the rule in `back()`.
- `droost-cockpit/tests/BackTest.php`, new, 7 tests: 29 bad forms of
  `_back`, 5 good ones, the ticket form with an address in every field
  and the tests' HTTP client asked for nothing, and the source read for
  who names an HTTP client.
- `docs/design.md`: the entry.

**How to check.**

- `ddev exec -d /var/www/html/droost-cockpit vendor/bin/phpunit tests/BackTest.php`.
- Put the old line back in `back()` and three of the seven fail, the
  first on `/<tab>/evil.example`: seen before the fix was written.

**The ticket's "Done when", line by line.**

- A test holds that `back()` never leaves the cockpit, for `//host`,
  `/\host`, `https://host`, a control character and an encoded slash:
  held by tests (AC-1, AC-2, AC-3, AC-5), and a good path still works
  (AC-4).
- It is settled what the ticket form can reach: no outgoing request;
  held by tests (AC-6, AC-7), and the reason is written above and in the
  design document. What the scan itself followed is a guess.
- Whatever is real is fixed, with its test: the tab in `back()`.
- The scan is run again over `src` and what it still names is written in
  the ticket: **not done.** This run has no scanner. It is left for the
  session that started the run; nothing was written in the ticket about
  a second scan.

**Not verified.** The scan was not run again, so whether it still names
either finding is not known; a scanner that reads patterns may go on
naming `back()` though the tests hold it. No browser was used: that a
browser makes `/<tab>/host` into `//host` is from the URL standard. The
running cockpits were not rebuilt or looked at. Other redirects of the
cockpit (the sign-in's target, the connector's `back`) were not examined:
the scan did not name them.
