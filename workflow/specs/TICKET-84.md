# TICKET-84: Each section of the Dashboard folds shut and stays as a person left it, and no two sections share a row

## Summary

The owner said on 2026-12-30: "Dashboard lets have each section collapsable
and also lets not do 50/50 grids ther isnt enough room".

Today the Dashboard lays its panels on a grid: two in a row from 40rem of
width, and halves and thirds from 60rem. Five of the cockpit's six panels
ask for half, so the tables in them are each given half the page. And
nothing folds: a person who never reads "Lately" scrolls past it every
time.

After this run:

- **Each section folds.** Every panel the Dashboard shows, the cockpit's
  own or an extension's, is a section with a heading of its own, and the
  admin's limits form is one too while it is on the Dashboard. A click on
  the heading, or Enter or Space with the focus on it, folds the section
  shut so that only the heading is left, and the same opens it. The fold is
  the browser's own `details` element, so it needs no script to work.
- **A section has a name.** A panel's HTML is its own and may be several
  cards or a card with no title, so the heading cannot be read out of it. A
  panel says its title through a new, optional interface; a panel that does
  not is headed by its id. An extension written before this run loads and
  is shown without a change.
- **It stays as the person left it.** What is folded is kept where the
  cockpit already keeps a person's choice of theme and of names on the
  links: in the browser's `localStorage`. The key holds the person's
  username, so two people who sign in in one browser do not change each
  other's Dashboard. Nothing is sent to the cockpit when a section is
  folded: no route, no column, no migration.
- **A folded section is still current.** Folding hides a section and does
  not take it out of the page, so the Dashboard's refresh brings a fresh
  copy of it as of every other. The fresh copy is folded as the person had
  it. Today the refresh waits while the focus is inside the Dashboard, and
  a click on a heading leaves the focus there: so the focus on a section's
  heading no longer holds the refresh, and is put back on the same heading
  afterwards.
- **No two sections share a row.** The Dashboard is one column at every
  width. `width()` stays in `DashboardPanelInterface`, so that extensions
  load, and what it answers no longer lays anything out.

Left out, by name:

- **Reordering sections, and hiding one for good.** The ticket leaves them
  out.
- **The limits form itself.** TICKET-85 moves it off the Dashboard. Here it
  only folds like any other section while it is there, and no criterion
  names it.
- **The grids inside a section.** The two totals in "Over all projects" and
  the five state tiles of a project stand side by side inside one section,
  and already wrap by the width they have. They stay.
- **Following a person to another browser.** The fold is the browser's, as
  the theme is. A person's record holds no choice of this kind today.
- **A project's own pages.** Only the Dashboard at `/` is changed.
- **A count or a line of what is inside, on a folded section's heading.**
  A folded section shows its name.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| How does the Dashboard print a panel today? | a `section` with a class for its width and the id `panel-<id>`, the panel's HTML straight inside | `droost-cockpit/templates/dashboard/index.html.twig::<section class="dashboard__panel dashboard__panel--{{ panel.width }}" id="panel-{{ panel.id }}">` |
| What refreshes, and how? | the whole `#dashboard`, every 15 seconds or when the stream says so; the limits form is outside it | `droost-cockpit/templates/dashboard/index.html.twig::<div class="dashboard" id="dashboard" data-refresh="15" data-live="tickets runs questions agents sessions">` |
| Where is the admin's limits form? | a card after the panels, outside the part that refreshes | `droost-cockpit/templates/dashboard/index.html.twig::<div class="card" id="limits-over-all">` |
| Where do two sections come to share a row? | the stylesheet: two columns from 40rem, six from 60rem with halves and thirds | `droost-cockpit/public/cockpit.css::.dashboard__panel--half { grid-column: span 3; }` |
| Is the two-column step in the same place? | yes | `droost-cockpit/public/cockpit.css::.dashboard { grid-template-columns: repeat(2, minmax(0, 1fr)); }` |
| What does a panel say of itself? | an id, a weight, a width and its HTML; no title | `droost-cockpit/src/Extension/DashboardPanelInterface.php::How wide it is: full, half or third of the dashboard.` |
| Who reads a panel's width? | the Dashboard's controller alone, to hand it to the template | `droost-cockpit/src/Controller/DashboardController.php::$rendered[] = ['id' => $panel->id(), 'width' => $panel->width(), 'html' => $html];` |
| Which widths do the cockpit's panels ask for? | half for five of six; Projects asks for full | `droost-cockpit/src/Web/Panel/RunsPanel.php::return 'half';` |
| Can a heading be read out of a panel's HTML? | no: Projects is several cards, one per project | `droost-cockpit/templates/panel/projects.html.twig::<div class="card" id="project-{{ row.project.slug }}">` |
| Does an extension's panel have a card title? | the test extension's has none, and asks for a third | `droost-cockpit/tests/Extension/NotePanel.php::return 'third';` |
| Is there already a way for a panel to say its title? | nothing | `none: PanelTitleInterface` |
| Where does the cockpit keep a person's choice of theme? | the browser's `localStorage`, key `cockpit.theme`, written by the page's script | `droost-cockpit/public/cockpit.js::var THEME_KEY = 'cockpit.theme';` |
| Is a second choice kept the same way? | yes: names on the links, key `cockpit.links` | `droost-cockpit/public/cockpit.js::var LINKS_KEY = 'cockpit.links';` |
| How is a kept choice applied before the page is painted? | an inline script named in `PageHeaders::INLINE`, allowed by its hash in the content security policy | `droost-cockpit/src/Http/PageHeaders.php::'theme' => "try{var t=localStorage.getItem('cockpit.theme');if(t)document.documentElement.setAttribute('data-theme',t)}catch(e){}",` |
| How does a template print one of those scripts? | `cockpit_inline('<name>')` | `droost-cockpit/templates/base.html.twig::{{ cockpit_inline('theme') }}` |
| Does a person's record hold any choice of theirs? | no: a username, a name, a password, roles, two dates and their projects | `droost-cockpit/src/Entity/User.php` |
| Is a fold kept anywhere today? | nothing | `none: cockpit.fold` |
| Is there a fold on the Dashboard today? | nothing | `none: dashboard__fold` |
| Does the cockpit use the browser's own fold elsewhere? | yes, `details` on a session's page and others, styled in the stylesheet | `droost-cockpit/public/cockpit.css::details > summary { width: fit-content; padding-block: var(--ck-space-xxs); color: var(--ck-text-light); font-size: var(--ck-font-size-s); cursor: pointer; }` |
| When does a refresh wait? | while the focus or a selection is inside the part: so the focus on a clicked heading would hold the Dashboard's refresh | `droost-cockpit/public/cockpit.js::if (el.contains(doc.activeElement) && doc.activeElement !== doc.body) { return true; }` |
| What does the swap do when the fresh copy is the same? | nothing; a copy sent open differs from a page with a section shut, so the fold is put on the fresh copy before the two are compared | `droost-cockpit/public/cockpit.js::fresh.outerHTML === current.outerHTML` |
| Is something told when a part was swapped? | the event `cockpit:refresh` on the new element | `droost-cockpit/public/cockpit.js::next.dispatchEvent(new window.CustomEvent('cockpit:refresh', { bubbles: true, detail: { id: id } }));` |
| How do tests find a panel today? | by `#panel-<id>`, which stays the section's id | `droost-cockpit/tests/ExtensionTest.php::self::assertSelectorTextContains('#panel-release-note', 'The next release is on 1 December.');` |
| How do tests find the limits form? | by `#limits-over-all form`, which stays | `droost-cockpit/tests/QueuePagesTest.php::$this->browser->submit($crawler->filter('#limits-over-all form')->form(['at_once' => '3', 'day_budget_usd' => '$4']));` |
| How is a kept choice's script held by a test today? | the key in `cockpit.js`, the snippet in `INLINE`, and its hash in the policy a page is sent with | `droost-cockpit/tests/NavTest.php::$inline = PageHeaders::INLINE['links'];` |
| Does the style guide show the Dashboard's halves and thirds? | yes | `droost-cockpit/public/styleguide.html::<section class="dashboard__panel dashboard__panel--third">` |
| What does the document for extensions say of a panel's width? | `full`, `half`, `third` | `docs/extending.md::a panel on the dashboard:` |
| What does the README say a person does on the Dashboard? | sees; nothing of folding | `README.md::sees the queue of each project they are in in one line, with how many tickets are being worked there and what today has cost there` |
| Has the owner decided that extensions keep their interfaces? | yes | `docs/design.md::*Extensions keep their interfaces.*` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | On the Dashboard, each panel that has something to show is a section with the id `panel-<its id>` that holds one `details` element, sent open, whose `summary` is the section's heading and whose rest is the panel's HTML. No card of the Dashboard is outside such a section, for an admin and for a member alike. A panel with nothing to show has no section and no heading | `droost-cockpit/tests/DashboardTest.php::testEachPanelIsSectionThatFoldsForAdmin`, `droost-cockpit/tests/DashboardTest.php::testEachPanelIsSectionThatFoldsForMember`, `droost-cockpit/tests/DashboardTest.php::testPanelWithNothingToShowHasNoSection` |
| AC-2 | A section's heading is the title its panel gives when the panel implements `DashboardPanelTitleInterface`, and otherwise the panel's id with its dashes as spaces and its first letter a capital. The cockpit's Projects panel is headed "Projects" and its to-dos panel "To-dos"; the test extension's panel `release-note`, which gives no title, is headed "Release note". A title is shown as text: markup in it is printed, not run | `droost-cockpit/tests/DashboardTest.php::testSectionIsHeadedByTitleOrById`, `droost-cockpit/tests/DashboardTest.php::testHeadingOfPanelThatGivesNoTitle` |
| AC-3 | A click on a section's heading folds the section shut, so that its heading is seen and nothing else of it, and a click on the heading of a shut section opens it. With the keyboard alone, Tab reaches each section's heading, and Enter or Space on it folds and opens the section | manual — a click and a key press are a browser's, and the test kernel has none. Seen by the build agent (Claude) on 2026-12-30 in Chromium (the desktop app's browser pane), on the Dashboard the test kernel rendered for an admin, served as a static copy with this worktree's cockpit.js and cockpit.css and the same content security policy; a second copy of the file stood in for the cockpit's answer to a refresh. The running cockpit was not opened, because the dev site serves the main checkout: the coordinator repeats this there after the merge. A mouse click on the heading "Release note" left the section 34 pixels high, the height of its heading alone; Tab then put the focus on the next section's heading, Enter shut that section and Space opened it again. The same fold worked with cockpit.js taken out of the page |
| AC-4 | A section a person folded shut is shut when they load the Dashboard again in the same browser, and is not seen open while the page loads. A section they did not fold, or opened again, is open | manual — what a browser keeps and draws is not in a page the test kernel renders. Seen by the build agent (Claude) on 2026-12-30 in Chromium (the desktop app's browser pane), on the Dashboard the test kernel rendered for an admin, served as a static copy with this worktree's cockpit.js and cockpit.css and the same content security policy; a second copy of the file stood in for the cockpit's answer to a refresh. The running cockpit was not opened, because the dev site serves the main checkout: the coordinator repeats this there after the merge. With two sections shut, loading the page again brought it up with those two shut and the rest open; a section opened again was open after the next load. With cockpit.js taken out of the page the kept sections were still shut after a load, the limits form's among them, and the console had no refusal by the policy: the inline script shuts them as the page is read. The first paint itself was not watched by eye |
| AC-5 | What is folded is kept in the browser's `localStorage` under the key `cockpit.fold.<the person's username>`, and folding or opening a section sends no request to the cockpit. In one browser, a second person who signs in finds every section open until they fold one themselves, and the first person's sections are as they left them when they sign in again | `droost-cockpit/tests/DashboardTest.php::testFoldIsKeptInBrowserByPerson` for the key, the script that keeps it, the snippet and its hash in the policy, and that the part of the script that keeps a fold makes no request. By hand, in the same static copy as AC-3 (the build agent, 2026-12-30, Chromium): localStorage held cockpit.fold.ann with the list of the shut sections' ids after each fold, the static server's log had no request but the page's own loads and refreshes, the page rendered for a second person (rae) came up with every section open and kept its own cockpit.fold.rae, and the first person's page was then as they left it. Signing out and in on the running cockpit is the coordinator's to repeat after the merge |
| AC-6 | With a section shut, the Dashboard goes on refreshing: a change to what the section shows is in it when it is opened, without loading the page again. Through a refresh a shut section stays shut and an open one stays open | manual — the refresh is the script's, in a browser. Seen by the build agent (Claude) on 2026-12-30 in Chromium (the desktop app's browser pane), on the Dashboard the test kernel rendered for an admin, served as a static copy with this worktree's cockpit.js and cockpit.css and the same content security policy; a second copy of the file stood in for the cockpit's answer to a refresh. The running cockpit was not opened, because the dev site serves the main checkout: the coordinator repeats this there after the merge. With "Release note" shut, the copy was changed (a second ticket, and a to-do due soon): within a refresh the backlog's count went from 1 to 2 and the To-dos section came, with the shut section still shut and the open ones open. With Projects shut the copy was changed back: Projects stayed shut through the refresh and showed the count 1 when it was opened, with no load of the page. A To-dos section that was shut, went away and came back, came back shut |
| AC-7 | With the keyboard's focus on a section's heading the Dashboard goes on refreshing, and after a refresh the focus is on the same heading | manual — where the focus is after a refresh is a browser's to say. Seen by the build agent (Claude) on 2026-12-30 in Chromium (the desktop app's browser pane), on the Dashboard the test kernel rendered for an admin, served as a static copy with this worktree's cockpit.js and cockpit.css and the same content security policy; a second copy of the file stood in for the cockpit's answer to a refresh. The running cockpit was not opened, because the dev site serves the main checkout: the coordinator repeats this there after the merge. With the focus on the heading of the section tide-times, and again on the heading of Projects, the copy was changed: the refresh swapped the Dashboard in (the new count and the new section were there) and document.activeElement was the heading of the same section afterwards |
| AC-8 | No two sections share a row: at 375, 827 and 1400 pixels wide each section is as wide as the Dashboard, the test extension's panel that asks for a third among them. The stylesheet gives `.dashboard` one column at every width and has no rule for `dashboard__panel--half` or `dashboard__panel--third`, and a section carries no class for a width | `droost-cockpit/tests/DashboardTest.php::testNoSectionHasWidthOfItsOwn` for the stylesheet's rules, the style guide and that no section carries a class for a width. By hand, in the same static copy as AC-3 (the build agent, 2026-12-30, Chromium): at 375, 827 and 1400 pixels wide every section, the two test extensions' and the limits form's among them, was exactly as wide as the Dashboard (343, 763 and 1336 pixels), all at one left edge and each at a top of its own, in the light theme and looked at in the dark one. The running cockpit's demo is the coordinator's to look at after the merge |
| AC-9 | A panel whose `width()` answers `half`, `third` or any other word is shown at the Dashboard's whole width and nothing is refused. A panel that implements `DashboardPanelInterface` alone, as extensions written before this change do, loads and is shown | `droost-cockpit/tests/DashboardTest.php::testNoSectionHasWidthOfItsOwn`, `droost-cockpit/tests/DashboardTest.php::testEachPanelIsSectionThatFoldsForMember` |
| AC-10 | A kept value that is not a list of ids, and an id in it that no section has, change nothing: every section it does not name is open, the page loads, and folding a section afterwards is kept | manual — a kept value is in a browser's storage, which the test kernel has none of. Seen by the build agent (Claude) on 2026-12-30 in Chromium (the desktop app's browser pane), on the Dashboard the test kernel rendered for an admin, served as a static copy with this worktree's cockpit.js and cockpit.css and the same content security policy; a second copy of the file stood in for the cockpit's answer to a refresh. The running cockpit was not opened, because the dev site serves the main checkout: the coordinator repeats this there after the merge. The key was set to an object, then to text that is no JSON, then to a list with an id no section has, a number and an id made of a quote, a bracket and a selector: each time the page loaded with every section open that the list did not name (the one it did name, runs, was shut), the console had no error, and folding a section afterwards was kept as a list under the key |

## Test plan

- The cockpit's suite, a new `droost-cockpit/tests/DashboardTest.php` over
  the pages the test kernel renders, with the test extension's panel:
  - AC-1: each `.dashboard__panel` holds one `details[open]` with a
    `summary`; every `.card` of the page is inside one; an admin and a
    member; with no to-do due soon there is no `#panel-todos`.
  - AC-2: the headings by id, the test extension's "Release note", and a
    panel of the test kernel whose title holds markup, read back as text.
  - AC-5, in part: `cockpit.js` holds the key's words, `PageHeaders::INLINE`
    holds the script that folds before paint, and the policy a page is sent
    with holds its hash and still has no `'unsafe-inline'` for scripts (as
    `NavTest` does for the links' names).
  - AC-8, in part: the stylesheet's rules for `.dashboard`, and no width
    class on a section.
  - AC-9: the test extension's `NotePanel` is left as it is, with `third`
    and no title, and is shown.
- The tests there are stay green as they are written: they find panels by
  `#panel-<id>` and the limits form by `#limits-over-all form`, and both
  stay.
- By hand, in the browser, on the demo as an admin and as a member, in the
  light and the dark theme:
  - AC-3: mouse and keyboard on each heading.
  - AC-4: fold two sections, load again, watch the page come up; open one,
    load again.
  - AC-5: the browser's storage and its list of requests while folding;
    sign out, sign in as a second person, then as the first again.
  - AC-6: fold a section, change what it shows from a second tab (a to-do
    due soon, a ticket's move), wait for the refresh, open it.
  - AC-7: Tab to a heading, wait for a refresh after a change, read where
    the focus is.
  - AC-8: 375, 827 and 1400 pixels wide, each section's width against the
    Dashboard's.
  - AC-10: write a value that is no list, and one with an unknown id, into
    the key by the script console, and load again.

## Documentation

- `README.md`: the Dashboard's row in "The pages": each section folds from
  its heading and is as the person left it in that browser; the sections
  are one under another.
- `docs/extending.md`: the row of `DashboardPanelInterface` in "Add to the
  pages": `width()` is still asked for and no longer lays anything out,
  every panel has the whole width; a panel is a section that folds; how a
  panel gives its title (`DashboardPanelTitleInterface`) and what heads it
  when it gives none.
- `docs/design.md`: a new decision, dated, for TICKET-84: why the fold is
  kept in the browser and not on the person's record, why a title is a
  second interface and not a new method of the first, why `width()` stays,
  and why the focus on a heading does not hold the refresh.

## Decisions

- **The fold is kept in the browser, by person.** The cockpit keeps two
  choices of this kind already, the theme and the links' names, and both
  are in `localStorage`. A fold is the same kind of thing: how one screen
  is drawn, and nothing another seat or person reads. Keeping it on the
  person's record would need a column, a migration, a route that writes,
  its form check and its place among the routes each kind of caller may
  reach, to remember which boxes are shut. The key holds the username
  because the ticket says another person's Dashboard is not changed, and
  two people can sign in in one browser. What is lost: a fold does not
  follow a person to another browser, as the theme does not.
- **The browser's own `details`.** A heading that is a `summary` is reached
  by Tab and answers Enter and Space with no code, says "collapsed" and
  "expanded" to a screen reader, and folds with scripts off. The script
  only remembers.
- **Shut before paint.** The page's script is deferred, so a section kept
  shut would be drawn open first. One more inline script in
  `PageHeaders::INLINE`, printed after the sections, shuts them as the
  page is read; the policy allows it by its hash, as the other two.
- **A title is a second interface.** A new method on
  `DashboardPanelInterface` would stop every extension's panel from
  loading. `DashboardPanelTitleInterface` has one method, `title()`; the
  cockpit's own panels implement it, and a panel that does not is headed
  by its id made readable.
- **`width()` stays and means nothing on the Dashboard.** Taking it out of
  the interface is harmless to a class that still has it, but the document
  and the interface would then disagree with extensions in use for no gain.
  The cockpit's own panels answer `full`.
- **The limits form is a section outside the part that refreshes**, as it
  is today, so what is typed in it stays. It is found by the same class and
  folds by the same script. When TICKET-85 takes it away, nothing here
  changes.

## Questions for the owner

1. **Is the browser the right place for "as a person left it"?** The plan
   keeps it in the browser, by person, as the theme is kept. The other way
   is the person's record, so that a fold follows them to another browser,
   at the cost of a column, a migration and a route that writes.
   Recommended: the browser.
2. **Short headings over the cards as they are?** A section is headed
   "Projects", "Questions", "To-dos", "Runs", "Agents", "Activity", the
   names the links use, and the cards under a heading keep their own titles
   ("Waiting on you", "Runs under way", "Lately"). Recommended: yes; taking
   the cards' titles away is a change to each panel and can follow.
3. **Do the grids inside a section stay?** The two totals in "Over all
   projects" and a project's five state tiles are side by side inside one
   section. The plan reads "50/50 grids" as the sections that share a row.
   Recommended: they stay.

## Approach

1. `droost-cockpit/src/Extension/DashboardPanelTitleInterface.php`, new;
   the six panels in `droost-cockpit/src/Web/Panel/` implement it and
   answer `full`; `DashboardPanelInterface`'s comment on `width()`.
2. `DashboardController::index()` hands the template each panel's title in
   place of its width.
3. `templates/dashboard/index.html.twig`: the section, its `details` and
   `summary`; the limits form in a section of the same kind; the person's
   username for the key; the inline script after the sections.
4. `src/Http/PageHeaders.php`: the third inline script.
5. `public/cockpit.js`: the key, remembering on a fold's `toggle`, the fold
   put on a fresh copy before it is compared and swapped, the focus on a
   heading not holding the swap and put back after it; the file's head
   comment.
6. `public/cockpit.css`: `.dashboard` one column, the width rules gone, the
   section's heading. `public/styleguide.html`: the Dashboard's sample.
7. `tests/DashboardTest.php`, and a titled panel among the test kernel's
   extensions for the markup in a title.

## Realized

**Why.** The decisions the diff does not show:

- The owner accepted each of the plan's recommendations: the fold is kept
  in the browser by person, the short headings stand over the cards as
  they are, and the grids inside a section stay.
- What is kept is a list of the ids of the sections that are shut, without
  the `panel-` before them, under `cockpit.fold.<username>`. An id of a
  section that is not on the page now stays in the list: the To-dos
  section is only there when a to-do is due soon, and comes back shut when
  it was shut. A kept value that is no list is read as none shut, and is
  written over by the next fold.
- A fresh copy from a refresh is folded as the page is, section by
  section, and not as the kept list says: so the Dashboard holds still
  through a refresh in a browser that keeps nothing (a private window). A
  section the page did not have is folded as the list says.
- The limits form's section is headed "Limits" and has the id
  `panel-limits-over-all`; the card in it keeps `limits-over-all`, which
  the tests and the form's own links use. It is the smallest change to that
  form, which TICKET-85 takes off the Dashboard.
- A panel that gives an empty title is headed by its id, as one that gives
  none.
- `PagesTest::testPersonSignsIn` counted the inline scripts of the page a
  person lands on, the Dashboard, as two. It now counts three, and still
  holds each to its hash in the policy. The plan said the tests there are
  would stay as they are written; this one count could not.
- The version is not raised: the owner raises it, and other tickets land
  beside this one.

**What.**

- `droost-cockpit/src/Extension/DashboardPanelTitleInterface.php`, new:
  `title()`. The six panels in `droost-cockpit/src/Web/Panel/` implement
  it ("Projects", "Questions", "To-dos", "Runs", "Agents", "Activity") and
  answer `full` for their width. `DashboardPanelInterface` says in its
  comments what `width()` now is.
- `DashboardController::index()` hands the template each panel's heading
  in place of its width; `DashboardController::heading()` is the rule for
  it.
- `templates/dashboard/index.html.twig`: each panel is
  `section.dashboard__panel#panel-<id>` holding one
  `details.dashboard__fold[open]`, whose `summary.dashboard__heading` is
  the heading and whose rest is the panel's HTML. The limits form is in a
  section of the same kind, outside the part that refreshes. The wrapper
  of them all carries `data-fold="<username>"`, and the inline script
  `fold` is printed after it.
- `src/Http/PageHeaders.php`: the third inline script, `fold`, which the
  policy allows by its hash.
- `public/cockpit.js`: the part "Sections that fold" (the key, the kept
  list, keeping a fold on the fold's `toggle`, folding a fresh copy as the
  page is), `busyInside()` no longer held by the focus on a section's
  heading, `swap()` folding the fresh copy before it compares and putting
  the focus back on the same heading, and the file's head comment.
- `public/cockpit.css`: `.dashboard` is one column at every width; the
  rules for `dashboard__panel--full`, `--half` and `--third` are gone; the
  heading's look. `public/styleguide.html`: the Dashboard's sample, with
  one section shown shut.
- Tests: `droost-cockpit/tests/DashboardTest.php`, new, with the stand-in
  panels `tests/Extension/TitledPanel.php` (on the test kernel's
  Dashboard: a title with markup in it, and a width no dashboard knew),
  `tests/Support/PlainPanel.php` and `tests/Support/NamedPanel.php` (on no
  dashboard: for the rule of the heading).
- Documents: the Dashboard's row in `README.md`, the two rows in
  `docs/extending.md`, and the decision of 2026-12-30 in `docs/design.md`.

**What was checked by hand, and what was not.** The dev site serves the
main checkout and not this worktree, so the running cockpit was never
opened with this change. The build agent (Claude) checked AC-3, AC-4,
AC-6, AC-7 and AC-10, and the by-hand parts of AC-5 and AC-8, on
2026-12-30 in Chromium (the desktop app's browser pane), on the Dashboard
as the test kernel rendered it for an admin (ann) and for a member (rae),
served from a static server on this machine with this worktree's
`cockpit.js` and `cockpit.css` and a content security policy made of the
same three hashes. A second copy of the rendered page (one more ticket,
and a to-do due soon) was put in the first one's place to stand in for
the cockpit's answer to a refresh. Each criterion's Verified by says what
was seen. Left for the coordinator, on the running cockpit after the
merge:

- all of it once more on the demo, signed in for real, with the live
  stream on (the static server has no stream, so every refresh there was
  the one on the part's own 15 seconds);
- AC-4's "while the page loads": the inline script was seen to shut the
  kept sections by itself, under the policy, with `cockpit.js` taken out
  of the page; nobody watched the first paint by eye;
- AC-5's second person by signing out and in: here the two people were two
  rendered pages in one browser, each with its own key;
- AC-6 with a change made from a second tab (a to-do, a ticket's move);
- AC-8 on the demo's own data, in the dark theme at each width: the dark
  theme was looked at here at one width only;
- the mouse on every heading: here the mouse folded "Release note" and
  "Projects", the keyboard folded and opened one section, and the others
  were folded by the script's `click()`.

**How to check it.**

```bash
ddev exec --dir /var/www/html/droost-cockpit vendor/bin/phpunit tests/DashboardTest.php
```

In a browser, at `/` as `chad`: click a heading, and the section is its
heading alone; Tab to a heading, Enter, Space. Fold two sections and load
the page again: they are shut. The browser's storage holds
`cockpit.fold.chad`, a list of ids, and folding sends no request. With a
section shut, add a to-do due within the day from a second tab and wait:
the To-dos section comes, and the shut section is still shut. At any
width each section is as wide as the Dashboard.
