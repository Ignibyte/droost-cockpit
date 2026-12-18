# TICKET-72: A Research page: what was asked, the sources checked, what is verified and what is only inferred, written and revised through tools as a scratchpad is

## Summary

The owner said on 2026-12-17: "We should have a research area. This is
similar to scratchpad but needs to be when asked to research". The cockpit
gets a Research page beside the Scratchpad: a place for what a seat found
when it was asked to look into something, read later by someone who decides
something on it.

A piece of research is built as a scratchpad is: one row of one table, for
one project or for every project, Markdown a seat writes and a person edits
on the page, held at a revision that a rewrite must name, removed by a
person only and kept. What it holds that a scratchpad does not ask for is
kept in parts of its own, so each is in the same place every time: the
question that was asked, the sources that were checked, what is verified,
what is only inferred, how old the data is, and the decisions left open.
Beside them it has a title and the findings, the write-up itself, which is
the part the Scratchpad's editor edits. Its page shows every part under its
own heading, and a part nobody wrote says that it is missing.

It has four tools, modelled on the Scratchpad's: `research_list`,
`research_get`, `research_write` and `research_rewrite`. No tool removes
one.

Where the ticket left a choice open, the one nearest the Scratchpad is
taken:

- **The parts are columns, not headings found in one text.** A page that
  must say a part is missing has to know the part is not there, and a
  heading a writer spelt another way would read as missing. A title and
  the question are needed; every other part may be empty.
- **There is no current piece.** The Scratchpad's link opens the newest
  one, since a scratchpad is where work stands now. Research is looked up,
  so its link opens the list, newest written first, and `research_get`
  needs an id.
- **The switch is the cockpit's, one line of its environment.** The
  cockpit has no modules today: what can be turned off is a lever in the
  environment (`COCKPIT_PERSON_ONLY_ANSWERS`, `COCKPIT_LIVE_STREAMS`).
  Research gets one of those, `COCKPIT_RESEARCH`, on unless it is set to
  0. Off, the pages answer "not found", the bar has no link and no seat
  has the tools; the table and its rows are left as they are.
- **A rewrite changes the parts it names.** `scratchpad_rewrite` must be
  given the whole text; a piece of research has eight parts, so
  `research_rewrite` takes the revision and the parts that change, and a
  part left out stays as it was.

Left out: a switch on a page, or one for each person or each project (the
cockpit has no settings page, and TICKET-74 asks for modules a project
turns on); research in `knowledge_search`; an event or a live part for a
piece that was written; the text a piece had before a rewrite; a link from
a piece to a ticket; the editor on any part but the findings.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| how is a scratchpad kept? | one entity, one table, with who wrote it, who last did, whether that was a person, and a revision | `droost-cockpit/src/Entity/Scratchpad.php::#[ORM\Table(name: 'scratchpads')]` |
| where are its rules? | one domain service that takes the actor: write, rewrite, remove, get, latest, current | `droost-cockpit/src/Domain/Scratchpads.php::public function rewrite(int $id, int $revision` |
| how is a rewrite of a text that changed refused? | the row is read FOR UPDATE inside the unit and compared with the revision that was read; a conflict says which revision it is at and by whom | `droost-cockpit/src/Domain/Scratchpads.php::SELECT revision, updated_by FROM scratchpads WHERE id = ? FOR UPDATE` |
| who reaches a scratchpad? | whoever may use its project; one of no project is everyone's; another project's, a removed one and a removed project's are all answered as one that is not there | `droost-cockpit/src/Domain/Scratchpads.php::!$by->mayUse($pad->project->id)` |
| how is one removed? | by a person only, hidden and kept, with a line in the Removed log of its own kind | `droost-cockpit/src/Domain/Scratchpads.php::Removal::SCRATCHPAD` |
| which kinds does the Removed log know? | six, in a list; the column holds 16 characters | `droost-cockpit/src/Entity/Removal.php::public const SCRATCHPAD = 'scratchpad';` |
| how does the Removed log word a kind? | the kind itself, but for a to-do | `droost-cockpit/templates/activity/index.html.twig::removal.kind == 'todo' ? 'to-do' : removal.kind` |
| what are its pages? | a controller under /scratchpad, under no project: the current one, all, new, one, edit, remove | `droost-cockpit/src/Controller/ScratchpadController.php::#[Route('/scratchpad')]` |
| how is its editor started? | a script of the cockpit's own takes the place of the one box that carries an attribute; with scripts off the box stays | `droost-cockpit/public/scratchpad-editor.js::textarea[data-scratchpad-editor]` |
| how does the form load the editor? | in its head block: the editor's two stylesheets and script, then the cockpit's script | `droost-cockpit/templates/scratchpad/form.html.twig::asset('scratchpad-editor.js')` |
| where are its tools? | four, in the cockpit's own provider, none a manager's | `droost-cockpit/src/Mcp/CoreTools.php::$tools['scratchpad_rewrite'] = [` |
| can tools come from another provider? | yes: every provider tagged as one is read, the cockpit's own first | `droost-cockpit/src/Mcp/Tools.php::#[AutowireIterator('cockpit.tool_provider', defaultPriorityMethod: 'priority')]` |
| where is its link? | the cockpit's bar, at 40, after Activity and before To-do at 50 | `droost-cockpit/src/Web/CoreNav.php::new NavItem('Scratchpad', 'cockpit_scratchpad', [], 'scratchpad', '', 40, NULL, 'cockpit_scratchpad')` |
| is there an icon for research? | no; `search` is a magnifier and is no bar's entry | `droost-cockpit/templates/_icons.html.twig::'search': '<circle cx="11" cy="11" r="6.5"/>` |
| can a part of the cockpit be turned off today? | not as a module. What can be turned off is a lever in the environment, bound to a service's constructor | `droost-cockpit/config/services.yaml::bool $personOnlyAnswers: '%env(bool:COCKPIT_PERSON_ONLY_ANSWERS)%'` |
| how does a test turn a lever? | it sets the variable, shuts the kernel down and asks a new one | `droost-cockpit/tests/LiveTest.php::$_SERVER['COCKPIT_LIVE_STREAMS'] = $_ENV['COCKPIT_LIVE_STREAMS'] = '0';` |
| is there a lever for research already? | none | `none: COCKPIT_RESEARCH` |
| is there a research tool already? | none | `none: research_rewrite` |
| how did the scratchpads get their table? | a migration generated from the entities | `droost-cockpit/migrations/Version20261217015319.php::CREATE TABLE scratchpads` |
| which tests list what the cockpit has? | the bar's names, the pages that answer, the tools that read, and what another project's person is refused | `droost-cockpit/tests/ReachTest.php::$ask('cockpit_scratchpad_show', 'GET', $pad);` |
| and the tools that only read? | a list in the MCP test | `droost-cockpit/tests/McpTest.php::'scratchpad_list',` |
| what does the README say of the Scratchpad's tools? | a row of the tools table, and a paragraph under it | `README.md::scratchpad_write` |
| where is the Scratchpad's decision written? | a dated entry in the design document | `docs/design.md::A Scratchpad beside Knowledge, and its editor kept in the cockpit` |
| what does the extension guide say of it? | a row for the service, the icons' names, and the kinds that are removed | `docs/extending.md::Scratchpads::remove()` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | When a person signed in opens `/research`, the cockpit lists the pieces of research of the projects they are in and of every project, the newest written first, each with its title, its question, its project and who wrote it; with none it says there is none yet | `droost-cockpit/tests/ResearchTest.php::testListAndPieceUnderItsSevenHeadings` |
| AC-2 | A piece's page, `/research/<id>`, shows it under seven headings in this order: The question asked, Sources checked, Verified, Only inferred, How old the data is, Decisions left open, Findings. A part that is empty keeps its heading and says it is missing | `droost-cockpit/tests/ResearchTest.php::testListAndPieceUnderItsSevenHeadings` |
| AC-3 | A piece with no title or no question, with a part longer than it may be, or with words that are not valid UTF-8 is refused, says which part and why, and nothing is saved | `droost-cockpit/tests/ResearchTest.php::testEmptyTooLongOrNotUtf8IsRefused` |
| AC-4 | A rewrite names the revision that was read. At that revision it changes the parts it names, leaves the others as they were and counts the revision one up; when a person or another seat rewrote the piece since, it is refused with the revision the piece is at and who last wrote it, and nothing is saved | `droost-cockpit/tests/ResearchTest.php::testRewriteChangesNamedPartsAndStaleOneIsRefused` |
| AC-5 | A person writes a piece on `/research/new` and edits one on `/research/<id>/edit`. The findings box is the one the Scratchpad's editor takes, started by the same script, and is a plain box with scripts off. A form opened before someone else's rewrite is refused when sent, and is shown again with what was typed | `droost-cockpit/tests/ResearchTest.php::testPersonWritesAndEditsAndFormOpenedBeforeRewriteIsRefused` |
| AC-6 | A piece of a project is read, rewritten and removed only by those who may use that project, a seat or a person, and one of no project by everyone. Another project's piece, a removed piece and a removed project's piece are each answered as one that is not there, on a page and through a tool, and nothing is changed | `droost-cockpit/tests/ResearchTest.php::testPieceIsReachedByItsProjectAndNoOther` |
| AC-7 | Every seat has `research_list`, `research_get`, `research_write` and `research_rewrite`; the first two say they only read. `research_write` needs a title and a question, `research_rewrite` an id and a revision. A tool that is refused says what the rule says | `droost-cockpit/tests/ResearchTest.php::testEachSeatListsReadsWritesAndRewrites`, `droost-cockpit/tests/ResearchTest.php::testToolsRefuseAsTheRulesDo` |
| AC-8 | No tool removes a piece. A person removes one from a page that asks once more; a seat is refused; the row is kept, the piece leaves the list, its pages and every tool's answer, and the Removed log has a line of kind `research` | `droost-cockpit/tests/ResearchTest.php::testPersonRemovesPieceAndSeatIsRefused`, `droost-cockpit/tests/ResearchTest.php::testToolsRefuseAsTheRulesDo` |
| AC-9 | With `COCKPIT_RESEARCH=0`, every address under `/research` answers "not found", the bar has no Research link, no seat is listed a research tool, and a call to one is answered as a call to a tool that is not there. The rows are as they were, and with it on again the pieces are read | `droost-cockpit/tests/ResearchTest.php::testTurnedOffThereIsNoPageLinkOrToolAndRowsAreKept` |
| AC-10 | Research is a link in the cockpit's bar, after Scratchpad and before To-do, with an icon no other entry has, and it is the link marked as current on each of its pages | `droost-cockpit/tests/ResearchTest.php::testResearchIsInTheBarAndMarkedOnItsPages` |
| AC-11 | The forms that write, rewrite and remove a piece are refused without their token, and every Research page sends someone not signed in to the sign-in page | `droost-cockpit/tests/ResearchTest.php::testFormsNeedTheirTokenAndPagesNeedPerson` |

## Test plan

`droost-cockpit/tests/ResearchTest.php`, new, over the real database, as
`ScratchpadTest.php` is:

- the rules: a written piece is a row at revision 1 by its writer; what is
  empty, too long or not UTF-8 is refused (AC-3); a rewrite changes what it
  names and counts the revision, and a rewrite of what changed since is
  refused with the row as it was (AC-4); reach by project, by nobody of a
  removed project (AC-6); a person removes one, a seat is refused, and the
  Removed log has its line (AC-8);
- the pages: the list and its empty state (AC-1); one piece with every
  part, and one with only a title and a question, whose other headings say
  missing (AC-2); the New and Edit forms, the editor's attribute and
  script, the stale form (AC-5); tokens and sign-in (AC-11); the bar's link
  and the current mark (AC-10);
- the tools: the four names for both seats, what each needs, the refusals
  in the rules' words, and no tool that removes (AC-7, AC-8);
- the switch: with `COCKPIT_RESEARCH` set to 0 and a new kernel, the
  pages, the bar and the tools; the rows counted before and after; on
  again, the page reads the piece (AC-9).

The tests that list what the cockpit has are brought up to date:
`NavTest.php`, `PagesTest.php`, `TodoTest.php` and `VaultTest.php` (the
bar's names), `McpTest.php` (the tools that read), `ReachTest.php` with
`Support/Demo.php` (a second project's piece is not found by its number,
and none is written into that project), `RemovingTest.php` (a seat removes
nothing).

By hand in a browser: how the page of one piece reads with its seven
headings, and the icon in the bar beside its neighbours.

## Documentation

- `README.md`: a Research row in "The pages"; a Research row in the tools
  table and a paragraph on what it holds that a scratchpad does not; the
  `COCKPIT_RESEARCH` lever; the lines in "What is not built" that name the
  Scratchpad's limits say which hold for research too
- `docs/design.md`: a dated decision: why research is a thing of its own,
  why its parts are columns, why it has no current piece, why the switch is
  a lever in the environment, and what was turned down
- `docs/extending.md`: the `Research` service's row, the `research` icon
  among the names, and research among what a person removes

## Realized

**Why this way.** Research is the Scratchpad's shape with the parts a
reader of research needs made unmissable, so it was built beside the
Scratchpad and not inside it: a table, a service and pages of its own,
with the Scratchpad's rules copied where they apply (reach, the revision a
rewrite names, lengths refused, removing a person's and kept). The parts
are columns so that the page can say a part is missing, which a heading
looked for in one text cannot do reliably. The ticket asked for a module
that can be on or off, and the cockpit has none: the switch was built as
the cockpit's other switches are, a line of its environment, and the
design document says what was turned down and why (a settings page, a
switch for each person or project). Nothing of the Scratchpad was changed:
its editor's script is loaded by the Research form as it is.

**What was built.**

- `droost-cockpit/src/Entity/ResearchPiece.php` and
  `migrations/Version20261218024428.php`: the table `research`. The
  migration adds that one table and its key to `projects`; it changes no
  other table, and no version number changes with it.
- `droost-cockpit/src/Domain/Research.php`: `write`, `rewrite`, `remove`,
  `get`, `entity`, `latest`, the parts and their lengths in
  `Research::PARTS`, and `on()`. `Cockpit::$research` holds it.
- `droost-cockpit/src/Controller/ResearchController.php` and
  `templates/research/`: `/research` (the list), `/research/new`,
  `/research/<id>`, `/research/<id>/edit`, `/research/<id>/remove`; each
  answers "not found" when Research is off.
- `droost-cockpit/src/Mcp/ResearchTools.php`: `research_list`,
  `research_get`, `research_write`, `research_rewrite`; none when
  Research is off.
- `droost-cockpit/src/Web/CoreNav.php`: the Research link at 45, between
  Scratchpad and To-do, when Research is on; `templates/_icons.html.twig`
  has the `research` icon, a page under a magnifier.
- `droost-cockpit/src/Entity/Removal.php`: the kind `research`; the
  Removed log words it "piece of research".
- `droost-cockpit/config/services.yaml` and `.env`: `COCKPIT_RESEARCH`,
  1 unless it is set.
- `droost-cockpit/tests/ResearchTest.php`, new, twelve tests; the tests
  that list the bar's names, the pages, the tools that read, another
  project's reach and what a seat may not remove were brought up to date,
  and the demo (`tests/Support/Demo.php`) has a piece in each project.
  `tests/KernelTest.php` counts 53 tools of the cockpit's own, where it
  counted 49, and the README's drawing says the same.
- `README.md`, `docs/design.md`, `docs/extending.md`.

What each tool refuses: `research_get` an id that is not reached (another
project's, a removed one, none at all); `research_write` a missing title
or question, a part too long or not valid UTF-8, a project the seat is not
in; `research_rewrite` a missing id or revision, a revision the piece is
no longer at, and what `research_write` refuses; `research_list` a project
the seat is not in. There is no tool that removes.

**How to check it.** `ddev exec 'cd droost-cockpit && vendor/bin/phpunit
--filter ResearchTest'`. In a browser, after `php bin/console
doctrine:migrations:migrate -n`: the Research link after Scratchpad, New,
a piece with only a title and a question (five headings say "Missing."),
Edit with the editor on the findings; then `COCKPIT_RESEARCH=0` in
`droost-cockpit/.env.local` and the link is gone and `/research` is not
found. It was not looked at in a browser in this run: the development
cockpit's database was left as it was, one migration behind before this
one, and the tests ask for every page and read what it holds. How the
seven headings and the new icon look beside their neighbours is for a
person to see.
