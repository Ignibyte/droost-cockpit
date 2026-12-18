# TICKET-78: With the names on in a pane 640 pixels wide and under, the cockpit's row of names has 55 pixels between its arrows

## Summary

With the links' names turned on, in a pane 640 pixels wide and under and
with a mouse, the cockpit's row of names stands beside the brand and the
tools with an arrow at each end. At 375 pixels that leaves it 55 pixels:
one name, or part of one. The ticket asks that at least two whole names
are seen there, and that the plan chooses how.

**What is chosen: the names get the row of their own that the icons
have.** At 640 pixels and under, with the names on, the cockpit's bar
breaks once after the brand and the tools, and the names and their two
arrows are the row under it, the whole pane wide. It is the same five
rules the icons have there, said again for the names: the bar wraps once
with no gap between its rows, a line of no height is the break, the row
and its arrows come after it, and the bars scroll away with the page
instead of staying at its top, since they are three rows again. At 375
pixels with a mouse the row is then about 279 pixels between its arrows,
which is two whole names and most of a third, where it was 55.

The rules are added beside the icons' and the icons' are left word for
word, so with the names off nothing changes, at any width and any height.
Above 640 pixels nothing changes with the names on either. The arrows, the
fade at the edge with more, the script, the markup and every link's name
are untouched: the row is the same row, in another place.

**What is turned down.**

- *Drawing no arrows at 640 pixels and under.* It gives the row back the
  107 pixels it had before the arrows, which the ticket already calls
  little: one name and part of another at 375 pixels. And the owner asked
  for the arrows by name.
- *Arrows that lie over the row's ends.* Turned down in TICKET-77 for
  covering a link, and it leaves 107 pixels here too.
- *Taking the brand or the tools away to make room.* The tools hold the
  button that turns the names off again.
- *Names that wrap to a second row of names.* TICKET-77 made a bar's links
  one row at every width.
- *Keeping the bars at the top of the page with the names on.* Three rows
  of bars in so narrow a pane is what the icons' rule already answers, and
  the names get the same answer.

Left out: the project's bar, which has no brand and no tools beside its
row and is as it was; a screen with no hover, where no arrow is drawn and
the row now simply has the pane's width; the script and the markup.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| what gives the icons a row of their own at 640 pixels and under? | five rules in the stylesheet's block for that width, each only while the names are off | `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .topbar > .nav { order: 2; flex-basis: 0; }`, `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .topbar::after { content: ""; order: 1; flex-basis: 100%; }` |
| where do the arrows go in that row? | after the break, at the row's two ends | `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .topbar > .nav__arrow { order: 2; }` |
| what do the bars do there? | they leave the top of the page | `droost-cockpit/public/cockpit.css:::root:not([data-links="names"]) .masthead { position: relative; }` |
| is there any rule for the names at that width? | none: with the names on, the row stays beside the brand and the tools | `none: :root[data-links="names"] .topbar` |
| how are the names on told from the names off? | an attribute on the root, set before paint and by the button | `droost-cockpit/public/cockpit.js::root.setAttribute('data-links', 'names')` |
| where are the arrows in the markup? | two buttons in the bar, outside the nav, before and after it | `droost-cockpit/templates/base.html.twig::<nav class="nav" aria-label="Cockpit" data-nav>` |
| are the arrows drawn on a screen with no hover? | no | `droost-cockpit/public/cockpit.css::.nav__arrow { display: none; }` |
| which tests hold that the names do not get the row? | two of `NavTest`: one asks that only a names-off rule wraps a bar, the other that only a names-off rule in that block places anything | `droost-cockpit/tests/NavTest.php::With names on it does neither: the bars are two, and stay.`, `droost-cockpit/tests/NavTest.php::says otherwise holds with names off only` |
| what did TICKET-77 decide of this? | the names stay beside the brand and the tools, and this ticket asks what should become of it | `docs/design.md::TICKET-78 asks what should become of it.` |
| what does the README say of the narrowest pane? | the icons and their arrows are a row of their own; of the names, only that the row scrolls between its arrows | `README.md::icons and their arrows are a row of their own under the brand and the` |
| does the style guide's page have the bars, to look at one in a browser? | yes | `droost-cockpit/public/styleguide.html::<header class="masthead">` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | In the stylesheet's block for 640 pixels and under, the names turned on have the five rules the icons have there, each under `:root[data-links="names"]` and each declaring what its twin declares: the cockpit's bar wraps with no gap between its rows, a line of no height breaks it after the brand and the tools, the row of links and its two arrows come after the break, and the bars are no longer held at the top of the page | `droost-cockpit/tests/NavTest.php::testNarrowestPaneGivesNamesTheRowTheIconsHave` |
| AC-2 | With the names off nothing changes: the icons' five rules in that block are word for word what they were, every rule added by this ticket begins with `:root[data-links="names"]`, and no rule that holds at every width is added, taken away or changed | `droost-cockpit/tests/NavTest.php::testNarrowestPaneGivesNamesTheRowTheIconsHave`, `droost-cockpit/tests/NavTest.php::testNarrowestPaneGivesIconsRowOfTheirOwn` |
| AC-3 | Above 640 pixels nothing changes with the names on: outside that block no rule under the names on wraps a bar, orders a row or moves the bars from the top of the page, and a rule in that block that does any of these and has no twin among the icons' rules fails the test | `droost-cockpit/tests/NavTest.php::testNarrowestPaneGivesNamesTheRowTheIconsHave`, `droost-cockpit/tests/NavTest.php::testNamesOnInNarrowPaneIsAsItWasAndTheControlStays` |
| AC-4 | The arrows and the names are as they were: each bar still has its two arrows as buttons with their accessible names, outside the nav and at its two ends, seen only under the pointer or the focus and not drawn on a screen with no hover, and every link still has its name as its text | `droost-cockpit/tests/NavTest.php::testEachBarHasTwoArrowsBesideItsLinks`, `droost-cockpit/tests/NavTest.php::testArrowsAreSeenOnlyUnderPointerOrFocus`, `droost-cockpit/tests/NavTest.php::testEveryLinkKeepsItsNameForScreenReader` |
| AC-5 | With the names on at 375 pixels wide and a mouse, the cockpit's row of names shows at least two whole names at a time between its arrows | manual — a test reads markup and rules and cannot measure a row. Measured on 2026-12-18 by the agent that built this, in a desktop browser with a mouse, on the style guide's page (`droost-cockpit/public/styleguide.html`, which has the two bars and runs the cockpit's script) in a frame 375 pixels wide with the names on: the row of names is under the brand and the tools, 279 pixels between its arrows (the arrows at 16 to 40 and 335 to 359, the row from 48 to 327), and Dashboard (48 to 138), Questions with its count (140 to 250) and Agents (252 to 317) are whole in it, the last 14 pixels of Agents under the fade; with the stylesheet as it was the row was 99 pixels on that page and held Dashboard alone. At 320 pixels the row is 224 pixels and holds Dashboard and Questions whole. The page was no wider than its frame at any of the widths |
| AC-6 | `docs/design.md` says that the names get a row of their own at 640 pixels and under as the icons have, and names what was turned down: drawing no arrows there, arrows over the row's ends, taking the brand or the tools away, and names on a second row; the README says where the names are in the narrowest pane | `droost-cockpit/tests/NavTest.php::testDocumentsSayNamesGetRowOfTheirOwn` |

## Test plan

- `droost-cockpit/tests/NavTest.php`: a new test for AC-1 to AC-3 reads
  the stylesheet's block for 640 pixels and under and the rules outside
  it. Two tests there held that the names do not get the row; their two
  loops are changed to hold what holds now (a rule that wraps or places a
  bar is the icons', or its twin for the names in that one block), and
  nothing else in them changes. A new test for AC-6 reads the documents.
  AC-4 is held by the tests that hold it today, untouched:
  `testEachBarHasTwoArrowsBesideItsLinks`,
  `testArrowsAreSeenOnlyUnderPointerOrFocus` and
  `testEveryLinkKeepsItsNameForScreenReader`.
- By hand, in a browser, AC-5: a test reads markup and rules and cannot
  measure a row. The style guide's page, which has the two bars, is
  opened in a frame 375 pixels wide in a desktop browser (so the frame is
  375 pixels to the stylesheet and the pointer is a mouse), the names are
  turned on, and the row and each name's edges are measured; the same at
  320, 640 and 641 pixels, and with the names off at each, against the
  stylesheet as it was.

## Documentation

- `docs/design.md`: the decision, with what was chosen and what was
  turned down, and the line that says TICKET-78 asks what should become of
  the row
- `README.md`: the paragraph on the names in "The links", which says where
  the row is in the narrowest pane

## Realized

**Why it is built this way.** The ticket leaves the choice to the plan,
and names two ways and "something else". The names get the row the icons
have, because it is the one of them that meets the ticket's first
criterion: with no arrows drawn the row has the 107 pixels it had before
TICKET-77, which is one name and part of another. The row is given by
saying the icons' five rules again under the names on, and not by taking
the condition off the icons' rules: a rule without the condition weighs
less than one with it, and in a pane that is both narrow and short the
short pane's own rule for the bars would then have won over it, with the
names off: the bars there would no longer be drawn above the page, which
the labels under the icons rely on. Said again, the icons' rules are word
for word what they were.

**What was built, and where.**

- `droost-cockpit/public/cockpit.css`: five rules in the block for 640
  pixels and under, each under `:root[data-links="names"]`. Nothing else
  in the stylesheet, the script or the templates changed.
- `droost-cockpit/tests/NavTest.php`: two new tests (the twins, and the
  documents). Two tests held that the names do not get the row, which is
  what this ticket changes; one loop in each now holds what is so: a rule
  that wraps or places a bar is the icons', or its twin for the names in
  that one block. The other thirteen are untouched, and all seventeen
  pass.
- `docs/design.md` and `README.md` say where the names are and what was
  turned down.

**What changed at which widths.**

| Pane | Names off | Names on |
|---|---|---|
| over 640 pixels | nothing | nothing |
| 640 pixels and under, with a mouse | nothing | the names and their two arrows are a row of their own under the brand and the tools, and the bars scroll away with the page |
| 640 pixels and under, no hover | nothing | the same row, with no arrows drawn, the pane wide |

**How to check it.**

- `ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter NavTest'`.
- In a browser with a mouse: open any page of the cockpit (or
  `/styleguide.html`), turn the names on with the button beside the
  theme's, and narrow the window to 375 pixels.

**What a person must look at, because no test can.** The tests read the
stylesheet's rules and the page's markup; none of them draws a page.

- That the row of names at 375 pixels reads well in the cockpit itself:
  two or three whole names, the arrows at its two ends when the pointer is
  over the bar, and the fade at the end with more. It was measured on the
  style guide's page only, whose links are six with short names; the
  cockpit's own bar has more links and its own names.
- That the arrows still come and go under the pointer and the focus, and
  move the row, in that place.
- That the bars leaving the top of the page with the names on, at 640
  pixels and under, is wanted. It is what the icons do there, and it is
  the one thing here a person may want otherwise.
- A phone, or any screen with no hover: nothing here was looked at on
  one.
