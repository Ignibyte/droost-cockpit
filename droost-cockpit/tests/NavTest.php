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
   * The names are hidden from sight only, on a wide screen, with names off.
   */
  public function testNamesAreHiddenFromSightOnlyOnWideScreenWithNamesOff(): void {
    $css = self::stylesheet();
    $wide = self::block($css, '@media (min-width: 1101px) {');
    self::assertSame(substr_count($css, 'data-links'), substr_count($wide, 'data-links'), 'nothing outside that block is for the icons alone');
    $rules = self::rules($wide);
    self::assertGreaterThan(5, count($rules));
    $label = [];
    $shown = [];
    foreach ($rules as [$selectors, $declares]) {
      foreach (explode(',', $selectors) as $selector) {
        self::assertStringStartsWith(':root:not([data-links="names"]) ', trim($selector), 'it holds only while names are off');
      }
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

    // And no rule anywhere else takes a name away.
    foreach (self::rules(str_replace($wide, '', $css)) as [$selectors, $declares]) {
      if (str_contains($selectors, '.nav__label')) {
        self::assertDoesNotMatchRegularExpression('/display\s*:\s*none|visibility\s*:\s*hidden|clip-path/', $declares, $selectors);
      }
    }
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
      self::rules(self::block(self::stylesheet(), '@media (min-width: 1101px) {')),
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
   * A narrow screen is as it was: names with no icon, and no control.
   */
  public function testNarrowScreenIsAsItWas(): void {
    $css = self::stylesheet();
    $narrow = self::rules(self::block($css, '@media (max-width: 1100px) {'));
    self::assertContains(['.nav__icon', 'display: none;'], $narrow);
    self::assertContains(['.topbar__tools > .links-toggle', 'display: none;'], $narrow);
    foreach ($narrow as [$selectors]) {
      self::assertStringNotContainsString('.nav__label', $selectors, 'the names are not touched there');
    }
    // The bar scrolls sideways unless the icons' rules say otherwise, and
    // those hold on a wide screen only.
    self::assertMatchesRegularExpression('/\.nav \{[^}]*overflow: auto hidden;/', $css);
    self::assertSame(1, substr_count($css, '@media (min-width: 1101px) {'));
    self::assertStringNotContainsString('data-links', str_replace(self::block($css, '@media (min-width: 1101px) {'), '', $css));
  }

}
