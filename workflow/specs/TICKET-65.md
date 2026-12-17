# TICKET-65: Vault: a place where a person keeps passwords and other secrets sealed, each person's own and no one else's

## Summary

The cockpit gets a Vault: a place where a person keeps passwords and other
secrets sealed. It is each person's own, and a person's alone. No agent's
seat, no manager's seat, no MCP tool, no `cockpit` command, no API route,
no event, no extension point and no other person, an admin included, reads
an item's value or learns the vault password. Nothing in it belongs to one
company.

The cryptography is not new. It is the design of another product's Vault,
which is tested there, carried over function by function, and it uses
libsodium (`ext-sodium`) and nothing else.

What is built:

- **One vault per person**, made the first time they set a vault password.
  The vault password is its own and not the one they sign in with: 12 to
  1024 characters, typed twice. It is never stored.
- **What is sealed, and how.** A vault has a key pair. Adding an item seals
  its name and value together to the public key (`crypto_box_seal`), so
  adding needs no password. The private key is kept locked
  (`crypto_secretbox`) under a key made from the vault password with
  Argon2id (`crypto_pwhash`), with the salt and the cost kept beside it so
  the cost can be raised later. Showing an item means typing the vault
  password every time: it unlocks the private key for that one request,
  and nothing unlocked is kept anywhere, in no session, cookie, cache, file
  or log. The keys a request held are zeroed (`sodium_memzero`) where the
  carried-over code zeroes them.
- **What is not encrypted:** an item's name and its dates, so the list is
  drawn without the password. The page says not to put a secret in a name.
- **Two tables**, by a migration: `vaults` and `vault_items`. Deleting a
  person deletes their vault and its items.
- **The rules, in `Domain\Vaults`:** set up (once), add an item, list the
  names, show one item's value for the vault password, remove one item for
  the vault password, change the vault password for the old one. Each
  refusal is a `CockpitError` in plain words.
- **Five wrong passwords in a row make the vault wait 60 seconds.** During
  the wait the right password is refused too, and told how long is left. A
  right password resets the count. The count and the wait are columns of
  the vault's row, and the row is locked while a password is tried, so two
  requests at once cannot both get a free try.
- **Removing an item deletes its row.** This is the one thing in the
  cockpit that is not hidden and kept: a secret a person removed must be
  gone. It does not go through `Removals` and leaves no copy.
- **Only a person signed in, on their own vault.** Whatever else acts (an
  agent's seat, a manager's seat, the operator at the command line) is
  refused before anything is read. Another person's item is "no such
  item", for an admin as for anyone.
- **One page, `/vault`,** with `Vault` in the cockpit's bar of links after
  To-do, and five forms that are each a POST with a CSRF token. A shown
  value is in the answer to the POST that carried the password and nowhere
  else. Every Vault response says `Cache-Control: no-store`.
- **`ext-sodium`** is named in `composer.json` and in the image's
  `Dockerfile`.

Left out, by name:

- **Recovery of a lost vault password.** There is none: lose it and the
  values are gone.
- **Sharing an item** with another person, a project or a seat.
- **Any way in for a program:** no MCP tool, prompt or resource, no
  `cockpit` command, no API route, no event, no dashboard panel, no entry
  in a search, and nothing on `Cockpit` (the object the tools, the API and
  the commands hold).
- **A line in a log.** The cockpit's logs of who did what (Activity, the
  people's log, the Removed log) are read by other people, and an item's
  name is the person's alone, so adding, showing and removing write no
  line anywhere.
- **Editing an item's value or name.** As in the design carried over: to
  replace one, remove it and add it again.
- **Export, import, a second factor, a password generator.**
- **The version** is not raised: that is the owner's.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Is there a vault in the cockpit already? | nothing | `none: vault_items`, `none: crypto_box_seal` |
| What is the nearest thing, to model its shape on? | To-do: an entity, a domain service that takes the actor, a controller, templates, a migration, a link | `droost-cockpit/src/Domain/Todos.php::final class Todos`, `droost-cockpit/src/Controller/TodoController.php::#[Route('/todo')]`, `droost-cockpit/migrations/Version20261217023246.php` |
| How does a rule refuse? | a `CockpitError` with one line and a status: 400, 403, 404, 409 | `droost-cockpit/src/CockpitError.php::public static function conflict` |
| How is a person told from a seat? | `isPerson()` is not enough: the operator at the command line answers TRUE. A person signed in is a `User` | `droost-cockpit/src/Domain/Operator.php::final class Operator implements ActorInterface`, `droost-cockpit/src/Entity/User.php::class User implements UserInterface, PasswordAuthenticatedUserInterface, ActorInterface` |
| What reaches a seat's tools, the API and the commands? | `Cockpit`, which holds each part as a property | `droost-cockpit/src/Cockpit.php::public readonly Todos $todos,` |
| How does a rule keep its writes together, and what happens to them when it refuses? | `Unit::atomic()`: a refusal thrown inside undoes the transaction, so a wrong try must be counted and kept before the refusal is thrown | `droost-cockpit/src/Domain/Unit.php::public function atomic(callable $work): mixed` |
| Is there a clock a test can set? | no: a rule that depends on now takes the moment as its last argument | `droost-cockpit/src/Support/Time.php::public static function now(): \DateTimeImmutable` |
| How does the cockpit remove things everywhere else? | hidden and kept, with a line in the Removed log | `droost-cockpit/src/Domain/Removals.php::public static function byPerson` |
| Where are the cockpit's links? | `CoreNav`, To-do at 50 | `droost-cockpit/src/Web/CoreNav.php::yield new NavItem('To-do', 'cockpit_todos', [], 'todo', '', 50, NULL, 'cockpit_todo');` |
| How does a form refuse one not sent from its page? | `fromOurForm()` | `droost-cockpit/src/Controller/WebController.php::protected function fromOurForm` |
| How does a page say how a form went? | `attempt()` puts the rule's line, or the words for done, in a flash, which the session keeps until the next page | `droost-cockpit/src/Controller/WebController.php::$this->addFlash('error', ucfirst($refused->getMessage()));` |
| Where are a page's headers set? | `PageHeaders`, on every answer that is a page | `droost-cockpit/src/Http/PageHeaders.php::public function onResponse(ResponseEvent $event): void` |
| Who may open a page? | only a person signed in: every path but `/login` needs `ROLE_USER`, and a seat's token opens the API's paths only | `droost-cockpit/config/packages/security.yaml::- { path: ^/, roles: ROLE_USER }`, `droost-cockpit/src/Http/SeatGate.php::A seat's own token opens every API.` |
| What does the cockpit write to a log file? | Monolog: in dev every record but events, in prod the records around an error; Doctrine's queries with their values among them | `droost-cockpit/config/packages/monolog.yaml::action_level: error` |
| Is there a profiler that keeps what a form posted? | no: the web profiler is not installed | `droost-cockpit/config/bundles.php::Symfony\Bundle\MonologBundle\MonologBundle::class`, `none: WebProfilerBundle` |
| What does the people's log show, and to whom? | its entries of no project are shown to everyone who signs in, so an item's name does not belong there | `droost-cockpit/src/Domain/People.php::$query->andWhere('l.project IS NULL');` |
| What do the pages' stream and the dashboard read? | the topics and panels they name; none is added | `droost-cockpit/src/Web/Live.php`, `droost-cockpit/src/Extension/DashboardPanelInterface.php` |
| Must a new page be asked in the reach test? | yes: a route it does not ask fails by name | `droost-cockpit/tests/ReachTest.php::add it there` |
| Does a test list the cockpit's bar of links? | yes, in order | `droost-cockpit/tests/PagesTest.php::'To-do',` |
| Does the project name the PHP extensions it needs? | yes, in `composer.json`; the image installs its own | `droost-cockpit/composer.json::"ext-mbstring": "*",`, `droost-cockpit/Dockerfile::RUN install-php-extensions pdo_mysql intl opcache apcu` |
| Which documents name the pages, what is not built, and what an extension may reach? | the README's two sections, the decisions, and the extension guide's last section | `README.md::## The pages`, `README.md::## What is not built`, `docs/design.md::## Decisions`, `docs/extending.md::## What is not a socket` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The migrations make a table `vaults` with the columns `id`, `user_id`, `public_key`, `locked_key`, `salt`, `ops_limit`, `mem_limit`, `wrong_tries`, `wait_until`, `created_at`, `updated_at`, at most one row for a person, and a table `vault_items` with the columns `id`, `vault_id`, `name`, `sealed`, `created_at`, `updated_at`; deleting a person's row from `users` deletes their vault and its items, and leaves another person's | `droost-cockpit/tests/VaultTest.php::testTwoTablesAndPersonsVaultGoesWithThem` |
| AC-2 | `Vaults::setUp()` makes the vault of the person who asks, once: a key pair, with the private key locked under a key made from the vault password with Argon2id, and the salt and the cost in the row. It is refused with a `CockpitError`, and no row is made, when the two passwords are not the same (400), the password is under 12 characters (400) or over 1024 (400), or the person has a vault already (409). With no cost given, the row holds libsodium's moderate cost (`SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE` and `SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE`); only a test gives one | `droost-cockpit/tests/VaultTest.php::testSetUpMakesVaultOnceAndRefusesPasswordThatWillNotDo`, `droost-cockpit/tests/VaultTest.php::testFirstVisitAsksForVaultPasswordAndWarns` |
| AC-3 | `Vaults::add()` adds an item to the person's own vault without the vault password, its name trimmed, and `Vaults::names()` lists the person's items by name, each with its `id`, `name`, `created_at` and `updated_at` and nothing else. An add is refused, and nothing is kept, when the person has no vault yet (409); when the name is empty, over 120 characters, on more than one line or not valid UTF-8 (400); when the value is empty, over 16,384 bytes or not valid UTF-8 (400); or when the vault has an item by that name already, whatever its case (409). Two people may each have an item of the same name | `droost-cockpit/tests/VaultTest.php::testAddNeedsNoPasswordAndRefusesNameOrValueThatWillNotDo` |
| AC-4 | After a set-up and an add, no column of any row of `vaults` or `vault_items` holds the item's value or the vault password, as they were typed, in base64 or in hexadecimal; and the same value added twice is not sealed to the same bytes | `droost-cockpit/tests/VaultTest.php::testNoValueAndNoPasswordIsInAnyColumn` |
| AC-5 | `Vaults::show()` with the right vault password answers the item's name and its value exactly as it was given: one of several lines, one with characters outside ASCII, and one of 16,384 bytes. With a wrong or an empty password it is refused with status 403 in the words "that is not the vault password." and answers nothing of the value. An item whose sealed value was damaged, or moved under another name, is refused in words that say it cannot be opened, and does not fail | `droost-cockpit/tests/VaultTest.php::testShowGivesValueBackExactlyForTheRightPasswordOnly` |
| AC-6 | Five wrong vault passwords in a row make the vault wait 60 seconds: until then every try, the right password's too, is refused with status 409 in words that say how many seconds are left, and is not counted; after it the right password opens the vault. A right password before the fifth wrong one sets the count back to nothing. The count and the time to wait until are the columns `wrong_tries` and `wait_until` of the vault's row, and a try reads that row locked (`FOR UPDATE`): while another connection holds the row, a try waits for it | `droost-cockpit/tests/VaultTest.php::testFiveWrongPasswordsInRowMakeVaultWait` |
| AC-7 | `Vaults::changePassword()` needs the old vault password, which a wrong one counts against as in AC-6, and a new one of 12 to 1024 characters typed the same twice. After it the old password is refused, the new one shows every item's value exactly, the rows of `vault_items` and the vault's `public_key` are as they were, and its `salt` and `locked_key` are not | `droost-cockpit/tests/VaultTest.php::testChangePasswordLocksTheKeyAgainAndLeavesItems` |
| AC-8 | `Vaults::remove()` with the right vault password deletes the item's row from `vault_items`: no row has its id or its name afterwards, the Removed log has no line, and no table other than `vault_items` and `vaults` differs. With a wrong password it is refused as in AC-5 and the row stays | `droost-cockpit/tests/VaultTest.php::testRemoveDeletesTheRowForGood` |
| AC-9 | A person reaches their own vault only. Another person's items are not in their list, and showing or removing another person's item by its id, with their own right vault password or with none, is refused with status 404 in the words "no such item in your vault.", the same words an id nobody has gets; an admin is answered the same; and the item is still there for its owner | `droost-cockpit/tests/VaultTest.php::testPersonReachesTheirOwnVaultAndNoOther` |
| AC-10 | Each of the six rules (`setUp`, `add`, `names`, `show`, `remove`, `changePassword`) refuses an actor that is not a person signed in (an agent's seat, a manager's seat, a manager's seat that is a person's own, and the operator at the command line) with status 403 in words that say a vault is a person's alone, before anything is read: no query the refusal ran names a vault table, and nothing changes | `droost-cockpit/tests/VaultTest.php::testSeatsAndTheOperatorAreRefusedBeforeAnythingIsRead` |
| AC-11 | The cockpit's bar of links has `Vault` after To-do, and it is marked the current link on `/vault` | `droost-cockpit/tests/VaultTest.php::testVaultIsInTheBarAfterTodoAndMarked`, `droost-cockpit/tests/PagesTest.php::'Vault',` |
| AC-12 | For a person with no vault, `/vault` shows one form: two password fields and a CSRF token, with words that say the vault password cannot be recovered and that losing it loses the values; it shows no form to add. Sending it makes their vault and goes to `/vault`; a refusal shows the form again with the rule's line, makes no vault, and the answer holds nothing of what was typed | `droost-cockpit/tests/VaultTest.php::testFirstVisitAsksForVaultPasswordAndWarns` |
| AC-13 | For a person with a vault, `/vault` lists their items by name with their dates and never a value; says not to put a secret in a name; has a form to add with a name field and a value field that is `type="password"` with `autocomplete="off"`; has for each item a Show form and a Remove form, each a POST with a field for the vault password and a CSRF token; and has a form to change the vault password. An add goes to `/vault`, where the name is listed; a refused add shows the page again with the rule's line and the name that was typed, and never the value | `droost-cockpit/tests/VaultTest.php::testPageListsNamesNeverValueAndHasItsForms` |
| AC-14 | The Show form's POST with the right vault password is answered with status 200 by a page that holds the item's name and its value, as text with any HTML in it escaped; it is no redirect. The next `/vault` does not hold the value. With a wrong password the answer has status 403, the rule's line and no value | `droost-cockpit/tests/VaultTest.php::testShowAnswersTheValueInThatAnswerAndNoOther` |
| AC-15 | The Remove form's POST with the right vault password deletes the item and goes to `/vault`, where its name is gone; with a wrong one the item stays and the page says the rule's line. The change form's POST with the old password and a new one typed twice changes the vault password and goes to `/vault`; a refusal says the rule's line and changes nothing | `droost-cockpit/tests/VaultTest.php::testRemoveAndChangeFormsAskForTheVaultPassword` |
| AC-16 | Every answer to a request under `/vault` has `no-store` in its `Cache-Control`: the page, the answer to each of the five forms whether it is a page, a redirect or a refusal, an item that is not there, and the redirect to sign in | `droost-cockpit/tests/VaultTest.php::testEveryAnswerUnderVaultIsNoStore` |
| AC-17 | Each of the five forms sent without its page's token is refused with status 403 and changes nothing; Show and Remove for an id that is not there are a 404; and every request under `/vault` from someone who is not signed in is sent to `/login` | `droost-cockpit/tests/VaultTest.php::testFormsNeedTheirTokenAndThePageNeedsPerson`, `droost-cockpit/tests/ReachTest.php::$ask('cockpit_vault_show', 'POST', ['id' => 1], ['password' => 'x'], 403);` |
| AC-18 | Through the pages, an item's value is in the body of the answer to its Show POST and in no other answer; the vault password is in no answer. After a set-up, an add, a show, a wrong try, a change of password and a remove through the pages, neither the value nor a vault password is in what the session holds, in any record the cockpit logged (Doctrine's queries with their values among them), in a flash, in an address or in any column of any table; and the dashboard, the three logs of the Activity page and the pages' stream hold neither the value nor the item's name | `droost-cockpit/tests/VaultTest.php::testNoValueAndNoPasswordLeavesTheAnswerItBelongsTo` |
| AC-19 | No program reaches the vault: no MCP tool, prompt or resource a manager's seat or an agent's seat is listed has "vault" in its name or its description, in any case; no `cockpit` command has it in its name; the only routes with it in their path or name are the six under `/vault`; `Cockpit` has no property for it; a request to `/vault`, or to any of its forms, with a seat's bearer token is sent to `/login` and shown nothing; and `/work-items/v1/vault` is "no such route" | `droost-cockpit/tests/VaultTest.php::testNoProgramReachesTheVault` |

## Test plan

`droost-cockpit/tests/VaultTest.php`, new, over the test database. Every
password and value in it is made up, and the Argon2id cost it passes is
libsodium's lowest, which only a test passes.

- The rules through the `Vaults` service: AC-1 to AC-10. Each refusal by
  its status and its words, "nothing changed" by `everything()`, the wait
  with a moment passed in so no test waits on the clock, the raw rows read
  with SQL and searched as bytes, the row lock with a second connection
  that holds the row while the first is given one second to wait.
- The pages through the test browser, signed in as a person: AC-11 to
  AC-18. The records logged are caught by a handler the test puts on the
  cockpit's loggers; the session is read from the browser's request.
- What no program reaches: AC-19, through `Server::handle()`, the
  console's list of commands, the router and reflection.

`droost-cockpit/tests/ReachTest.php`: the six routes are added to `asks()`
(the page answers; each form with no token is refused). `PagesTest`: the
bar's links.

Each rule is taken out once, to see a test fail.

By hand: `/vault` in the running cockpit's test rendering, for how it
looks, and one set-up at the real cost timed in the ddev container. No
criterion rests on either.

## Documentation

- `README.md`: a Vault row in "The pages"; what MySQL holds in the drawing
  if it names the tables; who may do what; "What is not built" says there
  is no recovery of a lost vault password, no sharing of an item, no seat
  or tool that ever reads it, no export or import and no second factor.
- `docs/design.md`: a dated decision: why a Vault in the cockpit, why it is
  a person's alone, why removal here is real deletion, the cryptography in
  five lines, and what was turned down.
- `docs/extending.md`: that an extension gets no way in to the vault.

## Realized

**Why it was built this way.** The decisions are in `docs/design.md`, "A
Vault that is a person's alone, where removing is deleting". What the diff
does not show:

- The cryptography is ported from the Control Plane's `web/lib/vault.php`
  and nothing in it is new: a key pair per vault, `crypto_box_seal` to the
  public key for each item, the private key locked by `crypto_secretbox`
  under a key `crypto_pwhash` (Argon2id) makes from the vault password,
  and the cost kept beside it. The real cost is libsodium's MODERATE:
  3 passes over 256 MiB, about 0.4 seconds a try in the ddev container.
  Only the tests pass a lower one.
- A person is `instanceof User`. `Operator::isPerson()` answers TRUE for
  the operator's seat, so it could not be the test.
- `Vaults` is not on `Cockpit`. The controller is given it by the
  container, and nothing a seat, a tool or an extension holds leads to it.
- A wrong try is counted in its own `atomic()` and the refusal is thrown
  after it is committed; thrown inside, the count would be rolled back
  with it. The vault's row is read `FOR UPDATE` first, so two tries at
  once are counted as two.
- The sealed text is the name and the value together, and showing checks
  the name it opens against the row's. A row moved under another name is
  refused as damaged.
- A value that is not UTF-8 is refused. The port's source would have kept
  it and drawn it with characters replaced.
- A refusal is drawn in the answer to the POST that was refused, with its
  status, and is not a flash: nothing a person typed goes to the session.
  The flashes of the answers that worked hold no value; removing's holds
  the item's name.
- Nothing is written to the activity, to the people log or to the Removed
  log, and no event is published: an item's name would be in each.
- Every parameter that carries a vault password, a value or a key is
  `#[\SensitiveParameter]`, so a trace cannot hold one. The test turns
  `zend.exception_ignore_args` off to see that.
- AC-18 says three logs on the Activity page. There are four (tickets,
  runs, people, removed); the test reads all four.
- Two rules cannot be seen to bite alone: set-up's "this vault already
  has a password" and adding's "there is already an item of that name"
  are each also held by a unique index, whose refusal is caught and said
  in the same words. Of 57 rules taken out one at a time, 55 failed a
  test and these two did not.
- What MySQL itself keeps of a deleted row (its undo and binary logs) is
  outside the cockpit. What is there is sealed.

**What was built, and where.**

- `droost-cockpit/src/Entity/Vault.php`, `VaultItem.php` and
  `droost-cockpit/migrations/Version20261217041828.php`: `vaults` (`id`,
  `user_id` unique, `public_key` 64, `locked_key` 255, `salt` 32,
  `ops_limit`, `mem_limit`, `wrong_tries`, `wait_until`, `created_at`,
  `updated_at`) and `vault_items` (`id`, `vault_id`, `name` 120, `sealed`
  MEDIUMTEXT, `created_at`, `updated_at`; unique on `vault_id` and
  `name`). Both foreign keys are ON DELETE CASCADE.
- `droost-cockpit/src/Domain/Vaults.php`: `has()`, `setUp()`, `add()`,
  `names()`, `show()`, `remove()`, `changePassword()`.
- `droost-cockpit/src/Controller/VaultController.php` and
  `droost-cockpit/templates/vault/index.html.twig`: `cockpit_vault`
  (`GET /vault`), `cockpit_vault_setup` (`POST /vault/setup`),
  `cockpit_vault_add` (`POST /vault/add`), `cockpit_vault_password`
  (`POST /vault/password`), `cockpit_vault_show`
  (`POST /vault/{id}/show`), `cockpit_vault_remove`
  (`POST /vault/{id}/remove`). The tokens are `vault_setup`, `vault_add`,
  `vault_password`, `vault_show` and `vault_remove`.
- `droost-cockpit/src/Http/PageHeaders.php`: `Cache-Control: no-store` on
  every answer under `/vault`.
- `droost-cockpit/src/Web/CoreNav.php`, `templates/_icons.html.twig`,
  `public/cockpit.css`: the link after To-do, its icon, four rules.
- `droost-cockpit/composer.json`, `composer.lock`, `Dockerfile`:
  `ext-sodium`.
- `droost-cockpit/tests/VaultTest.php` (19 tests), and lines in
  `PagesTest.php` and `ReachTest.php`.
- `README.md`, `docs/design.md`, `docs/extending.md`.

**How to check.**

- `ddev exec -d /var/www/html/droost-cockpit vendor/bin/phpunit tests/VaultTest.php`.
- In the cockpit, signed in: Vault, set a vault password, add an item,
  show it, put it away, remove it. Read `vault_items` in MySQL: the name
  is there and the value is not.

**Not verified.** The Docker image was not built with `sodium` added. No
person signed in to the running cockpit and used the page; it was looked
at as rendered by a test.
