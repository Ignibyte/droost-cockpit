<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Question;
use Droost\Cockpit\Entity\Run;
use Droost\Cockpit\Entity\RunEvent;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Event\QuestionAnswered;
use Droost\Cockpit\Event\QuestionAsked;
use Droost\Cockpit\Event\RunEventReceived;
use Droost\Cockpit\Support\Json;
use Droost\Cockpit\Support\Time;

/**
 * Run events as droost relays them, and what they say about each run.
 *
 * The events table is the record. `runs` and `questions` are read from it as
 * each event arrives, and a ticket moves when its run starts and completes.
 */
final class Runs {

  /**
   * The most events one request may carry.
   */
  public const MAX_EVENTS = 100;

  /**
   * The most bytes of events one request may carry: 256 KiB.
   */
  public const MAX_BYTES = 262144;

  /**
   * The gate verdicts that do not stop a phase, in the order they are counted.
   *
   * Droost's own are passed, reported, waived, skipped-no-site and off; the
   * cockpit's workflow adds skipped. A verdict not here is failing, so one a
   * later droost adds reads as failing until this list learns it. A pass that
   * is labelled examined nothing, and is counted as "passed measuring
   * nothing".
   */
  public const NOT_FAILING = ['passed', 'reported', 'waived', 'skipped', 'skipped-no-site', 'off'];

  public function __construct(
    private readonly Unit $unit,
    private readonly Tickets $tickets,
  ) {}

  /**
   * Stores a batch of events, once each, and reads each new one.
   *
   * The batch is refused whole when one of its events has no event_id, so
   * the client's cursor never passes an event the cockpit did not keep.
   *
   * @param int $projectId
   *   The project whose log they are from.
   * @param \Droost\Cockpit\Entity\Seat|null $seat
   *   The seat that sent them.
   * @param list<mixed> $events
   *   The events, each a droost.run-event/1.
   *
   * @return array{accepted: int, duplicates: int}
   *   How many were new and how many the cockpit already had.
   */
  public function ingest(int $projectId, ?Seat $seat, array $events): array {
    $batch = [];
    foreach ($events as $event) {
      $event = Json::record($event);
      $eventId = $event['event_id'] ?? NULL;
      if (!is_string($eventId) || $eventId === '' || strlen($eventId) > 64) {
        throw CockpitError::invalid('every event needs an event_id.');
      }
      $batch[] = $event;
    }

    $project = $this->unit->em->find(Project::class, $projectId);
    if ($project === NULL) {
      throw CockpitError::notFound('no such project.');
    }
    return $this->unit->atomic(function () use ($project, $seat, $batch): array {
      $accepted = 0;
      $duplicates = 0;
      foreach ($batch as $event) {
        $payload = Json::record($event['payload'] ?? NULL);
        $workItem = $event['work_item_id'] ?? NULL;
        // One statement that skips an event the cockpit already has, so a
        // batch sent twice is read once.
        $stored = $this->unit->em->getConnection()->executeStatement(
          'INSERT IGNORE INTO events (project_id, seat_id, event_id, seq, run_id, work_item_id, type, at, payload, received_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
          [
            $project->id,
            $seat?->id,
            Json::string($event, 'event_id'),
            max(0, Json::int($event, 'seq')),
            mb_substr(Json::string($event, 'run_id'), 0, 100),
            is_string($workItem) && $workItem !== '' ? mb_substr($workItem, 0, 64) : NULL,
            mb_substr(Json::string($event, 'type'), 0, 64),
            mb_substr(Json::string($event, 'at'), 0, 40),
            Json::encode($payload === [] ? new \stdClass() : $payload),
            Time::text(Time::now()),
          ],
        );
        if ($stored === 0) {
          $duplicates++;
          continue;
        }
        $accepted++;
        $this->read($project, $seat, $event, $payload);
      }
      return ['accepted' => $accepted, 'duplicates' => $duplicates];
    });
  }

  /**
   * A project's runs, newest first.
   *
   * @param int $projectId
   *   The project.
   * @param string|null $status
   *   One of running, waiting, completed, reset or abandoned; `active` for
   *   running and waiting; NULL for all.
   * @param string|null $ticket
   *   One ticket's runs.
   * @param int $limit
   *   At most this many.
   *
   * @return list<array<string, mixed>>
   *   The runs.
   */
  public function list(int $projectId, ?string $status = NULL, ?string $ticket = NULL, int $limit = 50): array {
    return array_map(self::shape(...), $this->entities($projectId, $status, $ticket, $limit));
  }

  /**
   * Runs as entities, newest first.
   *
   * @param int|list<int>|null $projectId
   *   One project, or some (none finds nothing), or NULL for every project.
   * @param string|null $status
   *   One of running, waiting, completed, reset or abandoned; `active` for
   *   running and waiting; NULL for all.
   * @param string|null $ticket
   *   One ticket's runs.
   * @param int $limit
   *   At most this many.
   *
   * @return list<\Droost\Cockpit\Entity\Run>
   *   The runs.
   */
  public function entities(int|array|null $projectId, ?string $status = NULL, ?string $ticket = NULL, int $limit = 50): array {
    if ($projectId === []) {
      return [];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('r', 's')
      ->from(Run::class, 'r')
      ->leftJoin('r.seat', 's')
      ->join('r.project', 'p')
      ->where('p.removedAt IS NULL')
      ->orderBy('r.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projectId !== NULL) {
      $query->andWhere('r.project IN (:projects)')->setParameter('projects', (array) $projectId);
    }
    if ($status === 'active') {
      $query->andWhere("r.status IN ('running', 'waiting')");
    }
    elseif ($status !== NULL && $status !== '') {
      $query->andWhere('r.status = :status')->setParameter('status', $status);
    }
    if ($ticket !== NULL && $ticket !== '') {
      $query->andWhere('r.ticketKey = :ticket')->setParameter('ticket', $ticket);
    }
    return $query->getQuery()->getResult();
  }

  /**
   * One run, with its events.
   *
   * @param int $projectId
   *   The project.
   * @param string $runId
   *   The run.
   * @param bool $payloads
   *   Whether each event carries its whole payload, or one line about it.
   * @param int $limit
   *   At most this many events, the latest.
   *
   * @return array<string, mixed>
   *   The run and `events`.
   */
  public function get(int $projectId, string $runId, bool $payloads = FALSE, int $limit = 200): array {
    $run = $this->entity($projectId, $runId);
    $events = [];
    foreach ($this->events($run, $limit) as $event) {
      $events[] = [
        'seq' => $event->seq,
        'at' => $event->at,
        'type' => $event->type,
      ] + ($payloads ? ['payload' => $event->payload === [] ? new \stdClass() : $event->payload] : ['summary' => self::summary($event->type, $event->payload)]);
    }
    return self::shape($run) + ['events' => $events];
  }

  /**
   * One run's entity, or the cockpit's "no run".
   */
  public function entity(int $projectId, string $runId): Run {
    $run = $this->unit->em->getRepository(Run::class)->findOneBy(['project' => $projectId, 'runId' => $runId]);
    if ($run === NULL) {
      throw CockpitError::notFound(sprintf('no run %s.', $runId));
    }
    return $run;
  }

  /**
   * A run's events in order: the latest so many.
   *
   * @return list<\Droost\Cockpit\Entity\RunEvent>
   *   The events.
   */
  public function events(Run $run, int $limit = 200): array {
    $events = $this->unit->em->getRepository(RunEvent::class)->findBy([
      'project' => $run->project,
      'runId' => $run->runId,
    ], ['id' => 'DESC'], max(1, min(1000, $limit)));
    return array_reverse($events);
  }

  /**
   * The latest events of every run, newest first.
   *
   * @param int|list<int>|null $projectId
   *   One project, or some (none finds nothing), or NULL for every project.
   * @param int $limit
   *   At most this many.
   *
   * @return list<\Droost\Cockpit\Entity\RunEvent>
   *   The events.
   */
  public function latestEvents(int|array|null $projectId, int $limit = 50): array {
    if ($projectId === []) {
      return [];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('e')
      ->from(RunEvent::class, 'e')
      ->join('e.project', 'p')
      ->where('p.removedAt IS NULL')
      ->orderBy('e.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projectId !== NULL) {
      $query->andWhere('e.project IN (:projects)')->setParameter('projects', (array) $projectId);
    }
    return $query->getQuery()->getResult();
  }

  /**
   * One line about an event, for a list of them.
   */
  public function line(RunEvent $event): string {
    return self::summary($event->type, $event->payload);
  }

  /**
   * The questions agents have asked.
   *
   * @param int|list<int>|null $projectId
   *   One project's, or some projects' (none finds nothing), or NULL for
   *   every project's.
   * @param string $status
   *   One of open, answered, or all.
   *
   * @return list<array<string, mixed>>
   *   The questions, oldest first.
   */
  public function questions(int|array|null $projectId, string $status = 'open'): array {
    return array_map($this->question(...), $this->questionEntities($projectId, $status));
  }

  /**
   * The questions agents have asked, as entities, oldest first.
   *
   * @param int|list<int>|null $projectId
   *   One project's, or some projects' (none finds nothing), or NULL for
   *   every project's.
   * @param string $status
   *   One of open, answered, withdrawn, or all.
   * @param string|null $runId
   *   One run's.
   *
   * @return list<\Droost\Cockpit\Entity\Question>
   *   The questions.
   */
  public function questionEntities(int|array|null $projectId, string $status = 'open', ?string $runId = NULL): array {
    if ($projectId === []) {
      return [];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('q')
      ->from(Question::class, 'q')
      ->join('q.project', 'p')
      ->where('p.removedAt IS NULL')
      ->orderBy('q.id', 'ASC')
      ->setMaxResults(200);
    if ($projectId !== NULL) {
      $query->andWhere('q.project IN (:projects)')->setParameter('projects', (array) $projectId);
    }
    if ($status !== 'all') {
      $query->andWhere('q.status = :status')->setParameter('status', $status);
    }
    if ($runId !== NULL) {
      $query->andWhere('q.runId = :run')->setParameter('run', $runId);
    }
    return $query->getQuery()->getResult();
  }

  /**
   * One question's entity, or the cockpit's "no question".
   */
  public function questionEntity(int $id): Question {
    $question = $this->unit->em->find(Question::class, $id);
    if ($question === NULL || $question->project->removedAt !== NULL) {
      throw CockpitError::notFound(sprintf('no question %d.', $id));
    }
    return $question;
  }

  /**
   * The ticket a question's run is for, or NULL.
   */
  public function ticketOf(Question $question): ?string {
    return $this->unit->em->getRepository(Run::class)->findOneBy([
      'project' => $question->project,
      'runId' => $question->runId,
    ])?->ticketKey;
  }

  /**
   * Records an answer to a question.
   *
   * The answer waits for the project to fetch it (GET /answers), and the
   * project's own record of it comes back as an event. The cockpit keeps
   * whether a person signed in gave it or a program in a manager's seat
   * did, and says so to the project, which decides what it takes.
   *
   * @return array<string, mixed>
   *   The question as it now stands.
   */
  public function answer(int $questionId, string $answer, ActorInterface $by): array {
    if (!$by->isManager()) {
      throw CockpitError::forbidden('an answer is a person\'s: an agent\'s seat does not answer a question.');
    }
    if (trim($answer) === '') {
      throw CockpitError::invalid('an answer needs its words.');
    }
    $question = $this->unit->em->find(Question::class, $questionId);
    if ($question === NULL || $question->project->removedAt !== NULL || !$by->mayUse($question->project->id)) {
      throw CockpitError::notFound(sprintf('no question %d.', $questionId));
    }
    if ($question->status !== 'open') {
      throw CockpitError::conflict(sprintf('question %d is %s.', $questionId, $question->status));
    }
    $question->status = 'answered';
    $question->answer = trim($answer);
    $question->answeredBy = mb_substr($by->actorName(), 0, 190);
    $question->answeredVia = 'cockpit';
    $question->answeredByPerson = $by->isPerson();
    $question->answeredAt = Time::now();
    $this->unit->atomic(fn () => $this->unit->raise(new QuestionAnswered($question, $by)));
    return $this->question($question);
  }

  /**
   * The answers a project has not yet taken.
   *
   * @return list<array<string, mixed>>
   *   Each: id, run_id, ticket, kind, ref, question, answer, answered_by,
   *   and by_person, which says a person signed in gave it.
   */
  public function pendingAnswers(int $projectId): array {
    $answers = [];
    $pending = $this->unit->em->getRepository(Question::class)->findBy([
      'project' => $projectId,
      'status' => 'answered',
      'answeredVia' => 'cockpit',
      'deliveredAt' => NULL,
    ], ['id' => 'ASC']);
    foreach ($pending as $question) {
      $answers[] = [
        'id' => $question->id,
        'run_id' => $question->runId,
        'ticket' => $this->ticketOf($question),
        'kind' => $question->kind,
        'ref' => $question->ref,
        'question' => $question->question,
        'answer' => (string) $question->answer,
        'answered_by' => (string) $question->answeredBy,
        'by_person' => $question->answeredByPerson,
      ];
    }
    return $answers;
  }

  /**
   * Notes that a project took an answer.
   */
  public function delivered(int $projectId, int $questionId): void {
    $question = $this->unit->em->find(Question::class, $questionId);
    if ($question === NULL || $question->project->id !== $projectId) {
      throw CockpitError::notFound(sprintf('no answer %d.', $questionId));
    }
    if ($question->status === 'answered' && $question->deliveredAt === NULL) {
      $question->deliveredAt = Time::now();
      $this->unit->atomic(static fn () => NULL);
    }
  }

  /**
   * Reads one new event into the runs, the questions and the tickets.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param \Droost\Cockpit\Entity\Seat|null $seat
   *   The seat that sent it.
   * @param array<string, mixed> $event
   *   The event.
   * @param array<string, mixed> $payload
   *   Its payload.
   */
  private function read(Project $project, ?Seat $seat, array $event, array $payload): void {
    $type = Json::string($event, 'type');
    $runId = mb_substr(Json::string($event, 'run_id'), 0, 100);
    $at = mb_substr(Json::string($event, 'at'), 0, 40);
    $workItem = $event['work_item_id'] ?? NULL;
    $ticket = is_string($workItem) && $workItem !== '' ? $workItem : NULL;
    if ($runId === '') {
      return;
    }
    $intake = str_starts_with($type, 'intake.');
    $run = $this->ensure($project, $runId, $intake ? 'intake' : 'run', $ticket, $seat, $at);

    switch ($type) {
      case 'run.started':
        $run->status = 'running';
        $run->levers = $payload;
        $run->startedAt = $at;
        if ($ticket !== NULL) {
          if ($seat !== NULL) {
            $this->tickets->holdFor($project->id, $ticket, $seat);
          }
          $this->tickets->moveByRun($project->id, $ticket, 'in_progress', $seat, sprintf('run %s started', $runId));
        }
        break;

      case 'phase.began':
        $run->phase = mb_substr(Json::string($payload, 'phase'), 0, 64);
        break;

      case 'phase.attempted':
        $run->phase = mb_substr(Json::string($payload, 'phase'), 0, 64);
        $run->attempts = max(0, Json::int($payload, 'attempt'));
        $run->failing = self::failing(Json::record($payload['report'] ?? NULL));
        break;

      case 'phase.returned':
        $run->phase = mb_substr(Json::string($payload, 'to'), 0, 64);
        break;

      case 'question.asked':
        $question = Json::record($payload['question'] ?? NULL);
        $this->ask($project, $runId, 'run', Json::string($payload, 'question_id'), self::words($question), self::strings($question['options'] ?? NULL), NULL, $at);
        $run->status = 'waiting';
        break;

      case 'question.answered':
        $this->answered($project, $runId, Json::string($payload, 'question_id'), Json::string($payload, 'answer'), 'project');
        $run->status = 'running';
        break;

      case 'run.completed':
        $run->status = 'completed';
        $run->endedAt = $at;
        $run->outcome = Json::record($payload['outcome'] ?? NULL);
        if ($ticket !== NULL) {
          $this->tickets->moveByRun($project->id, $ticket, 'review', $seat, sprintf('run %s completed', $runId));
        }
        break;

      case 'run.reset':
        $archived = Json::string($payload, 'archived_run_id');
        $ended = $archived !== '' && $archived !== $runId
          ? $this->unit->em->getRepository(Run::class)->findOneBy(['project' => $project, 'runId' => $archived])
          : $run;
        if ($ended !== NULL && in_array($ended->status, ['running', 'waiting'], TRUE)) {
          $ended->status = 'reset';
          $ended->endedAt = $at;
        }
        if ($ticket !== NULL) {
          $this->tickets->note($project->id, $ticket, sprintf('run %s was reset before it completed.', $archived !== '' ? $archived : $runId), $seat);
        }
        break;

      case 'follow_up.filed':
        if ($ticket !== NULL) {
          $filed = $payload['id'] ?? NULL;
          $this->tickets->note($project->id, $ticket, sprintf(
            'follow-up filed%s: %s (gate %s, %s).',
            is_string($filed) ? ' as ' . $filed : '',
            Json::string($payload, 'title'),
            Json::string($payload, 'gate'),
            Json::string($payload, 'why'),
          ), $seat);
        }
        break;

      case 'intake.opened':
        $run->status = 'running';
        $run->phase = 'intake';
        $run->levers = $payload;
        $run->startedAt = $at;
        break;

      case 'intake.asked':
        foreach ($this->questionEntities($project->id, 'open', $runId) as $open) {
          if ($open->kind === 'intake') {
            $open->status = 'withdrawn';
          }
        }
        $this->unit->em->flush();
        foreach (is_array($payload['questions'] ?? NULL) ? $payload['questions'] : [] as $asked) {
          $asked = Json::record($asked);
          $recommended = $asked['recommended'] ?? NULL;
          $this->ask($project, $runId, 'intake', Json::string($asked, 'id'), Json::string($asked, 'question'), self::strings($asked['options'] ?? NULL), is_int($recommended) ? $recommended : NULL, $at);
        }
        $run->status = 'waiting';
        break;

      case 'intake.answered':
        $via = Json::string($payload, 'via', 'terminal');
        $this->answered($project, $runId, Json::string($payload, 'question'), Json::string($payload, 'answer'), $via === 'cockpit' ? 'cockpit' : 'project');
        $this->unit->em->flush();
        if ($this->questionEntities($project->id, 'open', $runId) === []) {
          $run->status = 'running';
        }
        break;

      case 'intake.approved':
        $run->status = 'completed';
        $run->endedAt = $at;
        $run->outcome = ['rungs' => $payload['rungs'] ?? [], 'via' => $payload['via'] ?? NULL];
        break;

      case 'intake.abandoned':
        $run->status = 'abandoned';
        $run->endedAt = $at;
        $run->outcome = ['reason' => Json::string($payload, 'reason')];
        break;
    }
    $run->lastEventAt = $at;
    $this->unit->em->flush();
    $this->unit->raise(new RunEventReceived($project, $seat, $run, $type, $payload, $ticket));
  }

  /**
   * The run an event belongs to, made when this is its first.
   */
  private function ensure(Project $project, string $runId, string $kind, ?string $ticket, ?Seat $seat, string $at): Run {
    $run = $this->unit->em->getRepository(Run::class)->findOneBy(['project' => $project, 'runId' => $runId]);
    if ($run === NULL) {
      $run = new Run($project, $runId, $kind, $ticket, $at);
      $run->seat = $seat;
      $this->unit->em->persist($run);
      $this->unit->em->flush();
    }
    elseif ($ticket !== NULL && $run->ticketKey === NULL) {
      $run->ticketKey = $ticket;
    }
    return $run;
  }

  /**
   * Puts a question on the list, once.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param string $runId
   *   The run or intake that asks.
   * @param string $kind
   *   Either `run` or `intake`.
   * @param string $ref
   *   The question's id in its run.
   * @param string $words
   *   Its words.
   * @param list<string> $options
   *   What it offers.
   * @param int|null $recommended
   *   The index of the option the agent recommends.
   * @param string $at
   *   When it was asked.
   */
  private function ask(Project $project, string $runId, string $kind, string $ref, string $words, array $options, ?int $recommended, string $at): void {
    if ($ref === '') {
      $ref = substr(hash('sha256', $words), 0, 16);
    }
    $ref = mb_substr($ref, 0, 190);
    $question = $this->unit->em->getRepository(Question::class)->findOneBy([
      'project' => $project,
      'runId' => $runId,
      'ref' => $ref,
    ]);
    if ($question === NULL) {
      $question = new Question($project, $runId, $kind, $ref, $words, $at);
      $this->unit->em->persist($question);
    }
    // Asked again, it is open again and its old answer is gone.
    $question->question = $words;
    $question->options = $options;
    $question->recommended = $recommended;
    $question->status = 'open';
    $question->answer = NULL;
    $question->answeredBy = NULL;
    $question->answeredVia = NULL;
    $question->answeredByPerson = FALSE;
    $question->answeredAt = NULL;
    $question->deliveredAt = NULL;
    $question->askedAt = $at;
    $this->unit->em->flush();
    $this->unit->raise(new QuestionAsked($question));
  }

  /**
   * Notes the project's own record of an answer.
   *
   * An answer the cockpit gave and the project now reports has arrived, so
   * it is marked delivered. One given in the project is recorded as the
   * project's.
   */
  private function answered(Project $project, string $runId, string $ref, string $answer, string $via): void {
    $found = $this->unit->em->createQuery('SELECT q FROM ' . Question::class . ' q WHERE q.project = :project AND q.runId = :run AND (q.ref = :ref OR q.question = :words) ORDER BY q.id DESC')
      ->setParameter('project', $project)
      ->setParameter('run', $runId)
      ->setParameter('ref', mb_substr($ref, 0, 190))
      ->setParameter('words', $ref)
      ->setMaxResults(1)
      ->getOneOrNullResult();
    if (!$found instanceof Question) {
      return;
    }
    $now = Time::now();
    if ($found->status === 'answered') {
      $found->deliveredAt ??= $now;
      return;
    }
    $found->status = 'answered';
    $found->answer = $answer;
    $found->answeredBy = 'the project';
    $found->answeredVia = $via;
    $found->answeredByPerson = FALSE;
    $found->answeredAt = $now;
    $found->deliveredAt = $now;
    $this->unit->raise(new QuestionAnswered($found, NULL));
  }

  /**
   * The gates of a phase report whose verdict stops the phase.
   *
   * A gate is failing when its verdict is not one of NOT_FAILING: droost's
   * failed, error-tool-missing and error-tool-failed, the workflow's failed
   * and did_not_run, and any verdict the cockpit does not know, named with
   * its own word. A gate with no verdict is left out.
   *
   * @param array<string, mixed> $report
   *   PhaseReport::toArray().
   *
   * @return list<array{gate: string, status: string, summary: string}>
   *   Each failing gate.
   */
  private static function failing(array $report): array {
    $failing = [];
    foreach (self::gates($report) as $gate) {
      $status = Json::string($gate, 'status');
      if ($status === '' || in_array($status, self::NOT_FAILING, TRUE)) {
        continue;
      }
      $failing[] = [
        'gate' => Json::string($gate, 'gate'),
        'status' => $status,
        'summary' => mb_substr(Json::string($gate, 'summary'), 0, 500),
      ];
    }
    return $failing;
  }

  /**
   * The gates of a phase report, each as a record.
   *
   * @param array<string, mixed> $report
   *   PhaseReport::toArray().
   *
   * @return list<array<string, mixed>>
   *   The gates, in the report's order.
   */
  private static function gates(array $report): array {
    return array_map(Json::record(...), array_values(is_array($report['gates'] ?? NULL) ? $report['gates'] : []));
  }

  /**
   * What an attempt's gates came to, in one line.
   *
   * The failing gates by name, then the others counted by verdict, as
   * droost's own summary line counts them: "failing phpcs, phpstan; 1 passed,
   * 6 off". "every gate passed" only when each gate passed and examined
   * something; "no gates" when the report held none.
   *
   * @param array<string, mixed> $report
   *   PhaseReport::toArray().
   */
  private static function outcome(array $report): string {
    $gates = self::gates($report);
    if ($gates === []) {
      return 'no gates';
    }
    $counts = array_fill_keys(self::NOT_FAILING, 0) + ['labelled' => 0];
    foreach ($gates as $gate) {
      $status = Json::string($gate, 'status');
      if ($status === 'passed' && ($gate['labelled'] ?? FALSE) === TRUE) {
        $counts['labelled']++;
      }
      elseif (isset($counts[$status])) {
        $counts[$status]++;
      }
    }
    $failing = array_column(self::failing($report), 'gate');
    if ($failing === [] && $counts['passed'] === count($gates)) {
      return 'every gate passed';
    }
    $counted = [];
    $words = [
      'passed' => 'passed',
      'labelled' => 'passed measuring nothing',
      'reported' => 'reported',
      'waived' => 'waived',
      'skipped' => 'skipped',
      'skipped-no-site' => 'skipped-no-site',
      'off' => 'off',
    ];
    foreach ($words as $key => $word) {
      if ($counts[$key] > 0) {
        $counted[] = sprintf('%d %s', $counts[$key], $word);
      }
    }
    $line = $failing === [] ? 'no gate failed' : 'failing ' . implode(', ', $failing);
    return $counted === [] ? $line : $line . '; ' . implode(', ', $counted);
  }

  /**
   * A pending question's words: its headline, question and detail.
   *
   * @param array<string, mixed> $question
   *   PendingQuestion::toArray().
   */
  private static function words(array $question): string {
    $parts = [];
    foreach (['headline', 'question', 'detail', 'gate_summary'] as $key) {
      $part = trim(Json::string($question, $key));
      if ($part !== '' && !in_array($part, $parts, TRUE)) {
        $parts[] = $part;
      }
    }
    return implode("\n\n", $parts);
  }

  /**
   * The strings of a list.
   *
   * @return list<string>
   *   The strings.
   */
  private static function strings(mixed $value): array {
    $strings = [];
    foreach (is_array($value) ? $value : [] as $item) {
      if (is_string($item)) {
        $strings[] = $item;
      }
    }
    return $strings;
  }

  /**
   * One line about an event, for a list of them.
   *
   * @param string $type
   *   The event's type.
   * @param array<string, mixed> $payload
   *   Its payload.
   */
  private static function summary(string $type, array $payload): string {
    switch ($type) {
      case 'run.started':
        return sprintf('%s, %s', Json::string($payload, 'preset'), Json::string($payload, 'mode'));

      case 'phase.began':
      case 'phase.ended':
        return Json::string($payload, 'phase');

      case 'phase.attempted':
        return sprintf(
          '%s, attempt %d: %s',
          Json::string($payload, 'phase'),
          Json::int($payload, 'attempt'),
          self::outcome(Json::record($payload['report'] ?? NULL)),
        );

      case 'phase.returned':
        return sprintf('%s back to %s (%s)', Json::string($payload, 'from'), Json::string($payload, 'to'), Json::string($payload, 'reason'));

      case 'question.asked':
        return mb_substr(self::words(Json::record($payload['question'] ?? NULL)), 0, 200);

      case 'question.answered':
      case 'intake.answered':
        return mb_substr(Json::string($payload, 'answer'), 0, 200);

      case 'follow_up.filed':
        return Json::string($payload, 'title');

      case 'intake.opened':
        return mb_substr(Json::string($payload, 'request'), 0, 200);

      case 'intake.asked':
        return sprintf('%d question(s)', count(is_array($payload['questions'] ?? NULL) ? $payload['questions'] : []));

      case 'intake.abandoned':
        return Json::string($payload, 'reason');
    }
    return '';
  }

  /**
   * A run as the cockpit answers it.
   *
   * @return array<string, mixed>
   *   The run.
   */
  public static function shape(Run $run): array {
    return [
      'run_id' => $run->runId,
      'kind' => $run->kind,
      'ticket' => $run->ticketKey,
      'seat' => $run->seat?->name,
      'status' => $run->status,
      'phase' => $run->phase,
      'attempts' => $run->attempts,
      'failing' => $run->failing,
      'levers' => $run->levers === [] ? new \stdClass() : $run->levers,
      'outcome' => $run->outcome === [] ? new \stdClass() : $run->outcome,
      'started_at' => $run->startedAt,
      'ended_at' => $run->endedAt,
      'last_event_at' => $run->lastEventAt,
    ];
  }

  /**
   * A question as the cockpit answers it.
   *
   * @return array<string, mixed>
   *   The question.
   */
  public function question(Question $question): array {
    return [
      'id' => $question->id,
      'project' => $question->project->slug,
      'run_id' => $question->runId,
      'ticket' => $this->ticketOf($question),
      'kind' => $question->kind,
      'ref' => $question->ref,
      'question' => $question->question,
      'options' => $question->options,
      'recommended' => $question->recommended,
      'status' => $question->status,
      'answer' => $question->answer,
      'answered_by' => $question->answeredBy,
      'by_person' => $question->answeredByPerson,
      'asked_at' => $question->askedAt,
      'delivered' => $question->deliveredAt !== NULL,
    ];
  }

}
