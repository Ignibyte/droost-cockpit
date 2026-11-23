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
    $person = $this->person();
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

    $crawler = $this->browser->request('GET', '/p/demo');
    self::assertResponseIsSuccessful();
    self::assertSame(Queue::FIRST_PROMPT, $crawler->filter('#first_prompt')->text(NULL, FALSE), 'the box is never empty: it starts with the cockpit\'s own words');
    self::assertSelectorTextContains('#first-prompt .card__actions', 'the cockpit\'s own words');
    self::assertSelectorNotExists('#first-prompt button[name="default"]');

    $form = $crawler->filter('#first-prompt form')->form(['first_prompt' => 'Build {ticket} as AGENTS.md says. {body}']);
    $this->browser->submit($form);
    self::assertResponseRedirects('/p/demo#first-prompt');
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
    self::assertSelectorExists('a[href="/p/demo#first-prompt"]');
  }

  /**
   * A person arranges the queue, holds it and sets its limits on its page.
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

    $this->browser->submitForm('Hold the queue');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('#queue-verdict', 'The queue is held by Chad');
    self::assertNull($this->api($token, '/queue/next')['ticket'], 'held on the page, it gives an agent nothing');
    $this->browser->submitForm('Release the queue');
    $this->browser->followRedirect();

    $this->browser->submitForm('Save limits', ['at_once' => '1', 'day_budget_usd' => '$25', 'run_budget_usd' => '']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Limits saved.');
    $limits = $this->cockpit->queue->limits($this->cockpit->projects->entity($project));
    self::assertSame([FALSE, 1, 25.0, NULL, 'Chad'], [
      $limits['held'],
      $limits['at_once'],
      $limits['day_budget_usd'],
      $limits['run_budget_usd'],
      $limits['changed_by'],
    ]);
    $this->browser->submitForm('Save limits', ['at_once' => 'many']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', 'whole number from 0 to 50');

    $given = $this->api($token, '/queue/next', ['session' => ['cwd' => '/work/site']]);
    self::assertSame('TICKET-2', self::dig($given, 'ticket', 'id'));
    $this->browser->request('GET', '/p/demo/queue');
    self::assertSelectorTextContains('#queue-verdict', '1 ticket is being worked, and the project allows 1 at once.');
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

}
