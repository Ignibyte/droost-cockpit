# TICKET-82: Scratchpads, research and pages are one kind of document: Markdown a person can edit on the page, with every earlier version kept

## Summary

The cockpit keeps three kinds of long writing apart: scratchpads, research
and pages, each with a table, a service, a page and four tools. They become
one: Pages. The owner chose the name on 2026-12-30, since "document" is
already a project's own files, and chose three more things the plan rests
on: the `scratchpad_` and `research_` tools are removed, what a page may
hold today is the rule for all of them, and a piece of research's parts
become headings in its words.

A page gains what the other two had and it lacked. It has a kind (`note`,
`research` or `report`), a summary and a source line, and a person writes
and edits it on the page, in the editor scratchpads have today. It keeps
what only it had: every version, and charts. A migration carries every
scratchpad and every piece of research into the pages table and then drops
their two tables; the addresses under `/scratchpad` and `/research` lead to
the carried pages. One switch is left, `COCKPIT_PAGES`.

Left out: a new editor; who may read and write (unchanged); knowledge,
specs, tickets and to-dos; components in a page (TICKET-83); the "current
scratchpad" as a thing of its own (the newest note is first in the list);
the version number (a release's ticket changes it); and the Control Plane's
own commands, which its repository changes in a ticket of its own.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| does any of the three keep its earlier versions? | pages do, in `page_versions` | `droost-cockpit/src/Domain/Pages.php::Every version is kept` |
| does a scratchpad keep what it said before a rewrite? | no | `droost-cockpit/src/Domain/Scratchpads.php::before a rewrite is not kept` |
| what are research's parts? | seven, each with its heading and its most characters | `droost-cockpit/src/Domain/Research.php::public const PARTS` |
| what may a page hold, and where is it refused? | Markdown and charts; HTML, images and unsafe links are refused before a save | `droost-cockpit/src/Domain/PageContent.php::refuses, before anything is saved` |
| can a person edit a page on the page today? | no: there is no edit route for one | `none: cockpit_page_edit` |
| which editor do scratchpads and research use? | the TOAST UI editor, on the body's text box | `droost-cockpit/templates/scratchpad/form.html.twig::data-scratchpad-editor` |
| is the name "document" free? | no: it is a project's own files, with a table and a tool | `droost-cockpit/src/Entity/Document.php::documents_path` |
| where are the three links in the bar? | `CoreNav`, three items | `droost-cockpit/src/Web/CoreNav.php::cockpit_scratchpad` |
| which switches are there? | research and pages each have one; scratchpads have none | `droost-cockpit/config/services.yaml::COCKPIT_RESEARCH` |
| where are the scratchpad tools? | among the core tools | `droost-cockpit/src/Mcp/CoreTools.php::scratchpad_write` |
| where are the research and page tools? | each in a class of its own | `droost-cockpit/src/Mcp/ResearchTools.php` |
| how many tools does the README count? | 60 | `README.md::60 tools` |
| how is a removal logged by kind? | a kind per thing; scratchpad, research and page each have one | `droost-cockpit/src/Entity/Removal.php::public const SCRATCHPAD` |
| is putting back or erasing a removed thing built? | no: both are open tickets | `workflow/tickets/open/TICKET-17-putting-back-a-removed-ticket-spec-or-project-is-listed-for.md` |
| which actions does the switch for research take away? | the two research tools that write | `droost-cockpit/src/Web/Actions.php::COCKPIT_RESEARCH=0` |
| how is a migration written here? | SQL in `up()`, not transactional on MySQL | `droost-cockpit/migrations/Version20261218032531.php::MySQL commits by itself` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The Pages list shows the pages a person reaches, of every kind, the newest written first, each with its kind and its summary; `?kind=note`, `?kind=research` and `?kind=report` narrow it to that kind, and any other kind is answered as not found. |`droost-cockpit/tests/WrittenPageTest.php::testListIsOfEveryKindAndIsNarrowedToOne` |
| AC-2 | A person writes a new page on a form: a title, a kind, a project or every project, a summary, a source and the content. The saved page is at revision 1 and has one version. A new page of kind research starts with research's seven headings in its content. |`droost-cockpit/tests/WrittenPageTest.php::testPersonWritesPageOnFormAndResearchStartsWithItsHeadings` |
| AC-3 | A person edits a page of any kind on the page and saves it: the page is at the next revision, and the version before is kept and read at an address of its own. A save from a form that read an earlier revision than the page is at is refused, says who wrote it last, saves nothing, and shows the person's words still in the form. |`droost-cockpit/tests/WrittenPageTest.php::testPersonEditsPageKeepsVersionAndStaleSaveIsRefused` |
| AC-4 | A save of a page of any kind, from the form or from a tool, is refused when its content holds HTML, an image, a link that is not safe to follow or a chart that cannot be drawn, and the refusal says what was found. |`droost-cockpit/tests/WrittenPageTest.php::testContentRuleHoldsForEveryKindFromFormAndTool` |
| AC-5 | `page_write` needs a `kind` that is one of `note`, `research` and `report`, and refuses any other, naming the three; it takes a `summary` and a `source`. `page_list` narrows by `kind` and answers each page's kind, summary and source. `page_get` answers them with the content. `page_rewrite` changes any of the title, the kind, the summary, the source and the content, at the revision that was read. |`droost-cockpit/tests/WrittenPageTest.php::testToolsNameTheKindAndTakeSummaryAndSource` |
| AC-6 | No tool whose name begins `scratchpad_` or `research_` is listed, and a call to one is answered as a call to a tool there is none of. |`droost-cockpit/tests/WrittenPageTest.php::testNoScratchpadAndNoResearchToolIsThere` |
| AC-7 | After the migration every scratchpad there was is a page of kind `note` with its title, project, author, who last wrote it, whether that was a person, revision, dates, whether it was removed and by whom, summary and source, its body as the content, and one version at its revision. Every piece of research there was is a page of kind `research` with the same, its age as the source, and in its content each part that was not empty under that part's heading, in the order the parts had. Each page there was is of kind `report`, with its versions as they were. The tables `scratchpads` and `research` are gone. |`droost-cockpit/tests/PagesCarriedTest.php::testEveryScratchpadAndPieceOfResearchIsCarriedAndTheTablesGo` |
| AC-8 | The migration drops neither table when the pages it carried are not as many as the rows there were: it stops and says the two numbers. |`droost-cockpit/tests/PagesCarriedTest.php::testCarryingStopsWithBothNumbersAndDropsNothing` |
| AC-9 | `/scratchpad/<id>` and `/research/<id>` lead to the page that scratchpad or piece of research was carried to, and are answered as not found when there was none. `/scratchpad` and `/scratchpad/all` lead to the Pages list of kind note, and `/research` to the list of kind research. |`droost-cockpit/tests/WrittenPageTest.php::testAddressesOfScratchpadsAndResearchLeadToThePages` |
| AC-10 | The bar has one link, Pages, and none named Scratchpad or Research. With `COCKPIT_PAGES=0` there is no link, no address of a page (the old addresses too) and no `page_` tool. `COCKPIT_RESEARCH` is no longer read. |`droost-cockpit/tests/WrittenPageTest.php::testTurnedOffThereIsNoAddressLinkOrToolAndRowsAreKept`, `droost-cockpit/tests/WrittenPageTest.php::testResearchSwitchIsNoLongerRead` |
| AC-11 | Removing a page of any kind is a person's, after a second page asked, and is written in the removals log as a page; a seat is refused. A removal of a scratchpad or of a piece of research that the log held before still reads there. |`droost-cockpit/tests/WrittenPageTest.php::testPageOfAnyKindIsRemovedAsPageAndOldRemovalsStillRead` |
| AC-12 | A carried page whose content holds HTML or an image is drawn with nothing live: the HTML as text and the image as the words that describe it. |`droost-cockpit/tests/WrittenPageTest.php::testCarriedPageThatHoldsMarkupOrImageDrawsNothingLive` |

## Test plan

- `droost-cockpit/tests/PagesTest.php` (the pages in the browser): the
  list and its kinds (AC-1), the new form and research's headings (AC-2),
  edit, versions and the refused save (AC-3), the old addresses (AC-9),
  removing (AC-11), a carried page drawn (AC-12).
- `droost-cockpit/tests/WrittenPageTest.php` (the rules and the tools):
  the content rule for each kind (AC-4), the four tools (AC-5), the tools
  that are gone (AC-6).
- A new `droost-cockpit/tests/PagesCarriedTest.php`: makes the two old
  tables as they were, fills them, runs the migration's `up()` and reads
  what it made (AC-7); and with a row that cannot be carried, that nothing
  is dropped (AC-8).
- `droost-cockpit/tests/NavTest.php`, `ActionsTest.php`, `McpTest.php`,
  `MembersTest.php`, `RemovingTest.php`, `ConnectorTest.php`: what they
  say of the three is brought to what is so (AC-6, AC-10, AC-11).
  `ScratchpadTest.php` and `ResearchTest.php` are removed, each case that
  still holds moved to the two page suites.
- By hand in the browser, on the development cockpit: write a note in the
  editor, edit it, open its earlier version; open a carried scratchpad by
  its old address; the bar at a narrow width.

## Documentation

- `README.md`: the rows of "The pages" (one row, Pages, for three); the
  drawing's count of tools (60 to 52) and its list of what the cockpit
  holds; the table of tools and the paragraphs under it on scratchpads and
  research; who may do what; the row of `removing`; the switches; and
  "What is not built" (a scratchpad's and research's earlier text are
  built now; a page in a search is not; the Control Plane's commands).
- `docs/design.md`: a decision of 2026-12-30: one kind of long writing,
  why it is Pages and not a new name, why the old tools were removed and
  not kept beside the new, why the two tables are dropped in the migration
  that carries them, and what the content rule means for a carried page.
- `docs/extending.md`: the `Removed` event's kinds; the icons' names; the
  services an extension reads (`Scratchpads` and `Research` are gone,
  `Pages` has `kind`, `summary`, `source` and a person's edit); the rule
  for `removedAt`.
- `droost-cockpit/.env`: `COCKPIT_RESEARCH` is gone, and `COCKPIT_PAGES`
  says what it turns off now.
- `droost-cockpit/public/styleguide.html`: the scratchpad's and
  research's samples become the page's.

## Realized

**Why it was built this way.** Pages took the other two in, and nothing new
was named: the owner chose that on 2026-12-30, with the three other things
the Summary names. What the diff does not show:

- A kind is only a label. No rule in `Pages` turns on it; research's
  headings are what a new page of that kind starts with
  (`Pages::template()`), and nothing reads them afterwards.
- The carrying is in the migration and not in the application, so it runs
  once, where the schema changes. It copies with the connection as it runs,
  counts, and only then queues the two `DROP TABLE`s, so a count that does
  not agree stops it with both tables still there. A row is copied only if
  no page says it was carried from it, so it can be run again.
- Going back (`down()`) makes the two tables again, empty. Going back and
  then forward on a database that holds carried pages stops at the count,
  which is right: the pages say they were carried from rows that are no
  longer there. Nothing in the cockpit goes back by itself.
- A carried page gets a new id, so the list is ordered by when a page was
  first written, and the old address finds the page by `carried_from`.
- `page_write` needs a `kind` on purpose: a caller written for the old tool
  is refused and told the three kinds, where a default would have made
  every note a report.
- The tests found no fault in the application's code. One thing was
  changed after them: a part of a piece of research that held only line
  ends is carried as empty, and gets no heading.

**What was built, and where.**

- `droost-cockpit/src/Entity/Page.php`, `PageVersion.php`: `kind`,
  `summary`, `source`, and `carriedFrom` on a page; `summary` and `source`
  on a version.
- `droost-cockpit/migrations/Version20261230220000.php` (the columns) and
  `Version20261230221000.php` (carry, count, drop).
- `droost-cockpit/src/Domain/Pages.php`: `KINDS`, `write()` and
  `rewrite()` with the new parts, `latest()` by kind and by day written,
  `carried()`, `template()`.
- `droost-cockpit/src/Controller/PageController.php` (list by kind, new,
  edit) and `LegacyPageController.php` (the addresses scratchpads and
  research had); `templates/page/` (`index`, `show`, `form`);
  `public/page-editor.js`.
- `droost-cockpit/src/Mcp/PageTools.php`: the four tools with `kind`,
  `summary` and `source`. The scratchpad tools left `CoreTools.php`, and
  `ResearchTools.php`, `Scratchpads`, `Research`, their entities,
  controllers and templates are removed.
- `CoreNav`, `Actions`, `Cockpit`, `config/services.yaml` and `.env`: one
  link, one switch.
- The documents the plan named.

**How to check it.**

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "WrittenPageTest|PagesCarriedTest"'
ddev exec 'cd droost-cockpit && php bin/cockpit migrate'
```

In the browser: Pages in the bar; New, kind Research, and the content
starts with the six headings; save, Edit, save again, and Versions lists
both; `/scratchpad` leads to the notes. The looks of the three pages were
not seen in a browser during the run: the browser this run had would not
load the development site's stylesheet. What was seen is their words, the
form's fields and where the old addresses lead.
