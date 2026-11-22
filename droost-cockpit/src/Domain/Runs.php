<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Db\Database;
use Droost\Cockpit\Support\Json;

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

  public function __construct(
    private readonly Database $db,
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
   * @param \Droost\Cockpit\Domain\Seat|null $seat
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

    return $this->db->transaction(function () use ($projectId, $seat, $batch): array {
      $accepted = 0;
      $duplicates = 0;
      foreach ($batch as $event) {
        $payload = Json::record($event['payload'] ?? NULL);
        $workItem = $event['work_item_id'] ?? NULL;
        $stored = $this->db->run(
          'INSERT IGNORE INTO events (project_id, seat_id, event_id, seq, run_id, work_item_id, type, at, payload, received_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
          [
            $projectId,
            $seat?->id,
            Json::string($event, 'event_id'),
            max(0, Json::int($event, 'seq')),
            mb_substr(Json::string($event, 'run_id'), 0, 100),
            is_string($workItem) && $workItem !== '' ? mb_substr($workItem, 0, 64) : NULL,
            mb_substr(Json::string($event, 'type'), 0, 64),
            mb_substr(Json::string($event, 'at'), 0, 40),
            Json::encode($payload === [] ? new \stdClass() : $payload),
            Database::now(),
          ],
        );
        if ($stored === 0) {
          $duplicates++;
          continue;
        }
        $accepted++;
        $this->read($projectId, $seat, $event, $payload);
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
    $where = ['r.project_id = :project'];
    $params = ['project' => $projectId];
    if ($status === 'active') {
      $where[] = "r.status IN ('running', 'waiting')";
    }
    elseif ($status !== NULL && $status !== '') {
      $where[] = 'r.status = :status';
      $params['status'] = $status;
    }
    if ($ticket !== NULL && $ticket !== '') {
      $where[] = 'r.ticket_key = :ticket';
      $params['ticket'] = $ticket;
    }
    $rows = $this->db->all(
      'SELECT r.*, s.name AS seat FROM runs r LEFT JOIN seats s ON s.id = r.seat_id WHERE ' . implode(' AND ', $where)
      . ' ORDER BY r.id DESC LIMIT ' . max(1, min(500, $limit)),
      $params,
    );
    return array_map(self::shape(...), $rows);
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
    $row = $this->db->one('SELECT r.*, s.name AS seat FROM runs r LEFT JOIN seats s ON s.id = r.seat_id WHERE r.project_id = ? AND r.run_id = ?', [
      $projectId,
      $runId,
    ]);
    if ($row === NULL) {
      throw CockpitError::notFound(sprintf('no run %s.', $runId));
    }
    $events = [];
    $rows = $this->db->all('SELECT seq, type, at, payload FROM events WHERE project_id = ? AND run_id = ? ORDER BY id DESC LIMIT ' . max(1, min(1000, $limit)), [
      $projectId,
      $runId,
    ]);
    foreach (array_reverse($rows) as $event) {
      $payload = Json::object((string) $event['payload']);
      $events[] = [
        'seq' => (int) $event['seq'],
        'at' => (string) $event['at'],
        'type' => (string) $event['type'],
      ] + ($payloads ? ['payload' => $payload === [] ? new \stdClass() : $payload] : ['summary' => self::summary((string) $event['type'], $payload)]);
    }
    return self::shape($row) + ['events' => $events];
  }

  /**
   * The questions agents have asked.
   *
   * @param int|null $projectId
   *   One project's, or NULL for every project's.
   * @param string $status
   *   One of open, answered, or all.
   *
   * @return list<array<string, mixed>>
   *   The questions, oldest first.
   */
  public function questions(?int $projectId, string $status = 'open'): array {
    $where = [];
    $params = [];
    if ($projectId !== NULL) {
      $where[] = 'q.project_id = :project';
      $params['project'] = $projectId;
    }
    if ($status !== 'all') {
      $where[] = 'q.status = :status';
      $params['status'] = $status;
    }
    $rows = $this->db->all(
      'SELECT q.*, p.slug AS project, r.ticket_key FROM questions q JOIN projects p ON p.id = q.project_id LEFT JOIN runs r ON r.project_id = q.project_id AND r.run_id = q.run_id'
      . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY q.id LIMIT 200',
      $params,
    );
    return array_map(self::question(...), $rows);
  }

  /**
   * Records a person's answer to a question.
   *
   * The answer waits for the project to fetch it (GET /answers), and the
   * project's own record of it comes back as an event.
   *
   * @return array<string, mixed>
   *   The question as it now stands.
   */
  public function answer(int $questionId, string $answer, Seat $by): array {
    if (!$by->isManager()) {
      throw CockpitError::forbidden('an answer is a person\'s: an agent\'s seat does not answer a question.');
    }
    if (trim($answer) === '') {
      throw CockpitError::invalid('an answer needs its words.');
    }
    $row = $this->db->one('SELECT * FROM questions WHERE id = ?', [$questionId]);
    if ($row === NULL || !$by->mayUse((int) $row['project_id'])) {
      throw CockpitError::notFound(sprintf('no question %d.', $questionId));
    }
    if ($row['status'] !== 'open') {
      throw CockpitError::conflict(sprintf('question %d is %s.', $questionId, $row['status']));
    }
    $this->db->run(
      "UPDATE questions SET status = 'answered', answer = ?, answered_by = ?, answered_via = 'cockpit', answered_at = ? WHERE id = ?",
      [trim($answer), $by->name, Database::now(), $questionId],
    );
    return $this->questionById($questionId);
  }

  /**
   * The answers a project has not yet taken.
   *
   * @return list<array<string, mixed>>
   *   Each: id, run_id, kind, ref, question, answer, answered_by.
   */
  public function pendingAnswers(int $projectId): array {
    $rows = $this->db->all(
      "SELECT * FROM questions WHERE project_id = ? AND status = 'answered' AND answered_via = 'cockpit' AND delivered_at IS NULL ORDER BY id",
      [$projectId],
    );
    $answers = [];
    foreach ($rows as $row) {
      $answers[] = [
        'id' => (int) $row['id'],
        'run_id' => (string) $row['run_id'],
        'kind' => (string) $row['kind'],
        'ref' => (string) $row['question_ref'],
        'question' => (string) $row['question'],
        'answer' => (string) $row['answer'],
        'answered_by' => (string) $row['answered_by'],
      ];
    }
    return $answers;
  }

  /**
   * Notes that a project took an answer.
   */
  public function delivered(int $projectId, int $questionId): void {
    $changed = $this->db->run(
      "UPDATE questions SET delivered_at = ? WHERE id = ? AND project_id = ? AND status = 'answered' AND delivered_at IS NULL",
      [Database::now(), $questionId, $projectId],
    );
    if ($changed === 0 && $this->db->value('SELECT id FROM questions WHERE id = ? AND project_id = ?', [
      $questionId,
      $projectId,
    ]) === NULL) {
      throw CockpitError::notFound(sprintf('no answer %d.', $questionId));
    }
  }

  /**
   * Reads one new event into the runs, the questions and the tickets.
   *
   * @param int $projectId
   *   The project.
   * @param \Droost\Cockpit\Domain\Seat|null $seat
   *   The seat that sent it.
   * @param array<string, mixed> $event
   *   The event.
   * @param array<string, mixed> $payload
   *   Its payload.
   */
  private function read(int $projectId, ?Seat $seat, array $event, array $payload): void {
    $type = Json::string($event, 'type');
    $runId = mb_substr(Json::string($event, 'run_id'), 0, 100);
    $at = mb_substr(Json::string($event, 'at'), 0, 40);
    $workItem = $event['work_item_id'] ?? NULL;
    $ticket = is_string($workItem) && $workItem !== '' ? $workItem : NULL;
    if ($runId === '') {
      return;
    }
    $intake = str_starts_with($type, 'intake.');
    $this->ensure($projectId, $runId, $intake ? 'intake' : 'run', $ticket, $seat, $at);

    switch ($type) {
      case 'run.started':
        $this->set($projectId, $runId, [
          'status' => 'running',
          'levers' => Json::encode($payload === [] ? new \stdClass() : $payload),
          'started_at' => $at,
        ]);
        if ($ticket !== NULL) {
          if ($seat !== NULL) {
            $this->tickets->holdFor($projectId, $ticket, $seat);
          }
          $this->tickets->moveByRun($projectId, $ticket, 'in_progress', $seat, sprintf('run %s started', $runId));
        }
        break;

      case 'phase.began':
        $this->set($projectId, $runId, ['phase' => mb_substr(Json::string($payload, 'phase'), 0, 64)]);
        break;

      case 'phase.attempted':
        $this->set($projectId, $runId, [
          'phase' => mb_substr(Json::string($payload, 'phase'), 0, 64),
          'attempts' => max(0, Json::int($payload, 'attempt')),
          'failing' => Json::encode(self::failing(Json::record($payload['report'] ?? NULL))),
        ]);
        break;

      case 'phase.returned':
        $this->set($projectId, $runId, ['phase' => mb_substr(Json::string($payload, 'to'), 0, 64)]);
        break;

      case 'question.asked':
        $question = Json::record($payload['question'] ?? NULL);
        $this->ask($projectId, $runId, 'run', Json::string($payload, 'question_id'), self::words($question), self::strings($question['options'] ?? NULL), NULL, $at);
        $this->set($projectId, $runId, ['status' => 'waiting']);
        break;

      case 'question.answered':
        $this->answered($projectId, $runId, Json::string($payload, 'question_id'), Json::string($payload, 'answer'), 'project');
        $this->set($projectId, $runId, ['status' => 'running']);
        break;

      case 'run.completed':
        $outcome = Json::record($payload['outcome'] ?? NULL);
        $this->set($projectId, $runId, [
          'status' => 'completed',
          'ended_at' => $at,
          'outcome' => Json::encode($outcome === [] ? new \stdClass() : $outcome),
        ]);
        if ($ticket !== NULL) {
          $this->tickets->moveByRun($projectId, $ticket, 'review', $seat, sprintf('run %s completed', $runId));
        }
        break;

      case 'run.reset':
        $archived = Json::string($payload, 'archived_run_id');
        $this->db->run(
          "UPDATE runs SET status = 'reset', ended_at = ? WHERE project_id = ? AND run_id = ? AND status IN ('running', 'waiting')",
          [$at, $projectId, $archived !== '' ? $archived : $runId],
        );
        if ($ticket !== NULL) {
          $this->tickets->note($projectId, $ticket, sprintf('run %s was reset before it completed.', $archived !== '' ? $archived : $runId), $seat);
        }
        break;

      case 'follow_up.filed':
        if ($ticket !== NULL) {
          $filed = $payload['id'] ?? NULL;
          $this->tickets->note($projectId, $ticket, sprintf(
            'follow-up filed%s: %s (gate %s, %s).',
            is_string($filed) ? ' as ' . $filed : '',
            Json::string($payload, 'title'),
            Json::string($payload, 'gate'),
            Json::string($payload, 'why'),
          ), $seat);
        }
        break;

      case 'intake.opened':
        $this->set($projectId, $runId, [
          'status' => 'running',
          'phase' => 'intake',
          'levers' => Json::encode($payload === [] ? new \stdClass() : $payload),
          'started_at' => $at,
        ]);
        break;

      case 'intake.asked':
        $this->db->run("UPDATE questions SET status = 'withdrawn' WHERE project_id = ? AND run_id = ? AND kind = 'intake' AND status = 'open'", [
          $projectId,
          $runId,
        ]);
        foreach (is_array($payload['questions'] ?? NULL) ? $payload['questions'] : [] as $asked) {
          $asked = Json::record($asked);
          $recommended = $asked['recommended'] ?? NULL;
          $this->ask($projectId, $runId, 'intake', Json::string($asked, 'id'), Json::string($asked, 'question'), self::strings($asked['options'] ?? NULL), is_int($recommended) ? $recommended : NULL, $at);
        }
        $this->set($projectId, $runId, ['status' => 'waiting']);
        break;

      case 'intake.answered':
        $via = Json::string($payload, 'via', 'terminal');
        $this->answered($projectId, $runId, Json::string($payload, 'question'), Json::string($payload, 'answer'), $via === 'cockpit' ? 'cockpit' : 'project');
        if ((int) $this->db->value("SELECT COUNT(*) FROM questions WHERE project_id = ? AND run_id = ? AND status = 'open'", [
          $projectId,
          $runId,
        ]) === 0) {
          $this->set($projectId, $runId, ['status' => 'running']);
        }
        break;

      case 'intake.approved':
        $this->set($projectId, $runId, [
          'status' => 'completed',
          'ended_at' => $at,
          'outcome' => Json::encode(['rungs' => $payload['rungs'] ?? [], 'via' => $payload['via'] ?? NULL]),
        ]);
        break;

      case 'intake.abandoned':
        $this->set($projectId, $runId, [
          'status' => 'abandoned',
          'ended_at' => $at,
          'outcome' => Json::encode(['reason' => Json::string($payload, 'reason')]),
        ]);
        break;
    }
    $this->db->run('UPDATE runs SET last_event_at = ? WHERE project_id = ? AND run_id = ?', [$at, $projectId, $runId]);
  }

  /**
   * Makes sure a run has its row.
   */
  private function ensure(int $projectId, string $runId, string $kind, ?string $ticket, ?Seat $seat, string $at): void {
    $this->db->run(
      "INSERT IGNORE INTO runs (project_id, run_id, kind, ticket_key, seat_id, status, phase, attempts, failing, levers, outcome, started_at, last_event_at) VALUES (?, ?, ?, ?, ?, 'running', '', 0, '[]', '{}', '{}', ?, ?)",
      [$projectId, $runId, $kind, $ticket, $seat?->id, $at, $at],
    );
    if ($ticket !== NULL) {
      $this->db->run('UPDATE runs SET ticket_key = ? WHERE project_id = ? AND run_id = ? AND ticket_key IS NULL', [
        $ticket,
        $projectId,
        $runId,
      ]);
    }
  }

  /**
   * Sets columns of a run.
   *
   * @param int $projectId
   *   The project.
   * @param string $runId
   *   The run.
   * @param array<string, scalar|null> $values
   *   Column => value.
   */
  private function set(int $projectId, string $runId, array $values): void {
    $assign = implode(', ', array_map(static fn (string $c): string => $c . ' = :' . $c, array_keys($values)));
    $this->db->run('UPDATE runs SET ' . $assign . ' WHERE project_id = :project_id_ AND run_id = :run_id_', $values + [
      'project_id_' => $projectId,
      'run_id_' => $runId,
    ]);
  }

  /**
   * Puts a question on the list, once.
   *
   * @param int $projectId
   *   The project.
   * @param string $runId
   *   The run or intake that asks.
   * @param string $kind
   *   Either `run` or `intake`.
   * @param string $ref
   *   The question's id in its run.
   * @param string $question
   *   Its words.
   * @param list<string> $options
   *   What it offers.
   * @param int|null $recommended
   *   The index of the option the agent recommends.
   * @param string $at
   *   When it was asked.
   */
  private function ask(int $projectId, string $runId, string $kind, string $ref, string $question, array $options, ?int $recommended, string $at): void {
    if ($ref === '') {
      $ref = substr(hash('sha256', $question), 0, 16);
    }
    $this->db->run(
      "INSERT INTO questions (project_id, run_id, kind, question_ref, question, options, recommended, status, asked_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'open', ?)"
      . " ON DUPLICATE KEY UPDATE question = VALUES(question), options = VALUES(options), recommended = VALUES(recommended), status = 'open', answer = NULL, answered_by = NULL, answered_via = NULL, answered_at = NULL, delivered_at = NULL, asked_at = VALUES(asked_at)",
      [$projectId, $runId, $kind, mb_substr($ref, 0, 190), $question, Json::encode($options), $recommended, $at],
    );
  }

  /**
   * Notes the project's own record of an answer.
   *
   * An answer the cockpit gave and the project now reports has arrived, so
   * it is marked delivered. One given in the project is recorded as the
   * project's.
   */
  private function answered(int $projectId, string $runId, string $ref, string $answer, string $via): void {
    $row = $this->db->one(
      'SELECT id, status FROM questions WHERE project_id = ? AND run_id = ? AND (question_ref = ? OR question = ?) ORDER BY id DESC LIMIT 1',
      [$projectId, $runId, mb_substr($ref, 0, 190), $ref],
    );
    if ($row === NULL) {
      return;
    }
    if ($row['status'] === 'answered') {
      $this->db->run('UPDATE questions SET delivered_at = COALESCE(delivered_at, ?) WHERE id = ?', [
        Database::now(),
        (int) $row['id'],
      ]);
      return;
    }
    $now = Database::now();
    $this->db->run(
      "UPDATE questions SET status = 'answered', answer = ?, answered_by = 'the project', answered_via = ?, answered_at = ?, delivered_at = ? WHERE id = ?",
      [$answer, $via, $now, $now, (int) $row['id']],
    );
  }

  /**
   * One question by its id.
   *
   * @return array<string, mixed>
   *   The question.
   */
  private function questionById(int $id): array {
    $row = $this->db->one(
      'SELECT q.*, p.slug AS project, r.ticket_key FROM questions q JOIN projects p ON p.id = q.project_id LEFT JOIN runs r ON r.project_id = q.project_id AND r.run_id = q.run_id WHERE q.id = ?',
      [$id],
    );
    if ($row === NULL) {
      throw CockpitError::notFound(sprintf('no question %d.', $id));
    }
    return self::question($row);
  }

  /**
   * The gates of a phase report that did not pass.
   *
   * @param array<string, mixed> $report
   *   PhaseReport::toArray().
   *
   * @return list<array{gate: string, status: string, summary: string}>
   *   Each failing gate.
   */
  private static function failing(array $report): array {
    $failing = [];
    foreach (is_array($report['gates'] ?? NULL) ? $report['gates'] : [] as $gate) {
      $gate = Json::record($gate);
      $status = Json::string($gate, 'status');
      if (in_array($status, ['passed', 'skipped', ''], TRUE)) {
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
        $report = Json::record($payload['report'] ?? NULL);
        $failing = self::failing($report);
        return sprintf(
          '%s, attempt %d: %s',
          Json::string($payload, 'phase'),
          Json::int($payload, 'attempt'),
          $failing === [] ? 'every gate passed' : 'failing ' . implode(', ', array_column($failing, 'gate')),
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
   * @param array<string, scalar|null> $row
   *   Its row.
   *
   * @return array<string, mixed>
   *   The run.
   */
  private static function shape(array $row): array {
    $levers = Json::object((string) $row['levers']);
    $outcome = Json::object((string) $row['outcome']);
    return [
      'run_id' => (string) $row['run_id'],
      'kind' => (string) $row['kind'],
      'ticket' => $row['ticket_key'] === NULL ? NULL : (string) $row['ticket_key'],
      'seat' => ($row['seat'] ?? NULL) === NULL ? NULL : (string) $row['seat'],
      'status' => (string) $row['status'],
      'phase' => (string) $row['phase'],
      'attempts' => (int) $row['attempts'],
      'failing' => Json::list((string) $row['failing']),
      'levers' => $levers === [] ? new \stdClass() : $levers,
      'outcome' => $outcome === [] ? new \stdClass() : $outcome,
      'started_at' => (string) $row['started_at'],
      'ended_at' => $row['ended_at'] === NULL ? NULL : (string) $row['ended_at'],
      'last_event_at' => (string) $row['last_event_at'],
    ];
  }

  /**
   * A question as the cockpit answers it.
   *
   * @param array<string, scalar|null> $row
   *   Its row.
   *
   * @return array<string, mixed>
   *   The question.
   */
  private static function question(array $row): array {
    return [
      'id' => (int) $row['id'],
      'project' => (string) ($row['project'] ?? ''),
      'run_id' => (string) $row['run_id'],
      'ticket' => ($row['ticket_key'] ?? NULL) === NULL ? NULL : (string) $row['ticket_key'],
      'kind' => (string) $row['kind'],
      'ref' => (string) $row['question_ref'],
      'question' => (string) $row['question'],
      'options' => Json::list((string) $row['options']),
      'recommended' => $row['recommended'] === NULL ? NULL : (int) $row['recommended'],
      'status' => (string) $row['status'],
      'answer' => $row['answer'] === NULL ? NULL : (string) $row['answer'],
      'answered_by' => $row['answered_by'] === NULL ? NULL : (string) $row['answered_by'],
      'asked_at' => (string) $row['asked_at'],
      'delivered' => $row['delivered_at'] !== NULL,
    ];
  }

}
