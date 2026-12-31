<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Entity\Seat;

/**
 * The queue, the record and a stuck session, as a person uses them on pages.
 */
final class QueuePagesTest extends CockpitTestCase {

  private const TEXT = 'Say in the footer who built the site, on every page.';

  /**
   * A project with two ready tickets and an agent, and a person signed in.
   *
   * @return array{project: int, token: string}
   *   The project and the agent seat's token.
   */
  private function scene(): array {
    $project = $this->project();
    $person = $this->member();
    $token = $this->token('agent', Seat::AGENT, $project);
    $this->cockpit->tickets->create($project, 'First', 'feature', self::TEXT);
    $this->cockpit->tickets->create($project, 'Second', 'feature', self::TEXT);
    $this->cockpit->tickets->create($project, 'Says nothing', 'feature');
    foreach (['TICKET-1', 'TICKET-2', 'TICKET-3'] as $key) {
      $this->cockpit->tickets->move($project, $key, 'ready', $person);
    }
    $this->browser->loginUser($person);
    return ['project' => $project, 'token' => $token];
  }

  /**
   * One request to the supervisor's API, answered as an array.
   *
   * @param string $token
   *   The seat's token.
   * @param string $path
   *   The path under /work-items/v1.
   * @param array<string, mixed> $body
   *   The body.
   *
   * @return array<string, mixed>
   *   The decoded body.
   */
  private function api(string $token, string $path, array $body = []): array {
    return self::body($this->request('POST', '/work-items/v1' . $path, $token, $body === [] ? NULL : $body));
  }

  /**
   * A person reads and sets what an agent is first told, on the project.
   */
  public function testPersonSetsFirstWords(): void {
    ['project' => $project] = $this->scene();

    $crawler = $this->browser->request('GET', '/p/demo/settings');
    self::assertResponseIsSuccessful();
    self::assertSame(Queue::FIRST_PROMPT, $crawler->filter('#first_prompt')->text(NULL, FALSE), 'the box is never empty: it starts with the cockpit\'s own words');
    self::assertSelectorTextContains('#first-prompt .card__actions', 'the cockpit\'s own words');
    self::assertSelectorNotExists('#first-prompt button[name="default"]');

    $form = $crawler->filter('#first-prompt form')->form(['first_prompt' => 'Build {ticket} as AGENTS.md says. {body}']);
    $this->browser->submit($form);
    self::assertResponseRedirects('/p/demo/settings#first-prompt');
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Saved.');
    self::assertSame('Build {ticket} as AGENTS.md says. {body}', $crawler->filter('#first_prompt')->text(NULL, FALSE));
    self::assertSelectorTextContains('#first-prompt .card__actions', 'this project\'s own, set by Chad');

    // Words that do not name the ticket are refused, and the old ones stay.
    $this->browser->submit($crawler->filter('#first-prompt form')->form(['first_prompt' => 'Do whatever is next.']));
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', 'put {ticket} where its id goes');
    self::assertSame('Build {ticket} as AGENTS.md says. {body}', $crawler->filter('#first_prompt')->text(NULL, FALSE));

    $this->browser->submit($crawler->filter('#first-prompt button[name="default"]')->form());
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'the cockpit\'s own words again');
    self::assertSame(Queue::FIRST_PROMPT, $crawler->filter('#first_prompt')->text(NULL, FALSE));
    self::assertNull($this->cockpit->unit->em->getConnection()->fetchOne('SELECT first_prompt FROM projects WHERE id = ?', [$project]), 'and the project keeps none of its own');

    $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorExists('a[href="/p/demo/settings#first-prompt"]');
  }

  /**
   * A person arranges the queue and holds it there; no limit is set there.
   */
  public function testPersonRunsTheQueue(): void {
    ['project' => $project, 'token' => $token] = $this->scene();

    $crawler = $this->browser->request('GET', '/p/demo/queue');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#queue-verdict', 'Next is TICKET-1. It starts when agent asks for work.');
    self::assertSelectorTextContains('#queue-TICKET-3', 'It has a title and no text');
    self::assertSelectorTextContains('.projectbar .nav', 'Queue');

    $this->browser->submit($crawler->filter('#queue-TICKET-2 button[value="top"]')->form());
    self::assertResponseRedirects('/p/demo/queue');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('#queue-verdict', 'Next is TICKET-2');
    self::assertSame(['TICKET-2', 'TICKET-1', 'TICKET-3'], array_column($this->cockpit->tickets->list($project, 'ready'), 'id'));

    // Holding and releasing are a button here, posted to an address of
    // their own.
    self::assertSame('/p/demo/queue/hold', $this->browser->getCrawler()->selectButton('Hold the queue')->form()->getFormNode()->getAttribute('action'));
    $this->browser->submitForm('Hold the queue');
    self::assertResponseRedirects('/p/demo/queue');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'The queue is held.');
    self::assertSelectorTextContains('#queue-verdict', 'The queue is held by Chad');
    self::assertNull($this->api($token, '/queue/next')['ticket'], 'held on the page, it gives an agent nothing');
    self::assertSame('/p/demo/queue/hold', $this->browser->getCrawler()->selectButton('Release the queue')->form()->getFormNode()->getAttribute('action'));
    $this->browser->submitForm('Release the queue');
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'The queue is released.');
    self::assertFalse($this->cockpit->queue->limits($this->cockpit->projects->entity($project))['held']);

    // No form here sets the limits: they are set on the Settings page, which
    // this page links to.
    self::assertSelectorNotExists('#at_once');
    self::assertSelectorNotExists('#day_budget_usd');
    self::assertSelectorNotExists('input[name="at_once"], input[name="day_budget_usd"]');
    self::assertCount(0, $crawler->selectButton('Save limits'));
    self::assertSame([], array_values(array_filter(
      $crawler->filter('form')->each(static fn ($form): string => (string) $form->attr('action')),
      static fn (string $action): bool => str_contains($action, 'limits'),
    )), 'no form posts to an address of limits');
    self::assertSelectorExists('#queue-limits a[href="/p/demo/settings#limits"]');
    self::assertSelectorTextContains('#queue-limits', 'They are set on the project\'s Settings page.');
    self::assertStringNotContainsString('Dashboard', $crawler->filter('.page-body')->text());

    // The address the form had is gone: not found, with a good token too,
    // and nothing is changed.
    $form = bin2hex(random_bytes(8));
    $session = $this->browser->getRequest()->getSession();
    $session->set('_csrf/queue', $form);
    $session->save();
    $before = $this->everything();
    $nine = ['_token' => $form, 'at_once' => '9', 'day_budget_usd' => '9'];
    $this->browser->request('POST', '/p/demo/queue/limits', $nine);
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('POST', '/p/demo/queue/limits', ['_token' => $form, 'hold' => '1']);
    self::assertResponseStatusCodeSame(404);
    self::assertSame($before, $this->everything());
    // What is neither holding nor releasing is refused by the rule.
    $this->browser->request('POST', '/p/demo/queue/hold', ['_token' => $form, 'at_once' => '9']);
    self::assertResponseRedirects('/p/demo/queue');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', 'Nothing to set');
    self::assertSame(0, $this->cockpit->queue->limits($this->cockpit->projects->entity($project))['at_once']);

    $chad = $this->cockpit->people->find('chad') ?? self::fail('there is a person chad');
    $entity = $this->cockpit->projects->entity($project);
    $this->cockpit->queue->setLimits($entity, ['at_once' => 1, 'day_budget_usd' => 25], $chad);
    $given = $this->api($token, '/queue/next', ['session' => ['cwd' => '/work/site']]);
    self::assertSame('TICKET-2', self::dig($given, 'ticket', 'id'));
    $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorTextContains('#queue-verdict', '1 ticket is being worked, and the project allows 1 at once.');
    // Still said against the project's limits.
    self::assertSelectorTextSame('#queue-now .stat:nth-child(3) .stat__value', '1 of 1');
    self::assertSelectorTextSame('#queue-now .stat:nth-child(4) .stat__value', '$0.00 of $25.00');
    self::assertSelectorTextContains('#queue-limits', '1 ticket at once, and $25.00 a day.');
    self::assertSelectorTextContains('#queue-list', 'agent');

    $this->browser->request('POST', '/p/demo/queue/place', [
      'ticket' => 'TICKET-1',
      'where' => 'top',
      '_token' => 'forged',
    ]);
    self::assertResponseStatusCodeSame(403);
  }

  /**
   * A ticket's form says what it waits on, and its page shows it.
   */
  public function testPersonSaysWhatTicketWaitsOn(): void {
    ['project' => $project] = $this->scene();

    $this->browser->request('GET', '/p/demo/tickets/TICKET-2/edit');
    $this->browser->submitForm('Save', ['waits_on' => 'TICKET-1, TICKET-3']);
    self::assertResponseRedirects('/p/demo/tickets/TICKET-2');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.meta', 'Waits on');
    self::assertSame(['TICKET-1', 'TICKET-3'], $this->cockpit->tickets->get($project, 'TICKET-2')['waits_on']);

    $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorTextContains('#queue-TICKET-2', 'It waits on TICKET-1 (ready), TICKET-3 (ready).');

    $this->browser->request('GET', '/p/demo/tickets/TICKET-2/edit');
    $this->browser->submitForm('Save', ['waits_on' => 'TICKET-2']);
    self::assertSelectorTextContains('.flash--error', 'does not wait on itself');
  }

  /**
   * A person puts an answer on record, sees it used, and overrules it.
   */
  public function testPersonKeepsAndOverrulesAnAnswer(): void {
    ['project' => $project, 'token' => $token] = $this->scene();
    $session = self::whole(self::dig($this->api($token, '/queue/next', ['session' => ['cwd' => '/work/site']]), 'session', 'id'));
    $ask = fn (): array => $this->api($token, '/sessions/' . $session . '/requests', [
      'kind' => 'question',
      'questions' => [
        [
          'question' => 'Which theme do the new pages use?',
          'options' => [['label' => 'Olivero'], ['label' => 'The site\'s own']],
        ],
      ],
    ]);
    $ask();

    $this->browser->request('GET', '/questions');
    self::assertSelectorTextContains('.question', 'Put my answer on record');
    $this->browser->submitForm('Answer', ['answers[0]' => 'Olivero', 'remember' => '1']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'put on record');
    $this->api($token, '/sessions/' . $session . '/sync', ['status' => 'running', 'ack_answers' => [1]]);

    $again = $ask();
    self::assertSame(['answered', TRUE], [
      self::dig($again, 'request', 'status'),
      self::dig($again, 'request', 'from_record'),
    ]);
    $this->api($token, '/sessions/' . $session . '/sync', ['status' => 'running', 'ack_answers' => [2]]);

    $this->browser->request('GET', '/questions/record');
    self::assertSelectorTextContains('#record', 'Which theme do the new pages use?');
    self::assertSelectorTextContains('#record', 'Olivero');
    $this->browser->request('GET', '/questions');
    self::assertSelectorNotExists('.question', 'the record answered: nothing waits on a person');

    $this->browser->request('GET', '/sessions/' . $session);
    self::assertSelectorTextContains('.page-body', 'from the record');
    self::assertSelectorTextContains('.timeline', 'Answered from the record.');
    $this->browser->submitForm('Overrule', ['right' => 'The site\'s own', 'record' => '1']);
    self::assertResponseRedirects('/sessions/' . $session);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'the agent is told');
    $synced = $this->api($token, '/sessions/' . $session . '/sync', ['status' => 'running']);
    self::assertStringContainsString('The right answer is: The site\'s own.', self::words(self::dig($synced, 'commands', 0, 'text')));
    self::assertSame(['The site\'s own'], array_map(static fn ($a): string => $a->answer, $this->cockpit->answers->entities($project)));

    // By hand, on the record's own page; and off again.
    $this->browser->request('GET', '/questions/record');
    $this->browser->submitForm('Put on record', [
      'project' => 'demo',
      'question' => 'Where do custom modules live?',
      'answer' => 'web/modules/custom',
    ]);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('#record', 'web/modules/custom');
    $this->browser->submitForm('Retire');
    $this->browser->followRedirect();
    self::assertSelectorTextNotContains('#record', 'web/modules/custom');
    $this->browser->request('GET', '/questions/record?retired=1');
    self::assertSelectorTextContains('#record', 'web/modules/custom');
  }

  /**
   * A session the cockpit paused says why on its page, and is handed back.
   */
  public function testPersonSeesStuckSession(): void {
    ['token' => $token] = $this->scene();
    $session = self::whole(self::dig($this->api($token, '/queue/next', ['session' => ['cwd' => '/work/site']]), 'session', 'id'));
    $step = ['type' => 'tool', 'at' => '2026-11-23T10:00:00Z', 'summary' => 'Bash ddev drush cr'];
    $synced = $this->api($token, '/sessions/' . $session . '/sync', [
      'status' => 'running',
      'events' => array_fill(0, 5, $step),
    ]);
    $this->api($token, '/sessions/' . $session . '/sync', [
      'status' => 'paused',
      'break_glass' => 'cd /work/site && claude --resume 0f3c-1',
      'ack_commands' => [self::dig($synced, 'commands', 0, 'id')],
    ]);

    $this->browser->request('GET', '/sessions/' . $session);
    self::assertSelectorTextContains('#stuck', 'It ran one command 5 times in a row');
    self::assertSelectorTextContains('#stuck', 'The cockpit paused it');
    self::assertSelectorTextContains('.timeline', 'the cockpit');
    $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorTextContains('#queue-list', 'repeating');
    $this->browser->request('GET', '/agents');
    self::assertResponseIsSuccessful();

    $this->browser->request('GET', '/sessions/' . $session);
    $this->browser->submitForm('Hand it back', ['text' => 'Clear the cache once and go on.']);
    $this->browser->followRedirect();
    self::assertSelectorNotExists('#stuck');
  }

  /**
   * Projects with ready tickets and agents, and an admin; nobody signed in.
   *
   * @param array<string, string> $projects
   *   Each project's slug and name.
   *
   * @return array{admin: \Droost\Cockpit\Entity\User, seats: array<string, \Droost\Cockpit\Entity\Seat>}
   *   The admin, and two agents' seats in each project by name:
   *   <slug>-one and <slug>-two.
   */
  private function plan(array $projects = ['demo' => 'Demo', 'other' => 'Other']): array {
    $admin = $this->person('ada', 'Ada', TRUE);
    $seats = [];
    foreach ($projects as $slug => $name) {
      $this->cockpit->projects->create($slug, $name, '', '', strtoupper(explode('-', $slug)[0]));
      $id = $this->cockpit->projects->id($slug);
      foreach (['First', 'Second', 'Third'] as $title) {
        $key = $this->cockpit->tickets->create($id, $title . ' of ' . $name, 'feature', self::TEXT)['id'];
        $this->cockpit->tickets->move($id, self::words($key), 'ready', $admin);
      }
      foreach (['one', 'two'] as $seat) {
        $seats[$slug . '-' . $seat] = $this->agent($id, $slug . '-' . $seat);
      }
    }
    return ['admin' => $admin, 'seats' => $seats];
  }

  /**
   * A seat is given its ticket with a session that has cost so much.
   */
  private function costs(Seat $seat, float $usd): void {
    $given = $this->cockpit->queue->next($seat, ['session' => ['cwd' => '/work/site']]);
    $session = self::whole(self::dig($given, 'session', 'id'));
    $this->cockpit->sessions->sync($seat, $session, ['status' => 'running', 'cost_usd' => $usd]);
  }

  /**
   * A text's dollars and whole numbers, in order.
   *
   * @return list<float>
   *   The numbers.
   */
  private static function numbers(string $text): array {
    preg_match_all('/\d+(?:\.\d+)?/', $text, $found);
    return array_map(floatval(...), $found[0]);
  }

  /**
   * The Dashboard says each project's queue and two numbers, and the totals.
   */
  public function testDashboardSaysThePlanOverAllProjects(): void {
    ['admin' => $admin, 'seats' => $seats] = $this->plan();
    $demo = $this->cockpit->projects->bySlug('demo');
    $this->cockpit->queue->setLimits($demo, ['at_once' => 3, 'day_budget_usd' => 20], $admin);
    $this->costs($seats['demo-one'], 2.0);
    $this->costs($seats['other-one'], 1.5);
    $this->browser->loginUser($admin);

    $crawler = $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#project-demo .project-queue__verdict', 'Queue: Next is DEMO-2. It starts when demo-two asks for work.');
    self::assertSelectorTextSame('#project-demo .project-queue__working', '1 of 3 being worked');
    self::assertSelectorTextSame('#project-demo .project-queue__spent', '$2.00 of $20.00 spent today');
    self::assertSelectorTextContains('#project-other .project-queue__verdict', 'Queue: Next is OTHER-2. It starts when other-two asks for work.');
    self::assertSelectorTextSame('#project-other .project-queue__working', '1 being worked', 'the project sets no limit of its own');
    self::assertSelectorTextSame('#project-other .project-queue__spent', '$1.50 spent today');

    // Once over all projects: the sum of the projects' own numbers, as their
    // Queue pages show them.
    self::assertSelectorTextSame('#over-all-working .stat__value', '2');
    self::assertSelectorTextSame('#over-all-spent .stat__value', '$3.50');
    self::assertSelectorTextContains('#over-all .card__actions', 'the cockpit sets no limit over all projects');
    self::assertSelectorNotExists('#over-all-stopped');
    self::assertCount(1, $crawler->filter('#over-all'), 'said once');
    $working = 0.0;
    $spent = 0.0;
    foreach (['demo', 'other'] as $slug) {
      $queue = $this->browser->request('GET', '/p/' . $slug . '/queue');
      $working += self::numbers($queue->filter('#queue-now .stat__value')->eq(2)->text())[0];
      $spent += self::numbers($queue->filter('#queue-now .stat__value')->eq(3)->text())[0];
    }
    $crawler = $this->browser->request('GET', '/');
    self::assertSame([$working, $spent], [
      self::numbers($crawler->filter('#over-all-working .stat__value')->text())[0],
      self::numbers($crawler->filter('#over-all-spent .stat__value')->text())[0],
    ]);

    // Each with the cockpit's limit once one is set.
    $this->cockpit->queue->setOverAll(['at_once' => 5, 'day_budget_usd' => 10], $admin);
    $this->browser->request('GET', '/');
    self::assertSelectorTextSame('#over-all-working .stat__value', '2 of 5');
    self::assertSelectorTextSame('#over-all-spent .stat__value', '$3.50 of $10.00');
    self::assertSelectorTextContains('#over-all .card__actions', 'against the cockpit\'s limits');
  }

  /**
   * An admin sets the limits over all projects on the Projects page.
   *
   * Nobody else does, and the Dashboard has no form of them.
   */
  public function testAdminSetsTheLimitsOnTheProjectsPage(): void {
    ['admin' => $admin] = $this->plan();
    $this->browser->loginUser($admin);

    // The Dashboard has no form of limits, and still has the numbers.
    $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertSelectorNotExists('#limits-over-all');
    self::assertSelectorNotExists('form[action="/limits"]');
    self::assertSelectorNotExists('#over_all_at_once, #over_all_day_budget_usd, input[name="at_once"], input[name="day_budget_usd"]');
    self::assertSelectorExists('#over-all-working .stat__value');
    self::assertSelectorExists('#project-demo .project-queue__working');

    $crawler = $this->browser->request('GET', '/projects');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#limits-over-all .card__title', 'Limits over all projects');
    self::assertSame('/limits', $crawler->filter('#limits-over-all form')->attr('action'));
    self::assertSelectorTextContains('#limits-over-all-changed', 'Each project\'s own limits, set on its Settings page, hold as well.');
    self::assertSelectorTextContains('#limits-over-all-changed', 'No admin has set them: the cockpit has no limit over all projects.');
    $this->browser->submit($crawler->filter('#limits-over-all form')->form(['at_once' => '3', 'day_budget_usd' => '$4']));
    self::assertResponseRedirects('/projects');
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'The limits over all projects are saved.');
    self::assertSelectorTextContains('#limits-over-all-changed', 'Last changed by Ada, just now.');
    self::assertSame(['3', '4'], [
      $crawler->filter('#over_all_at_once')->attr('value'),
      $crawler->filter('#over_all_day_budget_usd')->attr('value'),
    ]);
    $set = $this->cockpit->queue->overAllLimits();
    self::assertSame([3, 4.0, 'Ada'], [$set['at_once'], $set['day_budget_usd'], $set['changed_by']]);

    // What is not allowed is refused in a sentence, and nothing changes.
    $count = 'How many tickets may be worked at once over all projects is a whole number from 0 to 500; 0 is no limit.';
    $amount = 'What a day may cost over all projects is a number of US dollars from 0 to 1000000; 0 or nothing is no limit.';
    foreach ([
      [['at_once' => 'many'], $count],
      [['at_once' => '501'], 'whole number from 0 to 500'],
      [['at_once' => '2.5'], 'whole number from 0 to 500'],
      [['at_once' => '3', 'day_budget_usd' => 'lots'], $amount],
      [['at_once' => '3', 'day_budget_usd' => '-1'], 'from 0 to 1000000'],
      [['at_once' => '3', 'day_budget_usd' => '2000000'], 'from 0 to 1000000'],
    ] as [$typed, $said]) {
      $form = $crawler->filter('#limits-over-all form');
      $this->browser->submit($form->form($typed + ['at_once' => '', 'day_budget_usd' => '']));
      $crawler = $this->browser->followRedirect();
      self::assertSelectorTextContains('.flash--error', $said);
      self::assertSame($set, $this->cockpit->queue->overAllLimits(), 'the limits are as they were');
    }

    // 0, or nothing, is no limit.
    $this->browser->submit($crawler->filter('#limits-over-all form')->form(['at_once' => '0', 'day_budget_usd' => '']));
    $crawler = $this->browser->followRedirect();
    self::assertSame([0, NULL], array_slice(array_values($this->cockpit->queue->overAllLimits()), 0, 2));
    $field = $crawler->filter('#over_all_at_once');
    self::assertSame(['', 'no limit'], [$field->attr('value'), $field->attr('placeholder')]);
    $this->browser->submit($crawler->filter('#limits-over-all form')->form(['at_once' => '', 'day_budget_usd' => '0']));
    $this->browser->followRedirect();
    self::assertSame([0, NULL], array_slice(array_values($this->cockpit->queue->overAllLimits()), 0, 2));
    $this->cockpit->queue->setOverAll(['at_once' => 3], $admin);
    $set = $this->cockpit->queue->overAllLimits();

    // A person who is not an admin is shown no form, and is refused one
    // that carries a good token of their own session.
    $rae = $this->member('rae', 'Rae');
    $this->browser->loginUser($rae);
    foreach (['/projects', '/'] as $page) {
      $this->browser->request('GET', $page);
      self::assertResponseIsSuccessful();
      self::assertSelectorNotExists('#limits-over-all');
      self::assertSelectorNotExists('form[action="/limits"]');
      self::assertSelectorNotExists('#over_all_at_once');
    }
    $token = bin2hex(random_bytes(8));
    $session = $this->browser->getRequest()->getSession();
    $session->set('_csrf/limits', $token);
    $session->save();
    $this->browser->request('POST', '/limits', ['_token' => $token, 'at_once' => '50', 'day_budget_usd' => '']);
    self::assertResponseStatusCodeSame(403);
    self::assertSame($set, $this->cockpit->queue->overAllLimits());
  }

  /**
   * A limit over all projects that is reached is each stopped queue's line.
   */
  public function testReachedLimitIsEveryQueuesLine(): void {
    ['admin' => $admin, 'seats' => $seats] = $this->plan(['demo' => 'Demo', 'other' => 'Other', 'held' => 'Held']);
    $this->cockpit->queue->setLimits($this->cockpit->projects->bySlug('held'), ['held' => TRUE], $admin);
    $this->costs($seats['demo-one'], 1.5);
    $this->cockpit->queue->setOverAll(['at_once' => 1], $admin);
    $this->browser->loginUser($admin);

    $atOnce = '1 ticket is being worked over all projects, and the cockpit allows 1 at once.';
    $this->browser->request('GET', '/');
    self::assertSelectorTextSame('#project-demo .project-queue__verdict', 'Queue: ' . $atOnce);
    self::assertSelectorTextSame('#project-other .project-queue__verdict', 'Queue: ' . $atOnce);
    self::assertSelectorTextSame('#project-held .project-queue__verdict', 'Queue: The queue is held by Ada: nothing starts until it is released.');
    self::assertSelectorTextSame('#over-all-stopped', 'limit reached ' . $atOnce);
    $crawler = $this->browser->request('GET', '/p/other/queue');
    self::assertSelectorTextSame('#queue-verdict', 'waiting ' . $atOnce);
    self::assertCount(0, $crawler->filter('#queue-list .badge--ready'), 'no ticket is named as next');

    $day = 'Today\'s sessions over all projects have cost $1.50 of the $1.00 a day may cost over all projects: nothing new starts until tomorrow (UTC), or until an admin raises the limit.';
    $this->cockpit->queue->setOverAll(['at_once' => 0, 'day_budget_usd' => 1], $admin);
    $this->browser->request('GET', '/');
    self::assertSelectorTextSame('#project-demo .project-queue__verdict', 'Queue: ' . $day);
    self::assertSelectorTextSame('#project-other .project-queue__verdict', 'Queue: ' . $day);
    self::assertSelectorTextSame('#project-held .project-queue__verdict', 'Queue: The queue is held by Ada: nothing starts until it is released.');
    $crawler = $this->browser->request('GET', '/p/other/queue');
    self::assertSelectorTextSame('#queue-verdict', 'waiting ' . $day);
    self::assertCount(0, $crawler->filter('#queue-list .badge--ready'));

    // A project whose own limit is reached says its own.
    $this->cockpit->queue->setLimits($this->cockpit->projects->bySlug('demo'), ['at_once' => 1], $admin);
    $this->browser->request('GET', '/');
    self::assertSelectorTextSame('#project-demo .project-queue__verdict', 'Queue: 1 ticket is being worked, and the project allows 1 at once.');
  }

  /**
   * A person who is not an admin sees their projects, and the totals.
   */
  public function testMemberSeesTheirProjectsAndTheTotals(): void {
    ['admin' => $admin, 'seats' => $seats] = $this->plan(['demo' => 'Demo', 'secret-garden' => 'Secret Garden']);
    $this->costs($seats['demo-one'], 1.0);
    $this->costs($seats['secret-garden-one'], 3.0);
    $this->cockpit->queue->setOverAll(['at_once' => 4, 'day_budget_usd' => 50], $admin);
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertSame(['project-demo'], $crawler->filter('#panel-projects [id^="project-"]')->each(static fn ($node): string => (string) $node->attr('id')));
    self::assertSelectorTextSame('#over-all-working .stat__value', '2 of 4');
    self::assertSelectorTextSame('#over-all-spent .stat__value', '$4.00 of $50.00');
    $page = (string) $this->browser->getResponse()->getContent();
    foreach (['Secret Garden', 'secret-garden', 'SECRET-', 'of Secret'] as $theirs) {
      self::assertStringNotContainsString($theirs, $page);
    }
  }

  /**
   * A project's Settings page says the limits over all projects too.
   */
  public function testSettingsPageSaysTheLimitsOverAllProjects(): void {
    ['admin' => $admin] = $this->plan();
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $this->browser->request('GET', '/p/demo/settings');
    self::assertSelectorNotExists('#settings-over-all', 'with no limit over all projects, nothing is said of one');

    $this->cockpit->queue->setOverAll(['at_once' => 3, 'day_budget_usd' => 4], $admin);
    $this->browser->request('GET', '/p/demo/settings');
    self::assertSelectorTextSame('#settings-over-all', 'Over all projects the cockpit allows 3 tickets at once and $4.00 a day; those limits hold beside this project\'s own. An admin sets them on the Projects page.');
    self::assertSelectorExists('#settings-over-all a[href="/projects#limits-over-all"]');
    // The Queue page no longer says where they are set.
    $queue = $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorNotExists('#queue-over-all');
    self::assertStringNotContainsString('Dashboard', $queue->filter('.page-body')->text());

    $this->cockpit->queue->setOverAll(['day_budget_usd' => NULL], $admin);
    $this->browser->request('GET', '/p/demo/settings');
    self::assertSelectorTextContains('#settings-over-all', 'the cockpit allows 3 tickets at once and any cost a day');
  }

}
