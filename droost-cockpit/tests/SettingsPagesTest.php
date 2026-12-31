<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A project's Settings page, and its limits set there (TICKET-85).
 */
final class SettingsPagesTest extends CockpitTestCase {

  /**
   * Two projects, an admin in neither, and Chad in the first, signed in.
   *
   * @return array{demo: int, other: int, admin: \Droost\Cockpit\Entity\User, chad: \Droost\Cockpit\Entity\User}
   *   The two projects, the admin and the person.
   */
  private function scene(): array {
    $this->cockpit->projects->create('demo', 'Demo');
    $this->cockpit->projects->create('other', 'Other');
    $admin = $this->person('ada', 'Ada', TRUE);
    $chad = $this->member();
    $this->browser->loginUser($chad);
    return [
      'demo' => $this->cockpit->projects->id('demo'),
      'other' => $this->cockpit->projects->id('other'),
      'admin' => $admin,
      'chad' => $chad,
    ];
  }

  /**
   * What a manager's seat is answered by a tool.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array{error: bool, text: string, data: array<array-key, mixed>}
   *   Whether it was refused, what it said, and that decoded when it is
   *   JSON.
   */
  private function tool(Seat $seat, string $tool, array $arguments): array {
    $answer = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => $tool, 'arguments' => $arguments],
    ], $seat);
    $text = self::words(self::dig($answer, 'result', 'content', 0, 'text'));
    $data = json_decode($text, TRUE);
    return [
      'error' => self::dig($answer, 'result', 'isError') === TRUE,
      'text' => $text,
      'data' => is_array($data) ? $data : [],
    ];
  }

  /**
   * A good token for the Settings page's forms, in the browser's session.
   */
  private function formToken(): string {
    $token = bin2hex(random_bytes(8));
    $session = $this->browser->getRequest()->getSession();
    $session->set('_csrf/settings', $token);
    $session->save();
    return $token;
  }

  /**
   * The names of the links of one of the two bars, in order.
   *
   * @return list<string>
   *   The names.
   */
  private static function bar(Crawler $crawler, string $bar): array {
    return $crawler->filter('.masthead > .' . $bar . ' .nav__label')->each(static fn (Crawler $label): string => trim($label->text()));
  }

  /**
   * The link that is the current one, by its name.
   *
   * @return list<string>
   *   The names of the current links.
   */
  private static function current(Crawler $crawler): array {
    return $crawler->filter('.masthead [aria-current="page"] .nav__label')->each(static fn (Crawler $label): string => trim($label->text()));
  }

  /**
   * Settings is the last link of a project's bar, and the cockpit has none.
   */
  public function testSettingsIsLastInProjectsBarAndCockpitHasNone(): void {
    ['admin' => $admin] = $this->scene();

    $crawler = $this->browser->request('GET', '/p/demo/queue');
    self::assertResponseIsSuccessful();
    self::assertSame(['Tickets', 'Queue', 'Runs', 'Specs', 'Knowledge', 'Skills', 'Settings'], self::bar($crawler, 'projectbar'));
    $link = $crawler->filter('.masthead > .projectbar .nav__link')->last();
    self::assertSame(['Settings', '/p/demo/settings'], [trim($link->filter('.nav__label')->text()), $link->attr('href')]);
    self::assertNotContains('Settings', self::bar($crawler, 'topbar'), 'the cockpit\'s own bar has no Settings');

    // A person in the project opens it, and it is the bar's current link.
    $crawler = $this->browser->click($link->link());
    self::assertResponseIsSuccessful();
    self::assertSame('/p/demo/settings', $this->browser->getRequest()->getPathInfo());
    self::assertSelectorTextContains('h1', 'Settings');
    self::assertSame(['Settings'], self::current($crawler));
    // Skills is the current link on its own page, and Settings is not there.
    self::assertSame(['Skills'], self::current($this->browser->request('GET', '/p/demo/skills')));

    // An admin who is in no project opens it too.
    self::assertSame([], $this->cockpit->members->of($this->cockpit->projects->bySlug('other')), 'nobody was let into it');
    $this->browser->loginUser($admin);
    $crawler = $this->browser->request('GET', '/p/other/settings');
    self::assertResponseIsSuccessful();
    self::assertSame(['Settings'], self::current($crawler));
    self::assertSame('/p/other/settings/limits', $crawler->filter('#limits form')->attr('action'));
    self::assertSame('Settings', self::bar($crawler, 'projectbar')[6]);

    // The cockpit has no Settings page for all projects, for an admin or
    // for anyone else.
    foreach ([$admin, $this->cockpit->people->find('chad')] as $who) {
      self::assertNotNull($who);
      $this->browser->loginUser($who);
      foreach (['/', '/projects', '/p/demo/settings'] as $page) {
        self::assertNotContains('Settings', self::bar($this->browser->request('GET', $page), 'topbar'), $page);
      }
      $this->browser->request('GET', '/settings');
      self::assertResponseStatusCodeSame(404);
      $this->browser->request('POST', '/settings/limits', ['at_once' => '1']);
      self::assertResponseStatusCodeSame(404);
    }
  }

  /**
   * The form sets this project's two limits, and every reader follows.
   */
  public function testFormSetsThisProjectsLimitsAndNoOthers(): void {
    ['demo' => $demo, 'other' => $other, 'chad' => $chad] = $this->scene();
    $in = fn (int $id) => $this->cockpit->projects->entity($id);
    $this->cockpit->queue->setLimits($in($other), ['at_once' => 7, 'day_budget_usd' => 70], new Operator());
    $others = $this->cockpit->queue->limits($in($other));
    $agent = $this->agent($demo);
    $this->cockpit->tickets->create($demo, 'Footer credit', 'feature', 'Say in the footer who built the site, on every page.');
    $this->cockpit->tickets->move($demo, 'TICKET-1', 'ready', $chad);
    $given = $this->cockpit->queue->next($agent, ['session' => ['cwd' => '/work/site']]);
    $session = self::whole(self::dig($given, 'session', 'id'));
    $this->cockpit->sessions->sync($agent, $session, ['status' => 'running', 'cost_usd' => 2.0]);

    // Filled with the project's own values; nobody has changed them.
    $crawler = $this->browser->request('GET', '/p/demo/settings');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#limits .card__title', 'Limits');
    $labels = $crawler->filter('#limits .field__label')->each(static fn (Crawler $label): string => trim($label->text()));
    self::assertSame(['Tickets at once', 'A day may cost (US dollars)'], $labels);
    $filled = static fn (Crawler $page): array => [
      $page->filter('#at_once')->attr('value'),
      $page->filter('#day_budget_usd')->attr('value'),
    ];
    self::assertSame(['0', ''], $filled($crawler));
    self::assertSelectorNotExists('#limits-changed');
    self::assertStringNotContainsString('Last changed by', $crawler->filter('.page-body')->text());

    $this->browser->submitForm('Save limits', ['at_once' => '3', 'day_budget_usd' => '$20']);
    self::assertResponseRedirects('/p/demo/settings#limits');
    $crawler = $this->browser->followRedirect();
    self::assertSame('/p/demo/settings', $this->browser->getRequest()->getPathInfo());
    self::assertSelectorTextContains('.flash--success', 'Limits saved.');
    self::assertSame(['3', '20'], $filled($crawler));
    self::assertSelectorTextSame('#limits-changed', 'Last changed by Chad, just now.');
    $now = $this->cockpit->queue->limits($in($demo));
    self::assertSame([3, 20.0, 'Chad'], self::pick($now, 'at_once', 'day_budget_usd', 'changed_by'));
    self::assertSame($others, $this->cockpit->queue->limits($in($other)), 'the other project\'s limits are as they were');

    // The Queue page, the Dashboard and queue_get count against them.
    $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorTextSame('#queue-now .stat:nth-child(3) .stat__value', '1 of 3');
    self::assertSelectorTextSame('#queue-now .stat:nth-child(4) .stat__value', '$2.00 of $20.00');
    $this->browser->request('GET', '/');
    self::assertSelectorTextSame('#project-demo .project-queue__working', '1 of 3 being worked');
    self::assertSelectorTextSame('#project-demo .project-queue__spent', '$2.00 of $20.00 spent today');
    $read = $this->tool($this->manager(), 'queue_get', ['project' => 'demo'])['data'];
    self::assertEquals([3, 20.0], self::pick(self::dig($read, 'limits'), 'at_once', 'day_budget_usd'));

    // Another person in the project saves it: the page names them.
    $rae = $this->member('rae', 'Rae');
    $this->browser->loginUser($rae);
    $this->browser->request('GET', '/p/demo/settings');
    self::assertSelectorTextSame('#limits-changed', 'Last changed by Chad, just now.');
    $this->browser->submitForm('Save limits', ['at_once' => '4', 'day_budget_usd' => '20']);
    $this->browser->followRedirect();
    self::assertSelectorTextSame('#limits-changed', 'Last changed by Rae, just now.');
    self::assertSame(4, $this->cockpit->queue->limits($in($demo))['at_once']);
    self::assertSame($others, $this->cockpit->queue->limits($in($other)));
  }

  /**
   * What the rule refuses is refused here in the tool's own sentence.
   */
  public function testRefusalIsTheSentenceTheToolGives(): void {
    ['demo' => $demo] = $this->scene();
    $desk = $this->manager();
    $in = fn () => $this->cockpit->projects->entity($demo);
    $this->cockpit->queue->setLimits($in(), ['at_once' => 2, 'day_budget_usd' => 15], new Operator());
    $set = $this->cockpit->queue->limits($in());
    $count = 'how many at once is a whole number from 0 to 50; 0 is one each seat and no other limit.';
    $number = 'a budget is a number of US dollars, or nothing for no limit.';
    $bounds = 'a budget is between 0 and 100000 US dollars.';

    // What is typed on the page, the same value given to the tool, and the
    // rule's sentence. A value that is no number of the kind the tool takes
    // ("many", 2.5, "lots") is turned away by the tool's own reading of its
    // arguments before the rule is asked, so there the tool's words are its
    // own and the page's are the rule's: the last column says which.
    foreach ([
      [['at_once' => '51', 'day_budget_usd' => '15'], ['at_once' => 51], $count, TRUE],
      [['at_once' => '-1', 'day_budget_usd' => '15'], ['at_once' => -1], $count, TRUE],
      [['at_once' => '2', 'day_budget_usd' => '-1'], ['day_budget_usd' => -1], $bounds, TRUE],
      [['at_once' => '2', 'day_budget_usd' => '100000.01'], ['day_budget_usd' => 100000.01], $bounds, TRUE],
      [['at_once' => 'many', 'day_budget_usd' => '15'], ['at_once' => 'many'], $count, FALSE],
      [['at_once' => '2.5', 'day_budget_usd' => '15'], ['at_once' => 2.5], $count, FALSE],
      [['at_once' => '2', 'day_budget_usd' => 'lots'], ['day_budget_usd' => 'lots'], $number, FALSE],
    ] as [$typed, $asked, $sentence, $ruled]) {
      $said = $this->tool($desk, 'queue_limits', ['project' => 'demo'] + $asked);
      self::assertTrue($said['error'], json_encode($asked) . ' is refused by the tool');
      // The tool gives the rule's sentence, or its own.
      self::assertSame($ruled, $said['text'] === $sentence, (string) json_encode($asked));
      self::assertSame($set, $this->cockpit->queue->limits($in()), 'the tool changed nothing');

      $this->browser->request('GET', '/p/demo/settings');
      $this->browser->submitForm('Save limits', $typed);
      self::assertResponseRedirects('/p/demo/settings#limits');
      $this->browser->followRedirect();
      self::assertSelectorTextSame('.flash--error', ucfirst($sentence));
      self::assertSelectorNotExists('.flash--success');
      self::assertSame($set, $this->cockpit->queue->limits($in()), 'the limits are as they were');
    }

    // The bounds themselves are taken.
    $this->browser->submitForm('Save limits', ['at_once' => '50', 'day_budget_usd' => '100000']);
    self::assertSame([50, 100000.0], self::pick($this->cockpit->queue->limits($in()), 'at_once', 'day_budget_usd'));
    // 0 at once is one for each agent and no other limit; 0 or nothing for
    // a day is no limit.
    $this->browser->followRedirect();
    $this->browser->submitForm('Save limits', ['at_once' => '0', 'day_budget_usd' => '0']);
    self::assertSame([0, NULL], self::pick($this->cockpit->queue->limits($in()), 'at_once', 'day_budget_usd'));
    $this->cockpit->queue->setLimits($in(), ['at_once' => 2, 'day_budget_usd' => 15], new Operator());
    $crawler = $this->browser->followRedirect();
    $this->browser->submitForm('Save limits', ['at_once' => '', 'day_budget_usd' => '']);
    self::assertSame([0, NULL], self::pick($this->cockpit->queue->limits($in()), 'at_once', 'day_budget_usd'));
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Limits saved.');
    self::assertSame(['0', '', 'no limit'], [
      $crawler->filter('#at_once')->attr('value'),
      $crawler->filter('#day_budget_usd')->attr('value'),
      $crawler->filter('#day_budget_usd')->attr('placeholder'),
    ]);
    self::assertSelectorTextContains('#limits', '0 is one for each agent and no other limit.');
  }

  /**
   * Settings holds what About held that is a setting (TICKET-90, AC-13).
   *
   * Each form's save lands on Settings again, and each is held to the rule
   * it was held to. Tickets from Jira is in JiraTest, which sets an account.
   */
  public function testSettingsHoldsWhatAboutHeld(): void {
    ['demo' => $demo, 'admin' => $admin] = $this->scene();
    $this->person('pat', 'Pat');
    $this->cockpit->projects->update('demo', [
      'facts' => ['drupal' => '11.4.13', 'house_rules' => ['HR1: New markup lives in an SDC component']],
    ]);
    $cards = static fn (Crawler $page): array => $page->filter('#settings > .card')->each(static fn (Crawler $card): string => (string) $card->attr('id'));
    $forms = static fn (Crawler $page): array => $page->filter('#settings form')->each(static fn (Crawler $form): string => (string) $form->attr('action'));

    // A person in the project who is no admin: the name, what an agent is
    // told first, the facts to read, who is in it; no form to let in or
    // take out, nothing of Jira and no Remove….
    $crawler = $this->browser->request('GET', '/p/demo/settings');
    self::assertSame(['limits', 'about', 'first-prompt', 'facts', 'members'], $cards($crawler));
    self::assertSame(['/p/demo/settings/limits', '/p/demo/settings/about', '/p/demo/settings/first-prompt'], $forms($crawler));
    self::assertSame(['name', 'repo', 'description'], $crawler->filter('#about input:not([type=hidden]), #about textarea')->each(static fn (Crawler $field): string => (string) $field->attr('name')));
    self::assertStringContainsString('HR1: New markup lives in an SDC component', $crawler->filter('#facts')->text());
    self::assertCount(0, $crawler->filter('#facts form, #facts input, #facts button'), 'the facts are to read');
    self::assertStringContainsString('Chad', $crawler->filter('#members')->text());
    self::assertCount(0, $crawler->filter('#members form, #members button'));
    self::assertCount(0, $crawler->filter('a[href$="/remove"]'));

    // The form of its name, its code and what it is lands on Settings.
    $about = ['name' => 'Demo Shop', 'repo' => 'git@example.test:demo.git', 'description' => 'A shop.'];
    $this->browser->submit($crawler->filter('#about form')->form($about));
    self::assertResponseRedirects('/p/demo/settings#about');
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Saved.');
    self::assertSame(['Demo Shop', 'git@example.test:demo.git', 'A shop.'], self::pick($this->cockpit->projects->get('demo'), 'name', 'repo', 'description'));
    // What an agent is told first lands there too, and keeps its rule.
    $this->browser->submit($crawler->filter('#first-prompt form')->form(['first_prompt' => 'Build {ticket} the demo way. {body}']));
    self::assertResponseRedirects('/p/demo/settings#first-prompt');
    $crawler = $this->browser->followRedirect();
    self::assertSame('Build {ticket} the demo way. {body}', $this->cockpit->queue->firstPrompt($this->cockpit->projects->entity($demo))['text']);
    $this->browser->submit($crawler->filter('#first-prompt form')->form(['first_prompt' => 'No ticket named.']));
    self::assertResponseRedirects('/p/demo/settings#first-prompt');
    $this->browser->followRedirect();
    self::assertSelectorExists('.flash--error');
    self::assertSame('Build {ticket} the demo way. {body}', $this->cockpit->queue->firstPrompt($this->cockpit->projects->entity($demo))['text']);

    // Someone who is no admin is refused when they send what an admin sends.
    $token = $this->formToken();
    $before = $this->everything();
    $sent = [
      '/p/demo/settings/members/add' => ['person' => 'pat'],
      '/p/demo/settings/members/remove' => ['person' => 'chad'],
      '/p/demo/settings/jira' => ['account' => 'main', 'jira_project' => 'DEMO'],
    ];
    foreach ($sent as $address => $fields) {
      $this->browser->request('POST', $address, $fields + ['_token' => $token]);
      self::assertResponseStatusCodeSame(403, $address);
    }
    $this->browser->request('GET', '/projects/demo/remove');
    self::assertResponseStatusCodeSame(403);
    self::assertSame($before, $this->everything(), 'a refused form changed nothing');
    // The addresses the forms had on About are not there.
    foreach (['/p/demo/edit', '/p/demo/first-prompt', '/p/demo/members/add', '/p/demo/members/remove', '/p/demo/jira'] as $old) {
      $this->browser->request('POST', $old, ['_token' => $token]);
      self::assertContains($this->browser->getResponse()->getStatusCode(), [404, 405], $old);
    }

    // An admin has the forms to let in and take out, and Remove….
    $this->browser->loginUser($admin);
    $crawler = $this->browser->request('GET', '/p/demo/settings');
    self::assertSame(['limits', 'about', 'first-prompt', 'facts', 'members', 'remove'], $cards($crawler));
    self::assertContains('/p/demo/settings/members/add', $forms($crawler));
    self::assertContains('/p/demo/settings/members/remove', $forms($crawler));
    self::assertSame('/projects/demo/remove', $crawler->filter('#remove a.btn--danger')->attr('href'));
    $this->browser->submit($crawler->filter('#members form[action$="/members/add"]')->form(['person' => 'pat']));
    self::assertResponseRedirects('/p/demo/settings#members');
    self::assertTrue($this->cockpit->people->entity('pat')->mayUse($demo));
    $crawler = $this->browser->followRedirect();
    $out = $crawler->filter('#members form[action$="/members/remove"]')->reduce(static fn (Crawler $form): bool => $form->filter('input[name=person]')->attr('value') === 'pat');
    $this->browser->submit($out->form());
    self::assertResponseRedirects('/p/demo/settings#members');
    self::assertFalse($this->cockpit->people->entity('pat')->mayUse($demo));
    // The page that asks once more leads back to Settings.
    $crawler = $this->browser->request('GET', '/projects/demo/remove');
    self::assertGreaterThan(0, $crawler->filter('a[href="/p/demo/settings"]')->count());
  }

  /**
   * A person outside the project finds no page and no form's address.
   */
  public function testPersonOutsideProjectFindsNeither(): void {
    ['demo' => $demo] = $this->scene();
    $in = fn () => $this->cockpit->projects->entity($demo);
    $this->cockpit->queue->setLimits($in(), ['at_once' => 2, 'day_budget_usd' => 15], new Operator());
    $kit = $this->member('kit', 'Kit', 'other');
    $this->browser->loginUser($kit);

    // Not found, in the words of a project that is not there.
    $this->browser->request('GET', '/p/other/settings');
    self::assertResponseIsSuccessful();
    $before = $this->everything();
    $nine = ['at_once' => '9', 'day_budget_usd' => '9'];
    foreach (['demo', 'no-such-project'] as $slug) {
      $this->browser->request('GET', '/p/' . $slug . '/settings');
      self::assertResponseStatusCodeSame(404);
      self::assertStringContainsString('No project ' . $slug . '.', (string) $this->browser->getResponse()->getContent());
      $this->browser->request('POST', '/p/' . $slug . '/settings/limits', $nine + ['_token' => $this->formToken()]);
      self::assertResponseStatusCodeSame(404);
      self::assertStringContainsString('No project ' . $slug . '.', (string) $this->browser->getResponse()->getContent());
    }
    self::assertSame($before, $this->everything(), 'nothing is changed');
    self::assertSame([2, 15.0], self::pick($this->cockpit->queue->limits($in()), 'at_once', 'day_budget_usd'));

    // Every person in the project is shown the form and may send it: one
    // who is no admin, here. A form that is not the page's own is refused.
    $rae = $this->member('rae', 'Rae');
    self::assertFalse($rae->isAdmin());
    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/p/demo/settings');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('#limits form[action="/p/demo/settings/limits"]'));
    self::assertCount(1, $crawler->selectButton('Save limits'));
    $this->browser->request('POST', '/p/demo/settings/limits', $nine + ['_token' => 'forged']);
    self::assertResponseStatusCodeSame(403);
    self::assertSame([2, 15.0], self::pick($this->cockpit->queue->limits($in()), 'at_once', 'day_budget_usd'));
    $this->browser->request('POST', '/p/demo/settings/limits', $nine + ['_token' => $this->formToken()]);
    self::assertResponseRedirects('/p/demo/settings#limits');
    $now = $this->cockpit->queue->limits($in());
    self::assertSame([9, 9.0, 'Rae'], self::pick($now, 'at_once', 'day_budget_usd', 'changed_by'));
  }

  /**
   * No page and no tool says a limit is set where it no longer is.
   */
  public function testNothingSaysLimitIsSetWhereItIsNot(): void {
    ['admin' => $admin, 'demo' => $demo] = $this->scene();
    $this->cockpit->queue->setOverAll(['at_once' => 3, 'day_budget_usd' => 4], $admin);
    $this->cockpit->queue->setLimits($this->cockpit->projects->entity($demo), ['at_once' => 2], $admin);
    $this->browser->loginUser($admin);

    // The Settings page says who sets the limits over all projects, and
    // leads to the form.
    $crawler = $this->browser->request('GET', '/p/demo/settings');
    self::assertSelectorTextContains('#settings-over-all', 'An admin sets them on the Projects page.');
    $this->browser->click($crawler->filter('#settings-over-all a')->link());
    self::assertResponseIsSuccessful();
    self::assertSame('/projects', $this->browser->getRequest()->getPathInfo());
    self::assertSelectorExists('#limits-over-all form[action="/limits"]');

    // No page that speaks of limits names the Dashboard as where they are
    // set, or the Queue page as where a project's are.
    $gone = '/sets? (them|those limits|the limits[^.]*) on (<a[^>]*>)?the Dashboard|limits[^.]*, on its Queue page|limits[^.]* (are )?set on (<a[^>]*>)?(the|its) Queue page/i';
    foreach (['/', '/projects', '/p/demo/queue', '/p/demo/settings', '/p/demo/skills'] as $page) {
      $this->browser->request('GET', $page);
      self::assertResponseIsSuccessful();
      self::assertDoesNotMatchRegularExpression($gone, (string) $this->browser->getResponse()->getContent(), $page);
    }

    // Nor does a tool: cockpit_check names the Projects page.
    $list = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []];
    $listed = self::service(Server::class)->handle($list, $this->manager());
    $tools = self::dig($listed, 'result', 'tools');
    self::assertIsArray($tools);
    $said = [];
    foreach ($tools as $tool) {
      $said[self::words(self::dig($tool, 'name'))] = (string) json_encode($tool);
    }
    self::assertStringContainsString('Only an admin sets those limits, on the Projects page.', $said['cockpit_check']);
    foreach ($said as $name => $words) {
      self::assertDoesNotMatchRegularExpression($gone, $words, $name);
      self::assertStringNotContainsString('on the Dashboard', $words, $name);
    }
    // And the rule's refusal, which a seat is given.
    try {
      $this->cockpit->queue->setOverAll(['at_once' => 9], $this->manager('second-desk'));
      self::fail('a manager\'s seat set the limits over all projects');
    }
    catch (CockpitError $refused) {
      self::assertStringContainsString('an admin sets them on the Projects page', $refused->getMessage());
      self::assertStringNotContainsString('Dashboard', $refused->getMessage());
    }
  }

}
