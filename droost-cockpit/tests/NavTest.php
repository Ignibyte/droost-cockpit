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
 * What only eyes can judge (the label under an icon, the badge, the two
 * states at two widths) was looked at in a browser, and the spec says so.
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
      'Activity',
      'Scratchpad',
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
      'About',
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
    // The link's square, the count's badge, and the bar that wraps: a list
    // in it may break, so one with more icons than fit does not run off.
    self::assertArrayHasKey($off . '.nav__link', $drawn);
    self::assertArrayHasKey($off . '.nav__count', $drawn);
    self::assertMatchesRegularExpression('/position\s*:\s*absolute/', $drawn[$off . '.nav__count']);
    self::assertArrayHasKey($off . '.nav', $drawn);
    self::assertStringContainsString('flex-wrap: wrap;', $drawn[$off . '.nav']);
    self::assertStringContainsString('overflow: visible;', $drawn[$off . '.nav']);
    self::assertSame('flex: 0 1 auto; flex-wrap: wrap;', $drawn[$off . '.nav__list'] ?? NULL);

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
    self::assertSame(2, $names, 'the two rules above, and none inside a media block');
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
    self::assertCount(16, $icons, 'seven of the cockpit, three of its second group, six of the project');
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
    foreach (self::rules($css) as [$selectors, $declares]) {
      if (preg_match('/overflow\s*:\s*visible|flex-wrap\s*:\s*wrap/', $declares) === 1 && preg_match('/\.(nav|topbar|projectbar|masthead)\b/', $selectors) === 1) {
        self::assertStringStartsWith(':root:not([data-links="names"]) ', $selectors);
      }
    }
  }

  /**
   * In the narrowest pane the icons get a row, and the bars leave the top.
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
    self::assertContains([$off . '.topbar', 'flex-wrap: wrap;'], $rules);
    self::assertContains([$off . '.topbar > .nav', 'order: 1; flex-basis: 100%;'], $rules);
    self::assertContains([$off . '.masthead', 'position: relative; overflow-x: clip;'], $rules);
    // With names on it does neither: the bars are two, and stay.
    foreach ($rules as [$selectors, $declares]) {
      if (preg_match('/(?<![\w-])(position|flex-wrap|flex-basis|order)\s*:/', $declares) === 1) {
        self::assertStringStartsWith($off, $selectors);
      }
    }
    self::assertMatchesRegularExpression('/\.masthead \{[^}]*position: sticky;/', self::atEveryWidth($css));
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
