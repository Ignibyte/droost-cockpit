# TICKET-63: A Scratchpad is a working document in Markdown that a seat writes and a person edits, on its own pages and through MCP tools

## Summary

The cockpit gets scratchpads. A scratchpad is a working document in
Markdown that an agent's seat writes for the people and a person can edit:
a status write-up, a comparison, a plan to read. It is for one project or,
with no project, for every project, as a knowledge entry is. It differs from
Knowledge in three ways: it is long (up to 500,000 characters), it is
rewritten in place, and the newest one is "the current scratchpad", which
the Scratchpad link opens.

What is built:

- **A table, `scratchpads`**, by a migration, and an entity `Scratchpad`:
  the project or none, a title (one line, at most 120 characters), a summary
  (at most 400, may be empty), a source (one line, at most 255, may be
  empty: where the content came from and how old it is), the body, who wrote
  it (`author`), who last wrote it (`updated_by`) and whether that was a
  person (`by_person`), a `revision` that starts at 1 and goes up by one
  with each rewrite, when it was written and last rewritten, and when and by
  whom it was removed.
- **The rules, in `Domain\Scratchpads`**: list newest first; the newest a
  reader may reach is the current one; read one; write a new one; rewrite
  one; remove one. A rewrite names the revision its writer read. If the
  scratchpad was rewritten since, the rewrite is refused, says nothing was
  saved, and changes nothing. Reach is the cockpit's: a person or a seat
  reaches the scratchpads of the projects they may use and those of every
  project, and another project's is answered as one that is not there.
- **Removing** follows what the cockpit does for a spec: a person's only,
  after a page that asks once more; the scratchpad is hidden and kept, and
  the removal is a line in the Removed log. No seat removes one.
- **Pages** under `/scratchpad`, with `Scratchpad` in the cockpit's bar of
  links after Activity: the current one, the list of all, one scratchpad,
  and New, Edit and Remove forms with CSRF tokens.
- **The editor.** The New and Edit forms are a plain `<textarea>`. With
  scripts on, the TOAST UI Editor 3.2.2 (MIT) takes its place: Markdown with
  a live preview, following the cockpit's light or dark theme. Its four
  files are vendored under `droost-cockpit/public/toastui-editor/` and
  served by the cockpit; it is started by a script file of the cockpit's own
  with `usageStatistics: false`. The pages' Content-Security-Policy is not
  changed: it already allows scripts and styles from the cockpit alone.
- **Four MCP tools**, every seat's: `scratchpad_list`, `scratchpad_get`
  (which gives the revision a rewrite needs), `scratchpad_write` and
  `scratchpad_rewrite`. The same rules and the same refusals as the pages.

Left out, by name:

- **No history of rewrites.** A rewrite replaces the text; the earlier text
  is not kept. What must keep its revisions is a spec.
- **Search.** `knowledge_search` and the Knowledge page do not find
  scratchpads.
- **No event for extensions** when a scratchpad is written or rewritten,
  and the pages' stream does not tell of one. The `Removed` event is sent
  for a removal, as for any other.
- **Moving a scratchpad** to another project. Its project is set when it is
  written.
- **Images** in the editor: its toolbar has no image button, since a picked
  file would be pasted into the text whole.
- **The version** is not raised: that is the owner's.

The folder is `public/toastui-editor/` and not `public/vendor/…` because the
repository's `.gitignore` ignores every folder named `vendor`.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Does Knowledge rewrite an entry? | No: a newer entry supersedes it, and both stay | `droost-cockpit/src/Domain/Knowledge.php::An entry is never rewritten` |
| Is there a scratchpad in the cockpit already? | nothing | `none: scratchpad` |
| Is the editor in the cockpit already? | nothing | `none: toastui` |
| How does a rule refuse? | a `CockpitError` with one line and a status; 409 for a thing not in a state that allows it | `droost-cockpit/src/CockpitError.php::public static function conflict` |
| Does anything check what a writer last read before it writes? | No: a spec keeps every revision and counts them, and checks nothing of what was read | `droost-cockpit/src/Domain/Specs.php::$spec->revision++;` |
| How is authorship recorded? | by the actor's name, and for a spec's revision whether a person wrote it | `droost-cockpit/src/Entity/SpecRevision.php::public bool $byPerson` |
| How is a thing removed? | a person's only; hidden and kept; a line in the Removed log by `Removals::record()` | `droost-cockpit/src/Domain/Removals.php::public static function byPerson`, `droost-cockpit/src/Domain/Specs.php::$this->removals->record(Removal::SPEC` |
| Does a removal's kind fit `scratchpad`? | the column is 16 characters, and the log's line prints the kind as it is | `droost-cockpit/src/Entity/Removal.php::#[ORM\Column(length: 16)]` |
| What does a listener do with a removal of a kind it does not know? | nothing: the match has a default | `droost-cockpit/src/Domain/ChangeNotes.php::default => NULL,` |
| How does a seat's reach across projects work? | `Cockpit::scope()` gives one project, some, or NULL for all; `mayUse()` for one | `droost-cockpit/src/Cockpit.php::public function scope(Seat $seat, ?string $slug)` |
| How does a page know a person's projects? | `Workbench::ids()` | `droost-cockpit/src/Web/Workbench.php::public function ids(): array` |
| How do cockpit-wide entries reach a seat? | a tool reads `project = :project OR project IS NULL` | `droost-cockpit/src/Domain/Knowledge.php::k.project = :project OR k.project IS NULL` |
| Where are the cockpit's links? | `CoreNav`, the first group by weight, Activity at 30 | `droost-cockpit/src/Web/CoreNav.php::yield new NavItem('Activity', 'cockpit_activity', [], 'activity', '', 30);` |
| How is Markdown shown? | the `md` filter, with HTML in it escaped | `droost-cockpit/src/Twig/CockpitExtension.php::'html_input' => 'escape'` |
| What does the pages' policy allow? | scripts from the cockpit and the inline ones named by hash; styles from the cockpit and inline; images from the cockpit and `data:` | `droost-cockpit/src/Http/PageHeaders.php::"style-src 'self' 'unsafe-inline'"`, `droost-cockpit/src/Http/PageHeaders.php::"img-src 'self' data:"` |
| How does a page know the theme? | `data-theme` on the root element, `auto`, `light` or `dark`, kept under `cockpit.theme` | `droost-cockpit/public/cockpit.js::var THEME_KEY = 'cockpit.theme';` |
| How does a form refuse one not sent from its page? | `fromOurForm()` | `droost-cockpit/src/Controller/WebController.php::protected function fromOurForm` |
| Where are the tools registered? | `CoreTools::catalog()` | `droost-cockpit/src/Mcp/CoreTools.php::$tools['knowledge_add'] = [` |
| Which tests name every tool that reads? | `McpTest` lists them | `droost-cockpit/tests/McpTest.php::'knowledge_search',` |
| Does a test hold that no tool removes? | yes, by the tools' names | `droost-cockpit/tests/McpTest.php::testNoToolRemovesAnything` |
| Must a new page be asked in the reach test? | yes: a route it does not ask fails by name | `droost-cockpit/tests/ReachTest.php::add it there` |
| Does a test list the cockpit's bar of links? | yes, in order | `droost-cockpit/tests/PagesTest.php::'Activity',` |
| Does the add-on bring a new file under `public/`? | yes: it copies the folder whole, and the image does | `install.yaml::for part in bin config docker migrations public`, `droost-cockpit/Dockerfile::COPY public public` |
| Would `public/vendor/` be tracked? | no: every `vendor/` is ignored | `.gitignore` |
| Which documents name the pages, the tools and the services? | the README's two tables, and the services table for extensions | `README.md::## The MCP tools`, `docs/extending.md::entries and the projects' documents` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The migrations make a table `scratchpads` with the columns `id`, `project_id`, `title`, `summary`, `source`, `body`, `author`, `updated_by`, `by_person`, `revision`, `created_at`, `updated_at`, `removed_at`, `removed_by`; a scratchpad written through `Scratchpads::write()` is a row of it, at revision 1, with the writer's name as `author` and `updated_by`, and its project or none | `droost-cockpit/tests/ScratchpadTest.php::testWrittenScratchpadIsRowAtRevisionOne` |
| AC-2 | A write or a rewrite is refused with a `CockpitError` of status 400 in plain words, and nothing is kept, when the title is empty, the title is over 120 characters, the summary is over 400, the source is over 255, the body is over 500,000 characters, or any of them is not valid UTF-8; a write into a project that is not there, or that the writer may not use, is refused with status 404 | `droost-cockpit/tests/ScratchpadTest.php::testEmptyTooLongOrNotUtf8IsRefused` |
| AC-3 | `Scratchpads::latest()` lists the scratchpads newest written first, and `current()` is the first of them; rewriting an older one does not make it the current one | `droost-cockpit/tests/ScratchpadTest.php::testNewestWrittenIsCurrent` |
| AC-4 | A rewrite that names the revision the scratchpad is at changes its text, adds one to its revision, and records who rewrote it and when; who first wrote it and when stay; a title, summary or source that is not given stays as it was | `droost-cockpit/tests/ScratchpadTest.php::testRewriteChangesTextAndCountsRevision` |
| AC-5 | A rewrite that names a revision the scratchpad is no longer at is refused with status 409, in words that say nothing was saved and which revision it is at, and the row is as it was | `droost-cockpit/tests/ScratchpadTest.php::testRewriteOfWhatChangedSinceReadIsRefusedAndRowIsAsItWas` |
| AC-6 | A person or a seat lists, reads and rewrites the scratchpads of the projects they may use and those of no project; one of a project they may not use is not listed, and reading, rewriting or removing it is refused with status 404 in the words for one that is not there; a removed project's scratchpads are there for nobody | `droost-cockpit/tests/ScratchpadTest.php::testScratchpadIsReachedByItsProjectAndNoOther`, `droost-cockpit/tests/ReachTest.php::$ask('cockpit_scratchpad_show', 'GET', $pad);` |
| AC-7 | A person removes a scratchpad they reach: it leaves the lists, the pages and the tools' answers, its row stays, and the Removed log has a line of kind `scratchpad` with its id, title, project, the person and the reason; a seat that reaches the rule is refused with `Removals::A_PERSONS` and nothing changes | `droost-cockpit/tests/ScratchpadTest.php::testPersonRemovesScratchpadAndSeatIsRefused`, `droost-cockpit/tests/RemovingTest.php::'a scratchpad' => fn () => $this->cockpit->scratchpads->remove(1, $seat),` |
| AC-8 | The cockpit's bar of links has `Scratchpad` after Activity, and it is marked the current link on every scratchpad page | `droost-cockpit/tests/ScratchpadTest.php::testScratchpadIsInTheBarAndMarkedOnItsPages`, `droost-cockpit/tests/PagesTest.php::'Scratchpad',` |
| AC-9 | `/scratchpad` shows the current scratchpad: its title, summary, source, who wrote it, and its body as Markdown with any HTML in it shown as text, with links to the list, to New and to Edit; when there is none it says so and still offers New. `/scratchpad/all` lists every scratchpad the person reaches, newest first. `/scratchpad/{id}` shows one. A scratchpad that is not there is a 404 on its page, its Edit page and its Remove page | `droost-cockpit/tests/ScratchpadTest.php::testPagesShowCurrentListAndOne` |
| AC-10 | The New form saves a scratchpad as the person signed in, for the project they chose among theirs or for every project, and goes to its page; a refusal shows the form again with what was typed and the rule's line, and saves nothing | `droost-cockpit/tests/ScratchpadTest.php::testPersonWritesNewScratchpad` |
| AC-11 | The Edit form carries the revision it was opened at and saves a rewrite; when the scratchpad was rewritten since, the form is shown again with what was typed and the refusal's line, and nothing is saved | `droost-cockpit/tests/ScratchpadTest.php::testPersonEditsAndFormOpenedBeforeRewriteIsRefused` |
| AC-12 | A New, Edit or Remove form sent without its page's token is refused with status 403 and changes nothing; every scratchpad page sends a person who is not signed in to `/login` | `droost-cockpit/tests/ScratchpadTest.php::testFormsNeedTheirTokenAndPagesNeedPerson` |
| AC-13 | The New and Edit forms hold a `<textarea name="body">` with the scratchpad's text, and the form posted as it is, with no script, saves that text | `droost-cockpit/tests/ScratchpadTest.php::testPersonWritesNewScratchpad`, `droost-cockpit/tests/ScratchpadTest.php::testPersonEditsAndFormOpenedBeforeRewriteIsRefused` |
| AC-14 | The New and Edit pages, and no other page, load the editor: `/toastui-editor/toastui-editor-all.min.js`, `/toastui-editor/toastui-editor.css`, `/toastui-editor/toastui-editor-dark.css` and `/scratchpad-editor.js`, each a file under the cockpit's `public/`, with the editor's licence beside it; `scratchpad-editor.js` starts the editor with `usageStatistics: false`; no script, stylesheet, image or form address on the page names another site; and the page's Content-Security-Policy is the one every other page is sent, with no inline script but the theme's | `droost-cockpit/tests/ScratchpadTest.php::testEditorIsServedByTheCockpitAndPageNamesNoOtherSite` |
| AC-15 | In a browser with scripts on, under the pages' Content-Security-Policy, the editor takes the textarea's place on the form with a Markdown view and a live preview, follows the cockpit's light and dark theme, posts the Markdown it holds as `body`, and sends no request to another site | manual — no suite here runs a page's scripts in a browser. Seen 2026-12-16 by Claude, in a browser: the Edit and New pages as the cockpit rendered them (its test environment, a person signed in by the test client), served by a stand-in server on 127.0.0.1 with the Content-Security-Policy header the cockpit sent and the cockpit's own `public/` folder. The editor took the textarea's place (the textarea hidden) with the Markdown on the left and a preview on the right that followed what was typed; switching the cockpit's theme to dark put `toastui-editor-dark` on the editor, and a page opened in dark started dark; Save posted `body` as the Markdown typed; the console held no message, and every request the two pages made was to that one origin. The running cockpit (droost-cockpit.ddev.site) answered 200 for the editor's three files, its licence and `/scratchpad-editor.js` with no sign-in. The forms were opened this way and not in a signed-in session of the running cockpit, which needs the demo password typed: that look is left to the owner |
| AC-16 | Every seat, a manager's and an agent's, has `scratchpad_list`, `scratchpad_get`, `scratchpad_write` and `scratchpad_rewrite`; the first two say they only read. `scratchpad_list` answers the scratchpads the seat reaches, newest first, without their bodies, and which one is current; `scratchpad_get` answers one whole with its `revision`, the current one when no id is given; `scratchpad_write` writes one as the seat; `scratchpad_rewrite` takes the `id` and the `revision` read | `droost-cockpit/tests/ScratchpadTest.php::testEachSeatListsReadsWritesAndRewrites`, `droost-cockpit/tests/McpTest.php::'scratchpad_get',` |
| AC-17 | Through the tools the refusals of AC-2, AC-5 and AC-6 come back as the tool's answer, in the rule's own words, and nothing changes; no tool removes a scratchpad | `droost-cockpit/tests/ScratchpadTest.php::testToolsRefuseAsTheRulesDo` |

## Test plan

`droost-cockpit/tests/ScratchpadTest.php`, new, over the test database:

- the rules through `Cockpit::$scratchpads`: AC-1 to AC-7, each refusal by
  its status and its words, and "nothing changed" by reading the row again
  (AC-5) or by `everything()`;
- the pages through the test browser, signed in as a member: AC-8 to AC-14,
  the files of AC-14 read from `public/`;
- the tools through `Server::handle()`: AC-16 and AC-17.

`droost-cockpit/tests/ReachTest.php`: the six routes are added to `asks()`,
with a scratchpad of the second project in `Demo::second()`, so the three
reach tests hold them (AC-6, AC-12). `PagesTest`: the bar's links (AC-8) and
the pages in `testEveryPageAnswers`, with a scratchpad in `Demo::fill()`.
`McpTest`: the two tools that read join its list. `RemovingTest`: the
scratchpad joins the things that take two requests to remove and that a
seat is refused.

Each new test is run once against the code with its rule taken out, to see
it fail.

By hand (AC-15): the form page as the cockpit renders it, served with the
header the cockpit sends, opened in a browser: the editor appears, the
preview follows what is typed, the theme switch turns it dark, the posted
body is the Markdown, and the browser's list of requests names no other
site.

## Documentation

- `README.md`: a Scratchpad row in "The pages"; a Scratchpads row in the
  tools table; the Activity row's Removed log names scratchpads; "What is
  not built" says what a scratchpad does not do (no history of rewrites, not
  found by a search).
- `docs/design.md`: a dated decision: why a Scratchpad beside Knowledge,
  why a rewrite names the revision read, why the editor is vendored and
  what was turned down.
- `docs/extending.md`: `Scratchpads` in the table of services, and
  `Scratchpads::remove()` among those that refuse an actor that is not a
  person.

## Realized

**Why it was built this way.** The decisions are in `docs/design.md`,
"A Scratchpad beside Knowledge, and its editor kept in the cockpit". What
the diff does not show:

- The reach rule is in the service and takes the actor (`Members::ids()`
  for a list, `mayUse()` for one), so the pages and the tools pass who is
  asking and check nothing themselves. `Knowledge` leaves that check to its
  page and its tool; a new service had no reason to.
- The New form reads the project field and answers 404 for one that is not
  the person's before it checks the token, as every page under a project
  does, so the reach test's rule (not found before anything else is said)
  holds for it.
- An empty body is allowed, on a page and through a tool: the plan lists
  the refusals, and an empty body is not one. `scratchpad_write` and
  `scratchpad_rewrite` still need `body` to be given.
- `Removal::KINDS` gained `scratchpad`. The column is 16 characters and the
  Removed log prints the kind as it is, so no migration and no template
  changed for it. `ChangeNotes` has a default for a kind it does not tell
  of, so the pages' stream says nothing of a scratchpad's removal.
- The licence note beside the editor's files was copied with them and its
  one paragraph that named another repository's paths now names this
  one's. The three files themselves are unchanged: their sha256 are those
  the note records.
- `KernelTest` counted 41 tools and now counts 45; the README's drawing
  said 40 and says 44.

**What was built, and where.**

- `droost-cockpit/src/Entity/Scratchpad.php` and
  `droost-cockpit/migrations/Version20261217015319.php`: the table
  `scratchpads`.
- `droost-cockpit/src/Domain/Scratchpads.php`: `write()`, `rewrite()`,
  `remove()`, `get()`, `entity()`, `latest()`, `current()`; on
  `Cockpit::$scratchpads`.
- `droost-cockpit/src/Controller/ScratchpadController.php` and
  `droost-cockpit/templates/scratchpad/`: the routes `cockpit_scratchpad`
  (`/scratchpad`), `cockpit_scratchpads` (`/scratchpad/all`),
  `cockpit_scratchpad_new` (`/scratchpad/new`), `cockpit_scratchpad_show`
  (`/scratchpad/{id}`), `cockpit_scratchpad_edit` (`/scratchpad/{id}/edit`)
  and `cockpit_scratchpad_remove` (`/scratchpad/{id}/remove`).
- `droost-cockpit/src/Web/CoreNav.php` and `templates/_icons.html.twig`:
  the link and its icon.
- `droost-cockpit/public/toastui-editor/` (the editor's script, two
  stylesheets and `LICENSE.md`) and
  `droost-cockpit/public/scratchpad-editor.js`.
- `droost-cockpit/src/Mcp/CoreTools.php`: `scratchpad_list` (`project`,
  `limit`), `scratchpad_get` (`id`), `scratchpad_write` (`title`, `body`,
  `summary`, `source`, `project`), `scratchpad_rewrite` (`id`, `revision`,
  `body`, `title`, `summary`, `source`).
- `droost-cockpit/tests/ScratchpadTest.php`, 15 tests; the scratchpad's
  routes, links, tools and removal added to `ReachTest`, `PagesTest`,
  `McpTest`, `RemovingTest` and `KernelTest`, and a scratchpad in each of
  the demo's two projects (`tests/Support/Demo.php`).

**How to check it.**

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit tests/ScratchpadTest.php'`,
  or `workflow/bin/workflow ci` for every gate.
- Each rule was taken out once, 23 in all (the revision check, the reach
  of one and of the list, each length, UTF-8, the empty title, the tokens,
  the escaping, `usageStatistics`, the editor on another page, a CDN
  address, the textarea's name, the link, and more), and each time a test
  of `ScratchpadTest` failed.
- In a browser: bring the schema up if the cockpit was running before
  (`ddev exec 'cd droost-cockpit && bin/cockpit migrate'` here), sign in, open **Scratchpad**, choose New, write, save, Edit. With the
  browser's scripts off the Text field is a plain box and saves the same.
  The editor was seen at work on the pages as the cockpit rendered them,
  served by a stand-in server with the cockpit's own policy header (AC-15
  says what was seen); it was not opened in a signed-in session of the
  running cockpit.
- A seat: `scratchpad_write`, then `scratchpad_get` for the `revision`,
  then `scratchpad_rewrite` with it; a second `scratchpad_rewrite` with the
  same `revision` is refused and says nothing was saved.
