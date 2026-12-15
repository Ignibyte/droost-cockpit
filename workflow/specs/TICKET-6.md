# TICKET-6: Passwords on a page: a person changes their own, an admin resets one

## Summary

A person signed in changes their own password on a page of their own, after
giving the one they have. An admin gives a new password to someone who has
lost theirs, on a new **People** page: the cockpit makes the password, shows
it to the admin once and keeps only its hash, as it does with a seat's
token. Both are written to a log that the Activity page shows, with who did
it and never the password. Until now both needed a terminal on the cockpit's
host (`cockpit user:password`), so a person could not change their own and
an admin away from the host could not help.

One thing in the ticket is not true of the code: there is no activity log
that could hold this. The Activity page reads two logs, and both are about
tickets and runs; an entry in the first must have a ticket. So this run adds
a third, small log for what happens to people, and a third tab on the
Activity page.

Left out, by name:

- **Password reset by mail.** The cockpit sends no mail.
- **Adding a person, removing one, or making one an admin on a page.** They
  stay `cockpit user:add`'s. How people are added besides the command line
  is still the owner's to decide (`docs/design.md`, item 4).
- **Making a person choose a new password at their next sign-in** after an
  admin gave them one (see the question below).
- **Counting wrong tries at the current password** on a person's own page.
  Whoever tries already holds that person's sign-in. The sign-in page's own
  count is unchanged.
- **An MCP tool or an API route for passwords.** A password is a person's;
  no seat sets one.
- **Logging anything else about people** (added, signed in). The new log
  holds password changes only.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where is a password hashed and its length checked today? | In `Cli\Users`, a service the commands use: `password()` hashes with Symfony's hasher, `check()` refuses fewer than 8 characters. It is not under `Domain\`, logs nothing, and takes no actor. | `droost-cockpit/src/Cli/Users.php::public function password(string $username, string $password): void` `droost-cockpit/src/Cli/Users.php::public const MIN_PASSWORD = 8;` |
| Which hasher, and what checks a password at sign-in? | Symfony's `auto` hasher for every `PasswordAuthenticatedUserInterface`; the firewall's `form_login` checks it. `UserPasswordHasherInterface::isPasswordValid()` is the same check for a form of ours. | `droost-cockpit/config/packages/security.yaml::password_hashers` `droost-cockpit/tests/CliTest.php::isPasswordValid` |
| Is there a page of the person's own? | No. The top bar shows their name as plain text beside the sign-out link. | `droost-cockpit/templates/base.html.twig::<span class="user-menu__name">` `none: cockpit_account` |
| Is there a list of people on a page? | No. Only the command prints one: name, shown name, admin, last signed in. | `droost-cockpit/src/Command/UserListCommand.php::last signed in %s` `none: cockpit_people` |
| How is an admin-only page guarded, and what does someone else get? | `#[IsGranted('ROLE_ADMIN')]` on the controller's method; a person without it gets a 403; the templates hide the button with `is_granted`. | `droost-cockpit/src/Controller/AgentController.php::#[IsGranted('ROLE_ADMIN')]` `droost-cockpit/tests/PagesTest.php::assertResponseStatusCodeSame(403)` |
| How does the cockpit show a secret once? | A seat's new token is rendered on the answer to the POST and kept nowhere, behind a `data-confirm` button; `setup` makes the first password from random bytes and prints it once. | `droost-cockpit/templates/agent/token.html.twig::This token is shown this once` `droost-cockpit/src/Command/SetupCommand.php::bin2hex(random_bytes(12))` |
| Can the activity log hold something that is not about a ticket? | No. A `TicketLog` row must have a ticket, and the Activity page knows two logs, `tickets` and `runs`. Nothing logs what happens to a person or a seat. | `droost-cockpit/src/Entity/TicketLog.php::#[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]` `droost-cockpit/src/Controller/ActivityController.php::=== 'runs' ? 'runs' : 'tickets'` `none: person_log` |
| How is what a person did logged under their name? | The service is given the actor; the log keeps `actorName()` and, for a person, the `User`. | `droost-cockpit/src/Domain/Tickets.php::private function log(Ticket $ticket, ?ActorInterface $by` `droost-cockpit/src/Entity/User.php::public function actorName(): string` |
| Who is the actor at the command line? | `Domain\Operator`, named `operator`. `user:password` passes no actor today. | `droost-cockpit/src/Domain/Operator.php::string $name = 'operator'` `droost-cockpit/src/Command/UserPasswordCommand.php::$this->users->password($username` |
| What happens to a person's other sign-ins when their hash changes? | Symfony does it already: each request reloads the person through the `people` provider and compares the password hash kept in the session with the one in the database; when they differ the session is signed out (`ContextListener::hasUserChanged`, in `vendor/`). The request that changes the hash holds the reloaded entity, so its own session is written with the new hash and stays. | `droost-cockpit/config/packages/security.yaml::provider: people` `droost-cockpit/src/Entity/User.php::PasswordAuthenticatedUserInterface` |
| How does a page's form refuse, and say why? | `fromOurForm()` checks the CSRF token; `attempt()` shows a `CockpitError`'s one line as the page's error and changes nothing. | `droost-cockpit/src/Controller/WebController.php::protected function fromOurForm(Request $request, string $form): void` `droost-cockpit/src/Controller/WebController.php::protected function attempt(callable $work, string $done = ''): bool` |
| Can a link in the top bar be for admins only? | A `NavItem` has no such field; `CoreNav` yields the same links to everyone, and a test pins the bar's labels. The provider can ask who is signed in before it yields one. | `droost-cockpit/src/Web/CoreNav.php::yield new NavItem('Extensions', 'cockpit_extensions', [], 'extensions', 'Cockpit', 10);` `droost-cockpit/tests/PagesTest.php::'Projects', 'Extensions', 'Release calendar'` |
| Does the cockpit send mail? | No mailer is configured or required. | `none: MAILER_DSN` |
| How are these tested today? | The command's password tests run the console in the test's own kernel; the page tests sign in through the form or with `loginUser`. | `droost-cockpit/tests/CliTest.php::public function testPasswordIsChanged(): void` `droost-cockpit/tests/PagesTest.php::public function testPersonSignsIn(): void` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A person signed in reaches their own account page from their name in the top bar. When they give there the password they have and a new one, twice the same, the new password signs them in from then on and the old one does not. | `droost-cockpit/tests/PeopleTest.php::testPersonChangesTheirOwnPassword` |
| AC-2 | The change is refused, and the page says why, when the password given as the one they have is wrong, when the two new ones differ, or when the new one is shorter than 8 characters. The password they had still signs them in, and nothing is added to the log. | `droost-cockpit/tests/PeopleTest.php::testChangeIsRefusedAndSaysWhy` |
| AC-3 | After a person changes their own password they are still signed in in the browser where they changed it. In any other browser where they were signed in, their next request is sent to the sign-in page. | `droost-cockpit/tests/PeopleTest.php::testChangingSignsOutTheirOtherBrowsers` |
| AC-4 | An admin's People page lists everyone who can sign in: the name they sign in with, their name as the pages show it, whether they are an admin, and when they last signed in. The link to it is in the top bar for an admin and for nobody else. | `droost-cockpit/tests/PeopleTest.php::testAdminListsEveryoneWhoSignsIn` |
| AC-5 | On the People page an admin resets another person's password. The cockpit makes the new password itself and shows it on the answer to that request. It signs that person in, and the password they had does not. | `droost-cockpit/tests/PeopleTest.php::testAdminResetsPasswordAndItIsShownOnce` |
| AC-6 | The password the cockpit made is shown that once. No page asked for afterwards shows it, the People page and the Activity page included, and the database holds only its hash. | `droost-cockpit/tests/PeopleTest.php::testAdminResetsPasswordAndItIsShownOnce` |
| AC-7 | A person whose password an admin reset is sent to the sign-in page at their next request, wherever they were signed in. | `droost-cockpit/tests/PeopleTest.php::testResetSignsThePersonOut` |
| AC-8 | A person who is not an admin gets a 403 from the People page and from the request that resets a password, and no password changes. | `droost-cockpit/tests/PeopleTest.php::testOnlyAnAdminSeesPeopleOrResets` |
| AC-9 | An admin who asks the People page to reset their own password is refused and told that their own account page changes it, where it asks for the one they have. Their password does not change. Resetting the password of a name the cockpit does not have answers 404. | `droost-cockpit/tests/PeopleTest.php::testAdminDoesNotResetTheirOwn` |
| AC-10 | Each password a person changes and each one an admin resets is one entry in a People log on the Activity page, which every person signed in can read. The entry says when, whose password it was, and who did it: the person themselves when they changed it, the admin when an admin reset it. No entry holds a password or a hash. | `droost-cockpit/tests/PeopleTest.php::testPasswordChangesAreInThePeopleLog` |
| AC-11 | A password set with `cockpit user:password` is an entry in the same log, done by `operator`. | `droost-cockpit/tests/CliTest.php::testPasswordIsChanged` `droost-cockpit/tests/PeopleTest.php::testCommandLinePasswordIsInTheSameLog` |

## Test plan

PHPUnit, in `droost-cockpit/tests/`, over the test database. No supervisor
or workflow code changes, so those suites get nothing.

- **`PagesTest.php`** (or a new `PeopleTest.php` beside it, the builder's
  choice), through the browser:
  - AC-1, AC-2: sign in through the form with a real hash
    (`Demo::fill($cockpit, password_hash(…))`), follow the name's link,
    submit the form; then each refusal, asserting the page's error, that the
    old password still passes `isPasswordValid`, and that the log has no
    row.
  - AC-3: two sessions of one person in one test. Sign in through the form,
    keep that session's cookie, empty the cookie jar, sign in again, change
    the password, ask for a page (200), put the first cookie back, ask for a
    page (redirect to `/login`).
  - AC-4, AC-5, AC-6: as an admin, read the People page; reset a second
    person; read the password from the answer; assert it passes
    `isPasswordValid`, that the old one does not, that the People page and
    `/activity?log=people` do not contain it, and that the `users` row holds
    neither it nor an empty string.
  - AC-7: `loginUser` as the second person and keep the cookie; as the
    admin, reset their password; put the cookie back; a page redirects to
    `/login`.
  - AC-8: as a person without `ROLE_ADMIN`, GET the People page and POST to
    reset a password: 403 each, the hash unchanged, and no People link in the top bar.
  - AC-9: as an admin, POST to reset their own name's password with a token taken
    from the page, and for a name nobody has.
  - AC-10: after a person changed one and an admin reset one,
    `/activity?log=people` shows two
    entries with the names; the table's rows hold neither password nor hash.
  - `testEveryPageAnswers` gets the three new pages.
    `testLinksAreTwoBarsAcrossTheTop` signs in as an admin and pins the
    bar's labels: it gets `People`.
- **`CliTest.php`**: AC-11, in or beside `testPasswordIsChanged`: after
  `user:password`, the log has one row whose actor is `operator`; a refused
  one (`short`, `nobody`) adds none.

By hand, in the browser at `https://droost-cockpit.ddev.site`, after
`php tests/Support/seed-dev.php`: that the account page and the People page
read well in a narrow pane, that the dialog that asks once more names the person, and
that the page showing the new password has a Copy button that works. No
criterion rests on these.

## Documentation

- `README.md`: two rows in "The pages" (**People**, and the person's own account page); the Activity row says three logs; the paragraph on **People** says a person changes their password on their account page and an admin resets one on the People page, both logged; the line in "What is not built" keeps "no password reset by mail" and no longer reads as if a password could only be set at the host
- `docs/design.md`: under "Decisions", why there is a third log for people and not a ticket-less row in the ticket log, why the cockpit makes the password an admin hands on, and that a changed password ends the person's other sign-ins; the "Links across the top" paragraph names People, for an admin; item 4 of "The owner's to decide" says what is now on a page and what is still the command's

## Decisions

**The cockpit makes the password an admin hands on; the admin does not type
one.** The ticket says "the cockpit says it once", which only means
something if the cockpit made it. It is what a seat's token and `setup`'s
first password already do: random, shown on the answer to the request, kept
as a hash. Turned down: a field where the admin types the new password. The
admin would pick one they can remember, which is one others can guess, and
"shown once" would be a promise about something the admin already knows.

**Where the two forms live.** The person's own is a page of its own,
*Your account*, reached from their name in the top bar, which is plain text
today and is on every page. The admin's is a button on each row of a new
*People* page, since there is no list of people on any page today and an
admin has to find the person first. The People link sits in the top bar's
"Cockpit" group beside Projects and Extensions, for an admin only: a link
that answers 403 is noise. Turned down: putting both on one page (a person
who is not an admin has no business with the list), and a page per person
(nothing else to show on it yet; TICKET-3 may want one).

**A third log, for people.** The two logs cannot hold this without bending:
a ticket-log row without a ticket would break every reader of that log, and
a run event is a run's. The new log is a table of its own with the ticket
log's shape (when, who did it, whether a person did, what kind, about whom)
and a third tab on Activity. It is named for people and has a kind, so a
later ticket can add kinds to it. Turned down: one general log for
everything that is not about a ticket (seats made, projects added). That is
wanted by TICKET-4 at the earliest, and its shape is that plan's to choose.

**Everyone signed in reads it**, as they read the other two logs. A person
then sees that their password was reset, when and by whom, without asking
an admin.

**The command is logged too.** `cockpit user:password` does the same thing
as the admin's button. A log of password changes that misses the ones made
at the host has a hole exactly where nobody is signed in. Its actor is
`operator`, as the command's other deeds are.

**An admin does not reset their own password.** Their account page does it
and asks for the one they have; the button would be a way round that
question. The People page shows no button on the admin's own row, and the
request is refused if sent anyway. An admin may reset another admin's: there
is one kind of admin, and the command already can.

**Other sign-ins end.** Symfony already signs a session out when the
person's hash no longer matches the one the session was opened with. The
spec promises it (AC-3, AC-7) so that a test holds it: it is the point of
changing a password someone else may know. The browser that made the change
stays signed in.

**The password rule is the one there is**: at least 8 characters. On the
page the new one is typed twice, because it is hidden and a slip would lock
the person out. Nothing new is asked of a password's content.

**The button asks once more** with the page's existing `data-confirm`,
naming the person, as "New token" does for a seat: a click on the wrong row
would sign a colleague out and void their password.

## Questions for the owner

1. **Should a person be made to choose a new password at their next sign-in
   after an admin reset it?** Recommended: not in this run. It needs a
   column, a check on every page and a page that cannot be left, which is
   more than the rest of this ticket together. The page that shows the new
   password tells the admin to ask the person to change it on their account
   page. If it is wanted, it is a ticket of its own.
2. **Does everyone signed in read the People log, or admins only?**
   Recommended: everyone, as with the other two logs, so that a person can
   see what was done to their own sign-in.

## Approach

Advice for the builder. Nothing here is a criterion.

- **The rule**: a new `Domain\People` service, added to `Cockpit` as
  `people`. `change(User $person, string $current, string $new, string
  $again)` checks the current one with
  `UserPasswordHasherInterface::isPasswordValid()` and throws a
  `CockpitError` for each refusal; `reset(string $username, ActorInterface
  $by): string` makes `bin2hex(random_bytes(12))`, as `SetupCommand` does,
  and answers it; `set(string $username, string $password, ActorInterface
  $by)` is what the command calls. Each hashes, writes the log row and
  flushes inside one `Unit::atomic()`. Move `Cli\Users::check()` and
  `MIN_PASSWORD` there and have `Cli\Users::add()` and `password()` call it,
  so there is one place for the rule; `UserPasswordCommand` passes
  `new Operator()`. `all()` for the People page can stay `Cli\Users::all()`
  or move.
- **The log**: entity `PersonLog`, table `person_log`, shaped as
  `TicketLog`: `at`, `actor` (the name, 190), `user` (the person who did
  it, nullable, `SET NULL`), `about` (the person whose password it is,
  nullable, `SET NULL`) with `aboutName` kept as text, `kind` (`changed`,
  `reset`, `set`), `body`. Never rewritten. A migration made with
  `doctrine:migrations:diff` in the style of
  `migrations/Version20261123162837.php`; `CockpitTestCase` empties every
  table, so it needs no change.
- **Routes**, in a new `PeopleController extends WebController`:
  `GET, POST /account` (`cockpit_account`), CSRF id `account`;
  `GET /people` (`cockpit_people`) and
  `POST /people/{username}/password` (`cockpit_person_password`), both
  `#[IsGranted('ROLE_ADMIN')]`, CSRF id `people`. The POST renders the
  password straight into its answer (a template like
  `templates/agent/token.html.twig`, with the Copy button). Do not put the
  password in a flash: a flash is written to the session.
- **Templates**: `templates/people/account.html.twig`,
  `people/index.html.twig`, `people/password.html.twig`. In
  `base.html.twig` the `user-menu__name` span becomes a link to
  `cockpit_account` (`cockpit.css` already styles `.user-menu > a:not(.btn)`).
  The password inputs carry `autocomplete="current-password"` and
  `new-password`. A line under the sign-in form saying what to do about a
  lost password (ask an admin, or `cockpit user:password <name>` on the
  host) costs one sentence in `security/login.html.twig`.
- **The tab**: `ActivityController` takes `log=people`;
  `activity/index.html.twig` gets the third tab and hides the project
  select on it, since a person is of no project.
- **The link**: `CoreNav` yields `People` in the `Cockpit` group when
  `Security::isGranted('ROLE_ADMIN')`. `NavItem` needs no new field.
- **Sign-ins**: nothing to write for AC-3 and AC-7 as long as the service
  changes the managed `User` the token holds (`$this->person()` in the
  controller) and no `EquatableInterface` is added to `User`.
- **Relies on no earlier ticket.** This is the first built. TICKET-3 will
  find the People page here to hang membership on.
- **Hard parts**: the two-session test (AC-3) needs the session cookie
  swapped in the browser's cookie jar, which no test here does yet; the
  test hashers are cheap (`security.yaml`, `when@test`) but
  `Demo::fill()` gives its person an empty hash unless handed one; and
  `testLinksAreTwoBarsAcrossTheTop` pins the top bar's labels for an admin.

## Realized

### Why

- **The owner's two answers.** A person is not made to choose a new password
  after an admin reset theirs: the page that shows the new one tells the
  admin to ask them to change it on their account page, and the forced
  change is TICKET-13. Everyone signed in reads the People log.
- **The rules are the domain's, the pages only ask.** `Domain\People` refuses
  a wrong current password, two new ones that differ, a short one, an
  admin's reset of their own, and a reset by a person who is not an admin.
  The last is also the controller's `#[IsGranted('ROLE_ADMIN')]`, which is
  what answers 403 on the page; the service's own check is for whatever
  else calls it later.
- **Nothing was written for the other sign-ins to end.** Symfony compares
  the hash a session was opened with to the one in the database at each
  request. The account page changes the `User` the sign-in holds, so the
  session of the browser that made the change is written with the new hash
  and stays. Tests hold both halves (AC-3, AC-7); `docs/design.md` says what
  would break it.
- **The password is never in the session.** The reset's answer renders it
  straight into the page; a refusal is a flash and a redirect, a success is
  not.
- **The name in the top bar is a link with an icon.** `cockpit.css` styled a
  link in the user menu as a square for an icon, and hid the name in a
  narrow pane, which would have left no way to the account page there. The
  link now holds the person icon and the name: the name goes in a narrow
  pane and the icon stays.
- **The People table has three columns**, name and sign-in name and the
  admin badge in the first, and is `table--compact`, so the Reset button is
  in sight in a narrow pane without scrolling sideways.
- **`Cli\Users` keeps adding people**, and asks `Domain\People` for the
  password rule, for one person and for all. Its `password()` is gone: the
  command calls `People::set()` with `new Operator()`.
- **The log keeps the sign-in name as text** (`about_name`), beside the link
  to the person, so an entry still says whose password it was once that
  person is removed.

### What

- `droost-cockpit/src/Domain/People.php`: `change()`, `reset()`, `set()`,
  `check()`, `find()`, `entity()`, `all()`, `activity()`; on `Cockpit` as
  `people`.
- `droost-cockpit/src/Entity/PersonLog.php` and
  `droost-cockpit/migrations/Version20261215012719.php`: the table
  `person_log`.
- `droost-cockpit/src/Controller/PeopleController.php`: `/account`
  (`cockpit_account`), `/people` (`cockpit_people`) and
  `POST /people/{username}/password` (`cockpit_person_password`); templates
  in `droost-cockpit/templates/people/`.
- `ActivityController` and `templates/activity/index.html.twig`: the third
  log, `?log=people`, with no project select.
- `Web\CoreNav`: the People link, for an admin. `templates/base.html.twig`
  and `public/cockpit.css`: the name as the link to the account page.
  `templates/security/login.html.twig`: what to do about a lost password.
- `Cli\Users` and `Command\UserPasswordCommand`: the rule and the log are
  the domain's.
- Tests: `droost-cockpit/tests/PeopleTest.php` (ten), and changes to
  `PagesTest.php` (the bar's labels, the three pages, the sign-out link's
  selector now that the name is a link too) and `CliTest.php`.
- `README.md` and `docs/design.md`, as the Documentation section says.

Not built, and filed: TICKET-13 (the forced change after a reset).

### How to check it

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "PeopleTest|PagesTest|CliTest"'
```

In the browser at `https://droost-cockpit.ddev.site`, signed in as an
admin, with a second person (`ddev exec 'cd droost-cockpit && php
bin/console cockpit:user:add pat --password="correct horse"'`):

1. Click your name in the top bar: *Your account*. A wrong current
   password, two new ones that differ and a short one are each refused in
   one line. A good change says so, and a second browser signed in as you
   is sent to the sign-in page at its next click.
2. *People* in the top bar: both people are listed, and your own row has no
   button. *Reset password* on the other asks once more by name, then shows
   the new password once with a Copy button. Reload *People*: it is not
   there.
3. *Activity*, then *People*: one entry for each, with who did it.
4. Sign in as the second person: no People link, and `/people` answers 403.

The demo's own password, `cockpit`, has seven characters and was written
past the rule by the seed script: a person signed in with it can change it
but cannot change it back to that.

