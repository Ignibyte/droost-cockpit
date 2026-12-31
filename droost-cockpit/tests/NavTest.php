<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Extension\NavItem;
use Droost\Cockpit\Http\PageHeaders;
use Droost\Cockpit\Tests\Support\Demo;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * The bars of links as icons: each link is its icon, and keeps its name.
 *
 * A bar's links are one row that scrolls sideways when they do not fit, with
 * an arrow at each end; and the cockpit's mark is the Droost symbol.
 *
 * What only eyes can judge (the label under an icon, the badge, the two
 * states at two widths, the arrows as the pointer and the focus come and go)
 * was looked at in a browser, and the specs say so.
 */
final class NavTest extends CockpitTestCase {

  /**
   * A page of a project, as the demo's admin sees it.
   */
  private function page(string $path = '/p/harbour/tickets/TICKET-1'): Crawler {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);
    $crawler = $this->browser->request('GET', $path);
    self::assertResponseIsSuccessful();
    return $crawler;
  }

  /**
   * The cockpit's stylesheet: what it rules, with its comments left out.
   */
  private static function stylesheet(): string {
    // Its rules, without the comments beside them.
    return (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__) . '/public/cockpit.css'));
  }

  /**
   * The inside of the first block of a stylesheet that begins with a line.
   */
  private static function block(string $css, string $opening): string {
    $from = strpos($css, $opening);
    self::assertIsInt($from, $opening . ' is in the stylesheet');
    $at = $from + strlen($opening);
    $depth = 1;
    $end = strlen($css);
    for ($i = $at; $i < $end && $depth > 0; $i++) {
      $depth += $css[$i] === '{' ? 1 : ($css[$i] === '}' ? -1 : 0);
    }
    self::assertSame(0, $depth, 'the block closes');
    return substr($css, $at, $i - $at - 1);
  }

  /**
   * Every block of a stylesheet that begins with a line, each one's inside.
   *
   * @return list<string>
   *   What each block holds.
   */
  private static function blocks(string $css, string $opening): array {
    $blocks = [];
    $from = 0;
    while (($at = strpos($css, $opening, $from)) !== FALSE) {
      $blocks[] = self::block(substr($css, $at), $opening);
      $from = $at + strlen($opening);
    }
    return $blocks;
  }

  /**
   * A stylesheet without its media blocks: the rules that hold at any width.
   */
  private static function atEveryWidth(string $css): string {
    while (($at = strpos($css, '@media')) !== FALSE) {
      $opening = substr($css, $at, (int) strpos($css, '{', $at) - $at + 1);
      $css = substr($css, 0, $at) . substr($css, $at + strlen($opening) + strlen(self::block(substr($css, $at), $opening)) + 1);
    }
    return $css;
  }

  /**
   * The rules of a block: each selector with its declarations.
   *
   * @return list<array{0: string, 1: string}>
   *   Each rule's selectors and what it declares.
   */
  private static function rules(string $block): array {
    $block = (string) preg_replace('#/\*.*?\*/#s', '', $block);
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $block, $found, PREG_SET_ORDER);
    return array_map(static fn (array $rule): array => [trim($rule[1]), trim($rule[2])], $found);
  }

  /**
   * The rules for the links as icons, which are under no width.
   *
   * @return list<array{0: string, 1: string}>
   *   Each rule's selectors and what it declares.
   */
  private static function iconRules(string $css): array {
    return array_values(array_filter(
      self::rules(self::atEveryWidth($css)),
      static fn (array $rule): bool => str_contains($rule[0], '[data-links'),
    ));
  }

  /**
   * The icon shapes the icons' template has, by name.
   *
   * @return array<string, string>
   *   Each name and what it draws.
   */
  private static function shapes(): array {
    $template = (string) file_get_contents(dirname(__DIR__) . '/templates/_icons.html.twig');
    preg_match_all("/^    '([a-z-]+)': '([^']+)',?$/m", $template, $found, PREG_SET_ORDER);
    $shapes = [];
    foreach ($found as $shape) {
      $shapes[$shape[1]] = $shape[2];
    }
    self::assertGreaterThan(30, count($shapes));
    return $shapes;
  }

  /**
   * Every link keeps its name as its text, and none is named by a title.
   */
  public function testEveryLinkKeepsItsNameForScreenReader(): void {
    $crawler = $this->page();
    $links = $crawler->filter('.masthead .nav__link');
    self::assertCount(17, $links);
    $names = $links->each(function (Crawler $link): string {
      $label = $link->filter('.nav__label');
      self::assertCount(1, $label);
      self::assertNotSame('', trim($label->text()));
      // Nothing takes the name from a screen reader, on it or around it.
      foreach ([$link, $label] as $node) {
        self::assertNull($node->attr('aria-hidden'));
        self::assertNull($node->attr('hidden'));
        self::assertNull($node->attr('aria-label'), 'the text is the name, and nothing replaces it');
      }
      self::assertNull($link->attr('title'), 'a title is not what names a link');
      self::assertSame(0, strpos(trim($link->text()), trim($label->text())), 'the link\'s text begins with its name');
      $icon = $link->filter('svg.nav__icon');
      self::assertCount(1, $icon);
      self::assertSame('true', $icon->attr('aria-hidden'));
      return trim($label->text());
    });
    self::assertSame([
      'Dashboard',
      'Questions',
      'Agents',
      'Pages',
      'To-do',
      'Vault',
      'Projects',
      'People',
      'Extensions',
      'Release calendar',
      'Tickets',
      'Queue',
      'Runs',
      'Specs',
      'Knowledge',
      'Skills',
      'Settings',
    ], $names);
  }

  /**
   * The links are icons at every width: no rule for them is under a width.
   */
  public function testLinksAreIconsAtEveryWidthWithNamesOff(): void {
    $css = self::stylesheet();
    self::assertStringNotContainsString('@media (min-width: 1101px)', $css, 'the icons are not for a wide screen only');
    $off = ':root:not([data-links="names"]) ';
    $icons = self::iconRules($css);
    self::assertGreaterThan(5, count($icons));
    $label = [];
    $shown = [];
    $ends = [];
    $drawn = [];
    foreach ($icons as [$selectors, $declares]) {
      foreach (explode(',', $selectors) as $selector) {
        self::assertStringStartsWith($off, trim($selector), 'it holds only while names are off');
      }
      $drawn[$selectors] = $declares;
      if (str_contains($selectors, '.nav__label')) {
        self::assertDoesNotMatchRegularExpression('/display\s*:\s*none|visibility\s*:\s*hidden/', $declares, 'a name hidden so is hidden from a screen reader too');
        if (str_contains($selectors, ':hover') || str_contains($selectors, ':focus-visible')) {
          $shown[] = $selectors . ' ' . $declares;
        }
        elseif (str_contains($selectors, ':first-child') || str_contains($selectors, ':last-child')) {
          $ends[$selectors] = $declares;
        }
        else {
          $label[] = $declares;
        }
      }
    }
    // Hidden from sight: clipped to nothing, and out of the bar's flow.
    self::assertCount(1, $label);
    self::assertMatchesRegularExpression('/position\s*:\s*absolute/', $label[0]);
    self::assertMatchesRegularExpression('/clip-path\s*:\s*inset\(50%\)/', $label[0]);
    // Shown again under the pointer and under the keyboard's focus.
    self::assertCount(1, $shown);
    self::assertStringContainsString('.nav__link:hover .nav__label', $shown[0]);
    self::assertStringContainsString('.nav__link:focus-visible .nav__label', $shown[0]);
    self::assertMatchesRegularExpression('/clip-path\s*:\s*none/', $shown[0]);
    // A row that scrolls cuts off what hangs past its two ends, so the label
    // of its first link begins at its icon and that of its last ends there:
    // two rules that move a label and do nothing else to it.
    self::assertSame([
      $off . '.nav__list:first-of-type > .nav__item:first-child .nav__label' => 'left: 0; transform: none;',
      $off . '.nav__list:last-of-type > .nav__item:last-child .nav__label' => 'right: 0; left: auto; transform: none;',
    ], $ends);
    // The link's square and the count's badge.
    self::assertArrayHasKey($off . '.nav__link', $drawn);
    self::assertArrayHasKey($off . '.nav__count', $drawn);
    self::assertMatchesRegularExpression('/position\s*:\s*absolute/', $drawn[$off . '.nav__count']);
    // A bar of icons is one row that scrolls, as a bar of names is: the
    // bar's own rule scrolls sideways at every width, and no rule, with the
    // names off or on, lets a bar or a list in it take another row or show
    // what does not fit.
    self::assertArrayNotHasKey($off . '.nav', $drawn);
    self::assertArrayNotHasKey($off . '.nav__list', $drawn);
    self::assertMatchesRegularExpression('/(?<![\w.-])\.nav \{[^}]*overflow: auto hidden;/', self::atEveryWidth($css));
    $bars = 0;
    foreach (self::rules($css) as [$selectors, $declares]) {
      foreach (explode(',', $selectors) as $selector) {
        if (preg_match('/\.nav(__list)?(\.[\w-]+|::?[\w-]+)*$/', trim($selector)) === 1) {
          $bars++;
          self::assertDoesNotMatchRegularExpression('/flex-wrap\s*:\s*wrap|overflow(-[xy])?\s*:\s*visible/', $declares, $selectors);
        }
      }
    }
    self::assertGreaterThan(5, $bars, 'the rules of a bar and of a list were looked at');

    // And no rule anywhere, under a width or not, takes a name away
    // otherwise.
    $names = 0;
    foreach (self::rules($css) as [$selectors, $declares]) {
      if (str_contains($selectors, '.nav__label')) {
        $names++;
        self::assertDoesNotMatchRegularExpression('/display\s*:\s*none|visibility\s*:\s*hidden/', $declares, $selectors);
        self::assertStringStartsWith($off, $selectors);
      }
    }
    self::assertSame(4, $names, 'the four rules above, and none inside a media block');
  }

  /**
   * A named section has a divider that carries its name.
   */
  public function testNamedSectionHasDividerThatCarriesItsName(): void {
    $crawler = $this->page();
    $bar = $crawler->filter('.masthead > .topbar > .nav')->children();
    $drawn = $bar->each(static fn (Crawler $node): string => $node->nodeName() . '.' . $node->attr('class') . ':' . ($node->attr('aria-label') ?? $node->attr('title') ?? ''));
    self::assertSame([
      'ul.nav__list:',
      'span.nav__divider:Cockpit',
      'ul.nav__list:Cockpit',
      'span.nav__divider:Release',
      'ul.nav__list:Release',
    ], $drawn);
    $crawler->filter('.nav__divider')->each(static function (Crawler $divider): void {
      self::assertSame('true', $divider->attr('aria-hidden'));
      self::assertSame('', trim($divider->text()));
    });
    // The project's bar begins with the project's name, and has no divider.
    self::assertCount(0, $crawler->filter('.projectbar .nav__divider'));
    self::assertSelectorTextContains('.projectbar__name', 'Harbour Lights');
    self::assertSame('Harbour Lights', $crawler->filter('.projectbar > .nav')->attr('aria-label'));
  }

  /**
   * A count stays in its link, after the name.
   */
  public function testCountStaysInItsLinkAfterTheName(): void {
    $crawler = $this->page();
    $counts = $crawler->filter('.masthead .nav__link .nav__count');
    self::assertCount(1, $counts);
    $link = $crawler->filter('.masthead .nav__link')->reduce(static fn (Crawler $link): bool => $link->filter('.nav__count')->count() === 1);
    self::assertSame('Questions', trim($link->filter('.nav__label')->text()));
    self::assertMatchesRegularExpression('/^[1-9]\d*$/', trim($counts->text()));
    self::assertNull($counts->attr('aria-hidden'));
    self::assertMatchesRegularExpression('/^Questions\s*[1-9]\d*$/', trim($link->text()), 'the count comes after the name');
    // With names off it is a badge on the icon's corner.
    $badge = array_values(array_filter(
      self::iconRules(self::stylesheet()),
      static fn (array $rule): bool => str_contains($rule[0], '.nav__count'),
    ));
    self::assertCount(1, $badge);
    self::assertMatchesRegularExpression('/position\s*:\s*absolute/', $badge[0][1]);
    self::assertDoesNotMatchRegularExpression('/display\s*:\s*none|visibility\s*:\s*hidden/', $badge[0][1]);
  }

  /**
   * The page that is open is marked, in each bar, and no other is.
   */
  public function testOpenPageIsMarkedAndNoOtherIs(): void {
    $marked = static fn (Crawler $crawler): array => $crawler->filter('.masthead .nav__link')
      ->reduce(static fn (Crawler $link): bool => $link->attr('aria-current') !== NULL || str_contains((string) $link->attr('class'), 'is-active'))
      ->each(static fn (Crawler $link): string => trim($link->filter('.nav__label')->text()) . ' ' . $link->attr('aria-current') . ' ' . $link->attr('class'));
    self::assertSame(['Tickets page nav__link is-active'], $marked($this->page()));
    self::assertSame(['Questions page nav__link is-active'], $marked($this->browser->request('GET', '/questions')));
    self::assertSame(['Vault page nav__link is-active'], $marked($this->browser->request('GET', '/vault')));
    // And the stylesheet draws the mark by it.
    self::assertStringContainsString('.nav__link[aria-current="page"] { color: var(--ck-primary-active);', self::stylesheet());
    self::assertStringContainsString('.projectbar .nav__link[aria-current="page"]::after {', self::stylesheet());
  }

  /**
   * Every core entry has an icon of its own.
   */
  public function testEveryCoreEntryHasAnIconOfItsOwn(): void {
    $crawler = $this->page();
    $shapes = self::shapes();
    $icons = [];
    $crawler->filter('.masthead .nav__list')->each(static function (Crawler $list) use (&$icons): void {
      // The stand-in extension's list is not the cockpit's.
      if ($list->attr('aria-label') === 'Release') {
        return;
      }
      $list->filter('.nav__link')->each(static function (Crawler $link) use (&$icons): void {
        self::assertSame(1, preg_match('/\bicon--([a-z-]+)\b/', (string) $link->filter('svg')->attr('class'), $found));
        $icons[trim($link->filter('.nav__label')->text())] = $found[1];
      });
    });
    self::assertCount(16, $icons, 'six of the cockpit, three of its second group, seven of the project');
    self::assertSame('gear', $icons['Settings']);
    self::assertSame('skills', $icons['Skills'], 'Skills is where About was, with an icon of its own');
    self::assertArrayNotHasKey('About', $icons);
    self::assertSame(array_values($icons), array_values(array_unique($icons)), 'no two entries name the same icon');
    $drawn = [];
    foreach ($icons as $entry => $icon) {
      self::assertNotSame('default', $icon, $entry);
      self::assertArrayHasKey($icon, $shapes, $entry . ' names an icon the template has');
      $drawn[] = $shapes[$icon];
    }
    self::assertSame($drawn, array_values(array_unique($drawn)), 'no two entries draw the same shape');
  }

  /**
   * An icon name that does not exist draws the default icon, never nothing.
   */
  public function testUnknownIconNameDrawsTheDefaultIcon(): void {
    $twig = self::service(Environment::class);
    $icon = static fn (string $name): Crawler => new Crawler($twig->createTemplate("{% import '_icons.html.twig' as icons %}{{ icons.icon(name, 'nav__icon') }}")->render(['name' => $name]));
    $shapes = self::shapes();
    self::assertArrayHasKey('default', $shapes);

    $default = $icon('default')->filter('svg');
    self::assertGreaterThan(0, $default->children()->count(), 'it draws something');
    foreach (['no-such-icon', '', 'Tickets', '"><b>'] as $name) {
      $unknown = $icon($name)->filter('svg');
      self::assertCount(1, $unknown, $name);
      self::assertSame('icon icon--default nav__icon', $unknown->attr('class'), $name);
      self::assertSame($default->html(), $unknown->html(), $name);
    }
    $known = $icon('tickets')->filter('svg');
    self::assertSame('icon icon--tickets nav__icon', $known->attr('class'));
    self::assertNotSame($default->html(), $known->html());

    // An entry of the navigation that names one is drawn with it.
    $entry = new NavItem('Tide tables', 'cockpit_dashboard', [], 'no-such-icon', 'Harbour office');
    $links = [['item' => $entry, 'active' => FALSE]];
    $list = new Crawler($twig->createTemplate("{% import '_ui.html.twig' as ui %}{{ ui.nav_list(links, 'Harbour office') }}")->render(['links' => $links]));
    self::assertSame('Tide tables', trim($list->filter('.nav__link .nav__label')->text()));
    self::assertSame('icon icon--default nav__icon', $list->filter('.nav__link svg')->attr('class'));
    self::assertSame($default->html(), $list->filter('.nav__link svg')->html());
    self::assertSame('Harbour office', $list->filter('.nav__divider')->attr('title'));
  }

  /**
   * One control turns the names on, and the browser keeps the choice.
   */
  public function testOneControlTurnsNamesOnAndTheBrowserKeepsIt(): void {
    $crawler = $this->page();
    $control = $crawler->filter('[data-links-toggle]');
    self::assertCount(1, $control);
    self::assertCount(1, $crawler->filter('.masthead > .topbar [data-links-toggle]'));
    self::assertSame('button', $control->nodeName());
    self::assertSame('button', $control->attr('type'));
    self::assertNotSame('', trim((string) $control->attr('aria-label')));
    self::assertCount(1, $control->filter('svg.icon--names'));

    // The script the pages load: the key, and where the choice is put.
    $script = (string) file_get_contents(dirname(__DIR__) . '/public/cockpit.js');
    self::assertStringContainsString("var LINKS_KEY = 'cockpit.links';", $script);
    self::assertStringContainsString("root.setAttribute('data-links', 'names');", $script);
    self::assertStringContainsString("store.set(LINKS_KEY, on ? 'names' : 'icons');", $script);
    self::assertStringContainsString("closest(target, '[data-links-toggle]')", $script);

    // Before the page is painted: an inline script, ahead of the stylesheet,
    // that the policy allows by its hash.
    $inline = PageHeaders::INLINE['links'];
    self::assertStringContainsString("localStorage.getItem('cockpit.links')==='names'", $inline);
    self::assertStringContainsString("setAttribute('data-links','names')", $inline);
    $html = (string) $this->browser->getResponse()->getContent();
    $at = strpos($html, '<script>' . $inline . '</script>');
    self::assertIsInt($at);
    self::assertLessThan(strpos($html, '<link rel="stylesheet"'), $at);
    self::assertLessThan(strpos($html, '</head>'), $at);
    $policy = (string) $this->browser->getResponse()->headers->get('Content-Security-Policy');
    self::assertStringContainsString("'sha256-" . base64_encode(hash('sha256', $inline, TRUE)) . "'", $policy);
    self::assertStringNotContainsString("'unsafe-inline' 'sha256", $policy);
    // The sign-in page has no bars, and does not carry it.
    $this->browser->getCookieJar()->clear();
    $this->browser->request('GET', '/login');
    self::assertStringNotContainsString($inline, (string) $this->browser->getResponse()->getContent());
  }

  /**
   * With names on, a narrow pane is as it was; the control is always there.
   */
  public function testNamesOnInNarrowPaneIsAsItWasAndTheControlStays(): void {
    $css = self::stylesheet();
    // Under 1100 pixels the icon beside a name goes, with names on only.
    $narrow = self::rules(self::block($css, '@media (max-width: 1100px) {'));
    self::assertSame([[':root[data-links="names"] .nav__icon', 'display: none;']], $narrow);
    $hidden = static fn (string $what): array => array_values(array_filter(
      self::rules($css),
      static fn (array $rule): bool => str_contains($rule[0], $what) && preg_match('/display\s*:\s*none|visibility\s*:\s*hidden/', $rule[1]) === 1,
    ));
    self::assertSame($narrow, $hidden('.nav__icon'), 'nothing else takes an icon away');
    self::assertSame([], $hidden('links-toggle'), 'the control is hidden at no width');
    // The bar itself scrolls sideways and fades at the edge with more: what
    // says otherwise holds with names off only (the test above).
    self::assertMatchesRegularExpression('/\.nav \{[^}]*overflow: auto hidden;/', $css);
    self::assertStringContainsString('.nav.is-cut-end {', $css);
    // With names on too, in the narrowest pane only, where the names have
    // the row the icons have (TICKET-78, tested below).
    $wraps = [];
    foreach (self::rules($css) as [$selectors, $declares]) {
      if (preg_match('/overflow\s*:\s*visible|flex-wrap\s*:\s*wrap/', $declares) === 1 && preg_match('/\.(nav|topbar|projectbar|masthead)\b/', $selectors) === 1) {
        $wraps[] = $selectors;
      }
    }
    self::assertSame([':root:not([data-links="names"]) .topbar', ':root[data-links="names"] .topbar'], $wraps);
    foreach (self::rules(self::atEveryWidth($css)) as [$selectors, $declares]) {
      self::assertDoesNotMatchRegularExpression('/overflow\s*:\s*visible|flex-wrap\s*:\s*wrap/', preg_match('/\.(nav|topbar|projectbar|masthead)\b/', $selectors) === 1 ? $declares : '', $selectors);
    }
  }

  /**
   * In the narrowest pane the icons get a row, and the bars leave the top.
   *
   * The row is the links and their two arrows, and scrolls as any other.
   */
  public function testNarrowestPaneGivesIconsRowOfTheirOwn(): void {
    $css = self::stylesheet();
    $off = ':root:not([data-links="names"]) ';
    $small = array_values(array_filter(
      self::blocks($css, '@media (max-width: 640px) {'),
      static fn (string $block): bool => str_contains($block, '.topbar'),
    ));
    self::assertCount(1, $small);
    $rules = self::rules($small[0]);
    // The bar wraps once, at a line of no height after the brand and the
    // tools; the links and their two arrows are the row under it.
    self::assertContains([$off . '.topbar', 'flex-wrap: wrap; row-gap: 0;'], $rules);
    self::assertContains([$off . '.topbar::after', 'content: ""; order: 1; flex-basis: 100%;'], $rules);
    self::assertContains([$off . '.topbar > .nav', 'order: 2; flex-basis: 0;'], $rules);
    self::assertContains([$off . '.topbar > .nav__arrow', 'order: 2;'], $rules);
    self::assertContains([$off . '.masthead', 'position: relative;'], $rules);
    // Nothing else in the block places a bar or a row but the same rules
    // said for the names (TICKET-78, the test below).
    foreach ($rules as [$selectors, $declares]) {
      if (preg_match('/(?<![\w-])(position|flex-wrap|flex-basis|order)\s*:/', $declares) === 1) {
        self::assertMatchesRegularExpression('/^:root(:not\(\[data-links="names"\]\)|\[data-links="names"\]) /', $selectors);
      }
    }
    self::assertMatchesRegularExpression('/\.masthead \{[^}]*position: sticky;/', self::atEveryWidth($css));
  }

  /**
   * In the narrowest pane the names get the row the icons have (TICKET-78).
   *
   * The icons' five rules are said again for the names, in that block and
   * nowhere else, and the icons' own are as they were: with the names off
   * nothing changes, and above 640 pixels nothing changes at all.
   */
  public function testNarrowestPaneGivesNamesTheRowTheIconsHave(): void {
    $css = self::stylesheet();
    $off = ':root:not([data-links="names"]) ';
    $on = ':root[data-links="names"] ';
    $row = [
      ['.masthead', 'position: relative;'],
      ['.topbar', 'flex-wrap: wrap; row-gap: 0;'],
      ['.topbar::after', 'content: ""; order: 1; flex-basis: 100%;'],
      ['.topbar > .nav', 'order: 2; flex-basis: 0;'],
      ['.topbar > .nav__arrow', 'order: 2;'],
    ];
    $small = array_values(array_filter(
      self::blocks($css, '@media (max-width: 640px) {'),
      static fn (string $block): bool => str_contains($block, '.topbar'),
    ));
    self::assertCount(1, $small);
    $rules = self::rules($small[0]);
    $under = static fn (string $prefix): array => array_values(array_map(
      static fn (array $rule): array => [substr($rule[0], strlen($prefix)), $rule[1]],
      array_filter($rules, static fn (array $rule): bool => str_starts_with($rule[0], $prefix)),
    ));

    // The names have the five rules, each declaring what its twin declares.
    self::assertSame($row, $under($on));
    // The icons' are word for word what they were.
    self::assertSame($row, $under($off));
    // A rule of the block that places a bar or a row is one of the ten: one
    // with no twin fails here.
    $places = array_values(array_filter($rules, static fn (array $rule): bool => preg_match('/(?<![\w-])(position|flex-wrap|flex-basis|order)\s*:/', $rule[1]) === 1));
    self::assertCount(10, $places);
    // What the block held before is still all it holds beside them.
    $rest = array_values(array_filter($rules, static fn (array $rule): bool => !str_starts_with($rule[0], $off) && !str_starts_with($rule[0], $on)));
    self::assertSame([
      ['.topbar, .projectbar', 'gap: var(--ck-space-xs);'],
      ['.brand', 'margin-inline-end: 0;'],
      ['.project-switch .select, .projectbar__name', 'max-width: 8.5rem;'],
      ['.user-menu', 'border-inline-start: 0; padding-inline-start: 0;'],
    ], $rest);

    // Outside that block the names on have the one rule they had, and no
    // rule under them places a bar, a row or the bars at any other width.
    $names = array_values(array_filter(self::rules($css), static fn (array $rule): bool => str_contains($rule[0], '[data-links="names"]') && !str_contains($rule[0], ':not([data-links="names"])')));
    $twins = array_map(static fn (array $rule): array => [$on . $rule[0], $rule[1]], $row);
    self::assertSame(array_merge([[$on . '.nav__icon', 'display: none;']], $twins), $names);
    foreach (self::rules(self::atEveryWidth($css)) as [$selectors]) {
      self::assertStringNotContainsString(':root[data-links="names"]', $selectors, 'no rule for the names on holds at every width');
    }
    // The bars stay at the top of the page wherever the block does not hold.
    self::assertMatchesRegularExpression('/\.masthead \{[^}]*position: sticky;/', self::atEveryWidth($css));
    self::assertSame(1, substr_count($css, $on . '.masthead'));
  }

  /**
   * The documents say where the names are in the narrowest pane, and why.
   */
  public function testDocumentsSayNamesGetRowOfTheirOwn(): void {
    $root = dirname(__DIR__, 2);
    $words = static fn (string $file): string => (string) preg_replace('/\s+/', ' ', (string) file_get_contents($root . $file));
    $design = $words('/docs/design.md');
    $readme = $words('/README.md');

    self::assertStringContainsString('**With the names on, the narrowest pane gives them the row the icons have** (2026-12-18, TICKET-78).', $design);
    foreach ([
      '*Turned down: drawing no arrows at 640 pixels and under.*',
      '*Turned down: arrows that lie over the row\'s ends.*',
      '*Turned down: taking the brand or the tools away.*',
      '*Turned down: names on a second row.*',
    ] as $turnedDown) {
      self::assertStringContainsString($turnedDown, $design);
    }
    self::assertStringNotContainsString('TICKET-78 asks what should become of it', $design);
    self::assertStringContainsString('At 640 pixels and under, with the names on or off, the cockpit\'s links and their arrows are a row of their own under the brand and the tools', $readme);
  }

  /**
   * Each bar has two arrows beside its links: buttons with names, hidden.
   */
  public function testEachBarHasTwoArrowsBesideItsLinks(): void {
    $crawler = $this->page();
    self::assertCount(4, $crawler->filter('[data-nav-arrow]'));
    foreach (['.masthead > .topbar', '.masthead > .projectbar'] as $bar) {
      $parts = $crawler->filter($bar)->children();
      $order = $parts->each(static fn (Crawler $part): string => $part->nodeName() . ':' . ($part->attr('data-nav-arrow') ?? ''));
      $nav = array_search('nav:', $order, TRUE);
      self::assertIsInt($nav, $bar);
      self::assertSame('button:start', $order[$nav - 1], 'the arrow to the start comes just before the links');
      self::assertSame('button:end', $order[$nav + 1], 'the arrow to the end comes just after them');
      self::assertCount(2, $crawler->filter($bar . ' > [data-nav-arrow]'));
      // Beside the links, never among them.
      self::assertCount(1, $crawler->filter($bar . ' > nav[data-nav]'));
      self::assertCount(0, $crawler->filter($bar . ' nav [data-nav-arrow]'));
    }
    $says = $crawler->filter('[data-nav-arrow]')->each(static function (Crawler $arrow): string {
      self::assertSame('button', $arrow->nodeName());
      self::assertSame('button', $arrow->attr('type'));
      // Hidden as printed: the script brings it out, so with no script
      // there is no button that does nothing.
      self::assertNotNull($arrow->attr('hidden'));
      self::assertNull($arrow->attr('tabindex'), 'Tab reaches it as it reaches any button');
      self::assertNull($arrow->attr('aria-hidden'));
      self::assertSame('', trim($arrow->text()), 'its name is its label');
      self::assertSame($arrow->attr('aria-label'), $arrow->attr('title'));
      self::assertCount(1, $arrow->filter('svg.icon--chevron-right[aria-hidden="true"]'));
      self::assertSame('nav__arrow nav__arrow--' . $arrow->attr('data-nav-arrow'), $arrow->attr('class'));
      return $arrow->attr('data-nav-arrow') . ': ' . $arrow->attr('aria-label');
    });
    self::assertSame([
      'start: Scroll back to the links before these',
      'end: Scroll on to the links after these',
      'start: Scroll back to the links before these',
      'end: Scroll on to the links after these',
    ], $says);
    // The sign-in page has no bars and no arrows.
    $this->browser->getCookieJar()->clear();
    self::assertCount(0, $this->browser->request('GET', '/login')->filter('[data-nav-arrow]'));
  }

  /**
   * An arrow is seen only under the pointer or the focus, and only with more.
   */
  public function testArrowsAreSeenOnlyUnderPointerOrFocus(): void {
    $css = self::stylesheet();
    $plain = self::atEveryWidth($css);
    $arrows = [];
    foreach (self::rules($plain) as [$selectors, $declares]) {
      if (str_contains($selectors, '.nav__arrow')) {
        $arrows[(string) preg_replace('/\s+/', ' ', $selectors)] = $declares;
      }
    }
    // Not seen, and still there for the keyboard: neither display nor
    // visibility takes it away.
    self::assertArrayHasKey('.nav__arrow', $arrows);
    self::assertMatchesRegularExpression('/(?<![\w-])opacity: 0;/', $arrows['.nav__arrow']);
    self::assertDoesNotMatchRegularExpression('/display\s*:\s*none|visibility\s*:\s*hidden/', $arrows['.nav__arrow']);
    // Seen while its own bar is under the pointer or holds the focus, and
    // by no other rule.
    $seen = '.topbar:hover > .nav__arrow, .topbar:focus-within > .nav__arrow, .projectbar:hover > .nav__arrow, .projectbar:focus-within > .nav__arrow';
    self::assertSame('opacity: 1;', $arrows[$seen] ?? NULL);
    foreach ($arrows as $selectors => $declares) {
      if (preg_match('/(?<![\w-])opacity\s*:\s*+(?!0;)/', $declares) === 1) {
        self::assertContains($selectors, [$seen, '.nav__arrow[aria-disabled="true"]:focus'], $selectors);
      }
    }
    // One the script has not brought out is not drawn.
    self::assertSame('display: none;', $arrows['.nav__arrow[hidden]'] ?? NULL);
    // One with nothing past its edge keeps its place and is not seen, unless
    // the focus is on it.
    self::assertSame('visibility: hidden;', $arrows['.nav__arrow[aria-disabled="true"]'] ?? NULL);
    self::assertStringStartsWith('visibility: visible;', $arrows['.nav__arrow[aria-disabled="true"]:focus'] ?? '');
    // It is beside the links: it has a width of its own in the bar, and is
    // not laid over them.
    self::assertMatchesRegularExpression('/(?<![\w-])width: 1\.5rem;/', $arrows['.nav__arrow']);
    self::assertMatchesRegularExpression('/(?<![\w-])position: relative;/', $arrows['.nav__arrow']);
    self::assertDoesNotMatchRegularExpression('/position\s*:\s*(absolute|fixed|sticky)/', implode(' ', $arrows));
    self::assertMatchesRegularExpression('/(?<![\w-])height: var\(--link-height\);/', $arrows['.nav__arrow']);
    // A screen with no hover: a finger scrolls the row, and no arrow is drawn.
    self::assertSame([['.nav__arrow', 'display: none;']], self::rules(self::block($css, '@media (hover: none) {')));
    // Nothing else takes an arrow away.
    $gone = array_values(array_filter(
      self::rules($css),
      static fn (array $rule): bool => str_contains($rule[0], '.nav__arrow') && preg_match('/display\s*:\s*none|visibility\s*:\s*hidden/', $rule[1]) === 1,
    ));
    self::assertSame(['.nav__arrow[hidden]', '.nav__arrow[aria-disabled="true"]', '.nav__arrow'], array_column($gone, 0));
    // The labels are not cut off by the row that scrolls: its box reaches
    // under the bar and past its two ends by as much as it gives back, and
    // takes no click there.
    self::assertMatchesRegularExpression('/(?<![\w.-])\.nav \{[^}]*margin: 0 calc\(var\(--nav-reach\) \* -1\) calc\(var\(--nav-drop\) \* -1\);\s*padding: 0 var\(--nav-reach\) var\(--nav-drop\);/', $plain);
    self::assertMatchesRegularExpression('/(?<![\w.-])\.nav \{[^}]*pointer-events: none;/', $plain);
    self::assertContains(['.nav > *', 'pointer-events: auto;'], self::rules($plain));
  }

  /**
   * The script brings the arrows out, marks each edge, and scrolls the bar.
   */
  public function testScriptBringsArrowsOutAndScrollsTheBar(): void {
    $script = (string) file_get_contents(dirname(__DIR__) . '/public/cockpit.js');
    $function = static function (string $name) use ($script): string {
      $from = strpos($script, '  function ' . $name . '(');
      self::assertIsInt($from, $name);
      $to = strpos($script, "\n  }\n", $from);
      self::assertIsInt($to, $name);
      return substr($script, $from, $to - $from);
    };
    // Out only while the bar is wider than its place, measured with both
    // arrows away, since they take room from it.
    $fit = $function('fitNav');
    $away = strpos($fit, 'arrows.forEach(function (arrow) { arrow.hidden = true; });');
    $asked = strpos($fit, 'var scrolls = nav.scrollWidth - nav.clientWidth > 1;');
    $set = strpos($fit, 'arrows.forEach(function (arrow) { arrow.hidden = !scrolls; });');
    self::assertIsInt($away);
    self::assertIsInt($asked);
    self::assertIsInt($set);
    self::assertLessThan($asked, $away);
    self::assertLessThan($set, $asked);
    self::assertSame(1, substr_count($script, 'arrow.hidden = !scrolls;'), 'nothing else brings an arrow out');
    self::assertSame(0, substr_count($script, 'arrow.hidden = false'));
    // Asked on load, when a bar's size changes, and when the names go on
    // or off.
    self::assertStringContainsString('new window.ResizeObserver(function () { navs.forEach(fitNav); });', $script);
    self::assertStringContainsString("all('[data-nav]').forEach(function (nav) { fitNav(nav); showCurrent(nav); markCut(nav); });", $script);
    self::assertStringContainsString('fitNav(nav);', $function('startNavs'));
    // Each arrow is told whether links lie past its edge, as the bar scrolls.
    $cut = $function('markCut');
    self::assertStringContainsString('var cut = { start: most > 1 && at > 1, end: most > 1 && at < most - 1 };', $cut);
    self::assertStringContainsString("arrow.setAttribute('aria-disabled', String(!cut[arrow.getAttribute('data-nav-arrow')]));", $cut);
    self::assertStringContainsString("nav.addEventListener('scroll', function () { markCut(nav); }, { passive: true });", $script);
    // A click moves the bar toward the arrow's edge; one with nothing past
    // its edge does nothing; and it does not glide when that is asked.
    $step = $function('stepNav');
    self::assertStringStartsWith("if (arrow.getAttribute('aria-disabled') === 'true') { return; }", trim(substr($step, (int) strpos($step, "\n"))));
    self::assertStringContainsString("window.matchMedia('(prefers-reduced-motion: reduce)').matches", $step);
    self::assertStringContainsString("behavior: still ? 'auto' : 'smooth'", $step);
    self::assertStringContainsString("var way = (arrow.getAttribute('data-nav-arrow') === 'start' ? -1 : 1) * turned;", $step);
    // A press made while the bar still glides goes on from where the last
    // one was headed.
    self::assertStringContainsString("var from = typeof nav.__cockpitHeaded === 'number' ? nav.__cockpitHeaded : nav.scrollLeft;", $step);
    self::assertStringContainsString('to = turned * Math.max(0, Math.min(most, turned * to));', $step);
    self::assertSame(1, substr_count($script, 'nav.scrollTo('));
    self::assertSame(0, substr_count($script, 'scrollBy('));
    self::assertStringContainsString("var arrow = closest(target, '[data-nav-arrow]');\n    if (arrow) { stepNav(arrow); return; }", $script);
  }

  /**
   * The cockpit's mark is the Droost symbol, in the bar and as the tab's icon.
   */
  public function testMarkIsTheDroostSymbol(): void {
    $public = dirname(__DIR__) . '/public';
    $signedIn = $this->page();
    $this->browser->getCookieJar()->clear();
    $signIn = $this->browser->request('GET', '/login');
    self::assertResponseIsSuccessful();
    foreach ([[$signedIn, '.masthead .brand'], [$signIn, '.login__brand']] as [$crawler, $brand]) {
      $mark = $crawler->filter($brand . ' .brand__mark');
      self::assertCount(1, $mark, $brand);
      self::assertCount(1, $crawler->filter('.brand__mark'));
      self::assertSame('img', $mark->nodeName());
      self::assertSame('brand__mark', $mark->attr('class'));
      self::assertSame('/droost-symbol.png', $mark->attr('src'));
      // The name stands beside it, so the picture says nothing twice.
      self::assertSame('', $mark->attr('alt'));
      self::assertStringContainsString('Droost Cockpit', $crawler->filter($brand)->text());
      $icon = $crawler->filter('head link[rel="icon"]');
      self::assertCount(1, $icon);
      self::assertSame('/droost-symbol.png', $icon->attr('href'));
      self::assertSame('image/png', $icon->attr('type'));
    }
    // The file: a square PNG, large enough for the 40 pixels of the sign-in
    // page on a dense screen.
    $size = getimagesize($public . '/droost-symbol.png');
    self::assertIsArray($size);
    self::assertSame([96, 96, IMAGETYPE_PNG], [$size[0], $size[1], $size[2]]);
    // The gauge that was the mark is gone, as a file and as a drawing.
    self::assertFileDoesNotExist($public . '/favicon.svg');
    $gauge = 'M8.5 21.5a7.5 7.5 0 0 1 15 0';
    $files = [
      '/templates/_icons.html.twig',
      '/templates/base.html.twig',
      '/templates/security/login.html.twig',
      '/public/styleguide.html',
    ];
    foreach ($files as $file) {
      $text = (string) file_get_contents(dirname(__DIR__) . $file);
      self::assertStringNotContainsString($gauge, $text, $file);
      self::assertStringNotContainsString('favicon.svg', $text, $file);
    }
    self::assertDoesNotMatchRegularExpression('/\.brand__mark (rect|path|circle)/', self::stylesheet());
  }

  /**
   * A link drawn as an icon is as large as it was.
   */
  public function testIconLinkIsNoSmallerThanItWas(): void {
    $css = self::stylesheet();
    $plain = self::atEveryWidth($css);
    self::assertContains([
      ':root:not([data-links="names"]) .nav__link',
      'justify-content: center; width: calc(var(--link-height) + .25rem); padding-inline: 0;',
    ], self::rules($plain));
    self::assertMatchesRegularExpression('/\.nav__link \{[^}]*height: var\(--link-height\);/', $plain);
    self::assertStringContainsString('.topbar { --bar-height: var(--ck-topbar-height); --link-height: 2.25rem; }', $plain);
    self::assertStringContainsString('.projectbar { --bar-height: var(--ck-projectbar-height); --link-height: 2rem;', $plain);
    // For a finger both bars' links are 2.75rem high, so 3rem wide.
    $finger = self::rules(self::block($css, '@media (pointer: coarse) {'));
    self::assertContains(['.topbar', '--bar-height: 3.5rem; --link-height: 2.75rem;'], $finger);
    self::assertContains(['.projectbar', '--bar-height: 3.25rem; --link-height: 2.75rem;'], $finger);
    // Nothing else sets a link's size, at any width.
    $sized = 0;
    foreach (self::rules($css) as [$selectors, $declares]) {
      $sized += (int) (preg_match('/--link-height\s*:/', $declares) === 1);
      if (preg_match('/\.nav__link(?![\w-])(?!.*(::after|\.nav__))/', $selectors) === 1) {
        $sized += (int) (preg_match('/(?<![\w-])(width|height|min-width|min-height|max-width|max-height)\s*:/', $declares) === 1);
      }
    }
    self::assertSame(6, $sized, 'the bars\' two link heights, the finger\'s two, the link\'s height and the icon link\'s width');
  }

}
