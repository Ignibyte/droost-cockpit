<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Tests\Support\Demo;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A question says what it is about, and a ticket lists what is open on it.
 *
 * The demo has a run's question on TICKET-2, which builds no spec, and a
 * run under way on TICKET-1, which builds the spec News listing. Both
 * tickets are held by site-agent.
 */
final class QuestionLinksTest extends CockpitTestCase {

  /**
   * The demo's run on TICKET-2, which waits on a question.
   */
  private const ASKING = 'run-2b6e0d95a1c3';

  /**
   * The demo's run on TICKET-1, which is under way.
   */
  private const BUILDING = 'run-7f3a9c21d4e8';

  /**
   * A question names its ticket by key and title, and what there is to read.
   */
  public function testQuestionNamesItsTicketAndWhatToRead(): void {
    $demo = Demo::fill($this->cockpit);
    $session = $this->session($demo['agent'], 'TICKET-1');
    $request = $this->ask($demo['agent'], $session, 'Approve this plan?');
    // A session on a ticket whose only run has ended, and one on no ticket.
    $idle = $this->agent($demo['project'], 'docs-agent');
    $this->cockpit->tickets->assign($demo['project'], 'TICKET-6', $idle, $demo['person']);
    $ended = $this->ask($idle, $this->session($idle, 'TICKET-6'), 'Which heading comes first?');
    $loose = $this->ask($idle, $this->session($idle, ''), 'Where is the staging site?');
    $question = $this->cockpit->runs->questionEntities($demo['project'], 'open')[0]->id;
    $this->browser->loginUser($demo['person']);

    $crawler = $this->browser->request('GET', '/questions');
    self::assertResponseIsSuccessful();

    // The run's question, on a ticket that builds no spec.
    self::assertSame([
      '/p/harbour/tickets/TICKET-2' => 'TICKET-2 Footer overlaps content on mobile',
      '/p/harbour/runs/' . self::ASKING => 'The run: its phases and gates',
    ], self::links($crawler, '#question-' . $question));

    // The session's question, on a ticket that builds a spec and has a run
    // under way.
    self::assertSame([
      '/p/harbour/tickets/TICKET-1' => 'TICKET-1 Add a news listing',
      '/p/harbour/specs/news-listing' => 'Read the spec: News listing',
      '/p/harbour/runs/' . self::BUILDING => 'The run: its phases and gates',
      '/sessions/' . $session => 'site-agent\'s session: what the agent did',
    ], self::links($crawler, '#request-' . $request));

    // A ticket whose run has ended: no run to read. No ticket: none named.
    $links = self::links($crawler, '#request-' . $ended);
    self::assertSame('TICKET-6 Document the deploy steps', $links['/p/harbour/tickets/TICKET-6'] ?? NULL);
    self::assertSame([], array_filter(array_keys($links), static fn (string $href): bool => str_contains($href, '/runs/') || str_contains($href, '/specs/')));
    $links = self::links($crawler, '#request-' . $loose);
    self::assertSame(['docs-agent\'s session: what the agent did'], array_values($links));
    self::assertStringNotContainsString('About', $crawler->filter('#request-' . $loose)->text());

    // Nowhere is a link a bare key.
    $all = $crawler->filter('form.question a')->each(static fn (Crawler $a): string => trim($a->text()));
    self::assertGreaterThan(6, count($all));
    foreach ($all as $words) {
      self::assertDoesNotMatchRegularExpression('/^[A-Z]+-\d+$/', $words);
    }
    // The block is a list inside the form, above the question's words.
    self::assertCount(4, $crawler->filter('form.question .card__body > ul.question__about:first-child'));
  }

  /**
   * A key no ticket has is words, and a run with no ticket names none.
   */
  public function testKeyOfNoTicketIsWordsNotLink(): void {
    $demo = Demo::fill($this->cockpit);
    $this->cockpit->runs->ingest($demo['project'], $demo['agent'], [
      self::asked('q-ghost', 'Is the old theme kept?', 'run-0a1b2c3d4e5f', 'GHOST-9'),
      self::asked('q-none', 'Which branch is deployed?', 'run-6f5e4d3c2b1a', NULL),
    ]);
    $ids = [];
    foreach ($this->cockpit->runs->questionEntities($demo['project'], 'open') as $question) {
      $ids[$question->ref] = $question->id;
    }
    $this->browser->loginUser($demo['person']);

    $crawler = $this->browser->request('GET', '/questions');
    $ghost = $crawler->filter('#question-' . $ids['q-ghost']);
    self::assertStringContainsString('About GHOST-9, a ticket the cockpit does not hold', $ghost->filter('.question__about')->text());
    self::assertSame(['/p/harbour/runs/run-0a1b2c3d4e5f' => 'The run: its phases and gates'], self::links($crawler, '#question-' . $ids['q-ghost']));

    $none = $crawler->filter('#question-' . $ids['q-none']);
    self::assertStringNotContainsString('About', $none->text());
    self::assertSame(['/p/harbour/runs/run-6f5e4d3c2b1a' => 'The run: its phases and gates'], self::links($crawler, '#question-' . $ids['q-none']));
    self::assertCount(0, $crawler->filter('form.question a[href$="/tickets/GHOST-9"]'));
  }

  /**
   * A run's page and a session's page leave the link to themselves off.
   */
  public function testOwnPageLeavesItsOwnLinkOff(): void {
    $demo = Demo::fill($this->cockpit);
    $session = $this->session($demo['agent'], 'TICKET-1');
    $request = $this->ask($demo['agent'], $session, 'Approve this plan?');
    $question = $this->cockpit->runs->questionEntities($demo['project'], 'open')[0]->id;
    $this->browser->loginUser($demo['person']);

    $crawler = $this->browser->request('GET', '/p/harbour/runs/' . self::ASKING);
    self::assertResponseIsSuccessful();
    self::assertSame(
      ['/p/harbour/tickets/TICKET-2' => 'TICKET-2 Footer overlaps content on mobile'],
      self::links($crawler, '#question-' . $question),
    );

    $crawler = $this->browser->request('GET', '/sessions/' . $session);
    self::assertResponseIsSuccessful();
    self::assertSame([
      '/p/harbour/tickets/TICKET-1' => 'TICKET-1 Add a news listing',
      '/p/harbour/specs/news-listing' => 'Read the spec: News listing',
      '/p/harbour/runs/' . self::BUILDING => 'The run: its phases and gates',
    ], self::links($crawler, '#request-' . $request));
  }

  /**
   * A ticket's page lists what is open on it, each landing on its form.
   */
  public function testTicketPageListsItsOpenQuestions(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    // On TICKET-2: the demo's run question, a session's question (its
    // first line is what the row shows), an approval, and one answered.
    $session = $this->session($demo['agent'], 'TICKET-2');
    $asked = $this->ask($demo['agent'], $session, "Is the footer fixed on purpose?\nThe theme says so.");
    $approval = $this->cockpit->sessions->request($demo['agent'], $session, [
      'kind' => 'approval',
      'tool' => 'Bash',
      'title' => 'Run a database update',
      'summary' => 'ddev drush updatedb -y',
    ]);
    $approval = self::whole($approval['id']);
    $answered = $this->ask($demo['agent'], $session, 'Twelve or ten to a page?');
    $this->cockpit->sessions->answer($answered, ['answers' => ['Twelve']], $demo['person']);
    // On another ticket of the project.
    $this->ask($demo['agent'], $this->session($demo['agent'], 'TICKET-1'), 'Approve this plan?');
    // On a ticket with the same key in another project.
    $this->cockpit->projects->create('pier', 'Pier Shop');
    $pier = $this->cockpit->projects->id('pier');
    $clerk = $this->agent($pier, 'pier-agent');
    $this->cockpit->tickets->create($pier, 'Stock the shelves', 'feature');
    $this->cockpit->tickets->create($pier, 'Paint the pier shop', 'feature');
    $this->cockpit->tickets->move($pier, 'TICKET-2', 'ready', $demo['person']);
    $this->cockpit->tickets->assign($pier, 'TICKET-2', $clerk, $demo['person']);
    $this->ask($clerk, $this->session($clerk, 'TICKET-2'), 'Which paint for the pier shop?');
    $this->cockpit->runs->ingest($pier, $clerk, [self::asked('q-paint', 'Gloss or matt?', 'run-3c3c3c3c3c3c', 'TICKET-2')]);
    $question = $this->cockpit->runs->questionEntities($project, 'open')[0]->id;
    $this->browser->loginUser($demo['person']);

    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-2');
    self::assertResponseIsSuccessful();
    // The card is the last of the page's main column, after the comments.
    $titles = $crawler->filter('.grid--side > .stack:first-child > .card .card__title')->each(static fn (Crawler $title): string => trim($title->text()));
    self::assertSame(['Comments and moves', 'Open questions'], $titles);
    self::assertCount(1, $crawler->filter('.grid--side > .stack:first-child > .card:last-child#ticket-questions'));

    $rows = $crawler->filter('#ticket-questions .row')->each(static fn (Crawler $row): array => [
      trim($row->filter('.badge')->text()),
      trim($row->filter('a')->text()),
      (string) $row->filter('a')->attr('href'),
      trim($row->filter('.muted')->text()),
    ]);
    self::assertCount(3, $rows);
    self::assertSame(['question', 'Is the footer fixed on purpose?', '/questions#request-' . $asked], array_slice($rows[0], 0, 3));
    self::assertSame(['approval', 'Run a database update', '/questions#request-' . $approval], array_slice($rows[1], 0, 3));
    self::assertSame(
      ['question', 'The footer is fixed on purpose in the theme.', '/questions#question-' . $question],
      array_slice($rows[2], 0, 3),
    );
    self::assertMatchesRegularExpression('/^site-agent, in its session · asked (just now|.+ ago)$/', $rows[0][3]);
    self::assertMatchesRegularExpression('/^site-agent, in its session · asked (just now|.+ ago)$/', $rows[1][3]);
    self::assertMatchesRegularExpression('/^site-agent, in the run · asked .+ ago$/', $rows[2][3]);
    $card = $crawler->filter('#ticket-questions')->text();
    foreach (['Twelve or ten', 'Approve this plan', 'pier shop', 'Gloss or matt'] as $others) {
      self::assertStringNotContainsString($others, $card);
    }

    // Each link lands on a form the Questions page has.
    $crawler = $this->browser->request('GET', '/questions');
    foreach ($rows as $row) {
      self::assertCount(1, $crawler->filter('form.question' . substr($row[2], strlen('/questions'))), $row[2]);
    }

    // The other tabs do not carry it, and a ticket with nothing open says so.
    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-2?tab=history');
    self::assertCount(0, $crawler->filter('#ticket-questions'));
    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-3');
    self::assertSame('No question is open on this ticket.', trim($crawler->filter('#ticket-questions .card__body')->text()));
    self::assertCount(0, $crawler->filter('#ticket-questions a'));
  }

  /**
   * Someone who is not in the ticket's project sees none of its questions.
   */
  public function testTicketsQuestionsAreNotShownOutsideItsProject(): void {
    $demo = Demo::fill($this->cockpit);
    $asked = $this->ask($demo['agent'], $this->session($demo['agent'], 'TICKET-2'), 'Is the footer fixed on purpose?');
    // Read here and not written out below: this suite's error page prints
    // the lines of the test that asked.
    $words = self::words(self::dig($this->cockpit->sessions->requestEntity($asked)->questions, 0, 'question'));
    $this->cockpit->projects->create('pier', 'Pier Shop');
    $pier = $this->cockpit->projects->id('pier');
    $this->cockpit->tickets->create($pier, 'Stock the shelves', 'feature');
    $this->cockpit->tickets->create($pier, 'Paint the pier shop', 'feature');

    // Rae, in harbour, reads the card.
    $this->browser->loginUser($this->member('rae', 'Rae', 'harbour'));
    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-2');
    self::assertCount(2, $crawler->filter('#ticket-questions .row'));
    self::assertStringContainsString($words, $crawler->filter('#ticket-questions')->text());

    // Kit, in pier alone, is told there is no such page, and their own
    // ticket of the same key has none of harbour's questions.
    $this->browser->loginUser($this->member('kit', 'Kit', 'pier'));
    $this->browser->request('GET', '/p/harbour/tickets/TICKET-2');
    self::assertResponseStatusCodeSame(404);
    $body = (string) $this->browser->getResponse()->getContent();
    self::assertStringNotContainsString($words, $body);
    self::assertStringNotContainsString('<div class="card" id=', $body);
    $crawler = $this->browser->request('GET', '/p/pier/tickets/TICKET-2');
    self::assertResponseIsSuccessful();
    self::assertSame('No question is open on this ticket.', trim($crawler->filter('#ticket-questions .card__body')->text()));
  }

  /**
   * A run's question says when the agent's session asks one too.
   */
  public function testRunsQuestionPointsToTheSessionsQuestion(): void {
    $demo = Demo::fill($this->cockpit);
    $question = $this->cockpit->runs->questionEntities($demo['project'], 'open')[0]->id;
    $this->cockpit->runs->ingest($demo['project'], $demo['agent'], [
      self::asked('q-none', 'Which branch is deployed?', 'run-6f5e4d3c2b1a', NULL),
    ]);
    $this->browser->loginUser($demo['person']);

    // No session waits: nothing is said.
    $crawler = $this->browser->request('GET', '/questions');
    self::assertCount(0, $crawler->filter('[id^="also-"]'));

    // The session waits on an approval alone: still nothing.
    $session = $this->session($demo['agent'], 'TICKET-2');
    $step = ['kind' => 'approval', 'tool' => 'Bash', 'title' => 'Run the tests'];
    $this->cockpit->sessions->request($demo['agent'], $session, $step);
    $crawler = $this->browser->request('GET', '/questions');
    self::assertCount(0, $crawler->filter('[id^="also-"]'));

    // It waits on two questions: the run's points to the older.
    $first = $this->ask($demo['agent'], $session, 'Should the footer stop being fixed on mobile only, or everywhere?');
    $this->ask($demo['agent'], $session, 'And the header?');
    foreach (['/questions', '/p/harbour/runs/' . self::ASKING] as $page) {
      $crawler = $this->browser->request('GET', $page);
      $also = $crawler->filter('#question-' . $question . ' #also-' . $question);
      self::assertCount(1, $also, $page);
      self::assertSame(
        'site-agent\'s session on this ticket is waiting on a question too. If it asks the same thing, answer that one: its answer goes to the agent, and this one closes when droost records it.',
        trim($also->text()),
      );
      self::assertSame('answer that one', trim($also->filter('a')->text()));
      self::assertSame('/questions#request-' . $first, $also->filter('a')->attr('href'));
      // Only the run's question on that ticket says so.
      self::assertCount(1, $crawler->filter('[id^="also-"]'), $page);
    }
  }

  /**
   * Opens a session of a seat on a ticket it holds ('' for no ticket).
   */
  private function session(Seat $seat, string $ticket): int {
    $given = ['ticket' => $ticket, 'title' => trim($ticket . ' at work'), 'host' => 'studio.local'];
    return self::whole($this->cockpit->sessions->open($seat, $given)['id']);
  }

  /**
   * A run's event that asks a question, as droost writes one.
   *
   * @return array<string, mixed>
   *   The event.
   */
  private static function asked(string $ref, string $words, string $run, ?string $ticket): array {
    return self::event(1, 'question.asked', ['question_id' => $ref, 'question' => ['question' => $words]], $run, $ticket);
  }

  /**
   * Has a session ask its human one question; answers the request's id.
   */
  private function ask(Seat $seat, int $session, string $words): int {
    $request = $this->cockpit->sessions->request($seat, $session, [
      'kind' => 'question',
      'questions' => [['question' => $words, 'options' => [['label' => 'Yes'], ['label' => 'No']]]],
    ]);
    return self::whole($request['id']);
  }

  /**
   * The links inside one element of a page: address => words.
   *
   * @return array<string, string>
   *   Each link's words, by its address.
   */
  private static function links(Crawler $crawler, string $selector): array {
    $within = $crawler->filter($selector);
    self::assertCount(1, $within, $selector);
    $links = [];
    foreach ($within->filter('a') as $link) {
      self::assertInstanceOf(\DOMElement::class, $link);
      $links[$link->getAttribute('href')] = trim((string) preg_replace('/\s+/', ' ', $link->textContent));
    }
    return $links;
  }

}
