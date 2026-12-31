<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Controller\DashboardController;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;
use Droost\Cockpit\Http\PageHeaders;
use Droost\Cockpit\Tests\Extension\NotePanel;
use Droost\Cockpit\Tests\Extension\TitledPanel;
use Droost\Cockpit\Tests\Support\NamedPanel;
use Droost\Cockpit\Tests\Support\PlainPanel;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The Dashboard's sections: each folds, has a heading and the whole width.
 *
 * What a browser does with them (the fold itself, what is kept and the
 * refresh) is the script's and is checked by hand; here is what the page is
 * sent as, and that the script, the snippet and the policy hold together.
 */
final class DashboardTest extends CockpitTestCase {

  /**
   * The Dashboard as a person sees it, with a to-do due soon on it.
   */
  private function dashboard(bool $admin): Crawler {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'The footer overlaps', 'bug');
    $person = $admin ? $this->person('ann', 'Ann', TRUE) : $this->member('rae', 'Rae');
    $this->cockpit->todos->add($project, 'Within the hour', '', '1h', [], $this->agent($project));
    $this->browser->loginUser($person);
    $crawler = $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    return $crawler;
  }

  /**
   * The sections of a page, by their ids.
   *
   * @return list<string>
   *   The ids.
   */
  private static function ids(Crawler $crawler): array {
    return $crawler->filter('.dashboard__panel')->each(static fn (Crawler $section): string => (string) $section->attr('id'));
  }

  /**
   * For an admin, each panel is a section that holds one fold, sent open.
   */
  public function testEachPanelIsSectionThatFoldsForAdmin(): void {
    $this->sections(TRUE);
  }

  /**
   * For a member, each panel is a section that holds one fold, sent open.
   */
  public function testEachPanelIsSectionThatFoldsForMember(): void {
    $this->sections(FALSE);
  }

  /**
   * Holds the Dashboard to it: sections that fold, and no card outside one.
   */
  private function sections(bool $admin): void {
    $crawler = $this->dashboard($admin);
    $ids = self::ids($crawler);
    $who = $admin ? 'an admin' : 'a member';
    foreach (['panel-projects', 'panel-release-note', 'panel-tide-times', 'panel-todos'] as $id) {
      self::assertContains($id, $ids, $who);
    }
    self::assertSame($admin, in_array('panel-limits-over-all', $ids, TRUE), 'the limits form is a section too, and an admin\'s alone');
    self::assertSame($ids, array_values(array_unique($ids)));
    foreach ($ids as $id) {
      self::assertMatchesRegularExpression('/^panel-[a-z0-9-]+$/', $id);
      $section = $crawler->filter('#' . $id);
      self::assertSame('section', $section->nodeName());
      // One child, the fold; its first child is the heading, and the
      // panel's HTML is the rest of it.
      self::assertCount(1, $section->children(), $id);
      $fold = $section->children()->first();
      self::assertSame('details', $fold->nodeName(), $id);
      self::assertSame('dashboard__fold', $fold->attr('class'), $id);
      self::assertNotNull($fold->attr('open'), $id . ' is sent open');
      self::assertSame('summary', $fold->children()->first()->nodeName(), $id);
      self::assertCount(1, $fold->children('summary'), $id);
      self::assertNotSame('', trim($fold->children('summary')->text()), $id);
      self::assertGreaterThan(1, $fold->children()->count(), $id . ' has something under its heading');
    }
    self::assertStringContainsString('High water is at noon.', $crawler->filter('#panel-tide-times > details')->text());
    self::assertCount($admin ? 1 : 0, $crawler->filter('#panel-limits-over-all > details #limits-over-all form'));

    // No card of the Dashboard is outside a section.
    $cards = $crawler->filter('.page-body .card');
    self::assertGreaterThan(3, $cards->count());
    self::assertCount($cards->count(), $crawler->filter('.dashboard__panel > details.dashboard__fold .card'), $who);
    // The panels are in the part that refreshes, in sections one after
    // another and nothing else.
    self::assertCount($crawler->filter('#dashboard > *')->count(), $crawler->filter('#dashboard > section.dashboard__panel'));
  }

  /**
   * A panel with nothing to show has no section and no heading.
   */
  public function testPanelWithNothingToShowHasNoSection(): void {
    $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $crawler = $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertNotContains('panel-todos', self::ids($crawler));
    self::assertCount(0, $crawler->filter('#panel-todos'));
    foreach ($crawler->filter('.dashboard__heading')->each(static fn (Crawler $heading): string => trim($heading->text())) as $heading) {
      self::assertNotSame('To-dos', $heading);
    }
    self::assertCount($crawler->filter('.dashboard__panel')->count(), $crawler->filter('.dashboard__heading'));
  }

  /**
   * A section is headed by its panel's title, or by its id made readable.
   */
  public function testSectionIsHeadedByTitleOrById(): void {
    $crawler = $this->dashboard(FALSE);
    $heading = static fn (string $id): string => trim($crawler->filter('#panel-' . $id . ' > details > summary')->text());
    self::assertSame('Projects', $heading('projects'));
    self::assertSame('To-dos', $heading('todos'));
    // The test extension's panel gives no title.
    self::assertNotContains(DashboardPanelTitleInterface::class, class_implements(NotePanel::class));
    self::assertSame('Release note', $heading('release-note'));

    // The cockpit's own panels each give one, the names the links use.
    $said = [];
    foreach (['Projects', 'Questions', 'Todos', 'Runs', 'Agents', 'Activity'] as $name) {
      $class = 'Droost\\Cockpit\\Web\\Panel\\' . $name . 'Panel';
      self::assertTrue(class_exists($class));
      $panel = self::getContainer()->get($class);
      self::assertInstanceOf(DashboardPanelInterface::class, $panel);
      self::assertInstanceOf(DashboardPanelTitleInterface::class, $panel);
      $said[$panel->id()] = $panel->title();
      self::assertSame($panel->title(), DashboardController::heading($panel));
    }
    self::assertSame([
      'projects' => 'Projects',
      'questions' => 'Questions',
      'todos' => 'To-dos',
      'runs' => 'Runs',
      'agents' => 'Agents',
      'activity' => 'Activity',
    ], $said);
    foreach ($said as $id => $title) {
      if ($crawler->filter('#panel-' . $id)->count() > 0) {
        self::assertSame($title, $heading($id));
      }
    }

    // A title is text: its markup is printed, not run.
    self::assertSame(TitledPanel::TITLE, $heading('tide-times'));
    self::assertCount(0, $crawler->filter('#panel-tide-times > details > summary *'));
    self::assertStringContainsString('<summary class="dashboard__heading">Tides &lt;b&gt;&amp; times&lt;/b&gt;</summary>', (string) $this->browser->getResponse()->getContent());
  }

  /**
   * An id is made readable; a title that is empty is not a heading.
   */
  public function testHeadingOfPanelThatGivesNoTitle(): void {
    self::assertSame('Release note', DashboardController::heading(new PlainPanel('release-note')));
    self::assertSame('Runs', DashboardController::heading(new PlainPanel('runs')));
    self::assertSame('Next 3 releases', DashboardController::heading(new PlainPanel('next-3-releases')));
    self::assertSame('What is due', DashboardController::heading(new NamedPanel('due', 'What is due')));
    self::assertSame('Due', DashboardController::heading(new NamedPanel('due', '  ')));
  }

  /**
   * Whatever width a panel asks for, its section carries none.
   */
  public function testNoSectionHasWidthOfItsOwn(): void {
    // The stand-ins ask for a third and for a word no dashboard knew, and
    // the first is a panel as extensions wrote them before: no title.
    $note = self::service(NotePanel::class);
    self::assertSame('third', $note->width());
    self::assertSame([DashboardPanelInterface::class], array_values(class_implements($note)));
    self::assertSame('as-wide-as-a-barn', self::service(TitledPanel::class)->width());

    $crawler = $this->dashboard(TRUE);
    self::assertSelectorTextContains('#panel-release-note', 'The next release is on 1 December.');
    self::assertSelectorTextContains('#panel-tide-times', 'High water is at noon.');
    foreach (self::ids($crawler) as $id) {
      self::assertSame('dashboard__panel', $crawler->filter('#' . $id)->attr('class'), $id);
    }
    $html = (string) $this->browser->getResponse()->getContent();
    self::assertStringNotContainsString('dashboard__panel--', $html);
    self::assertStringNotContainsString('as-wide-as-a-barn', $html);

    // The stylesheet: one column at every width, and no rule for a width.
    $css = (string) file_get_contents(dirname(__DIR__) . '/public/cockpit.css');
    self::assertStringNotContainsString('dashboard__panel--', $css);
    self::assertSame(1, preg_match_all('/(?<![\w-])\.dashboard\s*\{([^}]*)\}/', $css, $rules));
    self::assertStringContainsString('display: grid;', $rules[1][0]);
    self::assertStringContainsString('grid-template-columns: minmax(0, 1fr);', $rules[1][0]);
    // Nothing places a section in a column or across some.
    self::assertSame(0, preg_match('/\.dashboard__(panel|fold|heading)[^{]*\{[^}]*grid-(column|template|area)/', $css));
    // The style guide shows them the same way.
    $guide = (string) file_get_contents(dirname(__DIR__) . '/public/styleguide.html');
    self::assertStringNotContainsString('dashboard__panel--', $guide);
    self::assertStringContainsString('<details class="dashboard__fold" open><summary class="dashboard__heading">', $guide);
  }

  /**
   * What is folded is kept in the browser under the person's username.
   */
  public function testFoldIsKeptInBrowserByPerson(): void {
    $crawler = $this->dashboard(FALSE);
    // The page says whose folds these are, around every section.
    self::assertCount(1, $crawler->filter('[data-fold]'));
    self::assertSame('rae', $crawler->filter('[data-fold]')->attr('data-fold'));
    self::assertCount($crawler->filter('.dashboard__panel')->count(), $crawler->filter('[data-fold] .dashboard__panel'));

    // The script the pages load: the key, where a fold is kept, and that a
    // fresh copy is folded before it is compared with the page.
    $script = (string) file_get_contents(dirname(__DIR__) . '/public/cockpit.js');
    self::assertStringContainsString("var FOLD_KEY = 'cockpit.fold.';", $script);
    self::assertStringContainsString("return who ? FOLD_KEY + who : null;", $script);
    self::assertStringContainsString("doc.addEventListener('toggle', function (event) {", $script);
    self::assertStringContainsString('store.set(key, JSON.stringify(shut));', $script);
    $fold = strpos($script, 'foldAs(fresh, current);');
    $same = strpos($script, 'if (fresh.outerHTML === current.outerHTML) { return; }');
    self::assertIsInt($fold);
    self::assertIsInt($same);
    self::assertLessThan($same, $fold);
    // The focus on a heading does not hold the refresh.
    self::assertStringContainsString('doc.activeElement !== doc.body && !isHeading(doc.activeElement)) { return true; }', $script);
    // Keeping a fold asks the cockpit for nothing: between the start of
    // the part that folds and the next part, no request is made.
    $from = strpos($script, '/* Sections that fold');
    $to = strpos($script, '/* Clicks, submits, keys');
    self::assertIsInt($from);
    self::assertIsInt($to);
    $part = substr($script, $from, $to - $from);
    self::assertStringContainsString('FOLD_KEY', $part);
    self::assertDoesNotMatchRegularExpression('/fetch|XMLHttpRequest|sendBeacon|EventSource|refresh\(|\.submit\(/', $part);

    // Before the page is painted: an inline script after the sections,
    // that the policy allows by its hash.
    $inline = PageHeaders::INLINE['fold'];
    self::assertStringContainsString("localStorage.getItem('cockpit.fold.'+f.getAttribute('data-fold'))", $inline);
    self::assertStringContainsString("document.getElementById('panel-'+i)", $inline);
    self::assertStringContainsString('d.open=false', $inline);
    self::assertStringContainsString('Array.isArray(k)', $inline);
    self::assertStringStartsWith('try{', $inline);
    self::assertStringEndsWith('}catch(e){}', $inline);
    self::assertStringContainsString('<script>' . $inline . '</script>', $script, 'the script names the snippet as it is printed');
    $html = (string) $this->browser->getResponse()->getContent();
    self::assertSame(1, substr_count($html, '<script>' . $inline . '</script>'));
    $at = strpos($html, '<script>' . $inline . '</script>');
    self::assertIsInt($at);
    self::assertGreaterThan(strrpos($html, '<section class="dashboard__panel"'), $at);
    self::assertGreaterThan(strrpos($html, '</details></section>'), $at);
    $policy = (string) $this->browser->getResponse()->headers->get('Content-Security-Policy');
    self::assertStringContainsString("'sha256-" . base64_encode(hash('sha256', $inline, TRUE)) . "'", $policy);
    self::assertMatchesRegularExpression("/script-src 'self'( 'sha256-[A-Za-z0-9+\/=]+'){3};/", $policy);
    self::assertStringNotContainsString("'unsafe-inline' 'sha256", $policy);
    self::assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $policy);

    // A page with no sections does not carry it.
    $this->browser->request('GET', '/p/demo/tickets');
    self::assertResponseIsSuccessful();
    $other = (string) $this->browser->getResponse()->getContent();
    self::assertStringNotContainsString($inline, $other);
    self::assertStringNotContainsString('data-fold', $other);

    // A second person's Dashboard is kept under their own name.
    $this->browser->loginUser($this->member('kit', 'Kit'));
    $crawler = $this->browser->request('GET', '/');
    self::assertSame('kit', $crawler->filter('[data-fold]')->attr('data-fold'));
    self::assertCount($crawler->filter('.dashboard__panel')->count(), $crawler->filter('.dashboard__panel > details[open]'), 'every section is sent open, whoever asks');
  }

}
