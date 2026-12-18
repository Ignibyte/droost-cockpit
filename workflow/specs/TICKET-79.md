# TICKET-79: The Tickets page opens on the list; the board is one link away

## Summary

The owner said on 2026-12-17: "lets default tickets to the list format btw."
A project's Tickets page has a board and a list. Today the address that
names no view is the board. It becomes the list. The board keeps its tab and
gets an address of its own, `?view=board`; `?view=list` keeps working, and
so does every link that already names it. An address that names a view the
page does not have gets the list, as it gets the board today.

Left out: no new view and no restyling. The last view a person chose is not
remembered today (no cookie, no local storage key, no preference holds it),
and this does not begin to: the address alone decides, so a view named in
the address always wins over the default. The board is a part that updates
itself and the list is not; that stays as it is, so the page a person lands
on first no longer updates itself. Making the list update is a ticket of its
own if it is wanted.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where is the view chosen today? | in the controller's `index`: `list` when the address says `view=list`, the board for anything else | `droost-cockpit/src/Controller/TicketController.php::$request->query->get('view') === 'list' ? 'list' : 'board'` |
| does the board have an address of its own? | no: nothing in the cockpit's code, templates or tests names it | `none: view=board` |
| where do the two tabs lead? | the Board tab to the address with no view, the List tab to `view: 'list'`, both keeping `q` and `assignee` | `droost-cockpit/templates/ticket/index.html.twig::<a class="tabs__tab{{ view == 'board' ? ' is-active' }}" href="{{ path('cockpit_tickets', {project: project.slug, q: q, assignee: assignee}) }}">Board</a>` |
| how does the filter form keep the view? | a hidden `view` field, written only on the list | `droost-cockpit/templates/ticket/index.html.twig::{% if view == 'list' %}<input type="hidden" name="view" value="list">{% endif %}` |
| which links name a view? | two, both the list with a state's anchor: the Dashboard's projects panel and a project's own page. They stay right as they are | `droost-cockpit/templates/panel/projects.html.twig::path('cockpit_tickets', {project: row.project.slug, view: 'list'}) }}#{{ state }}` |
| and the second of them? | the same link on a project's page | `droost-cockpit/templates/project/show.html.twig::path('cockpit_tickets', {project: project.slug, view: 'list'}) }}#{{ state }}` |
| which links name no view? | the bar's Tickets entry, the crumbs on a ticket and on its form, the form's Cancel, the projects panel's project name, and two redirects (after a ticket is removed, and from the Dashboard). None of them means the board in particular; each gets the default | `droost-cockpit/src/Web/CoreNav.php::new NavItem('Tickets', 'cockpit_tickets'` |
| is the chosen view remembered anywhere? | no. The only things kept in the browser are the theme and whether the links show names | `droost-cockpit/public/cockpit.js::cockpit.links` |
| is there a key for the view? | none | `none: cockpit.view` |
| which tests expect the board at the address with no view? | one: the test of the parts that update themselves looks for the part `board` at `/p/harbour/tickets` | `droost-cockpit/tests/PagesTest.php::'/p/harbour/tickets' => ['board' => ['20', 'tickets']]` |
| which tests ask for the page and hold on either view? | the test that every page answers looks for a ticket's title, which both views show; it also asks for `?view=list` | `droost-cockpit/tests/PagesTest.php::'/p/harbour/tickets?view=list' => 'Spike: ticket shop embed'` |
| does a part that updates ask for the page with its query? | yes: with no address of its own it asks for the page's whole address, so the board at `?view=board` asks for the board | `droost-cockpit/public/cockpit.js::re-fetch data-refresh-url (default: this page) and swap` |
| what does the README say of the page? | "the board or the list", in the row of the pages table | `README.md::the board or the list; files a ticket` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | When the address of a project's Tickets page names no view, the cockpit shows the list (the table of tickets, and no board), and the List tab is the one marked active | `droost-cockpit/tests/PagesTest.php::testTicketsOpenOnTheList` |
| AC-2 | When the address says `view=board`, the cockpit shows the board, with its part that updates itself, and the Board tab is the one marked active | `droost-cockpit/tests/PagesTest.php::testTicketsOpenOnTheList` |
| AC-3 | When the address says `view=list`, the cockpit shows the list, as it does today | `droost-cockpit/tests/PagesTest.php::testTicketsOpenOnTheList` |
| AC-4 | The Board tab's link says `view=board` and the List tab's link leads to the list, and both keep the search and the "held by" filter that are set | `droost-cockpit/tests/PagesTest.php::testTicketsOpenOnTheList` |
| AC-5 | The filter form sent from the board stays on the board, and sent from the list stays on the list | `droost-cockpit/tests/PagesTest.php::testTicketsOpenOnTheList` |
| AC-6 | When the address names a view the page does not have, the cockpit shows the list and refuses nothing | `droost-cockpit/tests/PagesTest.php::testTicketsOpenOnTheList` |
| AC-7 | The links to a state's tickets on the Dashboard's projects panel and on a project's page land on the list | `droost-cockpit/tests/PagesTest.php::testTicketsOpenOnTheList` |

## Test plan

`droost-cockpit/tests/PagesTest.php`:

- a new test of the two views: the address with no view, `?view=board`,
  `?view=list` and `?view=nothing`, each checked for the table or the
  board and for the active tab; the two tabs' links with a search and a
  filter set; the form's hidden field on the board and its absence on the
  list; the two links that name a state, followed to the list (AC-1 to
  AC-7);
- `testPartsNameWhatTheyShow` asks for the board at `?view=board`;
- `testEveryPageAnswers` asks for `?view=board` as well.

The other tests that ask for `/p/<project>/tickets` look for a ticket's key
or title, a redirect or a status, which both views give; they are run and
not changed.

By hand in a browser: nothing that a test cannot see. The page is not
restyled.

## Documentation

- `README.md`: the Tickets row in "The pages" says the list comes first and the board is a tab away
- `docs/design.md`: why the address with no view is the list, why the board got an address of its own, and that no view is remembered

## Realized

**Why this way.** The view was already decided by the address alone, in one
line of the controller, so the default is changed there and nowhere else:
the board is what the address must now ask for, and everything else is the
list. Nothing remembered a view before and nothing does now, so a view
named in an address still wins every time. The List tab and the two links
to a state's tickets keep saying `view=list`: they were right, and an
address that names its view stays right if the default changes again.

**What was built.**

- `droost-cockpit/src/Controller/TicketController.php`: `index` shows the
  board when the address says `view=board` and the list otherwise.
- `droost-cockpit/templates/ticket/index.html.twig`: the Board tab's link
  says `view=board`; the filter form's hidden `view` field is written on
  the board, where it was written on the list.
- `droost-cockpit/tests/PagesTest.php`: `testTicketsOpenOnTheList` is new;
  `testPartsNameWhatTheyShow` asks for the board at `?view=board`, the one
  place a test took the plain address for the board; `testEveryPageAnswers`
  asks for `?view=board` too.
- `README.md` and `docs/design.md` say which view comes first and why.

No other link was changed. The links that name no view (the bar's Tickets
entry, the crumbs, the form's Cancel, the project's name on the Dashboard,
the redirects after a removal and from the Dashboard) now land on the list,
which is what the ticket asks.

**How to check it.** `ddev exec 'cd droost-cockpit && vendor/bin/phpunit
--filter testTicketsOpenOnTheList'`. In a browser: a project's Tickets link
opens the table; the Board tab opens the board at `?view=board`, and
Filter there stays on the board. It was not looked at in a browser in this
run: the tests ask for the pages and read what they hold.
