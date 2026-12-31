<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Domain\Changes;
use Droost\Cockpit\Tests\Support\Demo;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The cockpit's pages, as a person signed in uses them.
 */
final class PagesTest extends CockpitTestCase {

  use Checkout;

  /**
   * A page that needs a person sends a stranger to the sign-in page.
   */
  public function testStrangerIsSentToSignIn(): void {
    $this->browser->request('GET', '/');
    self::assertResponseRedirects('/login');
    $this->browser->request('GET', '/p/harbour/tickets');
    self::assertResponseRedirects('/login');
    $this->browser->request('GET', '/login');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.flash--notice', 'No one can sign in yet');
  }

  /**
   * A person signs in with their password, and a wrong one is refused.
   */
  public function testPersonSignsIn(): void {
    Demo::fill($this->cockpit, password_hash('s3cret-words', PASSWORD_BCRYPT));

    $this->browser->request('GET', '/login');
    $this->browser->submitForm('Sign in', ['_username' => 'chad', '_password' => 'wrong']);
    self::assertResponseRedirects('/login');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', 'do not match');

    $this->browser->submitForm('Sign in', ['_username' => 'chad', '_password' => 's3cret-words']);
    self::assertResponseRedirects('/');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('h1', 'Dashboard');
    self::assertSelectorTextContains('.user-menu', 'Chad');

    // The page runs the cockpit's own scripts and no other: each inline
    // script it carries is one the policy names by its hash.
    $response = $this->browser->getResponse();
    $policy = (string) $response->headers->get('Content-Security-Policy');
    self::assertStringContainsString("frame-ancestors 'none'", $policy);
    self::assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
    preg_match_all('#<script>(.*?)</script>#s', (string) $response->getContent(), $inline);
    // Three on the Dashboard: the theme's, the one for the links' names,
    // and the one that shuts the sections the person folded.
    self::assertCount(3, $inline[1]);
    foreach ($inline[1] as $script) {
      self::assertStringContainsString("'sha256-" . base64_encode(hash('sha256', $script, TRUE)) . "'", $policy);
    }
    self::assertStringNotContainsString(' onchange=', (string) $response->getContent());

    $out = $this->browser->getCrawler()->filter('.user-menu a[aria-label="Sign out"]')->attr('href');
    self::assertIsString($out);
    $this->browser->request('GET', $out);
    self::assertResponseRedirects();
    $this->browser->request('GET', '/');
    self::assertResponseRedirects('/login');
  }

  /**
   * The links run across the top: the cockpit's, then the project's.
   *
   * Nothing stands beside a page, which is mostly read in a narrow pane.
   */
  public function testLinksAreTwoBarsAcrossTheTop(): void {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);

    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-1');
    self::assertResponseIsSuccessful();
    self::assertSelectorNotExists('.shell > aside, .sidebar');
    self::assertSelectorExists('.shell > .masthead + main');

    $cockpits = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn ($label): string => $label->text());
    // The last is the stand-in extension's: a group of its own in this bar.
    // People is there for an admin, which the demo's person is.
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
    ], $cockpits);
    self::assertSame([NULL, 'Cockpit', 'Release'], $crawler->filter('.topbar .nav__list')->each(static fn ($group): ?string => $group->attr('aria-label')));
    $projects = $crawler->filter('.masthead > .projectbar .nav__label')->each(static fn ($label): string => $label->text());
    self::assertSame(['Tickets', 'Queue', 'Runs', 'Specs', 'Knowledge', 'Skills', 'Settings'], $projects);
    // The cockpit's own bar has no Settings: there is none for all projects.
    self::assertNotContains('Settings', $cockpits);

    // Which project the second bar is of, and which of its links this is.
    self::assertSelectorTextContains('.projectbar__name', 'Harbour Lights');
    self::assertSame(['Tickets'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())));
    // Where the page is, above its title.
    self::assertSelectorTextContains('main > .crumbs', 'TICKET-1');

    // A page of no project keeps the project's bar, and marks its own link.
    $crawler = $this->browser->request('GET', '/agents');
    self::assertSame(['Agents'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())));
    self::assertCount(7, $crawler->filter('.projectbar .nav__link'));

    // With a second project the name is the switch.
    $this->cockpit->projects->create('pier', 'Pier Shop', 'The shop.', 'git@example.test:pier/shop.git');
    $crawler = $this->browser->request('GET', '/agents');
    self::assertSelectorNotExists('.projectbar__name');
    self::assertSame(['Harbour Lights', 'Pier Shop'], $crawler->filter('.projectbar .project-switch option')->each(static fn ($option): string => $option->text()));
  }

  /**
   * Every page answers, with what the demo put there.
   */
  public function testEveryPageAnswers(): void {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);
    $pages = [
      '/' => 'Waiting on you',
      '/questions' => 'Should the footer stop being fixed',
      '/agents' => 'site-agent',
      '/agents/site-agent' => 'TICKET-1, build, attempt 2',
      '/agents/new' => 'Make the seat',
      '/agents?project=harbour' => 'handed it to site-agent',
      '/agents?log=runs' => 'phase.attempted',
      '/agents?log=people' => 'No password has been changed yet.',
      '/agents?log=removed' => 'Nothing has been removed.',
      '/p/harbour/tickets/TICKET-3/remove' => 'Its id, TICKET-3, is never given to another ticket.',
      '/p/harbour/specs/news-listing/remove' => 'Its 2 revisions, and who wrote each, are kept.',
      '/agents/site-agent/remove' => 'Its name, site-agent, is free for a new seat.',
      '/projects/harbour/remove' => 'Its slug, harbour, is free for a new project',
      '/account' => 'Change your password',
      '/people' => 'signs in as',
      '/projects' => 'Harbour Lights',
      '/extensions' => 'ticket_move',
      '/p/harbour/skills' => 'New markup lives in an SDC component.',
      '/p/harbour/settings' => 'HR1: New markup lives in an SDC component',
      '/p/harbour/tickets' => 'Footer overlaps content on mobile',
      '/p/harbour/tickets?view=list' => 'Spike: ticket shop embed',
      '/p/harbour/tickets?view=board' => 'Footer overlaps content on mobile',
      '/p/harbour/tickets?q=footer' => 'Footer overlaps',
      '/p/harbour/tickets/new' => 'File it',
      '/p/harbour/tickets/TICKET-1' => 'harbour_theme',
      '/p/harbour/tickets/TICKET-1?tab=diff' => 'harbour_news.routing.yml',
      '/p/harbour/tickets/TICKET-1?tab=history' => 'Build it.',
      '/p/harbour/tickets/TICKET-1/edit' => 'Save',
      '/p/harbour/queue' => 'Ready, in order',
      '/questions/record' => 'What is never answered from the record',
      '/p/harbour/runs' => 'phpunit',
      '/p/harbour/runs?status=waiting' => 'TICKET-2',
      '/p/harbour/runs/run-7f3a9c21d4e8' => 'NewsListingTest::testPagerShowsTwelve',
      '/p/harbour/runs/run-2b6e0d95a1c3' => 'Keep it fixed and pad the content',
      '/p/harbour/specs' => 'News listing',
      '/p/harbour/specs/new' => 'Write it',
      '/p/harbour/specs/news-listing' => 'twelve',
      '/p/harbour/specs/news-listing?revision=1' => 'ten to a page',
      '/p/harbour/specs/news-listing/edit' => 'Keep as a new revision',
      '/p/harbour/specs/news-listing/diff' => 'The pager is keyboard-usable',
      '/p/harbour/knowledge' => 'News images are 16:9',
      '/p/harbour/knowledge?q=theme' => 'Rebuild the theme',
      '/p/harbour/knowledge/new' => 'Write it down',
      '/p/harbour/knowledge/1' => 'cropped to 16:9',
      '/pages' => 'News published each week',
      '/pages?kind=note' => 'Where the news listing stands',
      '/pages?kind=research' => 'Which crop the old site used',
      '/pages?kind=report' => 'News published each week',
      '/pages/new' => 'Never a secret or a token.',
      '/pages/new?kind=research' => 'Decisions left open',
      '/pages/1' => 'One check of the pager is still failing.',
      '/pages/1/edit' => 'The run of TICKET-1, attempt 2',
      '/pages/1/remove' => 'every earlier version of it',
      '/pages/2' => 'Only inferred',
      '/pages/2/edit' => 'Read today; the archive is from March',
      '/pages/3' => 'The figures, in articles',
      '/pages/3/versions/1' => 'Read the current one',
      '/pages/3/remove' => 'every earlier version of it',
      '/todo' => 'Choose the crop for the news images',
      '/todo?all=1' => 'as the listing has it',
      '/todo/new' => 'Write it down',
      '/todo/1/edit' => 'The client sent two crops.',
      '/todo/1/remove' => 'Removing it does not cross it off',
      '/vault' => 'It cannot be recovered.',
      '/p/harbour/documents/AGENTS.md' => 'Custom code is in',
      '/p/harbour/documents/droost/droost.yml' => 'droost_cockpit',
    ];
    foreach ($pages as $path => $words) {
      $this->browser->request('GET', $path);
      $response = $this->browser->getResponse();
      self::assertSame(200, $response->getStatusCode(), $path . ' answers: ' . substr(strip_tags((string) $response->getContent()), 0, 600));
      self::assertStringContainsString($words, html_entity_decode((string) $response->getContent()), $path . ' shows ' . $words);
    }
    $this->browser->request('GET', '/p/harbour/tickets/TICKET-99');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/p/nowhere/tickets');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/scratchpad/99');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/research/99');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/pages/99');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/pages/3/versions/9');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/todo/99/edit');
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * The Tickets page is the list unless the address asks for the board.
   */
  public function testTicketsOpenOnTheList(): void {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);
    $active = static fn (Crawler $page): array => $page->filter('.tabs .is-active')->each(static fn (Crawler $tab): string => trim($tab->text()));

    // No view named, the list named, and a view the page does not have.
    foreach (['/p/harbour/tickets', '/p/harbour/tickets?view=list', '/p/harbour/tickets?view=nothing'] as $path) {
      $page = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertCount(1, $page->filter('table.table'), $path . ' shows the list');
      self::assertCount(0, $page->filter('#board'), $path . ' shows no board');
      self::assertSame(['List'], $active($page), $path);
      self::assertCount(0, $page->filter('form.form--inline input[name="view"]'), $path . ': the filter stays on the list');
    }

    // The board, at its own address, with the part that updates itself.
    $page = $this->browser->request('GET', '/p/harbour/tickets?view=board');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $page->filter('#board[data-refresh][data-live="tickets"]'));
    self::assertCount(0, $page->filter('table.table'));
    self::assertSame(['Board'], $active($page));
    self::assertSame('board', $page->filter('form.form--inline input[name="view"]')->attr('value'));

    // The filter sent from the board stays on the board.
    $this->browser->submit($page->selectButton('Filter')->form(['q' => 'footer']));
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('view=board', (string) $this->browser->getRequest()->getQueryString());
    self::assertCount(1, $this->browser->getCrawler()->filter('#board'));

    // The tabs keep the search and the filter, and each leads to its view.
    foreach (['/p/harbour/tickets?q=footer&assignee=none', '/p/harbour/tickets?view=board&q=footer&assignee=none'] as $path) {
      $page = $this->browser->request('GET', $path);
      $tabs = [];
      foreach ($page->filter('.tabs a') as $tab) {
        self::assertInstanceOf(\DOMElement::class, $tab);
        parse_str((string) parse_url($tab->getAttribute('href'), PHP_URL_QUERY), $query);
        $tabs[trim($tab->textContent)] = $query;
      }
      self::assertSame(['view' => 'board', 'q' => 'footer', 'assignee' => 'none'], $tabs['Board'], $path);
      self::assertSame(['view' => 'list', 'q' => 'footer', 'assignee' => 'none'], $tabs['List'], $path);
    }
    $page = $this->browser->request('GET', '/p/harbour/tickets?q=footer');
    $this->browser->click($page->filter('.tabs a')->reduce(static fn (Crawler $tab): bool => trim($tab->text()) === 'List')->link());
    self::assertCount(1, $this->browser->getCrawler()->filter('table.table'));
    self::assertCount(0, $this->browser->getCrawler()->filter('#board'));

    // The links to a state's tickets, on the Dashboard. The project's
    // Skills page counts no tickets (TICKET-90).
    self::assertCount(0, $this->browser->request('GET', '/p/harbour/skills')->filter('a.stat'));
    foreach (['/' => '#panel-projects a.stat'] as $path => $selector) {
      $links = $this->browser->request('GET', $path)->filter($selector)->reduce(static fn (Crawler $link): bool => str_contains((string) $link->attr('href'), '/p/harbour/tickets'));
      self::assertGreaterThan(0, $links->count(), $path . ' links to the tickets of a state');
      foreach ($links->each(static fn (Crawler $link): string => (string) $link->attr('href')) as $href) {
        self::assertStringContainsString('#', $href, $path);
        $page = $this->browser->request('GET', $href);
        self::assertCount(1, $page->filter('table.table'), $href . ' lands on the list');
        self::assertCount(0, $page->filter('#board'), $href);
      }
    }
  }

  /**
   * Activity is the lower part of the Agents page, and has no page.
   *
   * The address chooses the log and its project. The address Activity had
   * leads there for good, with the log and the project it was asked with.
   */
  public function testActivityIsBelowTheAgents(): void {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);
    $hrefs = static fn (Crawler $page): array => $page->filter('#activity .tabs__tab')->each(static fn (Crawler $tab): string => trim($tab->text()) . ' ' . $tab->attr('href'));
    $active = static fn (Crawler $page): array => $page->filter('#activity .tabs__tab.is-active')->each(static fn (Crawler $tab): string => trim($tab->text()));

    // The agents first, then the part headed Activity: its tabs, the
    // choice of project and the log are inside it, and not above the page.
    $crawler = $this->browser->request('GET', '/agents');
    self::assertResponseIsSuccessful();
    $html = (string) $this->browser->getResponse()->getContent();
    $agents = strpos($html, 'id="agents"');
    $activity = strpos($html, 'id="activity"');
    self::assertIsInt($agents);
    self::assertIsInt($activity);
    self::assertLessThan($activity, $agents, 'the agents come before the activity');
    self::assertCount(1, $crawler->filter('.page-body > #agents + section#activity'));
    self::assertSame('Activity', trim($crawler->filter('#activity > h2')->text()));
    self::assertCount(1, $crawler->filter('#activity #activity-log .timeline'));
    self::assertCount(4, $crawler->filter('.tabs__tab'), 'the tabs are the part\'s own');
    self::assertSame('Agents', trim($crawler->filter('.page-title')->text()));
    self::assertSame([
      'Tickets /agents#activity',
      'Run events /agents?log=runs#activity',
      'People /agents?log=people#activity',
      'Removed /agents?log=removed#activity',
    ], $hrefs($crawler));
    self::assertSame(['Tickets'], $active($crawler));
    self::assertSame('Every project', trim($crawler->filter('#activity-of')->text()));
    self::assertStringContainsString('handed it to site-agent', $crawler->filter('#activity-log')->text());
    // The choice of project: theirs, sent to the page at the part.
    $form = $crawler->filter('#activity form');
    self::assertSame(['get', '/agents#activity'], [$form->attr('method'), $form->attr('action')]);
    self::assertSame(['Every project', 'Harbour Lights'], $form->filter('#project option')->each(static fn (Crawler $option): string => $option->text()));
    self::assertCount(0, $form->filter('input[name="log"]'), 'the ticket log is the one with no name');

    // Each log by its name, its tab marked, with what it holds.
    $logs = [
      'runs' => ['Run events', 'phase.attempted'],
      'people' => ['People', 'No password has been changed yet.'],
      'removed' => ['Removed', 'Nothing has been removed.'],
    ];
    foreach ($logs as $log => [$tab, $words]) {
      $crawler = $this->browser->request('GET', '/agents?log=' . $log);
      self::assertResponseIsSuccessful();
      self::assertSame([$tab], $active($crawler), $log);
      self::assertStringContainsString($words, $crawler->filter('#activity-log')->text(), $log);
      self::assertStringNotContainsString('handed it to site-agent', $crawler->filter('#activity-log')->text(), $log);
      self::assertSame($log === 'people' ? 'Everyone who signs in' : 'Every project', trim($crawler->filter('#activity-of')->text()));
      // The People log is of no project: it has nothing to choose.
      self::assertCount($log === 'people' ? 0 : 1, $crawler->filter('#activity form'), $log);
      if ($log !== 'people') {
        self::assertSame($log, $crawler->filter('#activity form input[type="hidden"][name="log"]')->attr('value'));
        self::assertSame('/agents#activity', $crawler->filter('#activity form')->attr('action'));
      }
      self::assertSame(['desk', 'laptop-runner', 'site-agent'], $crawler->filter('#agents tbody tr td:first-child a')->each(static fn (Crawler $seat): string => $seat->text()), $log);
    }

    // A log the page does not have is the ticket log, and refuses nothing.
    $crawler = $this->browser->request('GET', '/agents?log=everything');
    self::assertResponseIsSuccessful();
    self::assertSame(['Tickets'], $active($crawler));
    self::assertStringContainsString('handed it to site-agent', $crawler->filter('#activity-log')->text());

    // A project chosen is named, selected, and kept by every tab but People.
    $crawler = $this->browser->request('GET', '/agents?log=removed&project=harbour');
    self::assertResponseIsSuccessful();
    self::assertSame('Harbour Lights', trim($crawler->filter('#activity-of')->text()));
    self::assertSame(['Harbour Lights'], $crawler->filter('#project option[selected]')->each(static fn (Crawler $option): string => $option->text()));
    self::assertSame(['Removed'], $active($crawler));
    self::assertSame([
      'Tickets /agents?project=harbour#activity',
      'Run events /agents?log=runs&project=harbour#activity',
      'People /agents?log=people#activity',
      'Removed /agents?log=removed&project=harbour#activity',
    ], $hrefs($crawler));
    // Neither part names an address to ask again: each asks for this one,
    // with its log and its project, and takes its own part from the answer.
    self::assertSame(['agents', 'activity-log'], $crawler->filter('[data-refresh]')->each(static fn (Crawler $part): string => (string) $part->attr('id')));
    self::assertCount(0, $crawler->filter('[data-refresh-url]'));
    self::assertCount(1, $crawler->filter('#activity-log #removed, #activity-log .empty'));
    // Sent, the form asks for the log that was shown and the project chosen.
    $sent = $crawler->filter('#activity form')->form(['project' => 'harbour']);
    self::assertSame('GET', $sent->getMethod());
    self::assertStringEndsWith('/agents?log=removed&project=harbour#activity', $sent->getUri());
    // A project that is not one of theirs is none named.
    $crawler = $this->browser->request('GET', '/agents?log=runs&project=nowhere');
    self::assertResponseIsSuccessful();
    self::assertSame('Every project', trim($crawler->filter('#activity-of')->text()));
    self::assertStringContainsString('phase.attempted', $crawler->filter('#activity-log')->text());
    self::assertStringNotContainsString('nowhere', (string) $this->browser->getResponse()->getContent());

    // The Dashboard's panel of what happened lately leads to the part.
    $crawler = $this->browser->request('GET', '/');
    self::assertSame(['/agents#activity'], $crawler->filter('a')->reduce(static fn (Crawler $a): bool => trim($a->text()) === 'All activity')->each(static fn (Crawler $a): string => (string) $a->attr('href')));
    self::assertCount(0, $crawler->filter('a[href^="/activity"]'));

    // The address Activity had shows no log: it leads to the part, for
    // good, with the log and the project it was asked with.
    $leads = [
      '/activity' => '/agents#activity',
      '/activity?log=runs' => '/agents?log=runs#activity',
      '/activity?log=people' => '/agents?log=people#activity',
      '/activity?log=removed' => '/agents?log=removed#activity',
      '/activity?project=harbour' => '/agents?project=harbour#activity',
      '/activity?log=removed&project=harbour' => '/agents?log=removed&project=harbour#activity',
      '/activity?log=everything' => '/agents#activity',
      '/activity?log=everything&project=harbour' => '/agents?project=harbour#activity',
      '/activity?log=tickets' => '/agents#activity',
    ];
    foreach ($leads as $from => $to) {
      $this->browser->request('GET', $from);
      self::assertResponseRedirects($to, 301, $from);
      $body = (string) $this->browser->getResponse()->getContent();
      self::assertStringNotContainsString('timeline', $body, $from . ' shows no log');
      self::assertStringNotContainsString('site-agent', $body, $from . ' shows no log');
    }
    $this->browser->request('GET', '/activity?log=removed&project=harbour');
    $crawler = $this->browser->followRedirect();
    self::assertResponseIsSuccessful();
    self::assertSame(['Removed'], $active($crawler));
    self::assertSame('Harbour Lights', trim($crawler->filter('#activity-of')->text()));

    // Someone shown no seat still has the part, below the words that say so.
    $this->cockpit->projects->create('pier', 'Pier Shop', 'The shop.', 'git@example.test:pier/shop.git');
    $this->browser->loginUser($this->member('kit', 'Kit', 'pier'));
    $crawler = $this->browser->request('GET', '/agents?log=runs');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $crawler->filter('#agents'));
    self::assertCount(1, $crawler->filter('.page-body > .empty + section#activity'));
    self::assertStringContainsString('No seat in your projects.', $crawler->filter('.page-body > .empty')->text());
    self::assertSame(['Run events'], $active($crawler));
    self::assertSame(['Every project', 'Pier Shop'], $crawler->filter('#project option')->each(static fn (Crawler $option): string => $option->text()));
    self::assertStringContainsString('No run has sent an event yet.', $crawler->filter('#activity-log')->text());

    // Signed out, the old address answers as every page does: sign in.
    $this->browser->restart();
    foreach (['/activity', '/activity?log=removed&project=harbour', '/agents?log=removed'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseRedirects('/login', 302, $path);
    }
  }

  /**
   * Each part that refreshes names the topics it shows, for the stream.
   *
   * It keeps its own seconds, which the page asks on when it has no stream.
   * Every page names the stream's address and the cursor it was rendered
   * at; a page under a project listens to that project alone.
   */
  public function testPartsNameWhatTheyShow(): void {
    $demo = Demo::fill($this->cockpit);
    $second = Demo::second($this->cockpit, $demo['person']);
    $this->browser->loginUser($demo['person']);
    $session = $second['session'];
    // The Agents page has two parts: the agents, and the log below them.
    $agents = [
      'agents' => ['15', 'agents sessions tickets runs'],
      'activity-log' => ['20', 'tickets runs'],
    ];
    $parts = [
      '/' => ['dashboard' => ['15', 'tickets runs questions agents sessions']],
      '/p/harbour/tickets?view=board' => ['board' => ['20', 'tickets']],
      '/p/harbour/queue' => ['queue-now' => ['15', 'tickets sessions'], 'queue-list' => ['15', 'tickets sessions']],
      '/p/harbour/runs' => ['runs' => ['15', 'runs']],
      '/p/harbour/runs/run-7f3a9c21d4e8' => ['run' => ['10', 'runs questions']],
      '/agents' => $agents,
      '/agents?log=runs&project=harbour' => $agents,
      '/agents/site-agent' => ['agent' => ['15', 'agents sessions tickets runs']],
      '/sessions/' . $session => ['session' => ['5', 'sessions questions journal:' . $session]],
      '/questions' => ['questions' => ['15', 'questions sessions']],
    ];
    $cursor = self::service(Changes::class)->cursor();
    self::assertGreaterThan(0, $cursor);
    foreach ($parts as $path => $expected) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      $found = [];
      foreach ($crawler->filter('[data-refresh]') as $part) {
        self::assertInstanceOf(\DOMElement::class, $part);
        $found[$part->getAttribute('id')] = [$part->getAttribute('data-refresh'), $part->getAttribute('data-live')];
      }
      self::assertSame($expected, $found, $path . ' names what each part shows');
      $body = $crawler->filter('body');
      self::assertSame(
        [str_starts_with($path, '/p/harbour') ? '/live?project=harbour' : '/live', (string) $cursor],
        [$body->attr('data-live-url'), $body->attr('data-live-cursor')],
        $path . ' names the stream and its cursor',
      );
    }

    // A page that does not refresh names them as well, and opens no stream
    // only because it has no part that listens.
    $body = $this->browser->request('GET', '/p/harbour/specs')->filter('body');
    self::assertSame(
      ['/live?project=harbour', (string) $cursor],
      [$body->attr('data-live-url'), $body->attr('data-live-cursor')],
    );
    self::assertCount(0, $body->filter('[data-live]'));

    // Nobody signed in: no stream to name.
    $this->browser->restart();
    $crawler = $this->browser->request('GET', '/login');
    self::assertCount(1, $crawler->filter('body.cockpit'));
    self::assertNull($crawler->filter('body')->attr('data-live-url'));
  }

  /**
   * What a person does on a ticket's page is done as theirs, by the rules.
   */
  public function testPersonWorksTicket(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $this->browser->loginUser($demo['person']);

    $this->browser->request('GET', '/p/harbour/tickets/TICKET-4');
    $this->browser->submitForm('Approve to build', ['reason' => 'Next sprint.']);
    self::assertResponseRedirects('/p/harbour/tickets/TICKET-4');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'TICKET-4 is now ready');
    self::assertSame('ready', $this->cockpit->tickets->get($project, 'TICKET-4')['status']);

    $this->browser->submitForm('Hand over', ['seat' => 'site-agent']);
    $this->browser->followRedirect();
    self::assertSame('site-agent', $this->cockpit->tickets->get($project, 'TICKET-4')['assignee']);

    $this->browser->submitForm('Comment', ['text' => 'Wait for **11.5.1**.']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.timeline', 'Wait for 11.5.1.');
    $history = $this->cockpit->tickets->history($project, 'TICKET-4');
    self::assertSame(['Chad', 'comment'], [self::dig(end($history), 'actor'), self::dig(end($history), 'kind')]);

    // A move the table does not have is refused, and says what would work.
    $this->browser->request('POST', '/p/harbour/tickets/TICKET-4/move', [
      'to' => 'done',
      '_token' => $this->csrf('/p/harbour/tickets/TICKET-4', 'form[action$="/move"] input[name=_token]'),
    ]);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', 'from there a ticket goes to in_progress or backlog');

    // A form that is not the cockpit's own is refused whole.
    $this->browser->request('POST', '/p/harbour/tickets/TICKET-4/move', ['to' => 'backlog', '_token' => 'forged']);
    self::assertResponseStatusCodeSame(403);
    self::assertSame('ready', $this->cockpit->tickets->get($project, 'TICKET-4')['status']);

    $this->browser->request('GET', '/p/harbour/tickets/new');
    $this->browser->submitForm('File it', [
      'title' => 'A ticket from the page',
      'type' => 'bug',
      'body' => 'Words.',
      'priority' => '3',
      'spec' => 'news-listing',
    ]);
    self::assertResponseRedirects('/p/harbour/tickets/TICKET-8');
    $filed = $this->cockpit->tickets->get($project, 'TICKET-8');
    self::assertSame(
      ['backlog', 'bug', 3, 'news-listing'],
      [$filed['status'], $filed['type'], $filed['priority'], $filed['spec']],
    );
    self::assertSame('Chad', $this->cockpit->tickets->entity($project, 'TICKET-8')->createdBy);
  }

  /**
   * An answer given on the page is a person's, and waits for the project.
   */
  public function testPersonAnswersQuestion(): void {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);

    $this->browser->request('GET', '/questions');
    self::assertSelectorTextContains('.option.is-recommended, .option', 'Mobile only');
    $this->browser->submitForm('Answer', ['option' => 'Everywhere']);
    self::assertResponseRedirects('/questions');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Answer recorded');

    $pending = $this->cockpit->runs->pendingAnswers($demo['project']);
    self::assertCount(1, $pending);
    self::assertSame(['Everywhere', 'Chad', TRUE, 'q-footer'], [
      self::dig($pending, 0, 'answer'),
      self::dig($pending, 0, 'answered_by'),
      self::dig($pending, 0, 'by_person'),
      self::dig($pending, 0, 'ref'),
    ]);
    // The same answer from a desktop app's seat is recorded as a seat's.
    $project = $demo['project'];
    $this->cockpit->runs->ingest($project, $demo['agent'], [
      self::event(9, 'question.asked', ['question_id' => 'q-two', 'question' => ['question' => 'Twelve or ten?']], 'run-2b6e0d95a1c3', 'TICKET-2'),
    ]);
    $open = $this->cockpit->runs->questions($project);
    $this->cockpit->runs->answer(self::whole(self::dig($open, 0, 'id')), 'Twelve', $demo['desk']);
    $pending = $this->cockpit->runs->pendingAnswers($project);
    self::assertSame([TRUE, FALSE], array_column($pending, 'by_person'));
  }

  /**
   * A spec is edited as a new revision, compared, and approved by a person.
   */
  public function testPersonEditsAndApprovesSpec(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $this->browser->loginUser($demo['person']);

    $this->browser->request('GET', '/p/harbour/specs/news-listing/edit');
    $this->browser->submitForm('Keep as a new revision', [
      'title' => 'News listing',
      'body' => "## What\n\nA page of news, newest first, twelve to a page, with a search box.",
      'note' => 'Search is in after all',
    ]);
    self::assertResponseRedirects('/p/harbour/specs/news-listing');
    $spec = $this->cockpit->specs->get($project, 'news-listing');
    self::assertSame(['draft', 3, 2], [$spec['status'], $spec['revision'], $spec['approved_revision']], 'a changed spec is a draft, approved where it was');

    $this->browser->request('GET', '/p/harbour/specs/news-listing/diff?from=2&to=3');
    self::assertSelectorTextContains('.diff__line--add', 'with a search box');
    self::assertSelectorTextContains('.diff__line--del', 'twelve');

    $this->browser->request('GET', '/p/harbour/specs/news-listing');
    $this->browser->submitForm('Approve revision 3');
    $spec = $this->cockpit->specs->get($project, 'news-listing');
    self::assertSame(['approved', 3, 'Chad'], [$spec['status'], $spec['approved_revision'], $spec['approved_by']]);
    self::assertSame([TRUE, TRUE, FALSE], array_column((array) $spec['revisions'], 'by_person'), 'each revision says whether a person wrote it');
  }

  /**
   * A run's spec kept for a ticket is listed, and linked from its ticket.
   */
  public function testKeptSpecIsListedAndLinkedFromItsTicket(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $this->browser->loginUser($demo['person']);
    $links = static fn (Crawler $crawler, string $selector): array => $crawler->filter($selector)->each(
      static fn (Crawler $a): string => $a->attr('href') . ' ' . trim((string) preg_replace('/\s+/', ' ', $a->text())),
    );

    // TICKET-2 builds no spec and has a run's question open; before a spec
    // is kept for it nothing links to one.
    $crawler = $this->browser->request('GET', '/questions');
    self::assertSame([], array_filter($links($crawler, 'form.question a'), static fn (string $link): bool => str_contains($link, '/specs/ticket-2')));

    $this->cockpit->specs->keep($project, 'TICKET-2', "# The footer on mobile\n\nThe footer clears the content at 320 pixels.\n", '', 'run-2b6e0d95a1c3', $demo['agent']);
    $this->cockpit->specs->keep($project, 'TICKET-2', "# The footer on mobile\n\nThe footer clears the content at 360 pixels.\n", '', 'run-2b6e0d95a1c3', $demo['agent']);

    // The Specs page lists it, as a draft at its second revision.
    $crawler = $this->browser->request('GET', '/p/harbour/specs');
    self::assertResponseIsSuccessful();
    $row = $crawler->filter('table.table tbody tr')->reduce(static fn (Crawler $tr): bool => str_contains($tr->text(), 'ticket-2'));
    self::assertCount(1, $row);
    self::assertMatchesRegularExpression('/^The footer on mobile ticket-2 Draft 2 site-agent/', trim((string) preg_replace('/\s+/', ' ', $row->text())));

    // Its two revisions are compared on its page.
    $this->browser->request('GET', '/p/harbour/specs/ticket-2/diff?from=1&to=2');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.diff__line--add', '360 pixels');
    self::assertSelectorTextContains('.diff__line--del', '320 pixels');
    $crawler = $this->browser->request('GET', '/p/harbour/specs/ticket-2?revision=1');
    self::assertSelectorTextContains('.prose', '320 pixels');
    self::assertStringContainsString('from the droost run run-2b6e0d95a1c3', $crawler->filter('aside')->text());

    // The spec's page lists the ticket it is kept for.
    $crawler = $this->browser->request('GET', '/p/harbour/specs/ticket-2');
    self::assertContains('/p/harbour/tickets/TICKET-2 TICKET-2', $links($crawler, 'aside a'));
    self::assertStringContainsString('Kept for a ticket', $crawler->filter('aside')->text());

    // The ticket's page shows it, and its open question links to it.
    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-2');
    self::assertResponseIsSuccessful();
    self::assertContains('/p/harbour/specs/ticket-2 The footer on mobile', $links($crawler, 'a'));
    self::assertStringContainsString('Kept from a droost run of this ticket', $crawler->text());
    $crawler = $this->browser->request('GET', '/questions');
    self::assertContains('/p/harbour/specs/ticket-2 Read the spec: The footer on mobile', $links($crawler, 'form.question .question__about a'));

    // A ticket that names the spec it builds shows that one, and not one
    // kept under its key.
    $this->cockpit->specs->keep($project, 'TICKET-1', "# The listing, from a run\n\nTwelve to a page.\n", '', 'run-7f3a9c21d4e8', $demo['agent']);
    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-1');
    $shown = $links($crawler, 'a');
    self::assertContains('/p/harbour/specs/news-listing News listing', $shown);
    self::assertSame([], array_filter($shown, static fn (string $link): bool => str_contains($link, '/specs/ticket-1')));
    self::assertStringNotContainsString('Kept from a droost run', $crawler->text());
    $crawler = $this->browser->request('GET', '/p/harbour/specs/ticket-1');
    self::assertStringNotContainsString('Kept for a ticket', $crawler->filter('aside')->text(), 'TICKET-1 builds another spec');
    self::assertSame('news-listing', $this->cockpit->specs->of($this->cockpit->tickets->entity($project, 'TICKET-1'))?->slug);
  }

  /**
   * A project's Specs page with no spec says where a run's spec comes from.
   */
  public function testEmptySpecsPageSaysWhereSpecsComeFrom(): void {
    $demo = Demo::fill($this->cockpit);
    $this->cockpit->projects->create('empty', 'Empty');
    $this->browser->loginUser($demo['person']);

    $crawler = $this->browser->request('GET', '/p/empty/specs');
    self::assertResponseIsSuccessful();
    $words = trim((string) preg_replace('/\s+/', ' ', $crawler->filter('main')->text()));
    self::assertStringContainsString('No spec yet.', $words);
    self::assertStringContainsString('A droost run\'s spec is kept here when its supervisor sends it, under its ticket\'s key.', $words);
    self::assertStringContainsString('For the runs that are over, or a run with no supervisor, cockpit spec:read empty <the project\'s folder>', $words);
    self::assertStringContainsString('ddev cockpit spec:read', $words);

    // A project that has specs does not say it.
    $crawler = $this->browser->request('GET', '/p/harbour/specs');
    self::assertStringNotContainsString('spec:read', $crawler->text());
  }

  /**
   * A seat is made on the page and its token shown once; only an admin may.
   */
  public function testAdminMakesSeat(): void {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);

    $this->browser->request('GET', '/agents/new');
    $crawler = $this->browser->submitForm('Make the seat', [
      'name' => 'night-runner',
      'role' => 'agent',
      'project' => 'harbour',
      'host' => 'runner',
    ]);
    self::assertResponseIsSuccessful();
    $token = $crawler->filter('#token')->text();
    self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
    self::assertSame('night-runner', $this->cockpit->seats->authenticate($token)?->name);
    $this->browser->request('GET', '/agents/night-runner');
    self::assertStringNotContainsString($token, (string) $this->browser->getResponse()->getContent(), 'the token is not shown again');

    $guest = $this->person('guest', 'Guest');
    $this->browser->loginUser($guest);
    $this->browser->request('GET', '/agents/new');
    self::assertResponseStatusCodeSame(403);
    $this->browser->request('GET', '/agents');
    self::assertResponseIsSuccessful();
  }

  /**
   * What an agent wrote is shown as text, never run as markup.
   */
  public function testAgentsWordsAreNotMarkup(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $this->cockpit->tickets->comment($project, 'TICKET-1', '<script>alert(1)</script> and [a link](javascript:alert(2)) <b onmouseover=alert(6)>bold</b>', $demo['agent']);
    $this->cockpit->tickets->update($project, 'TICKET-3', [
      'title' => '<img src=x onerror=alert(3)>',
      'body' => '<iframe src="https://example.test"></iframe>' . "\n\n" . '<img src=y onerror=alert(4)> <a href="#" onclick="alert(5)">here</a>',
    ], $demo['desk']);
    $this->cockpit->specs->save($project, 'news-listing', '', '<img src=z onerror=alert(7)> and <form action="https://example.test"><input name=q></form>', $demo['agent']);
    $this->cockpit->knowledge->add($project, 'note', 'A note', '<img src=k onerror=alert(8)>', '', 'site-agent');
    $this->browser->loginUser($demo['person']);

    $pages = [
      '/p/harbour/tickets/TICKET-1',
      '/p/harbour/tickets/TICKET-3',
      '/p/harbour/tickets',
      '/p/harbour/specs/news-listing',
      '/p/harbour/knowledge/4',
      '/agents',
      '/',
    ];
    foreach ($pages as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      $html = (string) $this->browser->getResponse()->getContent();
      // No tag an agent wrote is a tag on the page, whatever the tag.
      $tags = [
        '<script>alert',
        '<img src=',
        '<iframe',
        '<b onmouseover',
        '<a href="#" onclick',
        '<form action="https://example.test"',
        'href="javascript:',
      ];
      foreach ($tags as $markup) {
        self::assertStringNotContainsString($markup, $html, $path . ' renders ' . $markup);
      }
    }
    $this->browser->request('GET', '/p/harbour/tickets/TICKET-3');
    self::assertStringContainsString('&lt;img src=y onerror=alert(4)&gt;', (string) $this->browser->getResponse()->getContent(), 'it is shown as the text it is');
  }

  /**
   * Beside a project, a ticket's diff is read from the project's checkout.
   */
  public function testDiffIsReadFromCheckout(): void {
    $dir = $this->checkout();
    file_put_contents($dir . '/notes.txt', "one\nthree\n");
    $_ENV['COCKPIT_PROJECT_DIR'] = $dir;
    try {
      $demo = Demo::fill($this->cockpit);
      $this->browser->loginUser($demo['person']);

      $this->browser->request('GET', '/p/harbour/tickets/TICKET-3?tab=diff');
      self::assertSelectorTextContains('.empty', 'No diff yet.');
      $this->browser->submitForm('Read it now', ['base' => 'HEAD']);
      self::assertResponseRedirects('/p/harbour/tickets/TICKET-3?tab=diff');
      $this->browser->followRedirect();
      self::assertSelectorTextContains('.diff__file-head', 'notes.txt');
      self::assertSelectorTextContains('.diff__line--add', 'three');
      self::assertSelectorTextContains('.diff__line--del', 'two');
      $kept = $this->cockpit->tickets->diff($this->cockpit->tickets->entity($demo['project'], 'TICKET-3'));
      self::assertSame(
        [1, 1, 1, 'Chad', 'HEAD'],
        [$kept?->files, $kept?->additions, $kept?->deletions, $kept?->sentBy, $kept?->base],
      );

      // A base is a name git knows, never an option to git.
      $this->browser->submitForm('Read it now', ['base' => '--output=/tmp/cockpit-should-not-exist']);
      $this->browser->followRedirect();
      self::assertSelectorTextContains('.flash--error', 'A base is a branch, a tag or a commit');
      self::assertFileDoesNotExist('/tmp/cockpit-should-not-exist');
    }
    finally {
      unset($_ENV['COCKPIT_PROJECT_DIR']);
    }
  }

  /**
   * The token of a form on a page.
   */
  private function csrf(string $path, string $selector): string {
    return (string) $this->browser->request('GET', $path)->filter($selector)->attr('value');
  }

}
