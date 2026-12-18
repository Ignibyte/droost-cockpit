# TICKET-76: Every action a page offers has a tool or a command, and a check fails when one does not

## Summary

The owner said on 2026-12-17: "everything in the control plane should be
controlled by you". Whatever a person can do on a page of the cockpit, an
agent is to be able to do through an MCP tool or a command, and a check is
to fail when that stops being so.

**The check.** Each controller method whose route changes something says,
beside its `#[Route]`, what does the same: `#[Does(tool: 'ticket_move')]`,
`#[Does(command: 'seat:add')]`, an exception by its name
(`#[Does(except: 'removing')]`), or a ticket of its own that it waits on
(`#[Does(ticket: 'TICKET-80')]`). One class, `Droost\Cockpit\Web\Actions`,
reads the router and those declarations, and holds the list of exceptions,
each with its reason. It is run three ways: by a test in the PHPUnit gate,
which fails on the cockpit's own routes; by `cockpit actions`, which prints
the list and exits 1 when something is wrong, in any cockpit, with its
extensions' routes in it; and by whoever calls the class.

A route "changes something" when it takes a method other than GET and
HEAD. A GET that acts (the one-time sign-in link) declares itself and is
then listed too; the check cannot find a GET that acts and says nothing,
and the cockpit's rule that a GET changes nothing is what covers that.

**The exceptions.** The ticket names three, and they are in the list: the
Vault, answering a question as the person, and approving a plan or marking
a ticket done. Where a tool already records what the person said
(`request_answer`, `question_answer`, `spec_mark`, `ticket_move`), the
action names both the tool and the exception, and those four tools stay
exactly as they are. The owner's word for this run adds what the ticket
did not name, and each is in the same list with its reason, so nothing is
passed over in silence:

- *credentials*: signing in and out, a person's own password, letting an
  app in and ending its connection. A seat that could do these could
  become a person.
- *removing*: a person removes, from a page that asks once more, and the
  rule refuses every actor that is not a person.
- *browser*: turning to another project changes only what that person's
  browser has open.
- *program*: an address a program calls with a seat's token is not a page.

This is where the spec differs from the ticket's words: the ticket says
three exceptions and a ticket of its own for anything else with no tool.
The spec keeps the three, adds these four on the owner's word, and uses "a
ticket of its own" for the one gap that is a decision (below).

**The gaps found, and what each gets.**

| Action on a page | Today | It gets |
|---|---|---|
| Saying an answer from the record was wrong (a session's page) | no tool, no command | a manager's tool, `request_overrule`, held to the page's rule |
| Reading a ticket's diff from the cockpit's checkout (a ticket's page) | the command `ticket:diff` | a manager's tool as well, `ticket_diff_read` |
| Choosing which agent a seat's supervisor starts (an admin's) | no tool, no command | a command, `cockpit seat:agent`: the rule is an admin's or the operator's, and stays so |
| Letting a person into a project, taking one out (an admin's) | the commands `member:add`, `member:remove` | nothing new: the commands are named |
| Making a seat, a new token, a person's new password (an admin's) | the commands `seat:add`, `seat:token`, `user:password` | nothing new: a token and a password are shown once at the host, never in a tool's answer |
| Removing a seat (an admin's) | the command `seat:revoke` | nothing new: the command is named |
| Setting the limits over all projects (an admin's) | no tool, no command, by a recorded decision: "the one no program lifts" | a ticket of its own, which the check names. Whether a program may lift that limit is the owner's to decide |

Left out: a tool for anything an admin alone does on a page (the rule for
each is an admin's or the operator's, and widening it to a seat is a
decision about who a seat is); any change to the Vault's code; any change
to the four tools that record a person's word; a tool that removes.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where are the pages' routes declared? | by `#[Route]` on controller methods, and an extension's the same way | `droost-cockpit/config/routes.yaml::resource: ../extensions/` |
| where are the tools registered? | providers, gathered by `Tools` | `droost-cockpit/src/Mcp/Tools.php::public function exists(string $name): bool` |
| is there a declaration or a check already? | no | `none: #[Does(` |
| is there a class that lists the actions? | no | `none: Droost\Cockpit\Web\Actions` |
| which tool moves a ticket, and is done a person's word? | `ticket_move`, a manager's, on the person's word | `droost-cockpit/src/Mcp/CoreTools.php::Ask the person before accepting a ticket as done.` |
| which tools record a person's answer? | `request_answer` and `question_answer` | `droost-cockpit/src/Mcp/CoreTools.php::give only what THEY said, never your own choice` |
| which tool approves a spec? | `spec_mark` | `droost-cockpit/src/Mcp/CoreTools.php::never approve one for them` |
| what does the page for overruling call, and who may? | `Sessions::overrule()`, held to `mayAnswer()` | `droost-cockpit/src/Domain/Sessions.php::public function overrule(int $id, string $right, bool $record, ActorInterface $by): array` |
| is there a tool that overrules? | no | `none: $tools['request_overrule']` |
| what reads a diff from the checkout on the page? | `Checkout::diff()`, then `Tickets::putDiff()` | `droost-cockpit/src/Controller/TicketController.php::$read = $this->checkout->diff($base);` |
| is a base kept from being an option to git? | yes, by a pattern | `droost-cockpit/src/Domain/Checkout.php::nothing that` |
| is there a tool that reads the checkout? | no; a command does | `none: $tools['ticket_diff_read']` |
| who may choose a seat's agent? | a person who is an admin, or the operator | `droost-cockpit/src/Domain/Seats.php::only an admin chooses which agent a seat\'s supervisor starts.` |
| is there a command for it? | no | `none: cockpit:seat:agent` |
| who lets a person into a project? | an admin or the operator; commands exist | `droost-cockpit/src/Command/MemberAddCommand.php::cockpit:member:add` |
| who sets the limits over all projects, and why? | an admin alone, by a recorded decision | `docs/design.md::all projects is the one no program lifts. No command and no tool sets` |
| why does no tool remove? | only a page can promise the person was asked once more | `docs/design.md::A seat does not remove.` |
| is the Vault kept from tools? | yes, and its routes are its controller's alone | `droost-cockpit/src/Controller/VaultController.php::#[Route('/vault')]` |
| does a GET act anywhere? | the one-time sign-in link | `droost-cockpit/src/Controller/SecurityController.php::name: 'cockpit_login_once', methods: ['GET']` |
| how many tools does the cockpit count today? | 57 | `droost-cockpit/tests/KernelTest.php::The cockpit's 57, and the one the stand-in extension adds.` |
| how do Research's tools go when it is turned off? | the provider yields none | `droost-cockpit/src/Mcp/ResearchTools.php::if (!$c->research->on()) {` |
| can a command be asked for the commands there are? | the console's loader names them | `droost-cockpit/src/Command/SeatAddCommand.php::cockpit:seat:add` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The check lists every route that takes a method other than GET and HEAD, and every GET route that declares itself, each with its route's name, its path, its methods and the controller method that answers it; a route whose name begins with `_` is left out | `droost-cockpit/tests/ActionsTest.php::testCheckListsEveryRouteThatChangesSomething` |
| AC-2 | An action that declares nothing fails the check, and the failure names its methods, its path, its route and its controller method, and says to name a tool, a command, an exception or a ticket with `#[Does]` | `droost-cockpit/tests/ActionsTest.php::testActionThatSaysNothingFails` |
| AC-3 | A declaration that names a tool the cockpit does not have, a command it does not have, or an exception that is not in the list fails the check, and the failure says which | `droost-cockpit/tests/ActionsTest.php::testDeclarationThatNamesWhatIsNotThereFails` |
| AC-4 | The exceptions are one list in the check, each with its reason: `vault`, `answering`, `deciding`, `credentials`, `removing`, `browser` and `program`; an exception that no action uses fails the check | `droost-cockpit/tests/ActionsTest.php::testExceptionsAreOneListAndNoneIsUnused` |
| AC-5 | The cockpit's own routes pass the check, and each action's declaration is the one the spec's inventory names: every route of the Vault's controller is `vault`, every route of the API's controllers is `program`, and no tool is named for either | `droost-cockpit/tests/ActionsTest.php::testCockpitsOwnActionsAreAsInventoried` |
| AC-6 | The actions that record a person's word name both the tool and the exception: `request_answer` and `question_answer` with `answering`, `spec_mark` and `ticket_move` with `deciding` | `droost-cockpit/tests/ActionsTest.php::testActionsThatRecordPersonsWordNameToolAndException` |
| AC-7 | `request_overrule` is a manager's tool that overrules as the session's page does and answers the request as it then stands; it is refused for an agent's seat, for a request in a project the seat may not use, for a request that was not answered from the record, for one overruled already, and where only a person signed in answers | `droost-cockpit/tests/ActionsTest.php::testRequestOverruleDoesWhatTheSessionsPageDoes`, `droost-cockpit/tests/ActionsTest.php::testRequestOverruleIsRefusedWhereOnlyPersonAnswers` |
| AC-8 | `ticket_diff_read` is a manager's tool that reads the cockpit's checkout against a base and keeps the result as the ticket's diff, as the ticket's page does; it is refused for an agent's seat, for a ticket in a project the seat may not use, for a base that is not a branch, a tag or a commit, and where the cockpit has no checkout | `droost-cockpit/tests/ActionsTest.php::testTicketDiffReadKeepsCheckoutsChange`, `droost-cockpit/tests/ActionsTest.php::testTicketDiffReadNeedsCheckout` |
| AC-9 | `cockpit seat:agent <seat> <agent>` sets which agent a seat's supervisor starts, as the operator; it exits 1 with the rule's own line for a seat that is not there, a manager's seat, an agent the cockpit does not host and a seat at work | `droost-cockpit/tests/ActionsTest.php::testSeatAgentCommandIsHeldToThePagesRule` |
| AC-10 | Setting the limits over all projects has no tool and no command, names a ticket of its own in the check, and that ticket is open in `workflow/tickets`; a declared ticket that is not open there fails the test | `droost-cockpit/tests/ActionsTest.php::testLimitsOverAllProjectsWaitOnOpenTicket` |
| AC-11 | `cockpit actions` prints every action with what does the same and exits 0 when the check passes; when it does not, it says each failure on stderr and exits 1 | `droost-cockpit/tests/ActionsTest.php::testActionsCommandPrintsAndFails` |
| AC-12 | A route an extension adds is held to the same check: an extension's controller whose route takes POST and declares nothing fails it, and one that declares a tool an extension added passes | `droost-cockpit/tests/ActionsTest.php::testExtensionsRouteIsHeldToTheCheck` |
| AC-13 | With Research turned off, the actions that name a `research_` tool are said to be turned off and do not fail the check | `droost-cockpit/tests/ActionsTest.php::testResearchTurnedOffIsNotFailure` |
| AC-14 | The README says every action has a tool or a command, names each exception and names the check; `docs/extending.md` says an extension's pages are held to it and how one declares | `droost-cockpit/tests/ActionsTest.php::testDocumentsNameTheExceptionsAndTheCheck` |

## Test plan

PHPUnit, in `droost-cockpit/tests/`:

- `ActionsTest.php`, new. The check over the cockpit's own router (AC-1,
  AC-5, AC-6, AC-10): the whole inventory as one expected table, so a
  route added, removed or declared otherwise shows as a difference. Then
  the check over a copy of the routes with stand-in controllers added
  (`tests/Support/ActionPages.php`): one that declares nothing (AC-2),
  ones that name a tool, a command and an exception that are not there
  (AC-3), a list with an exception nobody uses (AC-4), an extension's
  controller with and without a declaration (AC-12), the check with
  Research's tools away (AC-13). The command (AC-11). The documents
  (AC-14).
- `McpTest.php` or a test of its own: `request_overrule` and
  `ticket_diff_read`, each doing what the page does and each refusal
  (AC-7, AC-8).
- `CliTest.php`: `seat:agent` and its refusals (AC-9).
- `KernelTest.php` and the tests that list the tools: 57 becomes 59.

Nothing is checked by hand in a browser: no page changes.

## Documentation

- `README.md`: "The MCP tools" names the two new tools, says every action has a tool or a command, names the exceptions and the check; the commands' table gets `seat:agent` and `actions`
- `docs/extending.md`: an extension's pages are held to the check, and how a route declares what does the same
- `docs/design.md`: why the check is a declaration beside the route and one list of exceptions, and what was turned down

## Realized

**Why it was built this way.** The check is a declaration beside each
route (`#[Does]`) and one class that reads the router
(`Droost\Cockpit\Web\Actions`), because the route is the one thing every
action has exactly once, and a declaration at the route is where whoever
adds a page is looking. The Vault's controller was not edited: its routes,
and the API's, are excepted as whole controllers in the check, so a route
added to either is the exception without saying so. What an admin alone
does on a page was given to commands and not tools, since every one of
those rules takes an admin or the operator and a tool would have had to
decide which seats are an admin's. The limits over all projects were given
neither: a recorded decision says no program lifts them, so the action
names TICKET-80 and a test fails when that ticket is not open.

Where it differs from the ticket: the ticket names three exceptions; the
list has seven. `vault`, `answering` and `deciding` are the ticket's.
`credentials` and `removing` are the owner's word for this run. `browser`
and `program` are not a person's at all (a project turned to in a browser;
the API), and are named so that no route is passed over in silence.

**What was built.**

- `droost-cockpit/src/Extension/Does.php`: the declaration.
- `droost-cockpit/src/Web/Actions.php`: the check, the list of exceptions
  with their reasons, and `unfiled()` for the tickets actions wait on.
- `droost-cockpit/src/Command/ActionsCommand.php`: `cockpit actions`.
- `droost-cockpit/src/Command/SeatAgentCommand.php`: `cockpit seat:agent`,
  as the operator, through `Seats::setAgent()` unchanged.
- `droost-cockpit/src/Mcp/CoreTools.php`: `request_overrule` and
  `ticket_diff_read`, both a manager's. The cockpit has 59 tools.
- A `#[Does]` on 51 controller methods in 16 controllers. No controller's
  behaviour changed, and `VaultController.php` is as it was.
- `workflow/tickets/open/TICKET-80-…`: the decision the limits over all
  projects wait on.
- No migration: nothing is kept that was not kept before.

**The inventory**, as `ActionsTest::INVENTORY` holds it (70 actions: these
51, the Vault's 5 and the API's 14).

| Action | Page | What does the same |
|---|---|---|
| file, edit, comment on, hand over a ticket | a project's Tickets | `ticket_create`, `ticket_update`, `ticket_comment`, `ticket_assign` |
| move a ticket | a ticket | `ticket_move`; `deciding`: done is the person's |
| read a ticket's diff from the checkout | a ticket's Diff tab | `ticket_diff_read` (new), `cockpit ticket:diff` |
| write, revise a spec | Specs | `spec_save` |
| approve, retire a spec | a spec | `spec_mark`; `deciding` |
| place a ticket, hold the queue, set its limits | Queue | `queue_place`, `queue_limits` |
| set what agents are first told; edit a project | a project | `queue_limits`, `project_update` |
| add a project | Projects | `project_create`, `cockpit project:add` |
| let a person in, take one out | a project | `cockpit member:add`, `cockpit member:remove` |
| answer a run's question | Questions | `question_answer`; `answering` |
| answer a session's question or approval | Questions, a session | `request_answer`; `answering` |
| say an answer from the record was wrong | a session | `request_overrule` (new) |
| put an answer on record, retire one | Questions' record | `record_save` |
| message, pause, resume, stop a session | a session | `session_command` |
| write an entry | Knowledge | `knowledge_add` |
| write, edit a scratchpad | Scratchpad | `scratchpad_write`, `scratchpad_rewrite` |
| write, edit research | Research | `research_write`, `research_rewrite` |
| add, edit, cross off, put back a to-do | To-do | `todo_add`, `todo_edit`, `todo_done`, `todo_reopen` |
| make a seat, give it a new token | Agents | `cockpit seat:add`, `cockpit seat:token` |
| choose a seat's agent | a seat | `cockpit seat:agent` (new) |
| remove a seat | a seat | `cockpit seat:revoke` |
| give a person a new password | People | `cockpit user:password` |
| set the limits over all projects | Dashboard | nothing: waits on TICKET-80 |
| remove a ticket, a spec, a scratchpad, research, a page, a to-do, a project | each one's page | `removing` |
| sign in, sign in by a one-time link, sign out, change one's own password, let an app in, end its connection | Sign-in, Account | `credentials` |
| turn to another project | the bar | `browser` |
| set up, add to, show, remove from, change the password of the vault | Vault | `vault` |
| `/mcp`, `/oauth/token`, `/work-items/v1/…` | none | `program` |

**How to check it.** `ddev cockpit actions` prints the list and exits 0.
Add a POST route with no `#[Does]` and it exits 1 with the route, its path
and its controller method, and so does `vendor/bin/phpunit
tests/ActionsTest.php`. Not checked by hand in a browser: no page changed.
Not checked: an extension in a real `extensions/` folder; the test proves
the check on a stand-in extension's controller, given a route by the test.
