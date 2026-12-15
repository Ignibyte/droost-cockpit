# TICKET-7: Sign-in for Claude's custom connectors (OAuth)

## Summary

A person adds the cockpit's `/mcp` address as a custom connector in Claude
and signs in as themselves, on the cockpit's own page, with the name and
password they already have. No seat's token is pasted anywhere. The cockpit
asks them once whether to let the app in; when they say yes it makes a
manager's seat that is theirs, and the app's tokens open that seat. Through
it the connector reaches the projects its person is in and nothing else,
and what it does is recorded as that seat's, never as the person's own
click. The person sees their connections on their account page and ends one
there. A seat's bearer token works as it does today.

The cockpit is its own authorization server, as the Model Context Protocol
asks of a server today (revision 2026-07-28, read on 2026-12-14): it says
where to sign in when `/mcp` answers 401, publishes the two metadata
documents, gives an authorization code that needs PKCE, and gives an access
token good for an hour with a refresh token that is replaced each time it
is used. It knows an app by the client document the app publishes (a Client
ID Metadata Document), which is what that revision prefers and what Claude
chooses when a server offers it. It keeps no list of registered apps and
takes no registration from anyone.

Three things in the ticket are not true of the code or of Claude today:

- **A seat belongs to no person.** "A manager's seat of that person" does
  not exist: a manager's seat bound to no project reaches every project,
  whoever sits in it. This run makes the seat that is a person's.
  TICKET-3's plan left that out and named this ticket for it.
- **Claude's custom connectors no longer need OAuth.** A custom connector
  can send a fixed bearer token in a request header, so a seat's token
  already works there. Everyone who uses that connector then shares one
  seat. What OAuth adds is that each person signs in as themselves.
- **OAuth does not bring a local cockpit to Claude.** Claude calls a
  connector from Anthropic's servers, so the cockpit still has to be
  reachable from the internet, over HTTPS, on port 443; Claude refuses an
  address that names another port. A cockpit under ddev is on one machine,
  and the add-on serves it on port 8787, so a connector in Claude cannot
  reach it as it is. It keeps the stdio lines; a tunnel, which gives it a
  public address on port 443, is the person's own to open. Claude Code on
  the same machine can sign in to it without one.

Left out, by name:

- **Dynamic client registration.** The current revision deprecates it, and
  it is an address where anyone on the internet could make the cockpit
  write rows.
- **Apps registered by hand, client secrets and signed client assertions.**
  An app is a public client known by its document.
- **Scopes.** The cockpit has one kind of permission for a connector: a
  manager's seat of its person. Nothing is asked for in parts.
- **OpenID Connect, a revocation address and a token introspection
  address.** The person ends a connection on a page.
- **Connecting a whole organization without each person saying yes**
  (Anthropic's Enterprise Managed Auth).
- **Apps that run in a browser page of another site.** No CORS headers are
  sent.
- **A cockpit served under a path and not at the root of its host.** The
  metadata documents are at the root.
- **OAuth for `/work-items/v1`.** droost, the supervisor and the runner
  keep their seats' tokens.
- **Single sign-on for people.** The cockpit gives tokens; it does not take
  another service's.
- **Hosts other than Claude.** Another app whose host is let in may sign in
  the same way; only Claude is checked.

Follow-up tickets for the builder to file:

- The MCP server speaks revision 2026-07-28 (`server/discover`, the version
  in every request, no `initialize`) beside the three it speaks. Sign-in
  does not depend on it, and Claude still speaks the earlier ones.
- Dynamic client registration, if an app that is wanted turns out to have
  no client document.

## Decisions

**The cockpit is its own authorization server, written here; no OAuth
library.** `league/oauth2-server` and its Symfony bundle were turned down.
They cover the authorization code, PKCE and refresh tokens, which is a few
hundred lines against one table. They do not cover what MCP adds: the
two metadata documents, client documents, the `resource` parameter and the
`iss` parameter. They bring several more packages into the image, signed
tokens that the cockpit cannot end before they expire without keeping a
list anyway, and a key pair to make, keep on a volume and replace. The
cockpit already has the pattern it needs: a random token shown once and
kept as a sha256, as a seat's is.

**An app is known by its client document, fetched when a person signs in.**
The current revision says servers should do this and deprecates
registration; Claude calls it "the recommended option" and chooses it when
the server's metadata says `client_id_metadata_document_supported` and
lists `none` as a way to authenticate at the token endpoint. Claude Code
uses it too. So one mechanism serves both, with no table of apps. Turned
down: registration (above), and asking each person to type a client id
into Claude's dialog, which is pasting again.

**One new package: `symfony/http-client`.** Reading the client document is
the first request the cockpit itself makes outward. Symfony's client is
from the vendor the cockpit already rests on, refuses private addresses
when asked to (`NoPrivateNetworkHttpClient`), and has a stand-in for tests
so no test needs the network. Turned down: PHP's own streams, where the
guard against a name that resolves to a private address would be written
by hand, and is easy to get wrong.

**Which hosts' apps are let in is a setting, and it starts with
Anthropic's.** `COCKPIT_CONNECTOR_HOSTS` (default `claude.ai claude.com`)
names the hosts a client document may come from. The cockpit fetches from
no other, and a link that asks a person to let in an app from elsewhere is
refused before they are asked. Empty, nobody connects an app and bearer
tokens are all there is. Turned down: fetching whatever address a request
names. A person who clicks a crafted link would be asked to let a
stranger's app act as them, and the cockpit would make requests wherever a
stranger pointed it.

**A token leads to a connection, and a connection to a person and their
seat.** Saying yes makes a row, a *connection*: this person let this app
in. The connection belongs to a manager's seat whose owner is the person.
There is one such seat for a person and an app; signing in again finds it,
so its history stays in one place, and each device that signs in has a
connection of its own under it. The seat is bound to no project.
Everything behind `/mcp` (the tools, the rules, the logs, the Agents page)
takes a seat today and goes on taking one. Turned down: a seat for each
project, chosen as the person says yes. A manager's seat is where a person
sees all their projects at once (`cockpit_check`), and a connector for each
project would be as many sign-ins.

**The seat reaches what its person reaches, asked each time.** A seat with
an owner answers `mayUse()` with its owner's answer, which TICKET-3 made
"an admin, or a member". Nothing is copied at sign-in, so taking a person
out of a project takes their connector out with the next request. A
project the person is not in reads as a project that is not there, which
is TICKET-3's rule for pages.

**The connector does no more than its person may.** Only an admin adds a
project on a page, and only an admin makes a seat. A person who is no
admin gets a seat by signing in, and that seat may not add a project. It
has no token of its own, so it cannot be turned into a bearer token to
hand on.

**What the connector does is a seat's deed.** The actor is the seat, so an
answer or a spec revision given through it says `by_person` false, the log
names the seat, and `COCKPIT_PERSON_ONLY_ANSWERS=1` shuts it out as it
shuts out any seat. That is how the cockpit already keeps apart a click
and a program, and the connector is a program.

**Tokens.** All three are 64 hex digits from `random_bytes()`, kept as a
sha256. A code is good for a minute and once. An access token is good for
an hour. A refresh token is replaced each time it is used, as the
specification requires for a public client, and is good for 30 days after
its last use. A refresh token or a code that comes back a second time ends
that connection: one of the two who hold it should not, and the cockpit
cannot tell which. The person signs in again.

**An access token opens `/mcp` only.** The specification has a token
bound to the server it was asked for. A `resource` that is not the
cockpit's `/mcp` address is refused, and `/work-items/v1` does not take an
access token.

**An `Origin` from a let-in host passes.** `/mcp` refuses an `Origin`
that is not the cockpit's own host. Anthropic's notes on testing a
connector name strict `Origin` checks as a reason Claude cannot connect.
So an `Origin` whose host is in `COCKPIT_CONNECTOR_HOSTS` is let through to
the token check, and every other foreign one is refused as today.

**The cockpit says its address as the request named it.** The metadata
and the 401 are built from the request's scheme and host, which the
trusted proxy vouches for. No new setting for a public address. Serving it
over HTTPS is the deployment's, as it is for the pages' passwords.

**The person ends a connection; an admin ends the seat.** Connections are
on the person's account page (TICKET-6's), each with a button. Ending the
seat ends them all. The seat's own page stays as TICKET-3 left it, for
admins: the person reads what their connector did in the logs of the
projects they are in. A changed password does not end a connection; the
list is on the page where the password is changed.

## Questions for the owner

1. **Which apps may connect: Anthropic's only, unless you say otherwise?**
   Recommended: yes. `COCKPIT_CONNECTOR_HOSTS` starts as
   `claude.ai claude.com`; you add a host to let another app in, or empty
   it to turn sign-in off.
2. **May every person signed in connect an app, or only an admin?**
   Recommended: every person. Today only an admin makes a seat, so this is
   new: a person gets a manager's seat of their own by signing in. It
   reaches no more than they do, adds no project unless they are an admin,
   and has no token to hand on.
3. **AC-12 needs your cockpit on a public https address, port 443, for a
   few minutes. Will you open a tunnel to it at review?** Recommended: yes,
   Cloudflare Tunnel or ngrok to the development site, closed afterwards,
   as Anthropic's own page on testing a connector advises. Without it the
   run ends with AC-12 marked manual and not yet seen.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| How does `/mcp` know who is asking today? | By a bearer token, which `SeatGate` turns into a seat or the cockpit's 401. The controllers call it themselves; the firewall leaves these paths alone and keeps no session | `droost-cockpit/src/Http/SeatGate.php::$seat = $this->seats->authenticate($token);` `droost-cockpit/config/packages/security.yaml::controllers themselves (Droost\Cockpit\Http\SeatGate)` |
| How is a seat's token made, kept and checked? | 64 hex digits from `random_bytes()`, shown once, kept as a sha256 in a column that is unique and never empty; a seat that was ended is not found | `droost-cockpit/src/Domain/Seats.php::$token = bin2hex(random_bytes(32));` `droost-cockpit/src/Domain/Seats.php::findOneBy(['tokenHash' => hash('sha256', $token)])` `droost-cockpit/src/Entity/Seat.php::The sha256 of its token.` |
| What does the 401 say today? | `WWW-Authenticate: Bearer` and nothing more, for every API path; a test holds `/mcp` to exactly that | `droost-cockpit/src/Http/ApiListener.php::['WWW-Authenticate' => 'Bearer']` `droost-cockpit/tests/KernelTest.php::$this->request('POST', '/mcp', 'wrong', $ping)->headers['WWW-Authenticate']` |
| Is any of OAuth here already? | No: no metadata document, no code, no library for it | `none: oauth-protected-resource` `none: code_challenge` `none: oauth2-server` |
| Does a seat belong to a person? | No. A seat has a role, a project or none, and a host; a manager's seat bound to no project may use every project | `droost-cockpit/src/Entity/Seat.php::The project it is bound to; none only for a manager.` `droost-cockpit/src/Entity/Seat.php::return $this->project === NULL ? $this->isManager() : $this->project->id === $projectId;` |
| Is everything behind `/mcp` written for a seat? | Yes: the server, the tools and the project a call means all take a `Seat` | `droost-cockpit/src/Mcp/Server.php::public function handle(mixed $message, Seat $seat): ?array` `droost-cockpit/src/Mcp/Tools.php::public function call(string $name, array $arguments, Seat $seat): array` `droost-cockpit/src/Cockpit.php::public function projectFor(Seat $seat, ?string $slug): int` |
| How does the cockpit keep that something came through a seat? | The rules ask the actor whether it is a person; an answer and a spec revision keep the reply, and one setting leaves answers to a person signed in | `droost-cockpit/src/Domain/ActorInterface.php::Whether this is a person signed in, and not a program in a seat.` `droost-cockpit/src/Domain/Sessions.php::$request->answeredByPerson = $by->isPerson();` `droost-cockpit/config/services.yaml::COCKPIT_PERSON_ONLY_ANSWERS` `docs/design.md::the cockpit keeps that it came through a seat` |
| Where is "may this actor use this project" asked? | In one method every actor has; the services and the tools call it | `droost-cockpit/src/Domain/ActorInterface.php::Whether the actor may work in a project.` `droost-cockpit/src/Domain/Lookout.php::$by->mayUse($in->id)` |
| What may a manager's seat do that a person who is no admin may not? | Add a project: an admin's on the page, any manager's seat's as a tool. Making a seat is an admin's too | `droost-cockpit/src/Controller/ProjectController.php::#[IsGranted('ROLE_ADMIN')]` `droost-cockpit/src/Mcp/CoreTools.php::$tools['project_create']` `droost-cockpit/src/Controller/AgentController.php::#[IsGranted('ROLE_ADMIN')]` |
| Can a seat be given a new token from two places? | Yes, the command and the seat's page, both through one method | `droost-cockpit/src/Domain/Seats.php::public function rotate(string $name): string` `droost-cockpit/src/Command/SeatTokenCommand.php::$token = $this->seats->rotate($name);` |
| Does `/mcp` look at `Origin`? | Yes: one that is sent has to be the cockpit's own host, or the answer is 403 | `droost-cockpit/src/Controller/Api/McpController.php::this origin may not use the cockpit` |
| Will a person who must sign in first come back to where they were going? | The sign-in form is Symfony's `form_login`, which keeps the page a stranger asked for and returns there; the dashboard is only where it goes when there is none | `droost-cockpit/config/packages/security.yaml::default_target_path: cockpit_dashboard` |
| Can a form on a page send the browser to another site? | Not as the pages are sent today: the policy lets a form go to the cockpit only, and Chrome holds a form's redirect to that | `droost-cockpit/src/Http/PageHeaders.php::"form-action 'self'"` |
| How does the cockpit know its own public address? | From the request, as the trusted proxy says it was; the image trusts private ranges | `droost-cockpit/config/packages/framework.yaml::trusted_proxies: '%env(TRUSTED_PROXIES)%'` `droost-cockpit/Dockerfile::TRUSTED_PROXIES=private_ranges` |
| Can the cockpit make a request outward today? | No. It has no HTTP client, and the extension guide says so | `docs/extending.md::is not one of the cockpit's packages` `droost-cockpit/composer.json::"symfony/rate-limiter": "7.4.*"` |
| Which revisions of MCP does the server speak? | Three, the newest 2025-06-18; all begin with `initialize` | `droost-cockpit/src/Mcp/Server.php::public const PROTOCOLS = ['2025-06-18', '2025-03-26', '2024-11-05'];` |
| What do the documents say of this today? | That it is not built, that it was the owner's to decide, and that a connector needs a public https address | `README.md::Sign-in for Claude's custom connectors` `docs/design.md::Sign-in for a remote cockpit's MCP.` `droost-cockpit/src/Cli/Connect.php::so they need a public https URL` |
| How do tests call the APIs and the pages? | `request()` sends what a program would, with a bearer token; the browser signs in through the form or with `loginUser` | `droost-cockpit/tests/CockpitTestCase.php::protected function request(string $method, string $path, string $token = ''` `droost-cockpit/tests/PagesTest.php::submitForm('Sign in'` |

## Acceptance criteria

`<origin>` below is the cockpit's address as the request named it, for
example `https://cockpit.example`. "The app" is the program that asks to be
let in, and its client address is the `client_id` it sends.

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | Asked with no token, or with one it does not know, `/mcp` answers 401 with the header `WWW-Authenticate: Bearer resource_metadata="<origin>/.well-known/oauth-protected-resource/mcp"`. That address and `<origin>/.well-known/oauth-protected-resource` answer, without a token, a JSON document whose `resource` is `<origin>/mcp` and whose `authorization_servers` holds `<origin>` and nothing else. `<origin>/.well-known/oauth-authorization-server` answers, without a token, a JSON document whose `issuer` is `<origin>`, which names an authorization endpoint and a token endpoint under `<origin>`, says `response_types_supported` is `code`, `grant_types_supported` is `authorization_code` and `refresh_token`, `code_challenge_methods_supported` is `S256` and `token_endpoint_auth_methods_supported` is `none`, says `client_id_metadata_document_supported` and `authorization_response_iss_parameter_supported` are true, and has no `registration_endpoint`. | `droost-cockpit/tests/ConnectorTest.php::testMcpSaysWhereToSignIn`, `droost-cockpit/tests/KernelTest.php::testMcpRefusesTheRest` |
| AC-2 | A seat's bearer token works as it does today. With a manager's token `/mcp` lists and calls the same tools; an agent's token is refused a manager's tool in the same words; `/work-items/v1` answers a seat's token as before, and its 401 still says `WWW-Authenticate: Bearer` and no more; `cockpit mcp --seat` over stdio is unchanged. A request to `/mcp` whose `Origin` names a host that is neither the cockpit's own nor one in `COCKPIT_CONNECTOR_HOSTS` is answered 403 as today, and one that names a host in that setting is answered as a request with no `Origin` is. | `droost-cockpit/tests/ConnectorTest.php::testSeatsTokensWorkAsBefore`, `droost-cockpit/tests/KernelTest.php::testMcpRefusesTheRest`, `droost-cockpit/tests/CliTest.php::testMcpIsServedOverStdio`, `droost-cockpit/tests/McpTest.php::testEachSeatHasItsTools` |
| AC-3 | A person whose browser follows an app's authorization request and who is not signed in is sent to the sign-in page and, once signed in, comes back to the request. The cockpit then asks them, on a page of its own, whether to let the app in. The page names the host of the app's client address and the host the answer is sent back to, shows the name the app gives itself as the app's own word, names the person signed in, and says what the app may then do: what a manager's seat of theirs may, in the projects they are in. Until they say yes, no seat, no connection and no code is made. When they say no, their browser is sent to the app's redirect address with `error=access_denied`, the app's `state` and `iss`, and nothing is made. | `droost-cockpit/tests/ConnectorTest.php::testPageAsksAfterSignInAndNoMakesNothing` |
| AC-4 | When the person says yes, their browser is sent to the app's redirect address with a `code`, the app's `state`, and `iss` equal to `<origin>`. The token endpoint, sent that code as a form (`application/x-www-form-urlencoded`) with `grant_type=authorization_code`, the same `client_id` and `redirect_uri`, and the `code_verifier` whose SHA-256 is the `code_challenge` the app sent, answers JSON with `access_token`, `token_type` `Bearer`, `expires_in` 3600 and `refresh_token`, under `Cache-Control: no-store`. With that access token as its bearer token, `/mcp` answers `tools/list` with a manager's tools and runs a tool that is called. | `droost-cockpit/tests/ConnectorTest.php::testYesGivesCodeWhoseTokensOpenMcp` |
| AC-5 | An authorization request the cockpit cannot trust is refused on a page of the cockpit that says why in a sentence, and the browser is sent nowhere else: when `client_id` is not an `https` address with a path; when its host is not in `COCKPIT_CONNECTOR_HOSTS` (`claude.ai` and `claude.com` unless set otherwise), and the page then names the host and the setting; when the document at that address does not answer 200 (a redirect is not followed), is not JSON, lacks `client_id`, `client_name` or `redirect_uris`, or gives a `client_id` that is not the address it was fetched from; and when `redirect_uri` is not one of the document's `redirect_uris`, compared letter for letter, except that the port is not compared when the host is `localhost`, `127.0.0.1` or `[::1]`. A request that passes those checks and is wrong otherwise is answered without asking the person whether to let the app in, by sending the browser to the redirect address with the app's `state`, `iss`, no `code`, and an `error`: `unsupported_response_type` when `response_type` is not `code`, `invalid_request` when there is no `code_challenge` or `code_challenge_method` is not `S256`, and `invalid_target` when a `resource` is sent that is not `<origin>/mcp`. | `droost-cockpit/tests/ConnectorTest.php::testUntrustedRequestIsRefusedOnThePage` |
| AC-6 | The token endpoint answers 400 with JSON whose `error` is `invalid_grant`, and gives no token, for a code the cockpit never gave, a code older than a minute, a code sent with another `client_id` or `redirect_uri` than it was given for, and a `code_verifier` that does not match. A code is good once: sent a second time it is refused in the same way, and the tokens its first use gave stop working. The `error` is `unsupported_grant_type` for a `grant_type` other than `authorization_code` and `refresh_token`, and `invalid_target` for a `resource` that is not `<origin>/mcp`. | `droost-cockpit/tests/ConnectorTest.php::testTokenEndpointRefusesBadCodes` |
| AC-7 | An access token is good for an hour. After that `/mcp` answers it 401, as it answers a token it does not know. The token endpoint, sent `grant_type=refresh_token` with the refresh token and the app's `client_id`, answers a new access token and a new refresh token, and the access token and the refresh token the connection had before are good no more. It answers `invalid_grant` for a refresh token the cockpit never gave, one sent with another `client_id`, one not used for 30 days, and one that was already used. The second use of a refresh token also ends the connection: the tokens that replaced it stop working. | `droost-cockpit/tests/ConnectorTest.php::testAccessLastsAnHourAndRefreshIsReplaced` |
| AC-8 | Saying yes makes a manager's seat that belongs to the person: it is bound to no project, its name is made from the name they sign in with, and the host of the app's client address is what sits in it. When the same person says yes to the same app again, that seat is used and no other is made. The seat has no token of its own: no seat's bearer token opens it, and a new token for it (`cockpit seat:token`, New token on its page) is refused in a line that says this seat is signed in to. | `droost-cockpit/tests/ConnectorTest.php::testYesMakesPersonsOwnSeat`, `droost-cockpit/tests/CliTest.php::testConnectorsSeatHasNoTokenAndEndsWithItsSeat` |
| AC-9 | Through its seat the connector reaches what its person reaches when signed in, and no more. A project the person is not in is in no tool's answer, in no list of resources and in no list of projects to name; a tool call or a resource that names it is refused in the words used for a project the cockpit does not have. This holds from the next request after the person is let into a project or taken out of one. `project_create` is refused when the person is no admin, in a line that says an admin adds a project. | `droost-cockpit/tests/ConnectorTest.php::testConnectorReachesWhatItsPersonReaches` |
| AC-10 | What the connector does is recorded as its seat's and not as a person's: a ticket's log names the seat; an answer to a run's question, an answer to a session's request and a spec revision given through it say `by_person` false; and with `COCKPIT_PERSON_ONLY_ANSWERS=1` its `request_answer` is refused as any seat's is. An access token opens `/mcp` and nothing else: `/work-items/v1` answers it 401. | `droost-cockpit/tests/ConnectorTest.php::testConnectorsDeedsAreItsSeats` |
| AC-11 | The person's account page lists their connections: the app's host, the seat, when it was let in and when it was last used. They end one there, after being asked once more; from then `/mcp` answers its access token 401 and the token endpoint answers its refresh token `invalid_grant`. A request to end a connection that is not theirs is answered 404 and ends nothing. Ending the seat (`cockpit seat:revoke`, End the seat on its page) ends every connection of that seat in the same way. Letting an app in and ending a connection are each an entry in the log of what happens to people on the Activity page, with when, who and which app; no entry, and no page asked for afterwards, holds a token or a code. | `droost-cockpit/tests/ConnectorTest.php::testPersonSeesAndEndsConnections`, `droost-cockpit/tests/CliTest.php::testConnectorsSeatHasNoTokenAndEndsWithItsSeat` |
| AC-12 | With the cockpit reachable from the internet at an https address on port 443, a person adds `<that address>/mcp` as a custom connector in Claude, keeps the sign-in settings Claude detects, signs in on the cockpit's page and says yes; Claude then lists the cockpit's tools, and a tool Claude calls is in the cockpit's log under the connector's seat. Only a live Claude, calling from Anthropic's servers, and a publicly reachable cockpit can show this: no test in this repository can. | manual — only a live Claude calling from Anthropic's servers, and a cockpit reachable from the internet at an https address on port 443, can show it; the owner opens a tunnel at review, and until then it has not been looked at |

## Test plan

PHPUnit, in `droost-cockpit/tests/`, over the test database. The
supervisor's and the workflow's suites get nothing.

What a test can prove is everything the cockpit does when a client keeps
to the specification: a test plays the client, step by step, as the
specification's own flow has it. What only a live connector can prove is
that Claude finds its way through those steps from Anthropic's servers
(AC-12). That is the one manual criterion.

- **A new `ConnectorTest.php`** plays the app. Its client documents come
  from a stand-in for the HTTP client, so no test needs the network; one is
  Claude Code's own document, word for word as read on 2026-12-14 (under
  Approach), and one is made up at a `claude.ai` address with
  `https://claude.ai/api/mcp/auth_callback` as its redirect address.
  - AC-1: `POST /mcp` with no token and with a wrong one; read the header;
    `GET` the address it names, the same without `/mcp`, and the
    authorization server's document; assert each field. Ask once as
    `https://cockpit.example` and once as another host, and see `<origin>`
    follow.
  - AC-3, AC-4: with the browser, `GET` the authorization endpoint the
    metadata named, with a challenge the test made; be sent to `/login`;
    sign in through the form with a real hash; land on the page that asks;
    assert its words, and that `seats` and the connections table have no
    new row; say no in one test and yes in another; read `code`, `state`
    and `iss` from the `Location` header; `POST` the form to the token
    endpoint; call `tools/list` and one tool with the access token.
  - AC-5: one request for each reason, asserting a page of the cockpit
    with status 400, the sentence, and no `Location` header; the stand-in
    answers 404, a 302, text that is not JSON, a document short of a field,
    and one whose `client_id` is another address. The loopback rule with
    Claude Code's document and `http://localhost:3118/callback`,
    `http://127.0.0.1:49152/callback` (both pass) and
    `http://localhost:3118/other` (refused). Then the three that are sent
    back with an `error`.
  - AC-6, AC-7: each refusal at the token endpoint. A code "older than a
    minute", an access token "after an hour" and a refresh token "not used
    for 30 days" are made by moving the row's time in the database, as no
    test here waits. Use a code twice; use a refresh token twice; assert
    the tokens that were good are answered 401 and `invalid_grant`.
  - AC-8: the seat's row after yes (role, no project, owner, host, name);
    yes a second time, one seat still; `Seats::authenticate()` finds it by
    no token; `rotate()` is refused.
  - AC-9: a person in one of two projects (TICKET-3's helpers), each
    project with a ticket, a session, a document and a seat whose words the
    test can search for. Through the access token call `cockpit_overview`,
    `cockpit_check`, `seat_list`, `ticket_list` with and without a project,
    `session_list`, `record_list`, `resources/list`, and `resources/read`
    and `ticket_get` naming the other project. Take the person out of
    their project, call again; let them in, call again. `project_create`
    as a person and as an admin.
  - AC-10: move a ticket, answer a run's question and a session's request,
    save a spec revision, through the access token; read the rows. Set
    `COCKPIT_PERSON_ONLY_ANSWERS` as `SessionsTest` does. `GET
    /work-items/v1/seat` with the access token.
  - AC-11: the account page's list; end one's own; `POST` to end another
    person's; `cockpit seat:revoke` and the page's button; the entries on
    `/activity`; search the account page, the Activity page and the seat's
    page for each token and the code.
- **`KernelTest.php`**: the assertion that `/mcp` says exactly `Bearer` on
  a 401 becomes AC-1's header; `/work-items/v1` keeps `Bearer` (AC-2). An
  `Origin` of `https://claude.ai` with a seat's token is answered 200, and
  `https://evil.example` stays 403 (AC-2).
- **`McpTest.php`, `WorkItemsApiTest.php`, `CliTest.php`** pass unchanged
  apart from that: they are what "as today" means (AC-2). `CliTest` gains
  `seat:token` refused for a connector's seat (AC-8).
- The consent page's `Content-Security-Policy` is asserted to let its form
  go to the redirect address's origin, since no test's browser enforces
  the policy and Chrome does.

By hand, and no criterion rests on these:

- **Claude Code against the development site**, which needs no public
  address because Claude Code runs on the same machine:
  `claude mcp add --transport http droost-cockpit https://droost-cockpit.ddev.site/mcp`,
  then `/mcp` in Claude Code, sign in as `chad`, say yes, list the tools.
  Node has to trust ddev's certificate
  (`NODE_EXTRA_CA_CERTS="$(mkcert -CAROOT)/rootCA.pem"`), and the cockpit
  has to reach `claude.ai` for the client document. This is a real client
  through every step but Anthropic's servers.
- In Chrome, that saying yes does leave the cockpit for the redirect
  address (the policy), and that the page that asks reads well in a narrow
  pane and in the dark theme.
- The MCP Inspector, which Anthropic's page on testing advises before
  Claude itself:
  `npx @modelcontextprotocol/inspector --cli <address>/mcp --transport http --method tools/list`.
- **AC-12**, at review, through a tunnel (question 3), whose address has
  no port in it:
  `curl -i <address>/.well-known/oauth-protected-resource/mcp` from
  another network first, then Claude's Add custom connector. Say what
  Claude detected (its client address is not in Anthropic's pages) and
  whether it sent an `Origin`.

## Documentation

- `README.md`: "Connect a desktop app" says how a person adds the cockpit as a custom connector and signs in, what `COCKPIT_CONNECTOR_HOSTS` is, and that a local cockpit still needs the stdio lines or a tunnel, since Claude reaches a connector only at a public address on port 443 and the add-on serves port 8787; "Who may do what" gains the connector's seat (a person's, what it reaches, recorded as a seat); the account page's row in "The pages" names connections; "Run it on its own" names the setting; in "What is not built" the line on sign-in for Claude's custom connectors goes, and so does the line TICKET-3 added for a seat that is a person's
- `docs/design.md`: a decision, "A connector signs in as a person" (its own authorization server and no library, client documents and no registration, the hosts let in, a seat that is a person's, what a token is and how long it lasts); item 5 of "The owner's to decide" is struck as decided
- `docs/extending.md`: the sentence that says `symfony/http-client` is not one of the cockpit's packages, since it now is; `Connectors` in the table of services

## Approach

Advice for the builder. Nothing here is a criterion.

**What the specification and Claude ask for**, so nobody reads them
again for the outline (the links are under Sources; read them again if
months have passed):

- A server must publish Protected Resource Metadata (RFC 9728) with
  `authorization_servers`, and point to it from the 401. Claude needs the
  401: it ignores the header on a 200. `resource` must equal the address
  the person typed into Claude, path included. Claude uses the first
  authorization server only.
- The authorization server must publish RFC 8414 metadata at
  `/.well-known/oauth-authorization-server`; `code_challenge_methods_supported`
  must be there or a client refuses to go on. The `issuer` must be the
  address the document was fetched under, letter for letter.
- Claude sends `code_challenge_method=S256` always, sends `resource` on
  both requests, and sends the token request and the refresh request as a
  form. It refreshes on a 401 and up to five minutes before expiry, wants
  `invalid_grant` (not `invalid_request`) for a refresh token that is no
  longer good, and gives the metadata and token endpoints 10 seconds.
- Claude picks its client document only when the metadata has both
  `client_id_metadata_document_supported: true` and `none` in
  `token_endpoint_auth_methods_supported`; otherwise it looks for a
  `registration_endpoint`, which the cockpit has not.
- Claude reaches a connector on port 443 only, from Anthropic's servers.
  The add-on's `https://<project>.ddev.site:8787` is neither public nor on
  443; the README has to say so where it says how to add the connector.
- The hosted apps' redirect address is
  `https://claude.ai/api/mcp/auth_callback`. Claude Code's is a loopback
  address on a port that changes each time. Its document, as it read on
  2026-12-14 at `https://claude.ai/oauth/claude-code-client-metadata`:
  `{"client_id":"https://claude.ai/oauth/claude-code-client-metadata","client_name":"Claude Code","client_uri":"https://claude.ai","redirect_uris":["http://localhost/callback","http://127.0.0.1/callback"],"grant_types":["authorization_code","refresh_token"],"response_types":["code"],"token_endpoint_auth_method":"none"}`
- On the page that asks, name the host of the client address as the app,
  and treat `client_name` as the app's own claim. The specification also
  wants the redirect address's host shown, and a warning when it is a
  loopback address: any program on that machine could be listening.
- Authorization servers should send `iss` with every answer to the
  redirect address, errors included (RFC 9207), and say so in the metadata.

**Data.** `Seat` gets `owner` (a `User`, nullable, `ON DELETE CASCADE`).
`Seat::mayUse()` with an owner is `$this->owner->mayUse($projectId)`. A new
entity `Connection` (table `connections`): `seat` and `user` (both
`CASCADE`), `clientId`, `clientName`, `redirectUri`, `codeHash`,
`codeChallenge`, `codeExpiresAt`, `accessHash`, `accessExpiresAt`,
`refreshHash`, `spentRefreshHash` (the one just replaced, to know a second
use), `refreshExpiresAt`, `createdAt`, `lastUsedAt`, `endedAt`. The three
hashes are unique and nullable. One migration, in the style of
`migrations/Version20261123162837.php`. A connection made by yes whose
code is never used has no tokens and can be listed as "never used" or left
off the list; it ends like any other.

**The rules** go in a new `Domain\Connectors`, added to `Cockpit` as
`connectors`:

- `app(string $clientId, string $redirectUri): array` checks the address
  and the host, fetches the document (no redirects, a few seconds, at most
  64 KiB, private addresses refused) and checks it. It throws a
  `CockpitError` with the sentence for the page. Fetched once for each
  sign-in; nothing is cached.
- `allow(User $person, …): string` makes or finds the seat, makes the
  connection and answers the code, in one `Unit::atomic()`, and writes the
  entry to the people log (TICKET-6's `PersonLog` takes two new kinds).
  The seat's name is the person's sign-in name with what a seat's name may
  not hold (`@`) turned to a dash, then a word for the app, then `-2` and
  so on while the name is taken; its `tokenHash` is the sha256 of random
  bytes that are thrown away, since the column is never empty; `host` is
  the client address's host; `about` keeps the client address and name.
- `redeem(…)` and `refresh(…)` answer the token endpoint's JSON or throw.
  Compare hashes with `hash_equals`.
- `seat(string $token): ?Seat` is what `SeatGate` asks after
  `Seats::authenticate()` finds nothing, and only for `/mcp`: give
  `SeatGate` a second method for the MCP endpoint, or tell it the path, so
  `WorkItemsController` never reaches it. It touches the seat's
  `lastSeenAt` and the connection's `lastUsedAt`. A seat that was ended
  (`revokedAt`) has no connection that works.
- `of(User)`, `end(int $id, User $by)`.
- `Seats::rotate()` refuses a seat that has an owner.

**Reaching what the person reaches.** `Cockpit::projectFor()` says "the
seat … is not in the project …" for a seat that may not use a project:
for a seat with an owner, answer what `Projects::id()` says for a slug
nobody has. Its "name the project" list, its "the cockpit has only one"
shortcut and `Cockpit::overview()` already ask `mayUse()` or need to. The
one list that does not is the seats: `Seats::list($seat->projectId())`
gives a manager bound to no project every seat, so `cockpit_overview` and
`seat_list` must keep to the projects the seat may use. `Lookout::look`,
`session_list`, `request_list`, `record_list` and the resources already
ask. `project_create` asks whether the seat has an owner who is no admin
(`User::isAdmin()`, TICKET-3's).

**HTTP.**

- `GET /.well-known/oauth-protected-resource` and `…/mcp`, and
  `GET /.well-known/oauth-authorization-server`: a new controller under
  `Controller\Api`. Add the paths and `/oauth/token` to the `api` firewall
  in `security.yaml` and to `ApiListener::isApi()`, so they keep no
  session and answer JSON.
- `ApiListener` builds the 401's header from the request: for `/mcp` it
  adds `resource_metadata`; for the rest it stays `Bearer`.
- `POST /oauth/token`: reads the form, answers RFC 6749's JSON
  (`{"error": "invalid_grant", "error_description": "…"}`), which is the
  cockpit's own shape of a refusal with a second key. No session.
- `GET, POST /oauth/authorize`: a page under the `main` firewall, so a
  stranger is sent to `/login` and `form_login` brings them back. On `GET`
  it checks the request and renders `templates/oauth/authorize.html.twig`;
  keep the checked request in the session under a key made for it, and
  have the form carry that key and a CSRF token, so the `POST` neither
  trusts hidden fields nor fetches the document again. Each key is good
  once.
- The page that asks must be sent with a `form-action` that names the
  redirect address's origin beside `'self'`, or Chrome stops the browser
  at the cockpit after yes. `PageHeaders` sets one policy for every page:
  let a controller add an origin for one answer (a request attribute it
  reads).
- `McpController`'s `Origin` check lets a host in `COCKPIT_CONNECTOR_HOSTS`
  through.
- `POST /account/connections/{id}/end` on the account page's controller
  (TICKET-6's `PeopleController`), CSRF id of that page, `data-confirm` on
  the button.
- `COCKPIT_CONNECTOR_HOSTS` is bound in `services.yaml` beside
  `COCKPIT_PERSON_ONLY_ANSWERS`, with its default and its words in `.env`.
- `Cli\Connect` loses the two lines that say a connector cannot be used
  and says how to add one when it is given a public address.

**Relies on earlier tickets.** TICKET-6: the account page
(`cockpit_account`) and the people log with its tab on Activity. TICKET-3:
`User::mayUse()` that answers for members and admins, `User::isAdmin()`,
"not there" for "not yours", that a seat bound to no project is shown to
admins only, and the test helpers that make a member. TICKET-4: however a
seat is deleted, its connections go with it (`CASCADE`). Read each as it
then stands.

**Hard parts.**

- The stand-in for the HTTP client. Symfony's test configuration can name
  a factory for its answers (`framework.http_client.mock_response_factory`).
  `NoPrivateNetworkHttpClient` checks the address a name resolves to, so wrap it
  where the stand-in does not sit under it, or the tests need the network
  for `claude.ai`.
- `User` in the session. TICKET-3 gave `User` a `__serialize()` over a few
  fields; a seat's `owner` must be a managed `User` when `mayUse()` is
  asked, and the tests keep one entity manager for a whole test.
- The hosted Claude's client address is not in Anthropic's pages. If its
  host is neither `claude.ai` nor `claude.com`, the page that refuses names
  it and the setting, and the person adds it; say so in the README once it
  is known from AC-12.
- Nothing may log a token or a code: not the people log, not Monolog's
  request lines, not a flash.
- `KernelTest::testMcpRefusesTheRest` pins today's header and the 403 for
  a foreign `Origin`; both are touched.

## Sources

Read on 2026-12-14. The Markdown of each page is at the same address with
`.md` added.

- https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization : the current revision (`/specification/latest/` leads there): what a server must and should do, the flow, `resource`, `iss`, refresh tokens, the status codes
- https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization/authorization-server-discovery : the two metadata documents and where a client looks for them
- https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization/client-registration : client documents preferred, registration deprecated, the order a client tries them in
- https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization/security-considerations : PKCE, exact redirect addresses, refresh tokens replaced for public clients, what the page that asks must show
- https://modelcontextprotocol.io/specification/2026-07-28/changelog : what changed since 2025-11-25, in authorization and in the protocol (no `initialize`)
- https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning : how a client of the current revision talks to a server of an earlier one
- https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http : the `Origin` rule
- https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp : Claude calls from Anthropic's servers; port 443 only
- https://claude.com/docs/connectors/building : which authorization revisions Claude follows (2025-03-26, 2025-06-18, 2025-11-25), what a connector may expose
- https://claude.com/docs/connectors/building/authentication : where Claude differs from the specification: the 401, client documents and registration, the redirect addresses, refresh, the 10 seconds, fixed request headers
- https://claude.com/docs/connectors/building/lazy-authentication : a worked server with client documents, and the loopback rule
- https://claude.com/docs/connectors/building/testing : Claude calls from Anthropic's servers; a tunnel for a local server; strict `Origin` checks
- https://claude.com/docs/connectors/building/troubleshooting : what Claude does when it finds no metadata
- https://claude.com/docs/connectors/custom/add-unlisted : the Add custom connector dialog and its sign-in settings
- https://code.claude.com/docs/en/mcp : how Claude Code signs in to a remote server
- https://claude.ai/oauth/claude-code-client-metadata : Claude Code's client document itself

## Realized

**Why, where the diff does not say.**

- The six tickets built since this plan changed three places it names.
  TICKET-4 renamed "End the seat" on a seat's page to *Remove…*, a page
  that asks once more; that is the button AC-11 means, and removing a seat
  now also ends its connections in the same transaction
  (`Seats::revoke()`). TICKET-3's `Members::ids()` and `projects()` were
  there to build on, so a seat with an owner asks them and nothing new
  answers "which projects". The test kernel clears the entity manager
  after every request, so `ConnectorTest` reads a person or a seat again
  after a request before it hands one to a service.
- Every list across projects that a manager bound to no project got for
  every project (`seat_list`, `question_list`, `session_list`,
  `request_list`, `record_list`, `knowledge_search`, and the seats in
  `cockpit_overview`) now asks `Cockpit::scope()`: one project, the
  projects a person's seat may use, or every project for a seat with no
  owner, as before. `Seats::list()`, `Runs::questions()` and
  `Knowledge::search()` take a list of projects for it. This is most of
  what TICKET-15 needs: it is left to give a seat with a token an owner
  (on the Agents page and with `seat:add`) and to decide what
  `/work-items/v1` does with one.
- A person's seat that is no admin's is not shown the managers' seats bound
  to no project, as its person is not on the Agents page. Their own seat is
  one of those, so `seat_list` does not list it; `cockpit_overview` names
  it under `you`.
- A refused authorization request answers 400 on the cockpit's page. A
  connection gets `codeUsedAt` beside the plan's columns, so a code used
  once is told from one never used. The account page lists a connection
  only once its code was traded and while its refresh token is good: one
  whose code lapsed unused can never work.
- The token endpoint's refusals are a class of their own,
  `Domain\OAuthError` (RFC 6749's code and a line), since a `CockpitError`
  has no OAuth code. A code or a refresh token that comes back a second
  time ends its connection in a transaction that is kept before the
  refusal is answered. The row a code or refresh token names is locked
  (`SELECT … FOR UPDATE`) so two requests with one secret cannot both
  win. A missing `code_verifier` is `invalid_grant` like a wrong one.
- In tests the HTTP client is Symfony's `MockHttpClient`, fed by
  `tests/Support/ClientDocuments`, and `cockpit.connector_http` is the
  plain client there: the private-network guard resolves a name, which a
  test without the network cannot. The guard itself is Symfony's and is not
  tested here.
- Ending the seat writes no People-log entry for each connection it ends;
  the Removed log has the seat. Saying no writes none either.
- Not built from the spec's follow-ups, filed instead: TICKET-26 (the
  server speaks revision 2026-07-28) and TICKET-27 (dynamic client
  registration).

**What, and where.**

- `src/Domain/Connectors.php`: the rules. `authorization()` and `app()`
  judge a request and read the client document; `allow()` makes or finds
  the person's seat, the connection and the code; `redeem()` and
  `refresh()` answer the token endpoint; `seat()` is what `/mcp` asks of
  an access token; `of()` and `end()` are the account page's.
- `src/Entity/Connection.php`, `Seat::$owner` and `Seat::mayUse()`, two
  People-log kinds, and `migrations/Version20261215050035.php`.
- `src/Controller/Api/OAuthController.php` (the two metadata documents and
  `POST /oauth/token`), `src/Controller/AuthorizeController.php` with
  `templates/oauth/` (the page that asks, and the refusal),
  `PeopleController::endConnection()` and the account page's list.
- `SeatGate::mcp()`, the 401 header in `ApiListener::challenge()`, the
  `Origin` rule in `McpController`, `PageHeaders::FORM_ACTION`, the `api`
  firewall's paths, `COCKPIT_CONNECTOR_HOSTS` in `services.yaml` and
  `.env`, and `symfony/http-client` (7.4) in `composer.json`.
- `Seats::rotate()` and `authenticate()` refuse a seat with an owner;
  `Projects::create()` refuses a person's seat whose person is no admin;
  `Cockpit::projectFor()` says "no project <slug>." to a person's seat.
- `Cli\Connect` says how to add the cockpit as a custom connector.
- Tests: `tests/ConnectorTest.php` (new), and changes in `KernelTest`,
  `CliTest` and `ReachTest`.

**How to check it.**

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "ConnectorTest|KernelTest|CliTest|ReachTest"'`
- `curl -sk -i -X POST https://droost-cockpit.ddev.site/mcp` answers 401
  with `resource_metadata`; `curl -sk
  https://droost-cockpit.ddev.site/.well-known/oauth-authorization-server`.
- The whole flow was walked against the development site with curl, as
  Claude Code would, reading Claude Code's real client document from
  claude.ai: sign-in, the page that asks, yes, the code, the tokens, 40
  tools listed and `cockpit_overview` called as the seat
  `chad-claude-code`, and `/work-items/v1/seat` answered 401. In Chrome
  (Playwright, 420 pixels wide, light and dark) the page that asks, the
  refusal and the account page read well, and *Do not let it in* left the
  cockpit for `http://localhost:3118/callback`. What this added to the
  development database was removed.
- AC-12 has not been looked at. It waits on a tunnel the owner opens at
  review: `curl -i <address>/.well-known/oauth-protected-resource/mcp` from
  another network, then Claude's *Add custom connector*.
