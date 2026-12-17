# TICKET-69: The navigation is icons: each entry is its icon, with its name on hover and for a screen reader

## Summary

Every entry of the navigation has an icon beside its name. The owner wants
the navigation to be icons only, if possible, so the pages get the width:
with Scratchpad, To-do, Vault and an extension's pages added, the cockpit's
bar of links is longer than a pane and scrolls sideways.

The cockpit has no column of links, and gets none: its links run across the
top in two bars, because it is mostly read in a pane beside a conversation
(`docs/design.md`, "Links across the top, not down the side"). So the rail
is each of those two bars, with every link drawn as its icon alone.

What is built:

- **Icons only, on a wide screen.** Above 1100 pixels each link of the two
  bars is its icon in a square, and its name is not shown in the bar. The
  name is still the link's text, hidden from sight only, so it is the
  link's name for a screen reader as it is today. On hover and on keyboard
  focus the name is shown in a small label under the icon. No `title` is
  put on a link.
- **A section is told apart** by a divider before its list: a thin rule
  that carries the section's name (`title`, shown on hover), while the
  list keeps the name as its `aria-label`. The project's own bar starts
  with the project's name, as today, and has no divider.
- **A count** (open questions) is a small badge on the icon's corner.
- **The current page** keeps `aria-current="page"` and its look: the
  filled square in the cockpit's bar, the underline in the project's.
- **Every core entry has an icon of its own**, as now, and a test holds
  that no two are alike. An icon name that does not exist draws a named
  default icon, a rounded square with a dot, where a bare dot is drawn
  today.
- **One control turns the names back on**: a button in the cockpit's bar,
  beside the theme's. With names on, the bars are as they are today: icon
  and name, scrolling sideways when wider than the pane. The browser keeps
  the choice (`localStorage`, `cockpit.links`); nothing is kept on the
  account. One inline script in the page's head, allowed by its hash in the
  content security policy as the theme's is, applies the choice before the
  page is painted, so the other state is never drawn first.
- **A narrow screen is as today.** At 1100 pixels and under, the links are
  their names with no icon and the bar scrolls sideways; the control is
  not shown there, since the names are.

Left out, by name:

- **A column of links down the side.** The decision that the links run
  across the top stands.
- **A choice kept on the account**, or one the cockpit knows of: the
  browser keeps it.
- **New icons for the entries.** Each core entry already has its own; only
  the default icon and the control's icon are drawn.
- **Names on hover for a touch screen.** A finger does not hover: on a wide
  touch screen a person sees icons, and the control turns the names on.
- **The version** is not raised: that is the owner's.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Where is the navigation drawn? | two bars in the masthead, each a `nav` of lists the macro `nav_list` draws: an icon, the name in `nav__label`, a count in `nav__count` | `droost-cockpit/templates/base.html.twig::<nav class="nav" aria-label="Cockpit" data-nav>`, `droost-cockpit/templates/_ui.html.twig::<span class="nav__label">{{ link.item.label }}</span>` |
| Is there a column of links to make narrower? | no: the links run across the top by a decision, and a test holds that nothing stands beside a page | `docs/design.md::**Links across the top, not down the side.**`, `droost-cockpit/tests/PagesTest.php::self::assertSelectorNotExists('.shell > aside, .sidebar');` |
| How is a section told apart today? | a list after a list has a rule at its start, and a named section's list has the name as its `aria-label` | `droost-cockpit/public/cockpit.css::.nav__list + .nav__list { /* a rule between two groups */`, `droost-cockpit/templates/_ui.html.twig::<ul class="nav__list"{% if section %} aria-label="{{ section }}"{% endif %}>` |
| How is the current page marked? | `aria-current="page"` and the class `is-active`, which the stylesheet draws | `droost-cockpit/templates/_ui.html.twig::{% if link.active %} aria-current="page"{% endif %}`, `droost-cockpit/public/cockpit.css::.nav__link[aria-current="page"] { color: var(--ck-primary-active);` |
| Where do the entries and their icons come from? | `CoreNav` and each extension's `NavItem`s, whose icon is a name in the icons' template; its default is `link` | `droost-cockpit/src/Web/CoreNav.php::yield new NavItem('Dashboard', 'cockpit_dashboard', [], 'dashboard', '', 0);`, `droost-cockpit/src/Extension/NavItem.php::public readonly string $icon = 'link',` |
| What is drawn for an icon name that does not exist? | a small dot | `droost-cockpit/templates/_icons.html.twig::An unknown name prints a small dot.` |
| What happens to the bars on a narrow screen today? | at 1100 pixels and under the icons go and the names stay; a bar wider than the pane scrolls sideways | `droost-cockpit/public/cockpit.css::/* A narrower pane: the links lose their icons first, then the names beside them go. */`, `droost-cockpit/public/cockpit.css::overflow: auto hidden;` |
| How does the browser keep a choice without a flash? | the theme: `localStorage`, and one inline script in the head, allowed by its hash | `droost-cockpit/src/Http/PageHeaders.php::public const INLINE = [`, `droost-cockpit/public/cockpit.js::var THEME_KEY = 'cockpit.theme';` |
| Does a test hold which inline scripts a page has? | yes: only the theme's | `droost-cockpit/tests/ScratchpadTest.php::'no inline script but the theme\'s'` |
| Is there a way to hide text from sight only? | yes | `droost-cockpit/public/cockpit.css::.visually-hidden { position: absolute !important;` |
| Is there a control like it in the bar? | the theme's button, among the bar's tools | `droost-cockpit/templates/base.html.twig::data-theme-toggle aria-label="Theme"` |
| Is anything of this there already? | no | `none: nav__divider`, `none: cockpit.links` |
| Which tests read the bars? | `PagesTest`, by `.nav__label`, `.nav__list` and `aria-current` | `droost-cockpit/tests/PagesTest.php::public function testLinksAreTwoBarsAcrossTheTop(): void` |
| Which documents describe the bars and an entry's icon? | the README's pages section, the decision, and the extension guide's row for `NavProviderInterface` | `README.md::The links to these pages run across the top, in two bars`, `docs/extending.md::links in the bars across the top` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | Every link of the two bars holds its name as text in one `nav__label` inside the link, which is not `aria-hidden` and not `hidden`; its icon is `aria-hidden`; and no link has a `title`. The names of the cockpit's bar and the project's are those the bars have today, in today's order | `droost-cockpit/tests/NavTest.php::testEveryLinkKeepsItsNameForScreenReader`, `droost-cockpit/tests/PagesTest.php::testLinksAreTwoBarsAcrossTheTop` |
| AC-2 | In the stylesheet, every rule that hides a link's name or changes the bars for the icons is inside one `@media (min-width: 1101px)` block and applies only while the page's root has no `data-links="names"`; the name's rule there hides it from sight without `display: none` or `visibility: hidden`, and a rule for `.nav__link:hover` and one for `.nav__link:focus-visible` show it | `droost-cockpit/tests/NavTest.php::testNamesAreHiddenFromSightOnlyOnWideScreenWithNamesOff` |
| AC-3 | On a wide screen with names off, each link is seen as its icon alone in both bars, and its name appears in a label under the icon when the pointer is on it and when the keyboard's focus is on it | manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane, on pages the test kernel rendered for the demo's admin (a ticket's page, Questions) and a local server served with the cockpit's own cockpit.css and cockpit.js: at 1400 pixels wide with names off, both bars were icons only with no name in them; the pointer on Agents and on Runs showed a dark label with the name under each icon; four presses of Tab put the focus ring on Agents with its label under it |
| AC-4 | A named section's list in the cockpit's bar is preceded by a divider that is `aria-hidden` and carries the section's name as its `title`, and the list keeps the name as its `aria-label`; the first list, which has no name, has no divider, and the project's bar has none | `droost-cockpit/tests/NavTest.php::testNamedSectionHasDividerThatCarriesItsName` |
| AC-5 | A link with a count holds it in `nav__count` inside the link, after the name, and on a wide screen with names off the count is seen as a small badge on the icon's corner | `droost-cockpit/tests/NavTest.php::testCountStaysInItsLinkAfterTheName`; and manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane, on pages the test kernel rendered for the demo's admin (a ticket's page, Questions) and a local server served with the cockpit's own cockpit.css and cockpit.js: at 1400 pixels with names off, the open questions' 1 was a small blue badge on the upper corner of the Questions icon |
| AC-6 | The link of the page that is open has `aria-current="page"` and the class `is-active`, and no other link of its bar has either; on a wide screen with names off it is seen marked in each bar | `droost-cockpit/tests/NavTest.php::testOpenPageIsMarkedAndNoOtherIs`; and manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane, on pages the test kernel rendered for the demo's admin (a ticket's page, Questions) and a local server served with the cockpit's own cockpit.css and cockpit.js: at 1400 pixels with names off, Tickets was underlined in the project's bar on the ticket's page, and Questions was a filled square in the cockpit's bar on Questions |
| AC-7 | Every entry `CoreNav` gives, for an admin in a project, names an icon the icons' template has, and no two of them name the same icon or draw the same shape | `droost-cockpit/tests/NavTest.php::testEveryCoreEntryHasAnIconOfItsOwn` |
| AC-8 | An icon name the template does not have draws the icon named `default`: an `svg` with the class `icon--default` and the same shape `icon('default')` draws, which is not empty; a navigation entry that names such an icon is drawn with it | `droost-cockpit/tests/NavTest.php::testUnknownIconNameDrawsTheDefaultIcon` |
| AC-9 | The cockpit's bar has one button, `data-links-toggle`, of `type="button"` with an `aria-label`; the script the pages load keeps the choice in `localStorage` under `cockpit.links` and sets `data-links="names"` on the page's root; and the page's head has, before its stylesheet, an inline script that sets it from `localStorage`, which the content security policy allows by its hash | `droost-cockpit/tests/NavTest.php::testOneControlTurnsNamesOnAndTheBrowserKeepsIt` |
| AC-10 | In a browser, the button turns the names on and off; with names on, each link is its icon and its name as today; and after the page is loaded again the state is the one chosen, with the other state not drawn first | manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane, on pages the test kernel rendered for the demo's admin (a ticket's page, Questions) and a local server served with the cockpit's own cockpit.css and cockpit.js: at 1400 pixels a click on the button beside the theme's turned the names on: each link was its icon and its name, the cockpit's bar faded at its cut edge, the button was drawn pressed, and localStorage held cockpit.links = names; Questions, loaded after, came up with names on, and after the choice was set back, with icons. The first paint itself cannot be watched in a screenshot: that the other state is not drawn first rests on the inline script standing in the head before the stylesheet, which `droost-cockpit/tests/NavTest.php::testOneControlTurnsNamesOnAndTheBrowserKeepsIt` holds |
| AC-11 | On a screen 1100 pixels wide or under, the bars are as today: names with no icon, scrolling sideways, whatever was chosen, and the button is not shown | `droost-cockpit/tests/NavTest.php::testNarrowScreenIsAsItWas`; and manual — only eyes can judge how it is drawn. Seen by Claude (the agent of this run) on 2026-12-17 in the desktop app's browser pane, on pages the test kernel rendered for the demo's admin (a ticket's page, Questions) and a local server served with the cockpit's own cockpit.css and cockpit.js: at 760 pixels, with the choice at icons and again at names, both bars were names with no icon, the cockpit's bar scrolled and faded at its edge, and the button was not there |

## Test plan

`droost-cockpit/tests/NavTest.php`, new, over the test database, signed in
as the demo's admin.

- The markup of the bars, through the test browser: AC-1, AC-4, AC-5 (the
  count), AC-6, AC-7, AC-9.
- The macros through Twig, with a made-up entry: AC-8.
- The stylesheet and the script read as text: AC-2, AC-9, AC-11 (where the
  rules are).
- `PagesTest` and `ScratchpadTest`: the lines that name the bars' lists and
  the page's inline scripts.

By hand, in a browser, on a page rendered by the test kernel and served
with the cockpit's own stylesheet and script: AC-3, AC-5 (the badge), AC-6
(to the eye), AC-10, AC-11, at a desktop width and a narrow one, in both
states.

## Documentation

- `docs/extending.md`: an entry's icon is what a person sees first, the
  icon names that exist, and what an unknown one draws.
- `README.md`: the paragraph on the two bars.
- `docs/design.md`: the decision on links across the top, where it says
  nothing opens or collapses and nothing is kept.


## Realized

**Why it was built this way.** The decisions are in `docs/design.md`, "The
links are icons on a wide screen". What the diff does not show:

- The ticket speaks of a rail and of a column the names take. The cockpit
  has no column: its links are two bars across the top, by a decision a
  test holds. The rail built is those two bars with each link as its icon;
  a rail down the side was not built. The name is shown under the icon,
  where the ticket says beside it: in a bar that runs across, under is
  where there is room.
- The label is the link's own text, restyled: at rest it is clipped to
  nothing and out of the bar's flow, which leaves it in what a screen
  reader is told; on `:hover` and `:focus-visible` the clip is taken off.
  Nothing is hidden with `display: none` or `visibility: hidden`, and a
  test reads the stylesheet for that.
- With icons, a bar is `overflow: visible` and wraps, because a scrolling
  bar clips whatever hangs below it. With names on, and on a narrow
  screen, it scrolls as before.
- Every rule for the icons is in one `@media (min-width: 1101px)` block
  and begins with `:root:not([data-links="names"])`. The narrow rules were
  left as they were, with one line added that hides the button.
- The choice is `cockpit.links` in `localStorage`: `names`, or `icons`
  once a person has turned them off again. `data-links="names"` on the
  root is set by an inline script named `links` in `PageHeaders::INLINE`,
  so the content security policy carries its hash beside the theme's. The
  sign-in page has no bars and does not print it.
- The button is among the bar's tools, beside the theme's, not inside the
  scrolling list of links: with names on, the end of that list can be out
  of sight.
- A section's divider carries its name in a `title` and is `aria-hidden`:
  the name for a screen reader is the list's `aria-label`, as before. A
  title is used here, and not on the links, because nothing needs to reach
  it with a keyboard.
- The default icon has a name, `default`, and an unknown name is drawn
  with the class `icon--default`, so what an extension typed never reaches
  a class.
- `public/styleguide.html` has the divider, the button, the second inline
  script and the two new icons, so it still shows the markup the bars
  expect.
- Each rule was taken out once and a test failed for each: the divider,
  the default icon's shape, a name hidden with `display: none`, a name
  hidden from a screen reader, the count, the current page's mark, the
  inline script, the button, the icons' rules let out of their wide block,
  and two core entries given one icon.

**What was built, and where.**

- `droost-cockpit/templates/_ui.html.twig`: `nav_list` draws a
  `nav__divider` before a named section's list.
- `droost-cockpit/templates/_icons.html.twig`: `names` and `default`; an
  unknown name draws `default`; the list of names in its comment is whole.
- `droost-cockpit/templates/base.html.twig`: the `links` inline script,
  and the button `data-links-toggle`.
- `droost-cockpit/src/Http/PageHeaders.php`: `INLINE['links']`.
- `droost-cockpit/public/cockpit.css`: `.nav__divider`, `.links-toggle`,
  the block for a wide screen, one line in the narrow block.
- `droost-cockpit/public/cockpit.js`: `namesOn()`, `setNames()`,
  `labelLinksToggles()`, the click, and the start.
- `droost-cockpit/public/styleguide.html`.
- `droost-cockpit/tests/NavTest.php` (9 tests), and the count of inline
  scripts a page carries in `ScratchpadTest.php` and `PagesTest.php`: two,
  each still named by its hash in the policy.
- `docs/extending.md`, `README.md`, `docs/design.md`.

**How to check.**

- `ddev exec -d /var/www/html/droost-cockpit vendor/bin/phpunit tests/NavTest.php`.
- In the cockpit, signed in, in a window wider than 1100 pixels: the bars
  are icons; point at one, or press Tab to it, and its name is under it;
  click the button beside the theme's and the names are back; load another
  page and they are still there. Narrow the window under 1100 pixels: names,
  no icons, no button.

**Not verified.** It was looked at in one browser (the desktop app's
browser pane, Chromium), in the light theme, on pages the test kernel
rendered and a local server served; not in the running cockpit, not in
Safari or Firefox, not in the dark theme, not with a screen reader, and
not on a touch screen. The first paint was not watched. A bar with more
icons than fit, which should take a second row, was not staged. A
section's name on its divider is a browser's own tooltip and was read
from the markup, not waited for on screen.
