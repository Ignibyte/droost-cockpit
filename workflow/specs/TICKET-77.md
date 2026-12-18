# TICKET-77: The links across the top scroll sideways with arrows when they do not fit, and the cockpit's mark is the Droost symbol

## Summary

The owner said on 2026-12-17: "for navigation we should have an < and > in
the top when the icons get small overflow. Have enough padding and the
arrows only show up during hover maybe? also the icon should be droost
symbol". He asked for this by name, so the ticket was made ready on his
word.

Today a bar with more icons than fit takes a second and a third row
(TICKET-70). What is built:

- **A bar's links are one row at every width, and the row scrolls
  sideways.** With the links as icons and with their names on. The rules
  that let a bar and a list in it break across rows go.
- **Two arrows, "<" and ">", stand at the row's two ends, beside it and
  never over it.** They are buttons in the bar, outside the `nav`, printed
  hidden. The script brings both out while the row is wider than its place,
  so the links do not move as one arrow comes and goes, and marks the one
  with no link past its edge, which is then not seen. An arrow is seen only
  while the pointer is over its bar or the focus is inside it. A press moves
  the row by most of what is seen of it; with reduced motion asked for it
  moves at once.
- **The labels under the icons are not cut off.** A box that scrolls cuts
  off what hangs out of it, which is why TICKET-69 and TICKET-70 turned a
  scrolling bar of icons down. The row's box now reaches past its links,
  under its bar and under the arrows, by padding and an equal negative
  margin, and takes no click there, so a label has room inside it and the
  bar is no higher.
- **On a screen with no hover the arrows are not drawn** and take no room:
  a finger scrolls the row, and the fade at the edge says there is more.
  Every link is still reached with Tab, since a link that takes the focus
  is scrolled into view.
- **At 640 pixels and under, with the names off, the cockpit's links keep
  the row of their own** under the brand and the tools that TICKET-70 gave
  them, now one row that scrolls between its arrows; beside the brand and
  the tools the row would show two icons in a pane 375 pixels wide. The
  bars still scroll away with the page there. This is the one part of
  TICKET-70's narrow layout kept, and it is the owner's to turn down.
- **The mark is the Droost symbol:** the Droost project's own logo (a drop
  with a rocket in it), from the transparent copy the project's website
  uses, cut to its edges and scaled to 96 pixels, as `droost-symbol.png`.
  It is the mark in the bar and on the sign-in page and the tab's icon.
  Both sources say GPL-2.0-or-later, as this repository does. The gauge
  drawn for the cockpit, and `favicon.svg`, go.

Left out, by name:

- **Arrows that lie over the links.** They would give the row 48 pixels
  more, and cover a link.
- **A label drawn by the script**, and a new icon: the arrow is the
  `chevron-right` the icons already have, turned round for "<".
- **Dragging the row with a mouse**, and keys of the arrows' own beyond
  Enter and Space.
- **An SVG of the symbol.** The project has none, and one is not drawn
  here.
- **The version** is not raised: that is the owner's.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| What lets a bar of icons take another row today? | two rules that hold while the names are off: the bar wraps and shows what overflows, and a list in it may break | `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .nav { flex-wrap: wrap; overflow: visible; -webkit-mask-image: none; mask-image: none; }`, `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .nav__list { flex: 0 1 auto; flex-wrap: wrap; }` |
| Does a bar scroll already in any state? | yes: the bar's own rule scrolls sideways and hides its scrollbar; the two rules above undo it while the names are off | `droost-cockpit/public/cockpit.css::overflow: auto hidden;`, `droost-cockpit/public/cockpit.css::.nav::-webkit-scrollbar { display: none; }` |
| How does the cockpit know a bar has links past an edge? | the script sets `is-cut-start` and `is-cut-end` on load, on scroll and when the bar's size changes, and the stylesheet fades that edge | `droost-cockpit/public/cockpit.js::nav.classList.toggle('is-cut-end', most > 1 && at < most - 1);`, `droost-cockpit/public/cockpit.js::var watcher = new window.ResizeObserver(function () { navs.forEach(markCut); });`, `droost-cockpit/public/cockpit.css::.nav.is-cut-end {` |
| Why was a scrolling bar of icons turned down twice? | it cuts the labels off at its edge | `docs/design.md::- *A bar of icons does not scroll.* A scrolling bar would cut the labels`, `docs/design.md::- Turned down again: a bar of icons that scrolls sideways (it cuts the` |
| Where does a label hang, and how far? | under its link, a quarter and an eighth of a rem below it, drawn by the stylesheet alone | `droost-cockpit/public/cockpit.css::inset-block-start: calc(100% + .375rem);` |
| What is at the two ends of a row of links? | in the cockpit's bar the brand before and the tools after; in the project's bar the project's name or switch before, with a rule drawn on the row's own edge | `droost-cockpit/templates/base.html.twig::<nav class="nav" aria-label="Cockpit" data-nav>`, `droost-cockpit/templates/base.html.twig::<div class="topbar__tools">`, `droost-cockpit/public/cockpit.css::.projectbar > .nav { padding-inline-start: var(--ck-space-xs); border-inline-start: 1px solid var(--ck-border); }` |
| Is there an arrow, or a button that scrolls a bar, already? | no | `none: data-nav-arrow`, `none: nav__arrow` |
| Is there an icon for an arrow? | one that points right, and none that points left | `droost-cockpit/templates/_icons.html.twig::'chevron-right': '<path d="M9 5.5l6.5 6.5L9 18.5"/>',`, `none: chevron-left` |
| What does the narrowest pane do today? | at 640 pixels and under with the names off the cockpit's links take a row of their own and the bars leave the top of the page | `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .topbar > .nav { order: 1; flex-basis: 100%; }`, `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .masthead { position: relative; overflow-x: clip; }` |
| Which tests hold the wrapping and the narrowest pane? | two of `NavTest` | `droost-cockpit/tests/NavTest.php::self::assertSame('flex: 0 1 auto; flex-wrap: wrap;', $drawn[$off . '.nav__list'] ?? NULL);`, `droost-cockpit/tests/NavTest.php::self::assertContains([$off . '.topbar > .nav', 'order: 1; flex-basis: 100%;'], $rules);` |
| How does the cockpit respect reduced motion? | one rule of the stylesheet ends transitions and smooth scrolling; the cockpit's own script does not ask whether it is wanted | `droost-cockpit/public/cockpit.css::@media (prefers-reduced-motion: reduce) {`, `none: matchMedia('(prefers-reduced-motion` |
| What is the cockpit's mark, and where is it drawn? | a gauge on a blue square, drawn by one macro, used in the bar and on the sign-in page; the tab's icon is the same drawing in a file | `droost-cockpit/templates/_icons.html.twig::{% macro brand_mark(class = '') -%}`, `droost-cockpit/templates/base.html.twig::{{ icons.brand_mark() }}`, `droost-cockpit/templates/security/login.html.twig::{{ icons.brand_mark() }}`, `droost-cockpit/public/favicon.svg` |
| Is the Droost symbol in this repository? | no. It is the Droost project's `logo.png` (512 pixels, on white), in the project's repository on drupal.org, whose `composer.json` says GPL-2.0-or-later; the project's website's theme has the same picture with the white taken out (`logo-transparent.png`), and its `composer.json` says the same | `none: droost-symbol`, `none: logo-transparent` |
| May a page load a picture from the cockpit itself? | yes: the policy allows images from the cockpit and `data:` | `droost-cockpit/src/Http/PageHeaders.php::"img-src 'self' data:",` |
| Which documents say how the bars behave? | the README, the extension guide, two decisions, and the style guide's page | `README.md::A bar with more icons than fit in a row takes another`, `docs/extending.md::**An entry's icon is what a person sees first.**`, `docs/design.md::**The links are icons at every width** (2026-12-17, TICKET-70).`, `droost-cockpit/public/styleguide.html::<header class="masthead">` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | On a page a signed-in person sees, each of the two bars holds two buttons beside its `nav` and not inside it: one with `data-nav-arrow="start"` before the `nav` and one with `data-nav-arrow="end"` after it. Each is a `button` of type `button`, has an `aria-label` that says which way it scrolls, and is printed with `hidden` | `droost-cockpit/tests/NavTest.php::testEachBarHasTwoArrowsBesideItsLinks` |
| AC-2 | In the stylesheet a bar's row of links is one row that scrolls sideways whether the names are on or off: the rule for `.nav` has `overflow: auto hidden` under no `@media` rule, and no rule gives `.nav` or `.nav__list` `flex-wrap: wrap` or `overflow: visible` | `droost-cockpit/tests/NavTest.php::testLinksAreIconsAtEveryWidthWithNamesOff` |
| AC-3 | In the stylesheet an arrow is not seen (`opacity: 0`) except while its bar is under the pointer or holds the focus (`.topbar:hover`, `.topbar:focus-within`, `.projectbar:hover`, `.projectbar:focus-within`); one with `hidden` is not drawn; one with `aria-disabled="true"` is hidden but keeps its place, unless it has the focus; and inside `@media (hover: none)` the arrows are not drawn | `droost-cockpit/tests/NavTest.php::testArrowsAreSeenOnlyUnderPointerOrFocus` |
| AC-4 | The script the pages load takes `hidden` off a bar's two arrows only while the bar is wider than its place, measured with the arrows away; sets `aria-disabled` on each by whether links lie past its edge; and on a click of an arrow that is not `aria-disabled` scrolls its bar, with `behavior` `auto` when `prefers-reduced-motion: reduce` holds and `smooth` otherwise | `droost-cockpit/tests/NavTest.php::testScriptBringsArrowsOutAndScrollsTheBar` |
| AC-5 | With a mouse, in a pane 700 pixels wide and in one 375 pixels wide, with the names off: the cockpit's links are one row; no arrow is seen until the pointer is over the bar; then, with the row at its start, only ">" is seen; a press of ">" moves the row and "<" is seen too; at the row's end only "<" is seen; and no arrow's box meets a link's box that can be seen. With the names on at 375 pixels the same holds for the row of names | manual — only eyes can judge what is seen as the pointer comes and goes. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (a ticket's page) and a local server served with the cockpit's own cockpit.css, cockpit.js and droost-symbol.png, in frames 700 and 375 pixels wide inside a wider page, so the pointer was a mouse's. In both, with the names off: the cockpit's eleven links were one row (one top edge among them, by the script console); with the pointer off the bar both arrows had opacity 0; with it on the bar ">" was drawn at the row's end and "<" was not (visibility hidden, its place kept). At 700 a wheel moved the row 100 pixels and both arrows were drawn, the row faded at both edges; a press of ">" took it to its end (175 pixels), and once the focus had left ">" only "<" was drawn. At 375 one press of ">" took the row to its end (211 pixels): "<" was drawn, ">" stayed dimmed while it held the focus, and after a click elsewhere in the bar only "<" was drawn. At every step the script console compared each drawn arrow's box with the part of each link's box inside the row: none met. With the names on at 375: one row of names; only ">" with the pointer on the bar; a press moved it 48 pixels and both were drawn; Enter held on ">" took it to its end (886 pixels), and with the focus moved on only "<" was drawn; no arrow's box met a name's. The row of names there is 55 pixels between its arrows, beside the brand and the tools |
| AC-6 | With the keyboard alone, in a pane where the cockpit's row scrolls: Tab reaches an arrow, the arrows are seen while the focus is in the bar, and Enter or Space on ">" moves the row | manual — only a keyboard shows where Tab goes and what is then drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (a ticket's page) and a local server served with the cockpit's own cockpit.css, cockpit.js and droost-symbol.png, in a frame 700 pixels wide with the pointer outside it. The focus was put on the names' button by the script console; from there the keys were pressed: Shift+Tab put the focus on ">", drawn with the focus ring while the pointer was away; Enter moved the row to its end and "<" was drawn. The focus was put on the brand by the console; Tab went to "<", drawn with its ring; Space moved the row back to its start; Tab went on to Dashboard, whose name showed under it |
| AC-7 | In a row that scrolls, the name under an icon is seen whole on hover for the row's first link and for its last, and a click on the page just under the bars lands on the page, not on the bar | manual — only eyes can judge whether a label is whole. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (a ticket's page) and a local server served with the cockpit's own cockpit.css, cockpit.js and droost-symbol.png, in frames 375 and 700 pixels wide with a mouse's pointer. At 375, with the row at its start the pointer on Dashboard, the row's first link, showed "Dashboard" under it, beginning at the icon's edge, and with the row at its end the pointer on Release calendar, its last, showed "Release calendar" ending at the icon's edge; the console found each label's box inside the row's box on every side. At 700 the same for Release calendar at the row's end, and for Dashboard under the keyboard's focus. For a click under the bars: the console asked what lies at sixteen points 3 to 30 pixels under the bars, across the pane, and each was the page (main, or a breadcrumb's link), none the bar; the breadcrumb "Harbour Lights", 24 pixels under the bars, was what lay at its own place |
| AC-8 | At 827 and at 1400 pixels wide with the names off, the links of both bars fit, each bar is one row, and no arrow is seen with the pointer over the bar | manual — only eyes can judge that nothing is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (a ticket's page) and a local server served with the cockpit's own cockpit.css, cockpit.js and droost-symbol.png, in the pane at 1400 and at 827 pixels wide. At both the eleven links and the six fit (each row as wide as its place, by the console), the cockpit's bar was 52 pixels high and the project's 44, the two with their rule 97, and with the pointer on the cockpit's bar no arrow was drawn: all four were hidden |
| AC-9 | At 640 pixels and under with the names off, the stylesheet puts the cockpit's links and their two arrows on a row of their own under the brand and the tools, and lets the two bars scroll away with the page; with the names on it does neither | `droost-cockpit/tests/NavTest.php::testNarrowestPaneGivesIconsRowOfTheirOwn` |
| AC-10 | At 375, 640, 827 and 1400 pixels wide the page is no wider than the pane | manual — only a browser lays the page out. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (a ticket's page) and a local server served with the cockpit's own cockpit.css, cockpit.js and droost-symbol.png. The console read the document's scroll width: 375 in a frame 375 pixels wide and 640 in one 640 wide (names off, and at 375 with the names on too), 827 in the pane at 827, 1400 in the pane at 1400, and 375 in the pane's phone emulation at 375 |
| AC-11 | The mark in the cockpit's bar and on the sign-in page is an `img` with the class `brand__mark` and an empty `alt` whose file is `droost-symbol.png`; the tab's icon on both is the same file; the file is in `public/` and is a PNG; and `favicon.svg` and the gauge's drawing are gone from the templates and from `public/` | `droost-cockpit/tests/NavTest.php::testMarkIsTheDroostSymbol` |
| AC-12 | The pages' markup of the links is what it was: `NavTest`'s tests of each link's name, the open page's mark, the sections' dividers, the icons, the names' button and the count pass | `droost-cockpit/tests/NavTest.php::testEveryLinkKeepsItsNameForScreenReader`, `droost-cockpit/tests/NavTest.php::testOpenPageIsMarkedAndNoOtherIs`, `droost-cockpit/tests/NavTest.php::testNamedSectionHasDividerThatCarriesItsName`, `droost-cockpit/tests/NavTest.php::testEveryCoreEntryHasAnIconOfItsOwn`, `droost-cockpit/tests/NavTest.php::testUnknownIconNameDrawsTheDefaultIcon`, `droost-cockpit/tests/NavTest.php::testOneControlTurnsNamesOnAndTheBrowserKeepsIt`, `droost-cockpit/tests/NavTest.php::testCountStaysInItsLinkAfterTheName` |

## Test plan

`droost-cockpit/tests/NavTest.php`, the pages through the test kernel and
the stylesheet and the script read as text:

- AC-1: a new test over the two bars of a page.
- AC-2: `testLinksAreIconsAtEveryWidthWithNamesOff` held the bar that wraps
  and the list that breaks; it is rewritten to hold one row that scrolls.
  It fails against the stylesheet as it is.
- AC-3 and AC-4: new tests over the arrows' rules and the script's words.
- AC-9: `testNarrowestPaneGivesIconsRowOfTheirOwn` is rewritten for the
  row of links and arrows.
- AC-11: a new test over a page, the sign-in page and the file.
- AC-12: the other tests of `NavTest`.

By hand, in the desktop app's browser pane, on pages the test kernel
rendered (a ticket's page, Questions, the sign-in page) served by a local
server with the cockpit's own `cockpit.css`, `cockpit.js` and
`droost-symbol.png`: AC-5 to AC-8 and AC-10, in frames 375, 640 and 700
pixels wide with a mouse's pointer and in the pane at 827 and 1400, the
boxes measured by the script console as well as seen.

## Documentation

- `README.md`: the paragraphs on the two bars say one row that scrolls,
  the arrows, and what a screen with no hover gets.
- `docs/design.md`: a decision, dated, "A bar of links is one row that
  scrolls, with arrows", with what it replaces of TICKET-69's and
  TICKET-70's, how the labels are kept, what was turned down, and where
  the symbol came from and its licence.
- `docs/extending.md`: "An entry's icon is what a person sees first" says
  a bar with more entries than fit scrolls.
- `droost-cockpit/public/styleguide.html`: the masthead has the arrows
  and the symbol, and its comment says how the bar behaves.


## Realized

**Why it was built this way.** The decisions are in `docs/design.md`, "A
bar of links is one row that scrolls, with arrows". What the diff does not
show:

- The whole of it was built first outside the repository, on pages the
  test kernel rendered, before the plan was written: a scrolling row was
  turned down twice for cutting the labels off, and the plan had to know
  that the row's box could be given room for them. It can.
- Two things were found by looking, after the plan, and fixed inside its
  criteria. The label of a row's first link and of its last hung past the
  row's end and were cut there (by 5 pixels for "Dashboard", by 24 for
  "Release calendar"), so those two labels now begin and end at their
  icons. And a second press of an arrow while the row still glided moved
  it from where it had got to, so many quick presses moved it once; a
  press now goes on from where the last was headed.
- Whether a row is wider than its place is measured with the arrows away.
  The first try subtracted the arrows' width instead, which is wrong in
  the project's bar: there the project's name shrinks too when the arrows
  come, so the row does not lose all of what they take.
- The rule between the project's name and its links was the row's own
  start edge. The row's box now reaches past that edge, so the rule is
  the end edge of the name or the switch, as high as the bar.
- At 640 pixels and under, the cockpit's icons keep their own row. The
  request said one row that scrolls, and it is one row; beside the brand
  and the tools it would have shown two icons at 375 pixels. This is the
  part of the plan the owner is most likely to want to look at.
- `overflow-x: clip` on the masthead at 640 pixels and under is gone: the
  row's box now cuts a label at its own edge, and reaches no further than
  the bar's own padding, so nothing widens the page.
- The picture is the website's transparent copy and not `logo.png`
  itself, which is on white and would be a white square in the dark
  theme. Nothing was drawn or redrawn: it was cut to its edges and
  scaled. The symbol has Drupal's drop in it, as the project's logo does.

**What was built, and where.**

- `droost-cockpit/public/cockpit.css`: `.nav` with room for the labels and
  no clicks of its own; the fade begins past the arrow; `.nav__arrow` and
  its states; the rule after the project's name; the two rules that let a
  bar and a list wrap are gone; the first and last labels; five rules in
  the 640-pixel block; the gauge's three colour rules are gone.
- `droost-cockpit/public/cockpit.js`: `arrowsOf`, `fitNav`, `stepNav`;
  `markCut` tells the arrows; a click on `[data-nav-arrow]`.
- `droost-cockpit/templates/_ui.html.twig`: `nav_arrow(edge)`;
  `templates/base.html.twig`: the four arrows; `templates/_icons.html.twig`:
  `brand_mark()` prints the picture; both pages' tab icon.
- `droost-cockpit/public/droost-symbol.png` (96 by 96, 15 KB), and
  `public/favicon.svg` removed.
- `droost-cockpit/public/styleguide.html`: the arrows, the picture, the
  comments.
- `droost-cockpit/tests/NavTest.php`: 15 tests where there were 11. Two
  that held TICKET-70's behaviour are rewritten:
  `testLinksAreIconsAtEveryWidthWithNamesOff` held a bar that wraps and a
  list that breaks, and now holds one row that scrolls and the two labels
  at the row's ends; `testNarrowestPaneGivesIconsRowOfTheirOwn` held the
  links alone on their row and the masthead clipped, and now holds the
  links with their arrows after a line of no height. Four are new:
  `testEachBarHasTwoArrowsBesideItsLinks`,
  `testArrowsAreSeenOnlyUnderPointerOrFocus`,
  `testScriptBringsArrowsOutAndScrollsTheBar`, `testMarkIsTheDroostSymbol`.
  The other nine are untouched. Run against the code as it was, those six
  failed and the nine passed.
- `README.md`, `docs/design.md`, `docs/extending.md`.
- TICKET-78 is filed in the backlog for the row of names in a narrow pane.

**How to check.**

- `ddev exec -d /var/www/html/droost-cockpit vendor/bin/phpunit tests/NavTest.php`.
- In the cockpit, signed in, with a mouse: narrow the pane to about 700
  pixels. The cockpit's icons stay one row and fade at the right; put the
  pointer on the bar and ">" appears; press it and the row moves, "<"
  appears and ">" goes. Tab from the brand reaches "<". Point at the first
  and the last icon: each name is whole. Under 640 pixels the icons are a
  row under the brand, scrolling the same way. The mark at the top left,
  on the sign-in page and on the tab is the drop with the rocket.

**Not verified.** It was looked at in one browser (the desktop app's
browser pane, Chromium), in the light theme, on pages the test kernel
rendered and a local server served: the running cockpit was left alone.
Safari and Firefox were left out, and so were the dark theme (the symbol
alone was laid over a dark square and read well), a screen reader, a real
phone and a real finger: the pane's phone emulation at 375 pixels drew no
arrows and its row moved under a wheel. Reduced motion was read in the
script and held by a test; the system setting was left as it was. The
tab's icon was read from the page's head; the tab itself is outside what
the pane shows. The project's bar was watched with one project's name;
the switch of several projects is in the style guide's page, which was
opened at 827 pixels only. A link that is half under the fade shows a
label cut at the row's edge when the pointer is on it: seen once at 700
pixels ("Agents"), and left as it is. Right-to-left pages are handled in
the script and were left untried.
