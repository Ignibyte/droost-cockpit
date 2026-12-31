# TICKET-89: A project's Knowledge page shows the project's wiki pages

## Summary

The owner said on 2026-12-30: "knowledge should pull the projects wiki
pages. it shows nothing".

**Why nothing shows.** The cockpit takes a project's files only when it is
told to: `cockpit project:sync <slug> <dir>`, `cockpit setup --dir`, or a
seat's `PUT /documents`. Nothing on his cockpit has ever told it to. What
was seen on his machine on 2026-12-30, reading only:

- `project_get` for `edg`, `emt`, `lcr` and `shop` on the cockpit at
  `http://localhost:8790` (version 0.5.0) answered `"documents": []` and
  `"facts": {}` for each, and `knowledge_search` for "wiki" among
  documents found nothing. So no file of any project was ever kept: the
  wiki is not sent, and it is not a case of sent and not shown.
- The wikis are there. In the four checkouts under
  `/Users/cpeppers/Projects`: Edge has 28 Markdown files in `docs/wiki/`,
  LCR has 26 in `docs/wiki/`, EMT has 20 in `droost/wiki/`, SHOP has 3 in
  `droost/wiki/`. Each page starts with a block between `---` lines that
  droost writes (`type`, `title`, `description`, `tags`, `timestamp`, and
  the files it was written from with their hashes).
- The cockpit's reading would take them: it reads `droost/wiki`,
  `droost/intake` and `docs` however deep, and `docs/wiki` is inside
  `docs`. His running copy (`local/cockpit/app/src/Cli/ProjectSync.php`)
  holds the same three folders.
- Nothing runs it there. The command is run by the ddev add-on
  (`ddev cockpit project:sync`) and by `cockpit setup --dir`. His cockpit
  runs on the Mac outside ddev and its projects were added without a
  directory. A search of his Control Plane's code (`cplane/`, `bin/`,
  `scripts/`, its documents) for `project:sync` and `/documents` found no
  line, and its hourly timer reads Jira for the cockpit and nothing else.
  The Control Plane does read these wikis, 83 pages, into a store of its
  own (`cplane/lib/wiki.mjs`, from `droost/wiki/` or else `docs/wiki/` of
  the newest release branch), and none of that reaches the cockpit.
- The cockpit does not know the folders. A project's "Where its code is"
  is a GitHub address for `edg` and `lcr` and empty for `emt` and `shop`.

**How the wiki reaches the cockpit.** By the command that exists:
`cockpit project:sync <slug> <dir>`, run on the operator's word, reads the
checkout's files as they are on disk, keeps each, and drops the ones that
are gone. It writes to the cockpit only when someone runs it. Running it
once for each project puts the wiki on the cockpit; to keep it current it
is run again, by hand or by a timer the operator sets. His Control Plane's
hourly timer is the place for that on his machine, and that line is the
Control Plane's to add, in its own repository, on his word: this run
writes nothing there and runs no reading on his cockpit.

**What this run builds**, so that the wiki pages, once read, show as a
wiki and not as a list of paths among ninety other files:

- The cockpit tells a wiki page from another document: a Markdown file
  under `droost/wiki/` or `docs/wiki/`.
- A project's Knowledge page lists its wiki pages on a card of their own,
  each by its title and with when it was read.
- A wiki page opens with its title, its path, when it was read and the
  date droost wrote on it, and its text drawn as Markdown. The block at
  its head is droost's bookkeeping and is not drawn as text.
  `document_read` still gives the file whole.
- The page's search and `knowledge_search` find a wiki page by its words
  and name it by its title. `wiki` is a kind to search by, for the wiki
  alone.
- A page says when it was last read. Today a document's time moves only
  when its text changes, so a page read an hour ago and unchanged for a
  month would say a month.
- The README says how a project's wiki reaches the cockpit. Today the
  command is in no section of it.

Left out, by name:

- **Reading his four checkouts into his cockpit, and the timer's line.**
  The first is the operator's command to run; the second is a ticket of
  the Control Plane's (`CP-n`). Both are written under "Questions for the
  owner".
- **A button, a tool or a timer of the cockpit's own that reads a
  folder.** The cockpit reads a project's folder from its command line
  only. A page or a tool that did would let whoever sets "Where its code
  is" choose a folder of the machine to read.
- **Reading from a branch.** The command reads the files on disk, so the
  wiki shown is that of the branch the checkout is on. The Control Plane's
  own index reads the newest release branch with git. A `--ref` for the
  command is not built here.
- **`project:sync` with no directory, or for every project at once.** It
  would need each project's "Where its code is" to be a folder, and for
  `edg` and `lcr` that field holds the GitHub address.
- **Editing a wiki page on the cockpit.** The project's files are the
  project's; the cockpit shows what it read.
- **The facts** (`project:sync --droost`), which are also empty on his
  cockpit: another matter, not the wiki.
- **The About page's list of documents.** It stays one list, wiki pages
  among the rest.
- **The pages under `docs/` that are no wiki.** They stay under "The
  project's documents", as today.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Which folders does the cockpit read for a project's documents? | `droost/wiki`, `droost/intake` and `docs`, however deep; `docs/wiki` is inside `docs` | `droost-cockpit/src/Cli/ProjectSync.php::private const FOLDERS = ['droost/wiki', 'droost/intake', 'docs'];` |
| Which files at the project's root? | five names, its lever file among them | `droost-cockpit/src/Cli/ProjectSync.php::private const FILES = ['AGENTS.md', 'CLAUDE.md', 'README.md', 'droost/droost.yml', 'droost.yml'];` |
| Which files of a folder are taken? | those ending `md`, `yml`, `yaml`, `txt`; no link; none over 1 MiB | `droost-cockpit/src/Cli/ProjectSync.php::private const EXTENSIONS = ['md', 'yml', 'yaml', 'txt'];` |
| Does the command need the directory named? | yes, it is an argument and there is no other source | `droost-cockpit/src/Command/ProjectSyncCommand.php::#[Argument('Its directory.')]` |
| Who runs the command without a person typing it whole? | the ddev add-on's host command, with the project's mount | `commands/host/cockpit::cockpit project:sync "$project" /project` |
| Who else reads a project's directory? | `cockpit setup`, when `--dir` is given | `droost-cockpit/src/Command/SetupCommand.php::$this->sync->documents($slug, $dir, $to);` |
| Can a seat send documents without the command? | yes, over the work-items API | `droost-cockpit/src/Controller/Api/WorkItemsController.php::#[Route('/documents', methods: ['PUT'])]` |
| Where does the cockpit learn a project's folder? | one field, a path or a URL, which nothing reads to find files | `droost-cockpit/src/Entity/Project.php::Where its code is: a path or a URL.` |
| Does the Knowledge page list a project's documents? | yes, every document on one card, by path | `droost-cockpit/templates/knowledge/index.html.twig::<div class="card__header"><div class="card__title">The project's documents</div></div>` |
| What does that card say when there are none? | that the project has sent none, and the command's name | `droost-cockpit/templates/knowledge/index.html.twig::cockpit project:sync sends its AGENTS.md, droost wiki and lever file.` |
| How is a document drawn? | its whole text as Markdown when it ends `.md`, the block at its head included | `droost-cockpit/templates/knowledge/document.html.twig::{% if document.path ends with '.md' %}` |
| Is what a project wrote trusted as markup? | no: HTML in it is shown as text | `droost-cockpit/src/Twig/CockpitExtension.php::'html_input' => 'escape',` |
| Does a search find documents by their words? | yes, by path and text, within the projects asked for | `droost-cockpit/src/Domain/Knowledge.php::[$match, $order] = self::match($query, ['d.path', 'd.body'], $params);` |
| Which kinds can a search be narrowed to? | the four kinds of entry, `document` and `spec` | `droost-cockpit/src/Mcp/CoreTools.php::'kind' => ['type' => 'string', 'enum' => array_merge(Knowledge::KINDS, ['document', 'spec'])],` |
| Does anything tell a wiki page from another document? | nothing: no code names the older wiki folder or asks whether a document is a wiki page | `none: docs/wiki` `none: isWiki` |
| When does a document's time move? | only when its text changes: the same text returns before the time is set | `droost-cockpit/src/Domain/Knowledge.php::if ($document !== NULL && $document->sha === hash('sha256', $body)) {` |
| How does a tool read one document? | whole, by its path | `droost-cockpit/src/Mcp/CoreTools.php::'run' => static fn (Args $a, Seat $s): array => $c->knowledge->document($pid($a, $s), $a->string('path')),` |
| What is promised of documents today? | kept as sent, the same text is no change, searched, pruned | `droost-cockpit/tests/KnowledgeTest.php::public function testDocumentsAreKeptAndSearched(): void {` |
| Is there a wiki page among the tests' fixtures? | one, with no block at its head | `droost-cockpit/tests/fixtures/project/droost/wiki/site.md` |
| Is another project's knowledge held back from a person today? | yes, the reach tests search each project as someone in it | `droost-cockpit/tests/ReachTest.php::$this->browser->request('GET', '/p/quayside/knowledge?q=passes');` |
| Can the block at a page's head be read without a new package? | yes, the YAML reader is already required | `droost-cockpit/composer.json::"symfony/yaml": "7.4.*"` |
| What does the README say of how documents arrive? | the API's row only; the command is in no section | `README.md::the project's own files` |
| What does the README say the search finds? | entries, specs and documents | `README.md::specs and documents, and no page.` |
| What did the owner decide a document is? | a project's own file, with a table and `document_read` | `docs/design.md::a project's own files are its documents, with a table and the` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | After `cockpit project:sync <slug> <dir>` on a folder that holds `droost/wiki/site.md`, `docs/wiki/modules/news.md` and `AGENTS.md`, the project's Knowledge page lists the two wiki pages on a card headed "Wiki", each with when it was read, and lists neither under "The project's documents", where `AGENTS.md` still is. | `droost-cockpit/tests/CliTest.php::testProjectSyncReadsTheWikiAndReadsItAgain`, `droost-cockpit/tests/WikiPagesTest.php::testWikiPagesAreOnCardOfTheirOwn` |
| AC-2 | On that card a wiki page is named by the `title` of the block at its head; one with no such title by its first heading; one with neither by its path. | `droost-cockpit/tests/WikiPagesTest.php::testWikiPagesAreOnCardOfTheirOwn`, `droost-cockpit/tests/KnowledgeTest.php::testWikiPageIsNamedByItsBlockItsHeadingOrItsPath` |
| AC-3 | A wiki page opens at `/p/<project>/documents/<path>` with its title, its path and when it was read, and with the `timestamp` of its block as the date it was written when the block has one. Its text is drawn as Markdown, and no line of the block at its head is drawn as text. | `droost-cockpit/tests/WikiPagesTest.php::testWikiPageOpensWithoutTheBlockAtItsHead` |
| AC-4 | `document_read` answers a wiki page whole as the project has it, the block at its head included. | `droost-cockpit/tests/McpTest.php::testWikiPageIsReadWholeAndFoundAsWiki` |
| AC-5 | The Knowledge page's search finds a wiki page by a word of its text and shows its title, an excerpt and a link to it. `knowledge_search` finds it by the same word, and the hit has `kind` `document`, its `path`, its `title`, `wiki` true and `synced_at`. A hit that is a document and no wiki page has `wiki` false. | `droost-cockpit/tests/WikiPagesTest.php::testSearchFindsWikiPageByItsWords`, `droost-cockpit/tests/McpTest.php::testWikiPageIsReadWholeAndFoundAsWiki`, `droost-cockpit/tests/KnowledgeTest.php::testSearchNamesWikiPageAndTakesTheKindWiki` |
| AC-6 | With the kind `wiki`, the Knowledge page's search and `knowledge_search` find wiki pages only: no entry, no spec, and no document outside `droost/wiki/` and `docs/wiki/`. | `droost-cockpit/tests/WikiPagesTest.php::testSearchFindsWikiPageByItsWords`, `droost-cockpit/tests/McpTest.php::testWikiPageIsReadWholeAndFoundAsWiki`, `droost-cockpit/tests/KnowledgeTest.php::testSearchNamesWikiPageAndTakesTheKindWiki` |
| AC-7 | When a wiki page's text changed in the folder and the command is run again, the page, the search and `document_read` have the new text and none of the old. | `droost-cockpit/tests/CliTest.php::testProjectSyncReadsTheWikiAndReadsItAgain`, `droost-cockpit/tests/KnowledgeTest.php::testChangedWikiPageIsNewAndOneGoneIsNotFound` |
| AC-8 | When a wiki page is gone from the folder and the command is run again, it is not on the card and not found by either search, its address answers 404, and `document_read` says the project has sent no such document. | `droost-cockpit/tests/CliTest.php::testProjectSyncReadsTheWikiAndReadsItAgain`, `droost-cockpit/tests/McpTest.php::testWikiPageIsReadWholeAndFoundAsWiki`, `droost-cockpit/tests/KnowledgeTest.php::testChangedWikiPageIsNewAndOneGoneIsNotFound` |
| AC-9 | A wiki page whose text did not change says the time of the latest reading, on the card, on its own page and in `synced_at`, and the command still counts it as not changed. | `droost-cockpit/tests/CliTest.php::testProjectSyncReadsTheWikiAndReadsItAgain`, `droost-cockpit/tests/KnowledgeTest.php::testUnchangedDocumentSaysWhenItWasLastRead` |
| AC-10 | A project's wiki page is not listed on another project's Knowledge page and not found by its search. A person who is not in the project gets 404 for its Knowledge page and for the wiki page's address. A seat bound to another project is refused by `knowledge_search` and `document_read` when it names this one, in the words it is refused today. | `droost-cockpit/tests/WikiPagesTest.php::testWikiIsNotAnotherProjectsNorAnOutsiders`, `droost-cockpit/tests/McpTest.php::testWikiPageIsReadWholeAndFoundAsWiki` |
| AC-11 | A file under `droost/wiki/` or `docs/wiki/` that is not Markdown (`droost/wiki/map.yml`) is listed under "The project's documents" and not on the "Wiki" card, and a search for the kind `wiki` does not find it. | `droost-cockpit/tests/WikiPagesTest.php::testWikiPagesAreOnCardOfTheirOwn`, `droost-cockpit/tests/KnowledgeTest.php::testWikiPageIsMarkdownUnderWikiFolder`, `droost-cockpit/tests/CliTest.php::testProjectSyncReadsTheWikiAndReadsItAgain` |
| AC-12 | A wiki page that holds raw HTML shows it as text, never as markup, and a block at its head that is not valid YAML does not break the page: the page opens, named by its first heading or its path. | `droost-cockpit/tests/WikiPagesTest.php::testRawHtmlIsTextAndBrokenBlockStillOpens`, `droost-cockpit/tests/KnowledgeTest.php::testWikiPageIsNamedByItsBlockItsHeadingOrItsPath` |
| AC-13 | For a project with no wiki page the "Wiki" card says that none has been read, and names `cockpit project:sync` and the two folders it reads a wiki from, `droost/wiki/` and `docs/wiki/`. | `droost-cockpit/tests/WikiPagesTest.php::testCardSaysWhenNoWikiPageWasRead` |

## Test plan

- `droost-cockpit/tests/KnowledgeTest.php`: the rule that makes a document
  a wiki page; the title from the block, the first heading and the path; a
  block that is not YAML; search hits with `title` and `wiki`; the kind
  `wiki`; a changed page, a page gone, and the time of an unchanged page
  after it is read again (AC-2, AC-5 to AC-9, AC-11, AC-12).
- `droost-cockpit/tests/CliTest.php`: `project:sync` over a fixture folder
  with `droost/wiki/` and `docs/wiki/`, run twice, with what the command
  says each time (AC-1, AC-7, AC-8, AC-9). The fixture project gains
  `docs/wiki/modules/news.md` with a block at its head and
  `droost/wiki/map.yml`.
- A test of the pages (`droost-cockpit/tests/ReachTest.php` or a new
  `WikiPagesTest.php`): the "Wiki" card, a wiki page's own page with its
  title and dates and without the block's lines, raw HTML shown as text,
  the empty card's words, the search on the page, another project's page
  and a person outside the project (AC-1, AC-3, AC-5, AC-10, AC-12,
  AC-13).
- `droost-cockpit/tests/McpTest.php`: `document_read` gives the file
  whole; `knowledge_search` with the kind `wiki`; a seat bound to another
  project (AC-4, AC-6, AC-10).
- By hand in the browser, on the ddev project: `ddev cockpit project:sync`
  for a project with a wiki, then the Knowledge page, one wiki page, and a
  search, at a desktop and a narrow width.

## Documentation

- `README.md`: the Knowledge row of "The pages" (the wiki card and the
  kind `wiki`); a new part that says how a project's documents and wiki
  reach the cockpit: `cockpit project:sync <slug> <dir>`, which files and
  folders it reads, that it reads the files on disk and so the branch the
  checkout is on, that the add-on's `ddev cockpit project:sync` and
  `cockpit setup --dir` run it, that a seat may send them with
  `PUT /documents`, that nothing reads them by itself, and that a timer of
  the operator's keeps them current; the tools' table where it names
  `knowledge_search`'s kinds; "What is not built": reading from a branch,
  a page or tool that reads a folder, editing a wiki page.
- `docs/design.md`: why a wiki page is a document with a rule on its path
  and not a thing of its own; why the block at its head is not drawn and
  `document_read` still gives it; why a document's time is now when it was
  read; why the cockpit reads a folder from its command line only.
- `docs/extending.md`: the line on `Knowledge`, which now also answers a
  project's wiki pages.

## Decisions

- **A wiki page stays a document.** One table, one address, one tool. The
  rule is its path: Markdown under `droost/wiki/` or `docs/wiki/`. No new
  table and no migration: the title and the date are read from the text
  when the page is listed or opened.
- **Both folders.** `droost/wiki/` is where droost puts a wiki now;
  `docs/wiki/` is where Edge and LCR still have theirs.
- **The block is not drawn.** On EMT's pages it runs to dozens of lines of
  source paths and hashes. The page gives its title and its date; a seat
  that wants the block reads the file with `document_read`.
- **A hit stays `kind: document`.** A seat that already reads documents
  from a search keeps working; `wiki` true and `title` are added. `wiki`
  is a kind to ask for, not a kind a hit has.
- **The time is when it was read.** `synced_at` moves each time the
  project's files are read or sent, changed or not; what the command
  counts as changed stays as it is.
- **The cockpit reads a folder only from its command line.** Whoever runs
  the command names the folder. A manager's seat can change "Where its
  code is" with `project_update`, so nothing reads the folder that field
  names.

## Questions for the owner

1. **Who reads the four checkouts into your cockpit, and how often?**
   Recommended: you say the word once and the Control Plane runs
   `bin/cplane-cockpit cockpit project:sync <slug> <folder>` for `edg`,
   `emt`, `lcr` and `shop` with the folders its own map names; then a
   ticket of the Control Plane's adds the same four lines to its hourly
   timer, beside the reading of Jira. The other ways: by hand when you
   want it, or as each run starts.
2. **The files on disk, or the newest release branch?** The command reads
   the checkout as it is, so a checkout on a ticket's branch shows that
   branch's wiki. Recommended: the files on disk for now, as the command
   does today, with the time it was read on every page; a `--ref` that
   reads a branch with git as the Control Plane's own index does is a
   ticket of its own if the difference shows.
3. **Everything under `docs/` comes too.** Reading Edge brings its 28 wiki
   pages and about 63 other Markdown files under `docs/`, which show under
   "The project's documents" and are found by the search. Recommended:
   leave it so; they are the project's own account of itself.
4. **The block at a page's head is not drawn.** Recommended as planned:
   title and date on the page, the block only through `document_read`.

## Approach

- `Knowledge` (`droost-cockpit/src/Domain/Knowledge.php`): the rule for a
  wiki page; the title and the block's date read from a document's text;
  `putDocument()` sets the time on every reading; `search()` adds `title`
  and `wiki` to a document's hit and takes the kind `wiki`; what answers
  the wiki pages of a project for the page.
- `KnowledgeController` and `templates/knowledge/index.html.twig`,
  `document.html.twig`: the "Wiki" card, the kind in the search's list,
  a wiki page's own page.
- `CoreTools` (`droost-cockpit/src/Mcp/CoreTools.php`): `wiki` among
  `knowledge_search`'s kinds, and the tools' words.
- `ProjectSync` is not changed in what it reads.

## Realized

**Why.** The decisions the diff does not show:

- The owner accepted every recommendation of "Questions for the owner":
  the command stays the way a wiki reaches the cockpit and is run on the
  operator's word; the files on disk are read; everything under `docs/`
  still comes; the block at a page's head is not drawn.
- A block that is not valid YAML is still left out of the text that is
  drawn. It is between the two `---` lines either way, and drawing it would
  put droost's bookkeeping on the page whenever one line of it is wrong. A
  block that never ends is no block, and the page is drawn whole.
- A document's hit that is no wiki page has its path as its `title`, so
  every document's hit has the same keys.
- A wiki page's excerpt in a search is cut from its text without the
  block, so a word that is only in the block finds the page and shows the
  start of its text, not a line of hashes.
- Like the kind `document`, the kind `wiki` finds by a word: with no query
  it answers nothing, on the page and in the tool.
- On the search's list a wiki page's badge says `wiki`; its hit's `kind`
  is `document`, as decided.
- `ProjectSync` is not changed. The time moves in
  `Knowledge::putDocument()`, so a seat's `PUT /documents` moves it as the
  command does.
- The About page's list and `project_get`'s `documents` are as they were.
- The version is not changed: no gate asked for it, and it is the owner's
  to raise.

**What.**

- `droost-cockpit/src/Domain/Knowledge.php`: `WIKI_FOLDERS`, `isWiki()`,
  `page()` (the title, the block's date, the text without the block),
  `wikiPages()`; `search()` takes the kind `wiki` and gives a document's
  hit `title` and `wiki`; `putDocument()` sets the time at every reading.
- `droost-cockpit/src/Entity/Document.php`: the words on `syncedAt`.
- `droost-cockpit/src/Controller/KnowledgeController.php`,
  `templates/knowledge/index.html.twig`, `document.html.twig`: the "Wiki"
  card, `wiki` in the search's kinds, a wiki page's own page.
- `droost-cockpit/src/Mcp/CoreTools.php`: `wiki` among `knowledge_search`'s
  kinds, and the words of `knowledge_search` and `document_read`.
- Tests: `WikiPagesTest.php` (new), and new tests in `KnowledgeTest.php`,
  `CliTest.php` and `McpTest.php`. The fixture project gained
  `docs/wiki/modules/news.md` and `droost/wiki/map.yml`, so the three
  lines of `CliTest.php` that count its documents say 5 where they said 3.
- `README.md`, `docs/design.md`, `docs/extending.md`.

**How to check it.**

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit tests/WikiPagesTest.php'`,
  and the same for `tests/KnowledgeTest.php`, `tests/CliTest.php` and
  `tests/McpTest.php`.
- By hand, on the ddev project: `ddev cockpit project:sync` for a project
  with a wiki, then its Knowledge page, one wiki page, and a search with
  the kind `wiki`, at a desktop and a narrow width.

**Not checked by hand.** This run was built in a git worktree, which no
site serves, so no page was opened in a browser: the by-hand check the
test plan names was not done, at either width. Every criterion is tied to
a test that asks the pages through the application, and none to eyes. How
the "Wiki" card and a wiki page look, and how the cards sit at a narrow
width, has been seen by nobody.

**Not done here, as the spec says.** No checkout of the owner's was read
and nothing was run on his cockpit. Reading `edg`, `emt`, `lcr` and `shop`
into it is `cockpit project:sync <project> <folder>` on his word, and the
line in the Control Plane's hourly timer is a ticket of the Control
Plane's.
