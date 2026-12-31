# TICKET-83: A page holds components: a named block in its Markdown is drawn by PHP behind it, from a folder of its own

## Summary

A page's Markdown names a component and gives it attributes, and when the
page is read the component's PHP draws what stands there. The owner called
it code behind on 2026-12-30, after ASP.NET, with Drupal's single directory
components as the model. The cockpit is Symfony with Twig, so it is that
shape and not Drupal's SDC: a component is one folder that holds its PHP
class (the code behind), its Twig template and its stylesheet. The cockpit
ships three, and an extension adds its own by adding such a folder.

**How a page names one.** A fenced block whose first line is the word
`component` and then the component's name, with the attributes as a JSON
object inside the block. The owner's first thought was a tag, and he said a
fenced block is fine "if we needed and it made sense". It is needed, for
two reasons the code shows. A page refuses HTML of any kind when it is
saved, and a tag is HTML to the parser. And the editor, in its WYSIWYG
mode, hands a tag it does not know to the browser's parser and keeps only
what is inside it, so the tag and its attributes are gone at the next save;
a fenced block's first line is kept whole, there and back. A fenced block
is also what a chart is today, so no page that is written changes: a block
marked `chart` alone stays, and is the chart component.

**The code is in files, never in a page.** A page holds a name and
attributes. A chart may name a source in place of its figures: a named
function in PHP, the cockpit's or an extension's, that reads the figures
when the page is read. A name is looked up among the sources there are and
nothing else is done with it, so SQL or PHP written in a page is words.

**Who is reading.** A component and a source are handed who is reading and
draw only what that reader may see. Where the reader may not see it, the
place holds one line that says there is nothing to show, the same line as
for a thing that is not there.

The three the cockpit ships: `chart` (as today, and from a source),
`ticket` (one ticket: its key, title and state) and `tickets` (a project's
tickets in one state). One source: `tickets-by-state`. A new tool,
`page_components`, tells a seat which components and sources there are and
what each takes.

Left out, on purpose:

- A component that takes input (a filter, a button, a form): this version
  draws only.
- A code-behind file that belongs to one page: components are shared, and a
  page that needs code of its own is an extension's page, as today.
- A component inside a sentence or a table cell: it is a block.
- The editor's preview drawing a component: it shows the block as code, as
  it shows a chart today, and the page draws it once it is saved.
- A component in a ticket, a comment, a spec or a knowledge entry: pages
  only.
- Keeping what a component drew: it is drawn at every read, and an earlier
  version of a page is drawn with what is so now.
- A person as a component, and a component for one project only
  (TICKET-87 is an extension for one project).

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| how does a page draw a chart today? | a fenced block whose first word is `chart`, drawn by a renderer on the parser | `droost-cockpit/src/Domain/PageContent.php::How a fenced block says it is a chart` |
| is a tag refused when a page is saved? | yes: any HTML node the parser finds | `droost-cockpit/src/Domain/PageContent.php::if ($node instanceof HtmlBlock` |
| what is inside a fenced block to the rule? | text, and it is kept | `droost-cockpit/src/Domain/PageContent.php::What stands inside code is text, and is not refused` |
| does the editor keep a fenced block's whole first line when it goes to WYSIWYG? | yes: the block's language is its whole info line | `droost-cockpit/public/toastui-editor/toastui-editor-all.min.js::codeBlock:function(e,t,n){var r=e.schema.nodes.codeBlock,i=t,s=i.info` |
| and when it writes Markdown again? | the fence and then that language, whole | `droost-cockpit/public/toastui-editor/toastui-editor-all.min.js::var t=e.node,n=t.attrs,r=t.textContent;return{delim:[` |
| what does the editor do with a block tag it does not know? | hands it to the browser's parser, which keeps what is inside and not the tag | `droost-cockpit/public/toastui-editor/toastui-editor-all.min.js::r.innerHTML=c,Um(r),e.convertByDOMParser(r)` |
| and with such a tag inside a line? | nothing is made of it unless it is one of the few it knows | `droost-cockpit/public/toastui-editor/toastui-editor-all.min.js::var u=$m[s];u&&u(e,t,o)` |
| can a person reach the WYSIWYG mode? | yes: the editor opens as Markdown and its mode switch is not hidden | `droost-cockpit/public/page-editor.js::initialEditType: 'markdown'` |
| does the editor's preview draw a chart? | no: it shows the block of figures | `README.md::as the block of figures it is: the page draws it once it is saved` |
| is what draws a page told who is reading? | no: the filter is handed the content alone | `droost-cockpit/src/Twig/CockpitExtension.php::new TwigFilter('page_content'` |
| where is the person signed in? | the workbench | `droost-cockpit/src/Web/Workbench.php::The person signed in, or NULL when nobody is` |
| how does an actor say whether it may use a project? | `mayUse()` | `droost-cockpit/src/Domain/ActorInterface.php::public function mayUse(int $projectId): bool` |
| does reading one ticket ask who reads? | no: it takes a project and a key | `droost-cockpit/src/Domain/Tickets.php::public function find(int $projectId, string $key): ?array` |
| is there a count of a project's tickets by state? | yes | `droost-cockpit/src/Domain/Projects.php::How many tickets a project has in each state` |
| how does an extension's class become a socket's? | an interface with a tag, found by autoconfiguration | `droost-cockpit/src/Extension/DashboardPanelInterface.php::AutoconfigureTag('cockpit.dashboard_panel')` |
| is every class in `extensions/` a service? | yes | `droost-cockpit/config/services.yaml::CockpitExtension\` |
| is there a socket for a component of a page? | no | `none: cockpit.page_component` |
| is there a tool that lists components? | no | `none: page_components` |
| can a class in `extensions/` bring a Twig template today? | no: the documents say a bundle does, and Twig is given no path there | `docs/extending.md::brings its own templates, routes and entities` |
| where are the chart's styles? | in the cockpit's one stylesheet | `droost-cockpit/public/cockpit.css::A chart of a page a seat wrote` |
| does the pages' policy allow a stylesheet of the cockpit's own? | yes | `droost-cockpit/src/Http/PageHeaders.php::style-src 'self'` |
| what does the Extensions page list? | six kinds of socket, each class marked when it is not the cockpit's | `droost-cockpit/src/Controller/ExtensionController.php::'Dashboard panels' => self::classes($this->panels)` |
| what does `page_get` answer? | the page's content, as Markdown | `droost-cockpit/src/Mcp/PageTools.php::One page, whole: its kind, its title, its summary and source, its content` |
| what was decided of code in a page? | a page is content and never code; a template a seat writes was turned down | `docs/design.md::A page is content a seat writes, and never code` |
| what do the documents send a page with live data to? | an extension | `docs/extending.md::drawn from what the cockpit holds at the moment it is opened` |
| is this named as not built? | yes | `README.md::Components in a page.` |
| how many tools does the README count? | 52 | `README.md::52 tools` |
| what do the tests promise of a chart? | its figure, drawing and table of figures | `droost-cockpit/tests/WrittenPageTest.php::testChartIsDrawnFromItsFiguresWithTheFiguresAsTable` |
| how is an extension stood in for in a test? | classes under `tests/Extension/`, wired in the test environment | `droost-cockpit/tests/Extension/NotePanel.php` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | A page's content may hold a fenced block whose first line is `component` and then the name of a component, with the component's attributes as a JSON object inside the block; a block with nothing inside it gives no attributes. When the page is read on the Pages page, the component is drawn in the block's place, and the words before and after it are drawn as before. | `droost-cockpit/tests/PageComponentsTest.php::testNamedBlockIsDrawnInItsPlaceAndTheWordsAroundItAsBefore` |
| AC-2 | A save, from the form or from a tool, of a page that names a component there is none of is refused and saves nothing. The refusal says which block of the page it is and the name it gave, and lists the names of the components there are, an extension's among them. | `droost-cockpit/tests/PageComponentsTest.php::testComponentThereIsNoneOfIsRefusedAndTheRefusalNamesThoseThereAre` |
| AC-3 | A save is refused, and saves nothing, when a component's block does not hold a JSON object, when it holds an attribute the component does not take or lacks one it needs, and when the page holds more than 20 components, charts among them. The refusal says which block it is, names the component, and says what the component takes. | `droost-cockpit/tests/PageComponentsTest.php::testBlockIsHeldToWhatItsComponentTakesAndPageToTwentyComponents`, `droost-cockpit/tests/WrittenPageTest.php::testChartThatCannotBeDrawnIsRefused` |
| AC-4 | A fenced block marked `chart` alone, as pages hold today, is saved and drawn as it was: the figure, the drawing and the table of figures. A block marked `component chart` with the same figures is drawn the same. | `droost-cockpit/tests/WrittenPageTest.php::testChartIsDrawnFromItsFiguresWithTheFiguresAsTable`, `droost-cockpit/tests/WrittenPageTest.php::testBlockMarkedComponentChartIsDrawnAsOneMarkedChartAlone` |
| AC-5 | A chart that names a `source` in place of `labels` and `series` is drawn from what the source answers when the page is read. With the source `tickets-by-state` and a project, the chart shows how many tickets that project has in each state; after a ticket of the project moves, the same page, not rewritten, shows the new counts when it is read again. | `droost-cockpit/tests/PageComponentsTest.php::testChartIsDrawnFromItsSourceEachTimeThePageIsRead` |
| AC-6 | A save of a chart that names a source there is none of is refused, and the refusal lists the sources there are. A chart that gives a `source` and also `labels` or `series` is refused. A `source` whose value is SQL or PHP is refused as a source there is none of, and no query made of those words is run. | `droost-cockpit/tests/PageComponentsTest.php::testSourceThereIsNoneOfIsRefusedAndWordsOfSqlOrPhpAreNeverRun` |
| AC-7 | The component `ticket`, given a project and a ticket's key, draws the ticket's key, title and state, with a link to the ticket, for a reader who may use that project. The same page read by a person who is not in that project holds in that place one line that says there is nothing to show, and neither the ticket's title nor its state. That line is the same when the project has no such ticket. | `droost-cockpit/tests/PageComponentsTest.php::testTicketIsDrawnForReaderOfItsProjectAndNothingForAnother` |
| AC-8 | The component `tickets`, given a project and a state, draws that project's tickets in that state, each with its key and title, the first 50 and a line that says how many more there are. A state that is not one of the ticket states is refused when the page is saved, and the refusal names the states. A reader who is not in the project is shown the line that says there is nothing to show, and so is the reader of a chart whose source is `tickets-by-state` for that project. | `droost-cockpit/tests/PageComponentsTest.php::testTicketsOfOneStateAreListedTheFirstFiftyAndHowManyMore` |
| AC-9 | A class in the extensions folder that implements the component interface, in a folder that also holds its template and its stylesheet, is a component with no list to add it to: a page that names it is saved, and is drawn from that template with the attributes the page gave and with who is reading. A word of an attribute that holds markup is drawn as text. | `droost-cockpit/tests/ExtensionTest.php::testFolderWithClassTemplateAndStylesheetIsComponentOfPage` |
| AC-10 | The Extensions page lists the components of a page, each with its name and its class, and marks those that are not the cockpit's own. An extension's component with the name of one of the cockpit's own is not used: a page that names it is drawn by the cockpit's, and the Extensions page says the other is not used. | `droost-cockpit/tests/ExtensionTest.php::testExtensionsPageListsComponentsAndCockpitsOwnKeepsItsName` |
| AC-11 | The page that shows a page, at its current and at an earlier revision, links one stylesheet served by the cockpit that holds the styles of every component, an extension's included. The chart's styles are in the chart's folder, and a chart is drawn in the same colours as before. | `droost-cockpit/tests/PageComponentsTest.php::testPageLinksOneStylesheetThatHoldsEveryComponentsStyles`, `droost-cockpit/tests/WrittenPageTest.php::testDrawingNamesNoColourAndItsClassesTakeTheDesignSystems` |
| AC-12 | The tool `page_components` only reads. It lists every component with its name, what it draws, the attributes it takes, an example block and whether it is the cockpit's own, and every source with its name and what it takes. With `COCKPIT_PAGES=0` it is not listed, and a call to it is answered as a call to a tool there is none of. `page_get` answers a page's content as it was written, its component blocks not drawn. | `droost-cockpit/tests/PageComponentsTest.php::testToolListsComponentsAndSourcesAndPageGetAnswersTheBlockAsWritten` |
| AC-13 | A page whose row names a component that is no longer there is drawn with that block shown as the code it is. A component that fails while it draws leaves in its place one line that says it could not be drawn; the rest of the page is drawn, and the failure is written to the cockpit's log. | `droost-cockpit/tests/PageComponentsTest.php::testComponentThatIsGoneIsShownAsCodeAndOneThatFailsLeavesOneLine` |
| AC-14 | A component block in a ticket's body, a comment, a spec or a knowledge entry is shown as code and is not drawn. | `droost-cockpit/tests/PageComponentsTest.php::testBlockInTicketCommentSpecOrKnowledgeEntryIsShownAsCode` |
| AC-15 | A person opens a page that holds a component block in the editor, switches the editor to its WYSIWYG mode and back to Markdown, and saves: the saved content holds the block with the same first line and the same attributes, and the page draws the component as before. | manual — the editor runs only in a browser, and the development cockpit does not serve this worktree. Done by hand in Chromium: the editor's two files as they are here (`toastui-editor-all.min.js`, `page-editor.js`), on a stand-in form with a `component ticket`, a `component chart` from a source and a `chart` block; the WYSIWYG tab, then the Markdown tab, then Save: the box held the same text, character for character. That such a box is saved with the same first line and attributes and is drawn is `droost-cockpit/tests/PageComponentsTest.php::testFormShowsBlockInItsBoxAndSavesItWithTheSameFirstLineAndAttributes`. The same clicks on the cockpit's own Edit page, and the read as a person outside the project, are left for after the merge (Realized says so). |

## Test plan

- A new `droost-cockpit/tests/PageComponentsTest.php` (the rules, the
  drawing and the tool, over the test database): the block and where it is
  drawn (AC-1); the refusals from the form and from `page_write` (AC-2,
  AC-3, AC-6); a chart from `tickets-by-state` before and after a ticket
  moves (AC-5); `ticket` and `tickets` read by a person in the project and
  by one who is not, on a page about every project (AC-7, AC-8); the
  stylesheet's address and what it holds (AC-11); `page_components`, with
  the switch on and off, and `page_get` (AC-12); a row that names a
  component that is gone, and a component that throws (AC-13); a block in a
  ticket's body and in a comment (AC-14).
- `droost-cockpit/tests/WrittenPageTest.php`: the chart's cases stay as
  they are and pass (AC-4), with one more for `component chart`; the case
  of too many charts is brought to the 20 components (AC-3).
- `droost-cockpit/tests/Extension/`: a stand-in component in a folder of
  its own, with a template and a stylesheet, and one that takes the name
  `chart`. `droost-cockpit/tests/ExtensionTest.php`: the stand-in is found,
  drawn with the reader, escaped, and listed; the one named `chart` is not
  used (AC-9, AC-10).
- `droost-cockpit/tests/McpTest.php` and whatever else counts the tools:
  52 becomes 53.
- By hand in the browser, on the development cockpit (AC-15): write a page
  with a `ticket` block and a chart from a source in the editor, switch to
  WYSIWYG and back, save, and read the page; then the same page signed in
  as a person who is not in the project. The plan read the editor's code
  for this and did not run it, so this check is the proof.

## Documentation

- `README.md`: the Pages row of "The pages"; the drawing's count of tools
  (52 to 53) and the row of the Pages tools; the paragraphs on what a
  page's content is (the component block, the three components, the source,
  the limit of 20, what a reader who may not see it is shown, the
  refusals); the row of Extensions; and "What is not built" (components in
  a page are built; what this version leaves out takes that line's place,
  and the line on the editor's preview names components too).
- `docs/design.md`: a decision of 2026-12-30, code behind a page: why a
  fenced block and not a tag, why the code is in files and a page holds
  only names, why a component is handed the reader and what is shown in its
  place, why components are shared and draw only, why the chart moved onto
  the socket, and what this changes in "A page is content a seat writes,
  and never code".
- `docs/extending.md`: a new part on writing a component (the folder, the
  class, the template, the stylesheet, the reader, the refusals) and a
  source; the table of what is content and what is an extension; the row of
  `Pages` among the services.
- `droost-cockpit/extensions/README.md`: components of a page among what a
  class in the folder can add.

## Realized

### Why it was built this way

- **The owner's answers.** Every recommendation of the plan was accepted:
  a fenced block `component <name>` with JSON attributes, components that
  are shared and draw only, `chart`, `ticket` and `tickets`, the source
  `tickets-by-state`, the tool `page_components`, the cockpit's component
  keeping a name an extension's also takes, 20 a page, and the one line
  for nothing to show. No person component in this version.
- **Where the template and the stylesheet are found.** A component's
  folder is wherever its class is. The template is `<name>.html.twig`
  beside the class, and Twig is given no path for it: a loader
  (`Twig\ComponentLoader`) answers `@page_component/<name>.html.twig` by
  asking the list of components where that one lives. The stylesheet is
  `<name>.css` beside it, served with every other component's at
  `/pages/components.css`, whose address ends in a mark made of the
  sheet's content, so a changed stylesheet is asked for again.
- **What a component is asked.** `check()` when a page is saved, with the
  block's attributes and nothing of who saves: it refuses what the block
  says and never what is so, so a refusal tells a writer nothing of a
  project they are not in. A `ticket` block for a project or a ticket
  that is not there is therefore saved, and draws the line that says
  there is nothing to show. `view()` when the page is read, with the
  reader; `NULL` is that line.
- **Saving a page no longer draws it.** `PageContent::check()` read the
  content by converting it, which also drew it. With components that
  would have run every component at each save, with no reader, and
  written a failing component's failure to the log at the save. It now
  parses and does not draw. The test of a failing component found this:
  the log had two lines for one read.
- **How a refusal names a block.** A refused chart is said as it always
  was, "chart N of the page cannot be drawn: …", N being its number among
  the page's charts: the chart's tests stay as they were. Any other
  component is "component block N of the page, "name", cannot be drawn: …
  It takes …", N being its number among the page's component blocks,
  charts counted. The limit's refusal is now "component block 21 of the
  page is one too many: a page has at most 20 components, charts among
  them."
- **One thing a chart's refusal still says that is no longer the whole
  of it.** A chart with an attribute it does not take, and no `source`,
  is told that "type", "title", "labels", "series" and "unit" are all. A
  chart now takes "source" too. The words were left as the chart's tests
  hold them; `page_components` and the README say what a chart takes.
- **The version was not raised.** Other tickets land beside this one, and
  `versions_agree` asked for nothing.

### What was built, and where

- `droost-cockpit/src/Extension/PageComponentInterface.php` and
  `PageSourceInterface.php`: the two sockets (`cockpit.page_component`,
  `cockpit.page_source`). `Extension/Given.php`: how a component reads
  and refuses an attribute.
- `droost-cockpit/src/Domain/PageComponents.php`: the list. Which
  component a name is, which are not used, drawing one for a reader (the
  line for nothing to show, the line for a failure and the log), the one
  stylesheet, and what `page_components` answers.
- `droost-cockpit/src/Component/`: `Chart/` (`ChartComponent.php`,
  `chart.html.twig`, `chart.css`, the styles moved from `cockpit.css` as
  they were), `Ticket/`, `Tickets/`, and `Source/TicketsByState.php`.
- `droost-cockpit/src/Twig/ComponentLoader.php`: finds a component's
  template in its folder.
- `Domain/PageContent.php`: the block's grammar, the refusals, the limit
  of 20, and `html($content, $reader)`. `Domain/Chart.php`: `of()`, a
  chart from figures already read. `Domain/Pages.php`: `$components`.
- `Twig/CockpitExtension.php`: `page_content` gives the person signed in
  as the reader; `cockpit_component_styles()`.
  `Controller/PageController.php`: `/pages/components.css`.
  `templates/page/show.html.twig` links it; `templates/page/form.html.twig`
  says how a component is written.
- `Mcp/PageTools.php`: `page_components`, and what `content` may hold.
- `Controller/ExtensionController.php` and
  `templates/extension/index.html.twig`: "Components of a page" (name,
  class, the cockpit's or an extension's, not used) and "Sources of a
  chart".
- `config/services.yaml`: in the test environment only, the list of
  components writes to the log a test can read.
- Tests: `tests/PageComponentsTest.php` (new), `tests/ExtensionTest.php`,
  `tests/WrittenPageTest.php`, `tests/ReachTest.php` (the stylesheet's
  address), the tool counts in `KernelTest`, `JiraTest`, `McpTest`
  (52 to 53), and three stand-in components under `tests/Extension/`
  (`Stamp/`, `OtherChart/`, `Broken/`).
- Documents: `README.md`, `docs/design.md` (the decision of 2026-12-30),
  `docs/extending.md` (a component of a page, a source of a chart),
  `droost-cockpit/extensions/README.md`.

### How to check it

- The tests: `ddev exec --dir <this checkout>/droost-cockpit vendor/bin/phpunit
  tests/PageComponentsTest.php tests/ExtensionTest.php tests/WrittenPageTest.php`.
- By hand, on the development cockpit once this is merged (it does not
  serve a worktree, so none of the following was done there in this run):
  1. Pages, New. In the editor write some words, a block
     `` ```component ticket `` holding `{"project": "<a project>", "key":
     "<one of its tickets>"}`, and a block `` ```component chart `` holding
     `{"type": "bar", "title": "By state", "source": "tickets-by-state",
     "project": "<the project>"}`.
  2. Switch the editor to WYSIWYG and back to Markdown, and save. The
     saved page draws the ticket and the chart (AC-15).
  3. Read the same page signed in as a person who is not in that project:
     each of the two places holds "There is nothing to show here."
     (AC-7, AC-8).
  4. Extensions: the card "Components of a page" lists `chart`, `ticket`
     and `tickets`, each the cockpit's.
  5. The chart on any page written before has the colours it had, in the
     light and the dark theme (AC-11: the styles were moved, not changed;
     a test holds each class to its variable, and eyes have not looked).
- **What was and was not checked of AC-15 in this run.** Checked, by
  hand, in Chromium: the editor's two files as they are in this checkout
  (`public/toastui-editor/toastui-editor-all.min.js` and
  `public/page-editor.js`, byte for byte) on a stand-in page with the
  form's box, holding a `component ticket` block, a `component chart`
  block from a source and a `chart` block. The WYSIWYG tab, then the
  Markdown tab, then Save: the box held exactly the text it began with,
  each block's first line and attributes included. Checked, by a test:
  the Edit form shows the blocks in its box, and the box posted back is
  saved with the same first lines and attributes and drawn
  (`testFormShowsBlockInItsBoxAndSavesItWithTheSameFirstLineAndAttributes`).
  Not checked: the two together on the cockpit's own Edit page, in a
  browser, with a person's hands; and a block typed or changed while the
  editor is in its WYSIWYG mode, which the criterion does not ask for.
