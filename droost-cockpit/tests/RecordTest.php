<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Answers;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\RecordedAnswer;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\SessionEntry;

/**
 * Answers on record: given again to the same question, offered to a near one.
 */
final class RecordTest extends CockpitTestCase {

  private const ASKED = 'Which theme do the new pages use?';

  /**
   * An open session on a ticket, with the seats and a person.
   *
   * @return array{project: int, seat: \Droost\Cockpit\Entity\Seat, desk: \Droost\Cockpit\Entity\Seat, id: int, person: \Droost\Cockpit\Entity\User}
   *   The project, the agent's and the manager's seat, the session's id and
   *   a person.
   */
  private function scene(): array {
    $project = $this->project();
    $seat = $this->agent($project);
    $desk = $this->manager();
    $person = $this->member();
    $this->cockpit->tickets->create($project, 'Add the news page', 'feature', 'A page that lists the news, newest first.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $person);
    $given = $this->cockpit->queue->next($seat, ['session' => ['cwd' => '/work/site']]);
    return [
      'project' => $project,
      'seat' => $seat,
      'desk' => $desk,
      'id' => self::whole(self::dig($given, 'session', 'id')),
      'person' => $person,
    ];
  }

  /**
   * Raises a question in a session.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat.
   * @param int $id
   *   The session.
   * @param string $question
   *   Its words.
   * @param list<string> $options
   *   The labels it offers.
   * @param bool $several
   *   Whether it takes several answers.
   *
   * @return array<string, mixed>
   *   The request.
   */
  private function ask(
    Seat $seat,
    int $id,
    string $question = self::ASKED,
    array $options = ['Olivero', 'The site\'s own'],
    bool $several = FALSE,
  ): array {
    return $this->cockpit->sessions->request($seat, $id, [
      'kind' => 'question',
      'questions' => [
        [
          'question' => $question,
          'options' => array_map(static fn (string $label): array => ['label' => $label], $options),
          'multiSelect' => $several,
        ],
      ],
    ]);
  }

  /**
   * An answer a person put on record is given to the same question again.
   */
  public function testAnswerOnRecordIsGivenAgain(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $first = $this->ask($seat, $id);
    self::assertSame(['open', 'waiting'], [$first['status'], $this->cockpit->sessions->entity($id)->status]);
    $this->cockpit->sessions->answer(self::whole($first['id']), ['answers' => ['The site\'s own'], 'remember' => TRUE], $person);
    $taken = $this->cockpit->sessions->sync($seat, $id, ['status' => 'running']);
    $this->cockpit->sessions->sync($seat, $id, [
      'status' => 'running',
      'ack_answers' => [$taken['answers'][0]['request']],
    ]);
    self::assertFalse($taken['answers'][0]['from_record']);

    // Asked again, in other case and spacing: the same question.
    $again = $this->ask($seat, $id, "  which theme do the new pages   use?\n");

    self::assertSame(['answered', ['The site\'s own'], 'the record', FALSE, TRUE], [
      $again['status'],
      $again['answers'],
      $again['answered_by'],
      $again['by_person'],
      $again['from_record'],
    ]);
    $session = $this->cockpit->sessions->entity($id);
    self::assertSame(['running', 1], [$session->status, $session->interventions], 'the session does not wait, and nobody stepped in');
    self::assertSame([], $this->cockpit->sessions->waiting(), 'nothing is put before a person');
    $synced = $this->cockpit->sessions->sync($seat, $id, ['status' => 'running']);
    self::assertSame([['The site\'s own'], 'the record', TRUE], [
      $synced['answers'][0]['answers'],
      $synced['answers'][0]['by'],
      $synced['answers'][0]['from_record'],
    ]);
    $said = array_values(array_filter($this->cockpit->sessions->entries($session, SessionEntry::EVENT), static fn (SessionEntry $e): bool => $e->kind === 'cockpit'));
    self::assertSame('Answered from the record. "  which theme do the new pages   use?": "The site\'s own" (Chad said so)', trim(str_replace("\n", '', $said[0]->body)));

    $recorded = $this->cockpit->answers->entities($project);
    self::assertCount(1, $recorded);
    self::assertSame([1, 'Chad', TRUE], [$recorded[0]->uses, $recorded[0]->recordedBy, $recorded[0]->byPerson]);
  }

  /**
   * Another question, or one whose options changed, comes to a person.
   */
  public function testOnlyTheSameQuestionIsAnswered(): void {
    ['project' => $project, 'seat' => $seat, 'desk' => $desk, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $this->cockpit->answers->save($in, self::ASKED, 'Olivero', $desk);
    self::assertFalse($this->cockpit->answers->entities($project)[0]->byPerson, 'put on record through a desktop app, and kept as that');

    foreach ([
      'reworded' => $this->ask($seat, $id, 'Which theme should the new pages use?'),
      'the answer is not offered' => $this->ask($seat, $id, self::ASKED, ['Claro', 'The site\'s own']),
      'it takes several' => $this->ask($seat, $id, self::ASKED, ['Olivero', 'The site\'s own'], TRUE),
    ] as $why => $request) {
      self::assertSame(['open', FALSE], [$request['status'], $request['from_record']], $why);
    }
    $two = $this->cockpit->sessions->request($seat, $id, [
      'kind' => 'question',
      'questions' => [['question' => self::ASKED], ['question' => 'And which menu?']],
    ]);
    self::assertSame('open', $two['status'], 'one of its two questions has no answer on record');
    $approval = $this->cockpit->sessions->request($seat, $id, [
      'kind' => 'approval',
      'tool' => 'Bash',
      'title' => self::ASKED,
    ]);
    self::assertSame('open', $approval['status'], 'a step that needs approval is never answered from the record');

    self::assertSame('answered', $this->ask($seat, $id, self::ASKED, [])['status'], 'with no options, the words alone decide');
    $other = $this->project('other');
    $this->cockpit->members->add($this->cockpit->projects->entity($other), $person, new Operator());
    $this->cockpit->tickets->create($other, 'Elsewhere', 'feature', 'A page that lists the news, newest first.');
    $this->cockpit->tickets->move($other, 'TICKET-1', 'ready', $person);
    $given = $this->cockpit->queue->next($this->agent($other, 'other-agent'), ['session' => ['cwd' => '/work/other']]);
    $elsewhere = $this->ask($this->cockpit->seats->byName('other-agent') ?? $seat, self::whole(self::dig($given, 'session', 'id')));
    self::assertSame('open', $elsewhere['status'], 'an answer holds for its own project');

    $this->cockpit->answers->retire($this->cockpit->answers->entities($project)[0]->id, $person);
    self::assertSame('open', $this->ask($seat, $id)['status'], 'retired, it is no longer given');
    self::assertCount(1, $this->cockpit->answers->entities($project, TRUE), 'and it is kept');
  }

  /**
   * The answer offered for a request's first question, or NULL.
   *
   * @param array<string, mixed> $request
   *   The request, as the cockpit gives it.
   */
  private static function offered(array $request): ?string {
    $offer = self::dig($request, 'offers', 0);
    return is_array($offer) ? self::words($offer['answer'] ?? NULL) : NULL;
  }

  /**
   * An answer on record's counts, offer first and times given last.
   *
   * Offer taken, turned down, taken and wrong; times given.
   *
   * @return list<int>
   *   The four counts.
   */
  private static function counts(RecordedAnswer $recorded): array {
    return [$recorded->offerTaken, $recorded->offerTurnedDown, $recorded->offerTakenWrong, $recorded->uses];
  }

  /**
   * Whether a request was refused, and with which status.
   */
  private static function refusal(callable $attempt): int {
    try {
      $attempt();
    }
    catch (CockpitError $refused) {
      return $refused->status;
    }
    return 0;
  }

  /**
   * Near is read from the words by the rule, with the small words aside.
   */
  public function testNearnessIsReadFromWords(): void {
    self::assertSame(['theme', 'new', 'pages', 'use'], Answers::words(self::ASKED));
    self::assertSame(['not', 'run', 'tests'], Answers::words('Should I NOT run the tests?!'), 'no word that says no is small');
    $near = static fn (string $one, string $other): int => Answers::near(Answers::words($one), Answers::words($other));
    self::assertSame(4, $near(self::ASKED, 'What theme should the new pages use?'), 'only small words differ');
    self::assertSame(4, $near(self::ASKED, 'Which theme do the new landing pages use?'), 'four of five shared is three of every four');
    self::assertSame(0, $near(self::ASKED, 'Which theme do the old pages use?'), 'three of five is not');
    self::assertSame(0, $near(self::ASKED, 'Which menu do the new pages use?'));
    self::assertSame(0, $near('Which theme?', 'What theme?'), 'one word shared is never near, however alike');
    self::assertSame(0, $near('', ''));

    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $this->cockpit->answers->save($in, self::ASKED, 'Olivero', $person);
    foreach ([
      'What theme should the new pages use?' => 'Olivero',
      'Which theme do the new landing pages use?' => 'Olivero',
      'Which theme do the old pages use?' => NULL,
      'Which menu do the new pages use?' => NULL,
      'Which theme for the footer?' => NULL,
    ] as $asked => $offer) {
      self::assertSame($offer, self::offered($this->ask($seat, $id, $asked)), $asked);
    }

    // Of several that can be given, the one that shares the most; of equals,
    // the latest recorded.
    $today = $this->cockpit->answers->save($in, 'Which theme do the new pages use today?', 'Claro', $person);
    self::assertSame('Claro', self::offered($this->ask($seat, $id, 'Which theme should the new pages use today?', [])), 'five shared over four');
    $later = $this->cockpit->answers->save($in, 'Which theme will the new pages use, then?', 'Gin', $person);
    self::assertSame('Gin', self::offered($this->ask($seat, $id, 'Which theme should the new pages use then?', [])));
    $later->recordedAt = new \DateTimeImmutable('-1 hour');
    $today->recordedAt = new \DateTimeImmutable('-2 hours');
    $this->cockpit->unit->em->flush();
    self::assertSame('Olivero', self::offered($this->ask($seat, $id, 'Which theme should the new pages use?', [])), 'four each: the latest recorded, whatever its row');
    self::assertSame('Olivero', self::offered($this->ask($seat, $id, 'Which theme should the new pages use?')), 'where options are offered, only an answer among them');
  }

  /**
   * A near question waits for a person, with the answer offered beside it.
   */
  public function testNearQuestionWaitsWithOffer(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $recorded = $this->cockpit->answers->save($this->cockpit->projects->entity($project), self::ASKED, 'Olivero', $person);

    $asked = $this->ask($seat, $id, 'Which theme should the new pages use?');

    self::assertSame(['open', NULL, FALSE, []], self::pick($asked, 'status', 'answered_by', 'from_record', 'answers'));
    self::assertSame('waiting', $this->cockpit->sessions->entity($id)->status);
    self::assertSame([], $this->cockpit->sessions->sync($seat, $id, ['status' => 'waiting'])['answers'], 'no answer reaches the supervisor');
    self::assertSame([[
      'record' => $recorded->id,
      'answer' => 'Olivero',
      'question' => self::ASKED,
      'recorded_by' => 'Chad',
      'only_asked' => [],
      'only_on_record' => [],
    ],
    ], $asked['offers']);
    self::assertSame([0, 0, 0, 0], self::counts($recorded));
    self::assertCount(1, $this->cockpit->sessions->waiting($project));
  }

  /**
   * Nothing is offered where the answer could not be given, or is not ours.
   */
  public function testNothingIsOfferedWhereAnswerCannotBeGiven(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $kept = $this->cockpit->answers->save($in, self::ASKED, 'Olivero', $person);
    $near = 'Which theme should the new pages use?';
    self::assertSame('Olivero', self::offered($this->ask($seat, $id, $near)), 'the scene offers it');

    self::assertNull(self::offered($this->ask($seat, $id, $near, ['Claro', ' THE SITE\'S OWN '])), 'not among the options');
    self::assertSame('Olivero', self::offered($this->ask($seat, $id, $near, ['  olivero ', 'Claro'])), 'case and spacing aside');
    self::assertNull(self::offered($this->ask($seat, $id, $near, ['Olivero', 'Claro'], TRUE)), 'it takes several answers');
    $approval = $this->cockpit->sessions->request($seat, $id, ['kind' => 'approval', 'tool' => 'Bash', 'title' => $near]);
    self::assertArrayNotHasKey('offers', $approval);
    self::assertSame([], $this->cockpit->sessions->offers($this->cockpit->sessions->requestEntity(self::whole($approval['id']))), 'a step that needs approval');

    // Another project's answer is never offered here, nor this one there.
    $other = $this->project('other');
    $this->cockpit->members->add($this->cockpit->projects->entity($other), $person, new Operator());
    $this->cockpit->tickets->create($other, 'Elsewhere', 'feature', 'A page that lists the news, newest first.');
    $this->cockpit->tickets->move($other, 'TICKET-1', 'ready', $person);
    $elsewhere = $this->agent($other, 'other-agent');
    $given = $this->cockpit->queue->next($elsewhere, ['session' => ['cwd' => '/work/other']]);
    self::assertNull(self::offered($this->ask($elsewhere, self::whole(self::dig($given, 'session', 'id')), $near)), 'another project\'s');

    // The workflow's question, and one near to it, are a person's each time.
    $hold = 'The gate failed three times. Waive it and go on?';
    $nearHold = 'The gate failed three times; waive it and go on?';
    $this->cockpit->answers->save($in, 'The gate failed three times: waive it and go on now?', 'Waive', $person);
    self::assertSame('Waive', self::offered($this->ask($seat, $id, $nearHold, ['Waive', 'Stop'])), 'before the workflow asks it');
    $this->cockpit->runs->ingest($project, $seat, [
      self::event(1, 'run.started'),
      self::event(2, 'question.asked', [
        'question_id' => 'q-hold-1',
        'question' => [
          'headline' => 'phpunit keeps failing',
          'question' => "phpunit keeps failing\n\n" . $hold,
          'options' => ['Waive', 'Stop'],
        ],
      ]),
    ]);
    self::assertNull(self::offered($this->ask($seat, $id, $hold, ['Waive', 'Stop'])), 'the workflow asked it');
    self::assertNull(self::offered($this->ask($seat, $id, $nearHold, ['Waive', 'Stop'])), 'near to what the workflow asked');
    self::assertSame('Olivero', self::offered($this->ask($seat, $id, $near)), 'and other questions are offered as before');

    $this->cockpit->answers->retire($kept->id, $person);
    self::assertNull(self::offered($this->ask($seat, $id, $near)), 'retired');
    $waiting = $this->cockpit->sessions->waiting($project);
    self::assertSame([NULL], $this->cockpit->sessions->offers($waiting[0]), 'worked out as it is looked at: retired since, it is no longer offered');
  }

  /**
   * An offered answer a person gives is theirs, on record only when ticked.
   */
  public function testGivenOfferIsPersonsAndRecordedOnlyWhenTicked(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $offered = $this->cockpit->answers->save($in, self::ASKED, 'Olivero', $person);
    $near = 'Which theme should the new pages use?';

    $given = $this->cockpit->sessions->giveOffered(self::whole($this->ask($seat, $id, $near)['id']), FALSE, $person);
    self::assertSame(['answered', ['Olivero'], 'Chad', TRUE, FALSE, TRUE], [
      $given['status'],
      $given['answers'],
      $given['answered_by'],
      $given['by_person'],
      $given['from_record'],
      $given['offer_taken'],
    ]);
    self::assertSame(1, $this->rows('recorded_answers'), 'nothing went on record');
    self::assertSame('open', $this->ask($seat, $id, $near)['status'], 'the next asking in those words still comes to a person');

    $waiting = $this->cockpit->sessions->waiting($project);
    $this->cockpit->sessions->answer($waiting[0]->id, ['answers' => ['Olivero'], 'remember' => TRUE], $person);
    self::assertSame(2, $this->rows('recorded_answers'));
    $again = $this->ask($seat, $id, $near);
    self::assertSame(['answered', ['Olivero'], 'the record', TRUE], self::pick($again, 'status', 'answers', 'answered_by', 'from_record'), 'ticked, those words are answered from the record');
    $own = $this->ask($seat, $id);
    self::assertSame(['answered', TRUE], [$own['status'], $own['from_record']], 'and the offered answer still stands for its own words');
    self::assertNull($offered->retiredAt);
    self::assertSame(2, $offered->offerTaken);
  }

  /**
   * An offer counts taken or turned down by the answer; withdrawn, neither.
   */
  public function testOfferCountsTakenAndTurnedDown(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $offered = $this->cockpit->answers->save($this->cockpit->projects->entity($project), self::ASKED, 'Olivero', $person);
    $near = 'Which theme should the new pages use?';

    $this->cockpit->sessions->answer(self::whole($this->ask($seat, $id, $near)['id']), ['answers' => ['  OLIVERO ']], $person);
    $this->cockpit->sessions->answer(self::whole($this->ask($seat, $id, $near)['id']), ['answers' => ['The site\'s own']], $person);
    $turned = $this->cockpit->sessions->requestEntity(self::whole($this->ask($seat, $id, $near, [])['id']));
    $this->cockpit->sessions->answer($turned->id, ['answers' => ['Claro, after all']], $person);
    self::assertSame([], $turned->offerTaken);
    $this->ask($seat, $id, $near);
    $this->cockpit->sessions->sync($seat, $id, ['status' => 'idle']);
    self::assertSame([], $this->cockpit->sessions->waiting($project), 'withdrawn with its turn');
    $plain = $this->cockpit->sessions->answer(self::whole($this->ask($seat, $id, 'Which menu?', [])['id']), ['answers' => ['Main']], $person);
    self::assertFalse($plain['offer_taken'], 'a question with no offer counts nothing');

    self::assertSame([1, 2, 0, 0], self::counts($offered));
    self::assertSame([1, 2, 0], self::pick($this->cockpit->answers->shape($offered), 'offer_taken', 'offer_turned_down', 'offer_taken_wrong'));
  }

  /**
   * An agent's seat gives no offered answer, and changes no count.
   */
  public function testAgentsSeatGivesNoOffer(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $offered = $this->cockpit->answers->save($this->cockpit->projects->entity($project), self::ASKED, 'Olivero', $person);
    $request = self::whole($this->ask($seat, $id, 'Which theme should the new pages use?')['id']);

    self::assertSame(403, self::refusal(fn () => $this->cockpit->sessions->answer($request, ['answers' => ['Olivero']], $seat)));
    self::assertSame(403, self::refusal(fn () => $this->cockpit->sessions->giveOffered($request, TRUE, $seat)));

    self::assertSame('open', $this->cockpit->sessions->requestEntity($request)->status);
    self::assertSame('waiting', $this->cockpit->sessions->entity($id)->status);
    self::assertSame([0, 0, 0, 0], self::counts($offered));
    self::assertSame(1, $this->rows('recorded_answers'));
  }

  /**
   * A taken offer found wrong counts against it; it stays for its own words.
   */
  public function testTakenOfferFoundWrong(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $offered = $this->cockpit->answers->save($in, self::ASKED, 'Olivero', $person);
    $near = 'Which theme should the new pages use?';
    $request = self::whole($this->ask($seat, $id, $near)['id']);
    $this->cockpit->sessions->giveOffered($request, TRUE, $person);
    $synced = $this->cockpit->sessions->sync($seat, $id, ['status' => 'running']);
    $this->cockpit->sessions->sync($seat, $id, [
      'status' => 'running',
      'ack_answers' => [$synced['answers'][0]['request']],
    ]);
    $forWords = $this->cockpit->answers->standing($in, $near);
    self::assertNotNull($forWords);

    $overruled = $this->cockpit->sessions->overrule($request, 'The site\'s own', FALSE, $person);

    self::assertTrue($overruled['overruled']);
    self::assertSame([1, 0, 1, 0], self::counts($offered), 'counted once, as taken and wrong');
    self::assertSame([0, NULL], [$offered->overruled, $offered->retiredAt], 'and still on record');
    self::assertNotNull($forWords->retiredAt, 'what went on record for the asked words as it was taken comes off');
    self::assertSame(0, $forWords->overruled);
    $told = $this->cockpit->sessions->sync($seat, $id, ['status' => 'running']);
    self::assertSame('message', $told['commands'][0]['type'] ?? NULL);
    self::assertStringContainsString('The right answer is: The site\'s own.', self::words($told['commands'][0]['text'] ?? NULL));
    self::assertSame(['answered', TRUE], [$this->ask($seat, $id)['status'], $this->ask($seat, $id)['from_record']], 'the offered answer is still given to its own words');
    self::assertSame('open', $this->ask($seat, $id, $near)['status'], 'and the asked words come to a person again');

    self::assertSame(409, self::refusal(fn () => $this->cockpit->sessions->overrule($request, 'Claro', FALSE, $person)), 'once');
    $turned = self::whole($this->ask($seat, $id, $near)['id']);
    $this->cockpit->sessions->answer($turned, ['answers' => ['Claro']], $person);
    self::assertSame(409, self::refusal(fn () => $this->cockpit->sessions->overrule($turned, 'Olivero', FALSE, $person)), 'only an answer the record gave, or an offer taken');
    self::assertSame(1, $offered->offerTakenWrong);
  }

  /**
   * The same words are answered from the record as before, near ones aside.
   */
  public function testSameWordsAreAnsweredAsBefore(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $own = $this->cockpit->answers->save($in, self::ASKED, 'Olivero', $person);
    $near = $this->cockpit->answers->save($in, 'Which theme should the new pages use?', 'Claro', $person);

    $asked = $this->ask($seat, $id, self::ASKED, []);

    self::assertSame(['answered', ['Olivero'], 'the record', TRUE, FALSE], [
      $asked['status'],
      $asked['answers'],
      $asked['answered_by'],
      $asked['from_record'],
      $asked['offer_taken'],
    ]);
    $this->cockpit->sessions->overrule(self::whole($asked['id']), '', FALSE, $person);
    self::assertSame([1, TRUE, 0], [$own->overruled, $own->retiredAt !== NULL, $own->offerTakenWrong], 'retired and counted as overruled, as before');
    self::assertSame([0, NULL], [$near->overruled, $near->retiredAt]);
  }

  /**
   * What the workflow asks is a person's each time, and never remembered.
   */
  public function testWorkflowsQuestionIsNeverOnRecord(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $hold = 'The gate failed three times. Waive it and go on?';
    // Recorded before the workflow ever asked it.
    $this->cockpit->answers->save($in, $hold, 'Waive', $person);
    $this->cockpit->runs->ingest($project, $seat, [
      self::event(1, 'run.started'),
      self::event(2, 'question.asked', [
        'question_id' => 'q-hold-1',
        'question' => ['headline' => 'phpunit keeps failing', 'question' => $hold, 'options' => ['Waive', 'Stop']],
      ]),
    ]);

    $asked = $this->ask($seat, $id, $hold, ['Waive', 'Stop']);
    self::assertSame(['open', FALSE], [$asked['status'], $asked['from_record']], 'the workflow\'s hold comes to a person, whatever is on record');
    self::assertFalse($this->cockpit->sessions->recordable($this->cockpit->sessions->requestEntity(self::whole($asked['id']))));

    foreach ([
      fn () => $this->cockpit->sessions->answer(self::whole($asked['id']), ['answers' => ['Waive'], 'remember' => TRUE], $person),
      fn () => $this->cockpit->answers->save($in, $hold, 'Waive', $person),
    ] as $attempt) {
      try {
        $attempt();
        self::fail('a hold is not put on record');
      }
      catch (CockpitError $refused) {
        self::assertSame(409, $refused->status);
      }
    }
    self::assertSame('open', $this->cockpit->sessions->requestEntity(self::whole($asked['id']))->status, 'refused, the request is as it was');

    $answered = $this->cockpit->sessions->answer(self::whole($asked['id']), ['answers' => ['Stop']], $person);
    self::assertSame(['answered', TRUE], [$answered['status'], $answered['by_person']]);
  }

  /**
   * An agent's seat puts nothing on record, and takes nothing off.
   */
  public function testOnlyManagerKeepsRecord(): void {
    ['project' => $project, 'seat' => $seat, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $kept = $this->cockpit->answers->save($in, self::ASKED, 'Olivero', $person);
    $refused = [];
    foreach ([
      fn () => $this->cockpit->answers->save($in, 'May I skip the tests?', 'Yes', $seat),
      fn () => $this->cockpit->answers->retire($kept->id, $seat),
      fn () => $this->cockpit->answers->save($in, ' ', 'Yes', $person),
      fn () => $this->cockpit->answers->save($in, 'Which menu?', '', $person),
    ] as $attempt) {
      try {
        $attempt();
      }
      catch (CockpitError $error) {
        $refused[] = $error->status;
      }
    }
    self::assertSame([403, 403, 400, 400], $refused);
    self::assertSame(1, $this->rows('recorded_answers'));
    self::assertNull($this->cockpit->answers->entities($project)[0]->retiredAt);

    $this->cockpit->answers->save($in, strtoupper(self::ASKED), 'The site\'s own', $person);
    self::assertSame([1, 'The site\'s own'], [
      $this->rows('recorded_answers'),
      $this->cockpit->answers->entities($project)[0]->answer,
    ], 'recorded again, the newer answer stands in its place');
    self::assertSame(['The site\'s own'], $this->ask($seat, $id)['answers']);
  }

  /**
   * A person who finds the record's answer wrong overrules it.
   */
  public function testPersonOverrulesRecord(): void {
    ['project' => $project, 'seat' => $seat, 'desk' => $desk, 'id' => $id, 'person' => $person] = $this->scene();
    $in = $this->cockpit->projects->entity($project);
    $this->cockpit->answers->save($in, self::ASKED, 'Olivero', $person);
    $asked = $this->ask($seat, $id);
    $request = self::whole($asked['id']);
    $this->cockpit->sessions->sync($seat, $id, ['status' => 'running', 'ack_answers' => [$request]]);

    try {
      $this->cockpit->sessions->overrule($request, 'Claro', TRUE, $seat);
      self::fail('an agent does not overrule the record');
    }
    catch (CockpitError $refused) {
      self::assertSame(403, $refused->status);
    }
    $overruled = $this->cockpit->sessions->overrule($request, 'The site\'s own', TRUE, $desk);

    self::assertTrue($overruled['overruled']);
    $all = $this->cockpit->answers->entities($project, TRUE);
    self::assertSame([['The site\'s own', FALSE, 0], ['Olivero', TRUE, 1]], array_map(static fn ($a): array => [
      $a->answer,
      $a->retiredAt !== NULL,
      $a->overruled,
    ], $all), 'the wrong one is retired and counted, the right one stands');
    $synced = $this->cockpit->sessions->sync($seat, $id, ['status' => 'running']);
    self::assertSame('message', $synced['commands'][0]['type'] ?? NULL);
    self::assertStringContainsString('The right answer is: The site\'s own.', self::words($synced['commands'][0]['text'] ?? NULL));
    self::assertSame(1, $this->cockpit->sessions->entity($id)->interventions);
    self::assertSame(['The site\'s own'], $this->ask($seat, $id)['answers'], 'and the next asking gets the right one');

    $refused = [];
    foreach ([
      fn () => $this->cockpit->sessions->overrule($request, 'Claro', FALSE, $person),
      fn () => $this->cockpit->sessions->overrule(self::whole($this->ask($seat, $id, 'Which menu?')['id']), 'Main', FALSE, $person),
    ] as $attempt) {
      try {
        $attempt();
      }
      catch (CockpitError $error) {
        $refused[] = $error->status;
      }
    }
    self::assertSame([409, 409], $refused, 'once, and only what the record answered');
  }

}
