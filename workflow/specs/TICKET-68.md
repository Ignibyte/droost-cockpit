# TICKET-68: A one-time sign-in link: a command on the host makes a link that signs one person in once, for a few minutes

## Summary

`cockpit user:login <username>` makes a link that signs that person in to
the cockpit's pages once, the way `drush uli` does for Drupal. Whoever can
run commands on the host can already set anyone's password
(`cockpit user:password`), so the link gives the host nothing new. It saves
a person typing a password, and lets an agent that drives a browser for a
person open the cockpit as them without ever holding their password.

What is built:

- **The command**, `cockpit:user:login` beside `cockpit:user:add`, `:list`
  and `:password`: `cockpit user:login <username> [--url=<origin>] [--open]`.
  It prints the link (`<origin>/login/once/<token>`) and one line that says
  it works once, within five minutes. `--url` is the cockpit's origin as
  the browser reaches it, as `cockpit connect` takes it; without it the
  link begins with the address the cockpit is configured with
  (`DEFAULT_URI`). `--open` gives the link to the host's browser and prints
  no token.
- **Where `--open` opens.** The command gives the link to the program that
  opens an address on the machine it runs on: `open` on a Mac, `xdg-open`
  elsewhere, or the program `COCKPIT_BROWSER` names. Under the ddev add-on
  the command runs in a container that has no browser, so the add-on's host
  command (`ddev cockpit user:login <name> --open`) takes the link from the
  container and opens it on the host itself, printing no token; without
  `--open` it passes the project's address as `--url`.
- **The token**: 32 random bytes, written for an address (43 characters).
  The cockpit keeps its SHA-256 and never the token, in a new table
  `login_links`, with whose it is, when it was made, when it runs out (five
  minutes after) and when it was used. Making one for a person deletes
  their earlier ones.
- **The route**, `GET /login/once/{token}` (`cockpit_login_once`), open to
  someone not signed in. A good link is used up in one `UPDATE` that only
  one of two requests at once can win, and then signs the person in through
  Symfony's own sign-in (`Security::login()`), the same path the form's
  success takes: the session's id is renewed and the last sign-in is
  recorded. It answers with a redirect to the dashboard. A link that was
  used, has run out or was never made answers with a redirect to the
  sign-in form, which says one sentence, the same for all three.
- **Throttled with the form's own limiter**: five links that do not work
  from one address, and the next try, a good link's too, waits a quarter of
  an hour and is told so on the sign-in form.
- **Headers**: every answer of the route says `Cache-Control: no-store` and
  `Referrer-Policy: no-referrer`.
- **The token is kept out of what the cockpit writes down.** Symfony's
  router logs each request's address and parameters, so a processor on the
  cockpit's loggers takes a link's token out of every record before it is
  written. The people's log gets two kinds of entry, `link_made` (by the
  operator, for whom) and `link_used` (by the person), neither with the
  token or its hash. No event is raised.
- **Only the command makes one.** The rule is `Domain\LoginLinks`, which is
  not on `Cockpit` (the object the tools, the API and the extensions
  hold): only the command and the sign-in controller are given it.

Left out, by name:

- **What is outside the cockpit.** A link is an address: the web server in
  front of the cockpit may write it to its access log, and the browser
  keeps it in its history. The cockpit cannot take it out of either. By
  then the token is used up, or runs out within five minutes. The README
  says so.
- **A link made on a page, by an MCP tool or through the API**, for oneself
  or for anyone: only the host.
- **Opening the Vault.** Signing in by a link is signing in: the vault
  password is asked as before.
- **A choice of how long a link lasts**, or of where it lands: five minutes
  and the dashboard.
- **The version** is not raised: that is the owner's.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Is there a one-time link already? | nothing | `none: login/once`, `none: login_links` |
| How are the commands about people named? | `cockpit:user:add`, `cockpit:user:list`, `cockpit:user:password`; a person types `cockpit user:password` | `droost-cockpit/src/Command/UserPasswordCommand.php::#[AsCommand(name: 'cockpit:user:password'`, `droost-cockpit/src/Cli/CommandLine.php::private const PREFIX = 'cockpit:';` |
| How does a command refuse, and how does it say an unknown person? | `attempt()` prints a `CockpitError`'s line on stderr and exits 1; `People::entity()` says "no user named" | `droost-cockpit/src/Command/CockpitCommand.php::protected function attempt`, `droost-cockpit/src/Domain/People.php::throw CockpitError::notFound(sprintf('no user named %s.', trim($username)));` |
| How does a command learn the address a browser reaches the cockpit at? | it is given it: `cockpit connect --url`, which the add-on's host command fills with the project's address; the router's own is `DEFAULT_URI` | `droost-cockpit/src/Command/ConnectCommand.php::#[Option('The cockpit\'s origin as the host reaches it.')]`, `commands/host/cockpit::cockpit connect "${1:-desk}" --container="$container" --root=/app --url="$url"`, `droost-cockpit/config/packages/routing.yaml::default_uri: '%env(DEFAULT_URI)%'` |
| Where does a command run under the ddev add-on, and what opens a browser there? | in the cockpit's container, by `docker exec`; the host command opens an address itself with `open` or `xdg-open` | `commands/host/cockpit::cockpit() { docker exec $tty "$container" php /app/bin/cockpit "$@"; }`, `commands/host/cockpit::if command -v open >/dev/null 2>&1; then open "$url"; elif command -v xdg-open >/dev/null 2>&1; then xdg-open "$url"; fi` |
| How does the form sign a person in? | Symfony's `form_login` on the firewall `main`, to the dashboard | `droost-cockpit/config/packages/security.yaml::default_target_path: cockpit_dashboard`, `droost-cockpit/src/Controller/SecurityController.php::#[Route('/login', name: 'cockpit_login', methods: ['GET', 'POST'])]` |
| How is the form throttled? | the firewall's `login_throttling`: five tries, a quarter of an hour | `droost-cockpit/config/packages/security.yaml::max_attempts: 5` |
| What records the last sign-in? | a listener on Symfony's `LoginSuccessEvent`, which any sign-in through the firewall raises | `droost-cockpit/src/Security/LoginListener.php::public function onLogin(LoginSuccessEvent $event): void` |
| Which paths are open to someone not signed in? | `/login` only, exactly | `droost-cockpit/config/packages/security.yaml::- { path: ^/login$, roles: PUBLIC_ACCESS }` |
| What does the sign-in form say when a try fails? | one fixed sentence for any error; it shows no other message | `droost-cockpit/templates/security/login.html.twig::That name and password do not match.` |
| Where are a page's headers set, and what do they say of the referrer and of caches? | `PageHeaders`: `same-origin` on every page, `no-store` under `/vault` only | `droost-cockpit/src/Http/PageHeaders.php::$headers->set('Referrer-Policy', 'same-origin');`, `droost-cockpit/src/Http/PageHeaders.php::public static function isVault(Request $request): bool` |
| What does the cockpit write to a log? | Monolog: in dev every record, in prod the records around an error; a request's address and its route's parameters are among them, written by Symfony's router | `droost-cockpit/config/packages/monolog.yaml::action_level: error`, `droost-cockpit/vendor/symfony/http-kernel/EventListener/RouterListener.php::'route_parameters' => $parameters,` |
| Where is it written down who did what to a person? | the people's log, `person_log`, whose kind is a word of at most 16 characters; its entries of no project are read by everyone signed in | `droost-cockpit/src/Entity/PersonLog.php::public const SET = 'set';`, `droost-cockpit/src/Entity/PersonLog.php::#[ORM\Column(length: 16)]`, `droost-cockpit/templates/activity/index.html.twig::set the password of` |
| Who is the actor at the command line? | the operator | `droost-cockpit/src/Domain/Operator.php::final class Operator implements ActorInterface` |
| How does a rule keep its writes together? | `Unit::atomic()` | `droost-cockpit/src/Domain/Unit.php::public function atomic(callable $work): mixed` |
| Is there a clock a test can set? | no: a rule that depends on now takes the moment as its last argument | `droost-cockpit/src/Domain/Vaults.php::?\DateTimeImmutable $now = NULL` |
| How is a table added? | a Doctrine migration generated from an entity | `droost-cockpit/migrations/Version20261217041828.php::Generated from the entities in src/Entity (doctrine:migrations:diff).` |
| What reaches a seat's tools, the API and the extensions? | `Cockpit`, which holds each part as a property; the Vault's rules are kept off it | `droost-cockpit/src/Cockpit.php::public readonly Todos $todos,` |
| How is a secret kept out of a trace? | `#[\SensitiveParameter]` | `droost-cockpit/src/Domain/Vaults.php::#[\SensitiveParameter] string $password` |
| Does a test hold every route to an account of who may reach it? | yes; the routes that sign a person in begin with `/login` and are passed over | `droost-cockpit/tests/ReachTest.php::'/login',` |
| How does a test catch what the cockpit logs? | a handler pushed on each of the cockpit's loggers | `droost-cockpit/tests/VaultTest.php::private function listen(): TestHandler` |
| Which documents say how people sign in and what is not built? | the README's pages section and "What is not built", the decisions, and the add-on's usage line | `README.md::**People** sign in with a name and a password.`, `README.md::- **More than a name and a password** for people`, `docs/design.md::## Decisions`, `commands/host/cockpit::## Usage: cockpit [` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | `cockpit user:login <username>` exits 0 and prints two lines: first one link, `<origin>/login/once/<token>`, whose origin is the one `--url` gives (a slash at its end left off) or, with no `--url`, the cockpit's configured address; then a line that says it signs that person in once, within 5 minutes. The token is 43 characters of `A-Z a-z 0-9 - _`, which are 32 bytes, and two links made one after the other have different tokens | `droost-cockpit/tests/LoginLinkTest.php::testCommandPrintsOneLinkAndHowLongItLasts` |
| AC-2 | `cockpit user:login` for a username the cockpit does not have exits 1, says "no user named <username>." on stderr, prints nothing on stdout, and makes no link and no entry in the people's log | `droost-cockpit/tests/LoginLinkTest.php::testUnknownPersonIsRefusedInPlainWords` |
| AC-3 | The migrations make a table `login_links` with the columns `id`, `user_id`, `token_hash`, `created_at`, `expires_at`, `used_at`. A link made holds the SHA-256 of its token in `token_hash` (64 hexadecimal characters) and an `expires_at` 300 seconds after its `created_at`; no column of any table holds the token as it was printed; and deleting a person's row from `users` deletes their links | `droost-cockpit/tests/LoginLinkTest.php::testTableKeepsTheHashAndNeverTheToken` |
| AC-4 | `GET /login/once/<token>` with a good link, from a browser that is not signed in, answers with a redirect to `/`; the next request for `/` from that browser is answered 200 as that person; the session's id after is not the one before; and the person's `last_login_at` is the time of the sign-in | `droost-cockpit/tests/LoginLinkTest.php::testGoodLinkSignsThePersonInAsTheFormDoes` |
| AC-5 | A link works once: the same address asked a second time, from the same browser signed out again or from another, signs nobody in and answers with a redirect to `/login`. Of two takes of one token, one answers the person and the other answers nobody: the take is one `UPDATE` on `login_links` that sets `used_at` where it was empty and the link has not run out | `droost-cockpit/tests/LoginLinkTest.php::testLinkWorksOnce` |
| AC-6 | A link asked at 300 seconds after it was made, or later, signs nobody in; at 299 seconds it signs the person in | `droost-cockpit/tests/LoginLinkTest.php::testLinkRunsOutAfterFiveMinutes` |
| AC-7 | Making a link for a person ends their earlier ones: the earlier address signs nobody in, the new one does, and another person's link made before still works | `droost-cockpit/tests/LoginLinkTest.php::testNewLinkEndsThePersonsEarlierOnes` |
| AC-8 | A link that was used, one that has run out and one that was never made each answer with a redirect to `/login`, and the sign-in form then shows the same one sentence for all three, "That sign-in link does not work: it was used, has run out or was never made."; the sentence is not shown on the sign-in form asked again | `droost-cockpit/tests/LoginLinkTest.php::testThreeLinksThatDoNotWorkSayTheSameSentence` |
| AC-9 | The route answers GET only: a POST to `/login/once/<token>` with a good link is answered 405, signs nobody in and leaves the link unused | `droost-cockpit/tests/LoginLinkTest.php::testRouteAnswersGetOnly` |
| AC-10 | The route is throttled with the sign-in form's limiter: after five links that do not work from one address, the next request from that address, with a good link, is answered with a redirect to `/login`, signs nobody in, leaves the link unused, and the sign-in form says that too many links were tried and to wait | `droost-cockpit/tests/LoginLinkTest.php::testRouteIsThrottledAsTheFormIs` |
| AC-11 | Every answer of the route (a good link's, a link's that does not work, a throttled one's) has `no-store` in its `Cache-Control` and `Referrer-Policy: no-referrer` | `droost-cockpit/tests/LoginLinkTest.php::private function open(string $token, string $to, array $server = []): void`, `droost-cockpit/tests/LoginLinkTest.php::testGoodLinkSignsThePersonInAsTheFormDoes`, `droost-cockpit/tests/LoginLinkTest.php::testThreeLinksThatDoNotWorkSayTheSameSentence`, `droost-cockpit/tests/LoginLinkTest.php::testRouteIsThrottledAsTheFormIs` |
| AC-12 | After a link is made by the command, used, and asked again, and after a POST to it and a request to an address under it that has no route: the token is in no record the cockpit logged (the router's and Doctrine's among them, which are heard), in no column of any table, in nothing the session holds, and in no event the cockpit raised | `droost-cockpit/tests/LoginLinkTest.php::testTokenReachesNoLogTableSessionOrEvent` |
| AC-13 | Making a link writes one entry in the people's log, of kind `link_made`, by the operator, about the person; using it writes one of kind `link_used`, by the person, about the person; neither holds the token or its hash; a link that does not work writes none. The Activity page's People log says in words that a one-time sign-in link was made for the person at the command line, and that the person signed in with one | `droost-cockpit/tests/LoginLinkTest.php::testPeopleLogSaysMadeAndUsedWithoutTheToken` |
| AC-14 | `cockpit user:login <username> --open` gives the link to the program that opens an address (the one `COCKPIT_BROWSER` names, else `open`, else `xdg-open`), exits 0, and prints neither the link nor the token on stdout or stderr; the link that program was given signs the person in. When there is no such program it exits 1, says so in plain words, and makes no link | `droost-cockpit/tests/LoginLinkTest.php::testOpenGivesTheLinkToTheBrowserAndPrintsNoToken` |
| AC-15 | Under the add-on, `ddev cockpit user:login <username>` passes the project's address to the command as `--url`, and with `--open` opens the link with the host's `open` or `xdg-open` and prints no token: the host command, run with stand-ins for `docker` and the opener, gives the opener the link the container printed and prints none of it | `droost-cockpit/tests/LoginLinkTest.php::testAddOnsHostCommandOpensOnTheHostAndPrintsNoToken` |
| AC-16 | Nothing but the command on the host makes a link: no MCP tool, prompt or resource listed to a manager's seat or an agent's seat names a sign-in link; the only route with `once` in its path is `cockpit_login_once`, which takes GET only and makes none; `Cockpit` has no property for `LoginLinks`; and in the cockpit's source, only the command calls `LoginLinks::make()` and only the command, the sign-in controller and `LoginLinks` itself name the class | `droost-cockpit/tests/LoginLinkTest.php::testOnlyTheCommandOnTheHostMakesLink` |
| AC-17 | Signing in by a link does not open the person's Vault: `/vault` then shows no value, and showing an item with no vault password is refused with status 403, as for a person who signed in with the form | `droost-cockpit/tests/LoginLinkTest.php::testLinkDoesNotOpenTheVault` |

## Test plan

`droost-cockpit/tests/LoginLinkTest.php`, new, over the test database, with
made-up people. The form's limiter keeps its counts in a cache, which the
test empties before each case.

- The command through the console's tester, as `CliTest` does: AC-1, AC-2,
  AC-14 (with `COCKPIT_BROWSER` naming a script of the test's that writes
  down what it was given).
- The rule through `LoginLinks` with the moment passed in, and the raw rows
  read with SQL: AC-3, AC-5 (the second take), AC-6, AC-7.
- The route through the test browser: AC-4, AC-5, AC-8, AC-9, AC-10, AC-11,
  AC-13, AC-17. The session is read from the browser's request.
- What is written down: AC-12, with a handler on the cockpit's loggers as
  `VaultTest` has, every table read as text, and a listener on every event.
- AC-15: the add-on's host command run by `bash` with stand-ins for
  `docker`, `open` and `xdg-open` first on its `PATH`.
- AC-16: `Server::handle()` for each kind of seat, the router, reflection
  on `Cockpit`, and the files under `src/` and `extensions/` read as text.

Each rule is taken out once, to see a test fail.

By hand: nothing. No link is made on a running cockpit for a real person.

## Documentation

- `README.md`: under how people sign in, what `cockpit user:login` is for,
  that the link is as strong as access to the host, how long it lasts, that
  it does not open a Vault, and what the web server's log and the browser's
  history keep; the line in "What is not built" about more than a name and
  a password.
- `docs/design.md`: a dated decision: why a link from the host, why it is
  the host's alone, how it is kept and used up, and what was turned down.
- `commands/host/cockpit`: `user:login` in its usage line and its case.


## Realized

**Why it was built this way.** The decisions are in `docs/design.md`, "A
one-time sign-in link, made on the host and nowhere else". What the diff
does not show:

- The route is a controller that calls `Security::login()` with the form's
  authenticator on the firewall `main`, and is no authenticator of its own.
  That is the path a form's success takes from the moment the person is
  known: the session's id is renewed and `LoginSuccessEvent` is raised,
  which `LoginListener` hears. What the form's authenticator answers (where
  the form would send the person) is left, and the answer is a redirect to
  the dashboard.
- The throttle is the firewall's own limiter service
  (`security.login_throttling.main.limiter`), asked as the form's listener
  asks it: looked at before the token is, counted after a link that did
  not work, and reset by a sign-in. The form counts by the name typed and
  the address. A link names nobody until it works, so its tries are
  counted under one name no person can have ("one-time link", which has a
  space) and the address. The limiter's count over all names for an address
  (25) is shared with the form.
- The sentence reaches the sign-in form as a flash of its own kind,
  `once`, which the form's template shows and takes. A person who is
  signed in and opens a dead link is sent on to the dashboard by the
  sign-in page, and sees the sentence there as a notice.
- `LoginLinks::make()` takes the operator and refuses any other actor
  with 403. Nothing calls it with another today; it is the same line the
  Vault draws, so a later caller cannot make a link for a seat by
  accident.
- The token's hash is found by the database and then compared again with
  `hash_equals()`. The row is already taken by then; the second comparison
  is exact where the database's collation is not.
- Making a link deletes the person's earlier rows and every row that has
  run out, so the table holds at most one row a person and no history.
  The history is the people's log.
- `LinkLogScrub` is a Monolog processor on every logger. It cuts any
  address after `/login/once/`, and takes the token of the link the
  request asks out of everything else in the record: the router's
  `route_parameters`, and an error whose words hold the address, which is
  given as its words, cleaned. A token of fewer than 16 characters after
  `/login/once/` is not one of the cockpit's and is cut from addresses
  only.
- Under ddev the command runs in the cockpit's container. `--open` there
  is refused by the command (nothing opens a link in a container), so the
  add-on's host command does the opening: it asks the container for the
  link with the project's address, gives the first word of what it printed
  to the host's `open` or `xdg-open`, and prints one line without it.
- The migration was written from `doctrine:schema:update --dump-sql` over
  the entity, read and not run.
- Each rule was taken out once and a test failed for each: the scrubber,
  the one use, the five minutes, the ending of earlier links, the limiter's
  look and its count, the two headers, the operator-only rule, the log's
  entry, `--open` printing the link, and the host command printing it.

**What was built, and where.**

- `droost-cockpit/src/Command/UserLoginCommand.php`: `cockpit:user:login
  <username> [--url=<origin>] [--open]`.
- `droost-cockpit/src/Domain/LoginLinks.php`: `make()`, `take()`,
  `SECONDS` (300).
- `droost-cockpit/src/Entity/LoginLink.php` and
  `droost-cockpit/migrations/Version20261217150000.php`: `login_links`
  (`id`, `user_id` ON DELETE CASCADE, `token_hash` 64 unique, `created_at`,
  `expires_at`, `used_at`).
- `droost-cockpit/src/Controller/SecurityController.php`:
  `cockpit_login_once`, `GET /login/once/{token}`;
  `config/packages/security.yaml` opens that path to someone not signed
  in.
- `droost-cockpit/src/Http/PageHeaders.php`: `no-store` and `no-referrer`
  on every answer under `/login/once/`.
- `droost-cockpit/src/Http/LinkLogScrub.php`: the processor.
- `droost-cockpit/src/Cli/Browser.php`: `open`, `xdg-open` or
  `COCKPIT_BROWSER`.
- `droost-cockpit/src/Entity/PersonLog.php`: `link_made`, `link_used`;
  `templates/activity/index.html.twig` says them in words;
  `templates/security/login.html.twig` shows the sentence.
- `commands/host/cockpit`: `user:login`, with `--url` filled in and
  `--open` done on the host.
- `droost-cockpit/tests/LoginLinkTest.php`: 16 tests.
- `README.md`, `docs/design.md`.

**How to check.**

- `ddev exec -d /var/www/html/droost-cockpit vendor/bin/phpunit tests/LoginLinkTest.php`.
- On a cockpit of your own: `ddev cockpit user:login <you>`, open the link
  in a browser that is not signed in, and you are on the dashboard; open it
  again and the sign-in form says it does not work. `--open` does the first
  step for you.

**Not verified.** No link was made on a running cockpit, and none was
opened in a real browser: every link in this run was made and opened in
the test database, through the test browser. `--open` was seen with a
stand-in for the browser's program and for `docker`; the real `open` on a
Mac and the add-on's host command under a real ddev were not run. Two
takes of one token were made one after the other; two connections racing
were not staged, and the claim rests on the `UPDATE`'s own row count. The
Docker image was not built.
