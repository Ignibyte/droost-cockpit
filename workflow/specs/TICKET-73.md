# TICKET-73: A page an agent writes through a tool: text, tables and charts that show at once with no rebuild, listed and revisable

## Summary

The owner said on 2026-12-17: "We need a page functionality in which you
can create pages in code using whatever the user needs. Reports etc". The
cockpit gets **Pages**: a seat calls a tool with a title and content, and
the cockpit shows the page at an address of its own on the next request.
Nobody edits the cockpit's code, and nothing is rebuilt.

A page is built as a piece of research and a scratchpad are: one row of
one table, for one project or for every project, reached by whoever may
use its project, held at a revision that a rewrite must name, removed by a
person only and kept. Two things are its own. Every version is kept, in a
table of versions that is never rewritten, and each can be read. And what
a page may hold is stated and held to when it is written, not only made
safe when it is drawn.

**What a page holds.** Its content is Markdown: text, lists, links and
tables, as the Scratchpad draws them. A chart is a fenced block marked
`chart` that holds the chart's figures as JSON; the cockpit draws it on
the server as SVG, with a table of the same figures under it. Nothing in a
page runs.

**How that is made safe.** Three layers, each enough for script:

1. *Refused when written.* The content is parsed with the Markdown parser
   the pages are drawn with, and a page is refused when the parse finds
   HTML of any kind (a block or a tag in a line, a comment included), an
   image, or a link whose address has a scheme other than `http`, `https`
   or `mailto`. What stands inside a code span or a fenced block of code
   is text, and is kept. The refusal names what was found and says an
   extension is the way.
2. *Escaped when drawn.* The page is drawn by the same converter the
   Scratchpad's `md` filter uses, with the same settings: HTML in the text
   is shown as text and an unsafe link gets no address. A chart's words
   are escaped one by one into a drawing whose elements the cockpit
   writes.
3. *The policy every page is sent with.* The cockpit's content security
   policy runs only the cockpit's own scripts.

Where the ticket left a choice open:

- **Markdown with chart blocks, not a list of typed blocks.** A seat
  already writes Markdown for a scratchpad, a table of figures is a
  Markdown table, and one text is one thing to revise at a revision.
- **A chart is JSON in a fenced block, of two kinds: `bar` and `line`.**
  A `title`, `labels` (1 to 60), `series` (1 to 6, each a `name` and one
  number for each label) and an optional `unit`. At most 20 charts a page.
  A kind the cockpit does not draw is refused, and the refusal says an
  extension is the way.
- **Images are refused.** The ticket names text, tables and charts. An
  image is a request the reader's browser makes to an address a seat
  chose, and the policy shows one only from the cockpit itself.
- **Every version is kept whole**, as a spec's revisions are, and not a
  difference between two.
- **No person writes or edits a page on a form.** The ticket asks for a
  tool that writes and a tool that revises. A person reads, and removes.
- **No current page.** As research: the link opens the list.
- **The switch is `COCKPIT_PAGES`**, a line of the cockpit's environment
  as `COCKPIT_RESEARCH` is, on unless it is 0.
- **The names.** The link is Pages, the addresses are under `/pages`, and
  the tools are `page_list`, `page_get`, `page_write` and `page_rewrite`.

Left out: a form for a person to write or edit a page; images; any chart
but a bar or a line chart; a difference shown between two versions;
putting an earlier version back (a seat reads it and rewrites); pages in
`knowledge_search`; an event or a live part for a page that was written; a
page that is the cockpit's front page or a panel of the dashboard; a link
from a page to a ticket; a switch on a page or for one project.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| what is the nearest thing built? | a piece of research: an entity, a service with the rules, a controller, a tool provider | `droost-cockpit/src/Domain/Research.php::public function rewrite(int $id, int $revision, array $parts, ActorInterface $by): array` |
| how is a rewrite of what changed since refused? | the row is read FOR UPDATE inside the unit and compared with the revision that was read | `droost-cockpit/src/Domain/Research.php::SELECT revision, updated_by FROM research WHERE id = ? FOR UPDATE` |
| who reaches one? | whoever may use its project; another project's, a removed one and a removed project's are answered as not there | `droost-cockpit/src/Domain/Research.php::!$by->mayUse($piece->project->id)` |
| how is one removed? | by a person only, hidden and kept, with a line of its own kind in the Removed log | `droost-cockpit/src/Domain/Research.php::Removal::RESEARCH` |
| which kinds does the Removed log know? | seven, in a list | `droost-cockpit/src/Entity/Removal.php::public const RESEARCH = 'research';` |
| how does the Removed log word a kind? | the kind itself, but for a to-do and research | `droost-cockpit/templates/activity/index.html.twig::removal.kind == 'research' ? 'piece of research' : removal.kind` |
| does anything keep its earlier versions? | a spec does: a row for each revision, never rewritten | `droost-cockpit/src/Entity/SpecRevision.php::A spec's words as they stood at one change. Never rewritten.` |
| does research keep them? | no: a rewrite replaces the parts | `droost-cockpit/src/Mcp/ResearchTools.php::What a part said before is not kept.` |
| how is Markdown drawn? | on the server, by league/commonmark with GitHub's tables, HTML shown as text and unsafe links left out | `droost-cockpit/src/Twig/CockpitExtension.php::'html_input' => 'escape'` |
| is the parser a package of the cockpit's? | yes | `droost-cockpit/composer.json::"league/commonmark": "^2.10"` |
| which scripts does a page run? | the cockpit's own, by the policy every page is sent with | `droost-cockpit/src/Http/PageHeaders.php::"script-src 'self' "` |
| may a page show an image from elsewhere? | no: the cockpit's own and data only | `droost-cockpit/src/Http/PageHeaders.php::"img-src 'self' data:"` |
| is a Markdown table styled? | yes, inside `.prose` | `droost-cockpit/public/cockpit.css::.prose table { display: block;` |
| are there colours for both themes? | each of the design system's colours is a variable with a light and a dark value | `droost-cockpit/public/cockpit.css::--ck-primary: light-dark(#0550e6, #90aeef);` |
| does the cockpit draw a chart anywhere? | no | `none: chart__` |
| does the cockpit's own code read a fenced block's kind? | no: nothing names the parser's node for one | `none: Node\Block\FencedCode` |
| is there a page tool already? | none | `none: page_write` |
| is there a lever for pages? | none | `none: COCKPIT_PAGES` |
| is an address under /pages taken? | no route's name begins so | `none: cockpit_pages` |
| how is research turned off? | a lever in the environment, bound to a constructor | `droost-cockpit/config/services.yaml::bool $researchOn: '%env(bool:COCKPIT_RESEARCH)%'` |
| how do its tools go when it is off? | the provider yields none | `droost-cockpit/src/Mcp/ResearchTools.php::if (!$c->research->on()) {` |
| where is its link? | the cockpit's bar at 45, before To-do at 50 | `droost-cockpit/src/Web/CoreNav.php::new NavItem('Research', 'cockpit_research', [], 'research', '', 45, NULL, 'cockpit_research')` |
| how is an icon added? | a shape by name in one template | `droost-cockpit/templates/_icons.html.twig::'research': '<path d="M10 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v2.5"/>` |
| how does a test turn a lever? | it sets the variable and asks a new kernel | `droost-cockpit/tests/ResearchTest.php::$_SERVER['COCKPIT_RESEARCH'] = $_ENV['COCKPIT_RESEARCH'] = '0';` |
| how did research get its table? | a migration generated from the entities | `droost-cockpit/migrations/Version20261218024428.php::CREATE TABLE research` |
| which tests count what the cockpit has? | the tools, the bar's names, the pages that answer, what a seat may not remove | `droost-cockpit/tests/KernelTest.php::The cockpit's 53, and the one the stand-in extension adds.` |
| what does the extension guide say of a page today? | that a page of its own is a controller with a route | `docs/extending.md::**A page of its own** is a controller with a` |
| what does the README say of research's tools? | a row of the tools table and a paragraph under it | `README.md::research_rewrite` |
| where are such decisions written? | a dated entry in the design document | `docs/design.md::**Research beside the Scratchpad, in parts that are always there**` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | When a seat calls `page_write` with a title and content, the page is a row at revision 1 by that seat, the answer has its id, its revision and its address (`path`, `/pages/<id>`), and the next request for that address by a person in its project shows the title and the content drawn: a heading as a heading, a Markdown table as a table. Nothing is rebuilt or restarted in between | `droost-cockpit/tests/WrittenPageTest.php::testToolWritesPageAndTheNextRequestShowsIt` |
| AC-2 | `/pages` lists the pages of the projects the person signed in is in and of every project, the newest written first, each with its title as a link to its address, its project, who wrote it and its revision; with none it says there is none yet | `droost-cockpit/tests/WrittenPageTest.php::testListHasEachPageWithItsAddress` |
| AC-3 | A page with no title, with no content, with a title or content longer than it may be (120 and 500,000 characters), or with words that are not valid UTF-8 is refused, says which and why, and nothing is saved | `droost-cockpit/tests/WrittenPageTest.php::testEmptyTooLongOrNotUtf8IsRefused` |
| AC-4 | `page_rewrite` names the revision that was read. At that revision it changes the title, the content or both, leaves what it does not name as it was and counts the revision one up; when another seat rewrote the page since, it is refused with the revision the page is at and who last wrote it; one that names neither a title nor content is refused; a refusal saves nothing | `droost-cockpit/tests/WrittenPageTest.php::testRewriteNamesTheRevisionReadAndStaleOneIsRefused` |
| AC-5 | Every earlier version is kept: after a rewrite, `page_get` with the earlier `revision` answers the title and the content the page had then, `page_get` with none answers the current one and lists every version with who wrote it and when, and `/pages/<id>/versions/<n>` shows the earlier version, says it is an earlier one and links to the current. A version the page never had is answered as one that is not there | `droost-cockpit/tests/WrittenPageTest.php::testEveryEarlierVersionIsKeptAndRead` |
| AC-6 | Content that holds HTML (a `<script>` element, a tag with an `on…=` attribute, any other tag, a comment), an image, or a link whose address has a scheme other than `http`, `https` or `mailto` (a `javascript:` link is one) is refused by `page_write` and by `page_rewrite`. The refusal names what was found, says that a page which needs more than text, tables and charts is an extension, and names `docs/extending.md`; nothing is saved. The same characters inside a code span or a fenced block of code are text: that page is kept and shows them as text | `droost-cockpit/tests/WrittenPageTest.php::testContentThatAsksForMoreIsRefusedAndSaysExtensionIsTheWay` |
| AC-7 | A row that holds such content all the same, put in the database past the rules, is drawn with nothing live: inside the page's content there is no `script` element, no element with an `on…` attribute, no image and no link to a `javascript:` address, and the page is sent with the cockpit's content security policy | `droost-cockpit/tests/WrittenPageTest.php::testRowThatHoldsMarkupAllTheSameDrawsNothingLive` |
| AC-8 | A fenced block marked `chart` that holds a chart's figures as JSON (a `type` of `bar` or `line`, a `title`, `labels`, and `series`, each a `name` and one number for each label) is drawn where it stands as a figure with the chart's title: a drawing the cockpit makes as SVG, with no script, and under it a table of the same figures, a row for each label and a column for each series, so that a reader who cannot see the drawing has every figure | `droost-cockpit/tests/WrittenPageTest.php::testChartIsDrawnFromItsFiguresWithTheFiguresAsTable` |
| AC-9 | The drawing names no colour of its own: each series is drawn in a class, `chart__s1` to `chart__s6`, whose colour `cockpit.css` takes from one of the design system's variables, each of which has a value for the light theme and one for the dark | `droost-cockpit/tests/WrittenPageTest.php::testDrawingNamesNoColourAndItsClassesTakeTheDesignSystems` |
| AC-10 | A chart that cannot be drawn is refused by `page_write` and by `page_rewrite`, and the refusal says which chart of the page it is and why: figures that are not JSON, a `type` that is neither `bar` nor `line` (the refusal says another kind of chart is an extension), no title, no label or more than 60, no series or more than 6, a series whose numbers are not one for each label, a figure that is not a number, and more than 20 charts on one page. Nothing is saved | `droost-cockpit/tests/WrittenPageTest.php::testChartThatCannotBeDrawnIsRefused` |
| AC-11 | A page of a project is read, rewritten and removed only by those who may use that project, and one of no project by everyone. Another project's page, a removed page and a removed project's page are each answered as one that is not there, at an address of the cockpit and through a tool, and nothing is changed | `droost-cockpit/tests/WrittenPageTest.php::testPageIsReachedByItsProjectAndNoOther` |
| AC-12 | Every seat has `page_list`, `page_get`, `page_write` and `page_rewrite`; the first two say they only read, and `page_list` answers no content. `page_write` needs a title and content, `page_rewrite` an id and a revision, `page_get` an id. A tool that is refused says what the rule says | `droost-cockpit/tests/WrittenPageTest.php::testEachSeatListsReadsWritesAndRewrites`, `droost-cockpit/tests/WrittenPageTest.php::testToolsRefuseAsTheRulesDoAndNoToolRemoves` |
| AC-13 | No tool removes a page. A person removes one from a page that asks once more; a seat is refused; the row and its versions are kept, the page leaves the list, its addresses and every tool's answer, and the Removed log has a line of kind `page` | `droost-cockpit/tests/WrittenPageTest.php::testPersonRemovesPageAndSeatIsRefused`, `droost-cockpit/tests/WrittenPageTest.php::testToolsRefuseAsTheRulesDoAndNoToolRemoves` |
| AC-14 | With `COCKPIT_PAGES=0`, every address under `/pages` answers "not found", the bar has no Pages link, no seat is listed a `page_` tool, and a call to one is answered as a call to a tool that is not there. The rows are as they were, and with it on again the pages are read | `droost-cockpit/tests/WrittenPageTest.php::testTurnedOffThereIsNoAddressLinkOrToolAndRowsAreKept` |
| AC-15 | Pages is a link in the cockpit's bar, after Research and before To-do, with an icon no other entry has, and it is the link marked as current at each of its addresses | `droost-cockpit/tests/WrittenPageTest.php::testPagesIsInTheBarAndMarkedAtItsAddresses` |
| AC-16 | The form that removes a page is refused without its token, and every address under `/pages` sends someone not signed in to the sign-in page | `droost-cockpit/tests/WrittenPageTest.php::testRemoveFormNeedsItsTokenAndAddressesNeedPerson` |

## Test plan

`droost-cockpit/tests/WrittenPageTest.php`, new, over the real database,
as `ResearchTest.php` is:

- the rules: a written page is a row at revision 1 with a version beside
  it (AC-1); what is empty, too long or not UTF-8 is refused (AC-3); a
  rewrite changes what it names, counts the revision and keeps a version,
  and a stale or an empty one is refused with the rows as they were
  (AC-4, AC-5); reach by project, by nobody of a removed project (AC-11);
  a person removes one, a seat is refused, the versions stay and the
  Removed log has its line (AC-13);
- what a page may hold: each kind of HTML, an image and each unsafe link
  refused in words that name it and the extension guide, the same inside
  code kept (AC-6); a row written with SQL holding all of them, and its
  page's content read for anything live, and the policy header (AC-7);
- charts: a bar and a line chart drawn, the figure, the SVG with no
  script and no colour of its own, the table's rows and columns against
  the figures given (AC-8); the stylesheet's six classes and the
  variables they name, each read for its light and dark values (AC-9);
  each chart that cannot be drawn refused, with its number (AC-10);
- the pages: the list and its empty state (AC-2); one page (AC-1); an
  earlier version's address and a version that is not there (AC-5);
  tokens and sign-in (AC-16); the bar's link and the current mark
  (AC-15);
- the tools: the four names for both seats, what each needs, the refusals
  in the rules' words, and no tool that removes (AC-12, AC-13);
- the switch: with `COCKPIT_PAGES` set to 0 and a new kernel, the
  addresses, the bar and the tools; the rows counted before and after; on
  again, the page is read (AC-14).

The tests that count what the cockpit has are brought up to date:
`KernelTest.php` (the tools), `McpTest.php` (the tools that read),
`NavTest.php`, `PagesTest.php`, `ResearchTest.php`, `TodoTest.php` and
`VaultTest.php` (the bar's names), `ReachTest.php` with `Support/Demo.php`
(a second project's page is not found by its number), `RemovingTest.php`
(a seat removes nothing).

By hand in a browser: how a bar and a line chart look in the light and
the dark theme, and the icon in the bar beside its neighbours.

## Documentation

- `README.md`: a Pages row in "The pages"; a Pages row in the tools table
  and a paragraph on what a page holds, what is refused and how a chart is
  written; the `COCKPIT_PAGES` lever; the count of tools; what an agent's
  seat may write and what a person removes; the lines in "What is not
  built" that name what a page does not do
- `docs/design.md`: a dated decision: why a page is content and not code,
  what it may hold and the three layers that keep script out, why a chart
  is figures the server draws, why every version is kept, and what was
  turned down
- `docs/extending.md`: when a page is content written through a tool and
  when it is an extension; the `Pages` service's row; the `pages` icon
  among the names; a page among what a person removes

## Realized

**Why this way.** A page had to be something a seat makes with one call
and a person can trust on the cockpit's own origin, so it was built as
content the cockpit draws and never as code a seat supplies. That decided
the rest. The content is Markdown, because a seat already writes it and
the cockpit already draws it safely; a chart is figures and not a drawing,
because a drawing from an agent is markup; and what a page may not hold is
refused when it is written, by reading the parser's own nodes, because
the ticket asks for a refusal that points at an extension, which escaping
at draw time cannot give. The escaping and the content security policy
are still there underneath, so a row that reaches the table some other way
draws nothing live. Everything else is research's shape (TICKET-72), kept
word for word where it applies, with one addition the ticket asked for:
every version is a row that is never rewritten.

Chosen where the ticket was open: Markdown with `chart` blocks and not
typed blocks; two kinds of chart, `bar` and `line`; all HTML refused and
not a list of tags; images refused; whole versions and not differences;
no form for a person to write or edit; no current page; a lever in the
environment, `COCKPIT_PAGES`; the names Pages, `/pages` and `page_`. The
design document has each with what was turned down.

**What was built.**

- `droost-cockpit/src/Entity/Page.php`, `src/Entity/PageVersion.php` and
  `migrations/Version20261218032531.php`: the tables `pages` and
  `page_versions`, with their keys to `projects` and to `pages`. The
  migration adds those two tables and changes no other; no version number
  changes with it.
- `droost-cockpit/src/Domain/Pages.php`: `write`, `rewrite`, `remove`,
  `get` (as it stands, or at a revision), `entity`, `version`, `versions`,
  `latest`, and `on()`. `Cockpit::$pages` holds it.
- `droost-cockpit/src/Domain/PageContent.php`: `check()`, which refuses
  HTML, an image, an unsafe link and a chart that cannot be drawn, and
  `html()`, which draws content; the Twig filter `page_content` is its
  `html()`.
- `droost-cockpit/src/Domain/Chart.php`: `read()`, which checks a chart's
  figures, and `html()`, `svg()` and `table()`, which draw them.
  `public/cockpit.css` has the chart's classes: `chart__s1` to
  `chart__s6` take `--ck-primary`, `--ck-ok`, `--ck-warn`, `--ck-danger`,
  `--ck-review` and `--ck-neutral`.
- `droost-cockpit/src/Controller/PageController.php` and
  `templates/page/`: `/pages` (the list), `/pages/<id>`,
  `/pages/<id>/versions/<n>` and `/pages/<id>/remove`; each answers "not
  found" when Pages are off.
- `droost-cockpit/src/Mcp/PageTools.php`: `page_list`, `page_get`,
  `page_write`, `page_rewrite`; none when Pages are off.
- `droost-cockpit/src/Web/CoreNav.php`: the Pages link at 47, between
  Research and To-do, when Pages are on; `templates/_icons.html.twig` has
  the `pages` icon, a sheet with three bars.
- `droost-cockpit/src/Entity/Removal.php`: the kind `page`.
- `droost-cockpit/config/services.yaml` and `.env`: `COCKPIT_PAGES`, 1
  unless it is set.
- `droost-cockpit/tests/WrittenPageTest.php`, new, seventeen tests; the
  tests that count the tools (57 of the cockpit's own, where there were
  53), the bar's names, the pages that answer, the tools that read,
  another project's reach and what a seat may not remove were brought up
  to date, and the demo (`tests/Support/Demo.php`) has a page in each
  project, the first with a chart and an earlier version.
- `README.md`, `docs/design.md`, `docs/extending.md`.

What each tool refuses. `page_list`: a project the seat is not in.
`page_get`: an id that is not reached (another project's, a removed one,
none at all) and a revision the page never had. `page_write`: a missing
or empty title or content, one too long (120 and 500,000 characters) or
not valid UTF-8, a project the seat is not in, and content a page may not
hold: HTML of any kind, an image, a link whose address has a scheme other
than `http`, `https` or `mailto`, more than 20 charts, and a chart that
cannot be drawn (not JSON, a `type` other than `bar` and `line`, no
title, no label or more than 60, no series or more than 6, a series whose
numbers are not one for each label, a figure that is not a number,
anything else in it). `page_rewrite`: a missing id or revision, a
revision the page is no longer at, neither a title nor content, and what
`page_write` refuses. There is no tool that removes.

**How to check it.** `ddev exec 'cd droost-cockpit && vendor/bin/phpunit
--filter WrittenPageTest'`. In a browser, after `php bin/console
doctrine:migrations:migrate -n`: a seat calls `page_write` with a title
and content that holds a table and a `chart` block; the Pages link after
Research; the page at `/pages/<id>` with the drawing and its figures
under it; `page_rewrite`, then the Versions list and the earlier version's
address; Remove, which asks once more; then `COCKPIT_PAGES=0` in
`droost-cockpit/.env.local`, and the link is gone and `/pages` is not
found. It was not looked at in a browser in this run: the development
cockpit's database was left as it was, behind by this migration and the two
before it, and the tests ask for every address and read what it
holds. How a bar and a line chart look in the light and the dark theme,
and the new icon beside its neighbours, are for a person to see.
