<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\SessionEntry;

/**
 * Answers on record: given again to the same question, and to no other.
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
