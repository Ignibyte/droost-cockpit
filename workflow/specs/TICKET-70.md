# TICKET-70: The links across the top are icons at every width, not only on a wide screen

## Summary

TICKET-69 made the links of the two bars icons, but only on a screen wider
than 1100 pixels; under that the bars are names with no icon. The owner
reads the cockpit in a pane 827 pixels wide, sees names, and said on
2026-12-17: "we didnt do the icons yet in the top which we should do". The
two bars are to be icons at every width.

What is built, in the stylesheet alone:

- **The icons' rules are under no width.** The rules TICKET-69 wrote
  inside `@media (min-width: 1101px)` come out of it, unchanged: each link
  is its icon in a square, its name is its text hidden from sight only and
  shown under the icon on hover and on keyboard focus, a count is a badge
  on the icon's corner, the open page keeps its mark, and all of it holds
  only while the names are off.
- **The button that turns the names on is there at every width.** The
  line that hid it at 1100 pixels and under goes. The script, the key
  `cockpit.links` and the inline script in the head are not touched.
- **With the names on, a narrow pane is as it is today:** names with no
  icon at 1100 pixels and under, the bar scrolling sideways and fading at
  the edge that has more. The rule that takes the icons away there now
  holds only while the names are on.
- **A bar of icons still does not scroll**, since a scrolling bar cuts the
  labels off: a bar with more icons than fit takes another row, as on a
  wide screen. So that it can, a list of links may now break across rows
  (today a list is one piece, and one wider than its bar would run off the
  page).
- **At 640 pixels and under, with the names off,** the cockpit's links are
  a row of their own under the brand and the tools, so a row holds as many
  icons as the pane is wide; and the two bars scroll away with the page
  instead of staying at its top, as they already do in a short pane,
  because on a phone they are three or four rows.
- At 900 and 640 pixels the brand's name, the person's name and the
  project's name or switch behave as today.

Left out, by name:

- **A column of links down the side.** The decision that the links run
  across the top stands.
- **New markup, new script, new icons, a new dependency.** The pages'
  markup and `cockpit.js` are as they are.
- **A bar of icons that scrolls sideways.** It would cut the labels off at
  its edge; TICKET-69 turned it down and that stands.
- **Names on hover for a touch screen.** A finger does not hover: the
  button turns the names on.
- **The version** is not raised: that is the owner's.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where are the icons' rules, and what holds them to a wide screen? | one block, `@media (min-width: 1101px)`, every rule of which begins with `:root:not([data-links="names"])` | `droost-cockpit/public/cockpit.css::@media (min-width: 1101px) {`, `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .nav__label {` |
| What do the bars do at 1100 pixels and under today? | the icons are taken away and the button is hidden; the names stay, and a bar wider than the pane scrolls sideways | `droost-cockpit/public/cockpit.css::.nav__icon { display: none; }`, `droost-cockpit/public/cockpit.css::.topbar__tools > .links-toggle { display: none; }`, `droost-cockpit/public/cockpit.css::overflow: auto hidden;` |
| How is the edge with more links marked? | the script sets `is-cut-start` and `is-cut-end` on a bar that scrolls, on load, on scroll and when the bar's size changes, and the stylesheet fades that edge | `droost-cockpit/public/cockpit.js::nav.classList.toggle('is-cut-end', most > 1 && at < most - 1);`, `droost-cockpit/public/cockpit.css::.nav.is-cut-end {` |
| Does the script need to know the width? | no: turning the names on or off already measures each bar again, at any width | `droost-cockpit/public/cockpit.js::all('[data-nav]').forEach(function (nav) { showCurrent(nav); markCut(nav); });` |
| What changes at 900 pixels and under? | the brand's name and the person's name go; nothing of the links | `droost-cockpit/public/cockpit.css::.brand__name { display: none; }` |
| What changes at 640 pixels and under? | smaller gaps, and the project's name or switch is at most 8.5rem wide | `droost-cockpit/public/cockpit.css::.project-switch .select, .projectbar__name { max-width: 8.5rem; }` |
| Can a bar of icons take a second row today? | the bar wraps, but each list in it is one piece that does not, so a list wider than its bar runs past it | `droost-cockpit/public/cockpit.css::.nav__list { display: flex; flex: none;` |
| How large is a link drawn as an icon? | a square a quarter rem wider than the bar's link height; for a finger the link height is 2.75rem in both bars | `droost-cockpit/public/cockpit.css::width: calc(var(--link-height) + .25rem); padding-inline: 0;`, `droost-cockpit/public/cockpit.css::.topbar { --bar-height: 3.5rem; --link-height: 2.75rem; }` |
| Do the bars ever leave the top of the page? | yes: in a pane 480 pixels high or less they scroll away with the page | `droost-cockpit/public/cockpit.css::/* A pane too short to give a fifth of itself to links: they scroll away with the page. */` |
| Which test holds the width rule today? | `NavTest`: one test holds the icons' rules inside the wide block, one holds the narrow screen as names with no icon and no button | `droost-cockpit/tests/NavTest.php::public function testNamesAreHiddenFromSightOnlyOnWideScreenWithNamesOff(): void`, `droost-cockpit/tests/NavTest.php::public function testNarrowScreenIsAsItWas(): void` |
| Where is the project's switch drawn? | at the start of the project's bar, when there is more than one project; one project shows its name there | `droost-cockpit/templates/base.html.twig::<form class="project-switch" method="post" action="{{ path('cockpit_switch') }}">` |
| Which documents state the width? | the README, the extension guide, the decision, and a comment in the style guide's page | `README.md::On a screen wider than 1100 pixels the links are icons.`, `docs/extending.md::At 1100 pixels and under, the links are their names with no icon, as`, `docs/design.md::- *A narrow pane is as it was:* names, no icons, scrolling.`, `droost-cockpit/public/styleguide.html::On a wide screen the` |
| Was a bar of icons that scrolls, or a name that grows in the bar, considered before? | both turned down in TICKET-69's decision | `docs/design.md::- *A bar of icons does not scroll.*`, `docs/design.md::the names` |
| Is a sideways clip used anywhere already? | no | `none: overflow-x: clip` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | In the stylesheet, the rules that draw a link as its icon are under no `@media` rule: the rule that hides a link's name from sight, the rule that shows it for `.nav__link:hover` and `.nav__link:focus-visible`, the link's square, the count's badge and the bar that wraps. Each holds only while the page's root has no `data-links="names"`, and the name is hidden without `display: none` or `visibility: hidden`. The stylesheet has no `@media (min-width: 1101px)` | `droost-cockpit/tests/NavTest.php::testLinksAreIconsAtEveryWidthWithNamesOff` |
| AC-2 | No rule of the stylesheet hides the button `.links-toggle`, and no rule hides a link's icon `.nav__icon` except one inside `@media (max-width: 1100px)` that holds only while the root has `data-links="names"` | `droost-cockpit/tests/NavTest.php::testNamesOnInNarrowPaneIsAsItWasAndTheControlStays` |
| AC-3 | At 827 pixels wide with the names off, each link of both bars is seen as its icon alone, each bar in one row; a link's name appears in a label under its icon when the pointer is on it and when the keyboard's focus is on it; the open questions' count is a badge on the Questions icon; and the open page is marked in its bar | manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (a ticket's page, Questions) and a local server served with the cockpit's own cockpit.css and cockpit.js: at 827 pixels with names off, the cockpit's eleven links were icons in one row and the project's six in one row under it, the two bars 97 pixels high and no name in them; the pointer on Agents showed a dark label with the name under the icon; five presses of Tab from the brand put the focus ring on Scratchpad with its label under it; the open questions' 1 was a blue badge on the corner of the Questions icon; on Questions that icon was a filled square, and on a ticket's page Tickets was underlined in the project's bar |
| AC-4 | At 640 and at 375 pixels wide with the names off, the links are icons, a bar with more icons than fit in a row takes another row, the page is no wider than the pane, and every link, the project's name or its switch, and the bar's tools (the names' button, the theme's, the account, sign out) are inside the pane | manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (a ticket's page, Questions) and a local server served with the cockpit's own cockpit.css and cockpit.js: at 640 and at 375 pixels with names off, as a touch phone (the pane's emulation) and again in a frame of each width with a mouse's pointer, with the project's name and with a switch of two projects put in its place. At 640 the cockpit's icons were one row under the brand and the tools and the project's one row; at 375 the cockpit's were three rows and the project's two beside the name or the switch. Each time the document's scroll width was the pane's width, and a script that measured every link, button and select of the bars, and the project's name, found none with its box outside the pane or with no width |
| AC-5 | At 640 pixels and under with the names off, the stylesheet puts the cockpit's links on a row of their own in their bar and lets the two bars scroll away with the page; with the names on it does neither | `droost-cockpit/tests/NavTest.php::testNarrowestPaneGivesIconsRowOfTheirOwn` |
| AC-6 | With the names on, at 1100 pixels and under, the bars are as they were before this ticket: names with no icon, a bar wider than the pane scrolling sideways and faded at the edge that has more. The button is there, shows as pressed, and turns the icons back on; the page loaded again comes up in the state chosen | `droost-cockpit/tests/NavTest.php::testNamesOnInNarrowPaneIsAsItWasAndTheControlStays`; and manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane (Chromium, light theme), on pages the test kernel rendered for the demo's admin (a ticket's page, Questions) and a local server served with the cockpit's own cockpit.css and cockpit.js: at 827 pixels a click on the button beside the theme's turned the names on: both bars were names with no icon, the cockpit's bar scrolled and was faded at its end (the class is-cut-end), the button was drawn pressed and localStorage held cockpit.links = names; a ticket's page loaded after came up with names on. At 375 pixels the same: names, no icons, both bars scrolling and faded at their ends, the button in the pane; a click on it turned the icons back on, localStorage held icons, and a page loaded after came up with icons |
| AC-7 | A link drawn as an icon is no smaller than it is today: its width is the bar's link height and a quarter rem, its height the bar's link height, and for a finger (`pointer: coarse`) the link height of both bars is 2.75rem | `droost-cockpit/tests/NavTest.php::testIconLinkIsNoSmallerThanItWas` |
| AC-8 | The pages' markup of the bars is what it was: the tests that hold each link's name for a screen reader, the open page's mark, the sections' dividers, the icons and the one button pass with no line of them changed, and the test that holds the count in its link changes only in where it looks in the stylesheet for the badge's rule | `droost-cockpit/tests/NavTest.php::testEveryLinkKeepsItsNameForScreenReader`, `droost-cockpit/tests/NavTest.php::testOpenPageIsMarkedAndNoOtherIs`, `droost-cockpit/tests/NavTest.php::testNamedSectionHasDividerThatCarriesItsName`, `droost-cockpit/tests/NavTest.php::testEveryCoreEntryHasAnIconOfItsOwn`, `droost-cockpit/tests/NavTest.php::testUnknownIconNameDrawsTheDefaultIcon`, `droost-cockpit/tests/NavTest.php::testOneControlTurnsNamesOnAndTheBrowserKeepsIt`, `droost-cockpit/tests/NavTest.php::testCountStaysInItsLinkAfterTheName` |

## Test plan

`droost-cockpit/tests/NavTest.php`, the stylesheet read as text:

- AC-1: the test that held the icons' rules inside the wide block is
  rewritten to hold them outside every `@media` block. It fails against
  the stylesheet as it is.
- AC-2 and AC-6 (the rules): the test that held the narrow screen as names
  with no icon and no button is rewritten: the icon is hidden only with the
  names on, the button is hidden nowhere, and the bar's own rule still
  scrolls sideways. It fails against the stylesheet as it is.
- AC-5 and AC-7: new tests over the 640-pixel block and the link's square.
- AC-8: the other tests of `NavTest`, untouched but for where the count's
  test finds the badge's rule (it looked inside the wide block, which is
  gone), and `PagesTest`.

By hand, in the desktop app's browser pane, on pages the test kernel
rendered (a ticket's page, Questions) served by a local server with the
cockpit's own `cockpit.css` and `cockpit.js`: AC-3 at 827 pixels; AC-4 at
640 and 375, measured by the script console as well as seen, once with the
project's name and once with the switch put in its place; AC-6 at 827 and
375 with the names on.

## Documentation

- `README.md`: the paragraph on the two bars says the links are icons at
  every width, what the names' button does in a narrow pane, and what
  happens at 640 pixels and under.
- `docs/extending.md`: "An entry's icon is what a person sees first" loses
  its 1100 pixels.
- `docs/design.md`: the decision "The links are icons on a wide screen" is
  amended, dated, with what changed, why, and what was turned down.
- `droost-cockpit/public/styleguide.html`: the comment that says "On a wide
  screen".


## Realized

**Why it was built this way.** The decisions are in `docs/design.md`, "The
links are icons at every width". What the diff does not show:

- The rules for the icons are TICKET-69's, word for word, moved out of
  `@media (min-width: 1101px)`. One is new among them: a list of links may
  shrink and break across rows. Without it a bar wrapped but each list in
  it did not, and at 375 pixels the first list of seven icons ran 38
  pixels past the pane. That was found by looking, before the plan.
- At 827 pixels, the owner's pane, nothing else was needed: eleven icons
  and six fit in a row each, and the two bars are the 97 pixels high they
  were.
- With the names on, nothing is new at any width. At 1100 pixels and under
  the icon beside a name is still taken away, by the rule that did it
  before, which now begins with `:root[data-links="names"]`.
- The names' button is now in a narrow pane's tools, 40 pixels more of
  them (44 for a finger). With the names on at 375 pixels the cockpit's
  bar of names therefore has 107 pixels to scroll in, where it had about
  150.
- At 640 pixels and under with the names off, three lines: the bars are
  `position: relative`, not sticky, so they leave with the page and their
  labels still lie over it, and clip sideways, the cockpit's bar wraps, and its links
  take the row under the brand and the tools. In the markup and for the
  keyboard the links still come before the tools; only the eye sees them
  under.
- Between 641 and about 800 pixels eleven icons do not fit beside the
  brand and the tools, and the cockpit's bar is two rows (three for a
  finger), still at the page's top.
- The script was not touched: turning the names on or off already
  measures each bar again, at any width.
- The run was begun twice. The first plan's AC-8 said the test of the
  count would pass with no line changed, and that test looked for the
  badge's rule inside the wide block this ticket removes. The run was
  given up, the criterion reworded to say so, and the plan approved again
  on the same words of the owner; nothing else in the plan changed.
- Each new test was run against the stylesheet as it was, and five of
  `NavTest`'s eleven failed: the four on width and size, and the count's.

**What was built, and where.**

- `droost-cockpit/public/cockpit.css`: the icons' block, out of its media
  rule, with `.nav__list` able to break; the 1100-pixel block, one rule
  for the names; three rules in the 640-pixel block; two comments.
- `droost-cockpit/public/styleguide.html`: two sentences.
- `droost-cockpit/tests/NavTest.php`: 11 tests where there were 9. Two
  rewritten (`testLinksAreIconsAtEveryWidthWithNamesOff`,
  `testNamesOnInNarrowPaneIsAsItWasAndTheControlStays`), two new
  (`testNarrowestPaneGivesIconsRowOfTheirOwn`,
  `testIconLinkIsNoSmallerThanItWas`), and the count's test finds the
  badge's rule among the rules under no width.
- `README.md`, `docs/extending.md`, `docs/design.md`.

**How to check.**

- `ddev exec -d /var/www/html/droost-cockpit vendor/bin/phpunit tests/NavTest.php`.
- In the cockpit, signed in, in a pane about 830 pixels wide: both bars
  are icons; point at one, or press Tab to it, and its name is under it;
  the button beside the theme's brings the names back, scrolling, and the
  next page keeps them. Narrow the pane under 640 pixels with the names
  off: the cockpit's icons are a row under the brand, nothing runs off
  the side, and the bars scroll away with the page.

**Not verified.** It was looked at in one browser (the desktop app's
browser pane, Chromium), in the light theme, on pages the test kernel
rendered and a local server served; not in the running cockpit, not in
Safari or Firefox, not in the dark theme, not with a screen reader, and
not on a real phone: a finger's sizes were the pane's emulation of one.
`overflow-x: clip` is not known to Safari before 16; there a label at the
pane's edge may let the page scroll sideways while it shows. A label cut
at the pane's edge was not staged. The label under an icon was seen at
827 pixels only, not at 640 or 375. With the names on, 640 pixels was not
looked at (827 and 375 were). The switch was a select of two projects
put into the rendered page by hand, not one the cockpit drew. Widths
between 641 and 826 were worked out from the measurements, not looked
at.
