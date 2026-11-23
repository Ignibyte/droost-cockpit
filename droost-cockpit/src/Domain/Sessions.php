<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\AgentSession;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\SessionCommand;
use Droost\Cockpit\Entity\SessionEntry;
use Droost\Cockpit\Entity\SessionRequest;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Event\SessionRequestAnswered;
use Droost\Cockpit\Event\SessionRequested;
use Droost\Cockpit\Support\Json;
use Droost\Cockpit\Support\Time;

/**
 * Agent sessions a supervisor hosts, and what they wait on a person for.
 *
 * A supervisor opens a session and syncs it every second or two. A question
 * the agent asks its human, and a step that needs approval, are raised here
 * as requests. The answer goes back into the agent's own session as the
 * human's, so by default only a person signed in may give it: a manager's
 * seat may when the cockpit is told so, and an agent's seat never.
 */
final class Sessions {

  /**
   * The permission modes a session may be put in. None skips permissions.
   */
  public const MODES = ['default', 'acceptEdits', 'auto'];

  /**
   * The most lines of events the cockpit keeps for one session.
   */
  public const MAX_EVENTS = 2000;

  public function __construct(
    private readonly Unit $unit,
    private readonly bool $seatsMayAnswer,
  ) {}

  /**
   * Opens a session for a seat.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat whose supervisor hosts it.
   * @param array<string, mixed> $given
   *   What the supervisor says of it: ticket, title, cwd, host, model,
   *   permission_mode.
   *
   * @return array<string, mixed>
   *   The session.
   */
  public function open(Seat $seat, array $given): array {
    if ($seat->project === NULL) {
      throw CockpitError::forbidden('a session is opened from a seat bound to a project.');
    }
    $key = trim(Json::string($given, 'ticket'));
    if ($key !== '') {
      $ticket = $this->unit->em->getRepository(Ticket::class)->findOneBy(['project' => $seat->project, 'key' => $key]);
      if ($ticket === NULL) {
        throw CockpitError::notFound(sprintf('no ticket %s.', $key));
      }
      if ($ticket->assignee?->id !== $seat->id) {
        throw CockpitError::forbidden(sprintf('%s is not held by this seat: a session works a ticket its seat holds.', $key));
      }
    }
    $mode = Json::string($given, 'permission_mode', 'auto');
    if (!in_array($mode, self::MODES, TRUE)) {
      throw CockpitError::invalid(sprintf('a session runs in %s, not "%s": none of them skips permissions.', implode(', ', self::MODES), $mode));
    }
    $title = trim(Json::string($given, 'title'));
    $session = new AgentSession(
      $seat->project,
      $seat,
      $key === '' ? NULL : $key,
      mb_substr($title !== '' ? $title : ($key !== '' ? $key : 'A session'), 0, 255),
      mb_substr(Json::string($given, 'cwd'), 0, 500),
      mb_substr(Json::string($given, 'host'), 0, 190),
    );
    $session->model = mb_substr(Json::string($given, 'model'), 0, 100);
    $session->permissionMode = $mode;
    $this->unit->atomic(fn () => $this->unit->em->persist($session));
    return $this->shape($session);
  }

  /**
   * Takes what a supervisor says of its session, and answers what waits.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat that syncs.
   * @param int $id
   *   The session.
   * @param array<string, mixed> $given
   *   The sync's body, every part optional (docs/supervisor-api.md).
   *
   * @return array{session: array<string, mixed>, commands: list<array<string, mixed>>, answers: list<array<string, mixed>>}
   *   The session, the commands not yet taken and the answers not yet taken.
   */
  public function sync(Seat $seat, int $id, array $given): array {
    $session = $this->own($seat, $id);
    $ended = !$session->isOpen();
    if ($ended && $session->status === 'stopped' && ($given['status'] ?? 'stopped') !== 'stopped') {
      throw CockpitError::conflict('this session was stopped.');
    }
    return $this->unit->atomic(function () use ($session, $given): array {
      $now = Time::now();
      $session->heartbeatAt = $now;
      $status = $given['status'] ?? NULL;
      if (is_string($status) && in_array($status, array_merge(AgentSession::OPEN, AgentSession::ENDED), TRUE)) {
        $session->status = $status;
        if (!$session->isOpen()) {
          $session->endedAt ??= $now;
        }
      }
      foreach ([
        'session_id' => 'agentSessionId',
        'model' => 'model',
        'last_text' => 'lastText',
        'break_glass' => 'breakGlass',
      ] as $key => $property) {
        if (is_string($given[$key] ?? NULL)) {
          $session->{$property} = mb_substr($given[$key], 0, $property === 'lastText' ? 4000 : ($property === 'breakGlass' ? 500 : 100));
        }
      }
      if (is_string($given['permission_mode'] ?? NULL) && in_array($given['permission_mode'], self::MODES, TRUE)) {
        $session->permissionMode = $given['permission_mode'];
      }
      foreach (['cost_usd' => 'costUsd', 'narrator_cost_usd' => 'narratorCostUsd'] as $key => $property) {
        if (is_int($given[$key] ?? NULL) || is_float($given[$key] ?? NULL)) {
          $session->{$property} = max(0.0, (float) $given[$key]);
        }
      }
      if (is_int($given['turns'] ?? NULL)) {
        $session->turns = max(0, $given['turns']);
      }
      $report = Json::record($given['report'] ?? NULL);
      if ($report !== []) {
        $session->headline = mb_substr(Json::string($report, 'headline'), 0, 500);
        $session->report = mb_strcut(Json::string($report, 'markdown'), 0, 1048576);
      }
      $this->record($session, SessionEntry::EVENT, SessionEntry::EVENT_KINDS, $given['events'] ?? NULL, 'type', 'summary', 500);
      $this->record($session, SessionEntry::JOURNAL, SessionEntry::JOURNAL_KINDS, $given['journal'] ?? NULL, 'kind', 'plain', 2000);

      foreach (self::ids($given['ack_commands'] ?? NULL) as $taken) {
        $command = $this->unit->em->find(SessionCommand::class, $taken);
        if ($command !== NULL && $command->session->id === $session->id) {
          $command->takenAt ??= $now;
        }
      }
      foreach (self::ids($given['ack_answers'] ?? NULL) as $taken) {
        $request = $this->unit->em->find(SessionRequest::class, $taken);
        if ($request !== NULL && $request->session->id === $session->id && $request->status === 'answered') {
          $request->takenAt ??= $now;
        }
      }
      // A session that is no longer waiting has nothing open: what it asked
      // went with the turn that asked it.
      if (!in_array($session->status, ['waiting', 'starting', 'running'], TRUE)) {
        $this->withdraw($session);
      }
      $this->unit->em->flush();

      $commands = [];
      foreach ($this->unit->em->getRepository(SessionCommand::class)->findBy(['session' => $session, 'takenAt' => NULL], ['id' => 'ASC']) as $command) {
        $commands[] = ['id' => $command->id, 'type' => $command->type] + $command->payload;
      }
      $answers = [];
      $waiting = $this->unit->em->getRepository(SessionRequest::class)->findBy([
        'session' => $session,
        'status' => 'answered',
        'takenAt' => NULL,
      ], ['id' => 'ASC']);
      foreach ($waiting as $request) {
        $answers[] = ['request' => $request->id, 'kind' => $request->kind]
          + ($request->kind === SessionRequest::QUESTION ? ['answers' => $request->answers] : [
            'decision' => $request->decision,
            'message' => $request->message,
          ])
          + ['by' => $request->answeredBy, 'by_person' => $request->answeredByPerson];
      }
      return ['session' => $this->shape($session), 'commands' => $commands, 'answers' => $answers];
    });
  }

  /**
   * Raises a request: a question, or a step that needs approval.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat that asks.
   * @param int $id
   *   The session.
   * @param array<string, mixed> $given
   *   The request (docs/supervisor-api.md).
   *
   * @return array<string, mixed>
   *   The request.
   */
  public function request(Seat $seat, int $id, array $given): array {
    $session = $this->own($seat, $id);
    if (!$session->isOpen()) {
      throw CockpitError::conflict(sprintf('this session is %s.', $session->status));
    }
    $kind = Json::string($given, 'kind');
    if (!in_array($kind, [SessionRequest::QUESTION, SessionRequest::APPROVAL], TRUE)) {
      throw CockpitError::invalid('a request is a question or an approval.');
    }
    $request = new SessionRequest($session, $kind);
    if ($kind === SessionRequest::QUESTION) {
      $request->questions = self::questions($given['questions'] ?? NULL);
      if ($request->questions === []) {
        throw CockpitError::invalid('a question needs its questions: [{"question": "…", "options": [{"label": "…"}]}].');
      }
    }
    else {
      $request->tool = mb_substr(Json::string($given, 'tool'), 0, 100);
      $request->title = mb_substr(Json::string($given, 'title'), 0, 255);
      $request->reason = mb_substr(Json::string($given, 'reason'), 0, 2000);
      $request->summary = mb_substr(Json::string($given, 'summary'), 0, 500);
      if ($request->tool === '') {
        throw CockpitError::invalid('an approval names its tool.');
      }
    }
    $session->status = 'waiting';
    $session->heartbeatAt = Time::now();
    $this->unit->atomic(function () use ($request): void {
      $this->unit->em->persist($request);
      $this->unit->raise(new SessionRequested($request));
    });
    return $this->requestShape($request);
  }

  /**
   * Answers a request, as the human.
   *
   * @param int $id
   *   The request.
   * @param array<string, mixed> $answer
   *   For a question, `answers`: one string for each of its questions. For
   *   an approval, `decision` (allow or deny) and an optional `message`.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who answers.
   *
   * @return array<string, mixed>
   *   The request as it now stands.
   */
  public function answer(int $id, array $answer, ActorInterface $by): array {
    $request = $this->requestEntity($id);
    $this->mayAnswer($by, $request->session);
    if ($request->status !== 'open') {
      throw CockpitError::conflict(sprintf('that request is %s.', $request->status));
    }
    if ($request->kind === SessionRequest::QUESTION) {
      $answers = [];
      foreach (is_array($answer['answers'] ?? NULL) ? $answer['answers'] : [] as $one) {
        $answers[] = is_string($one) ? trim($one) : '';
      }
      if (count($answers) !== count($request->questions) || in_array('', $answers, TRUE)) {
        throw CockpitError::invalid(sprintf('it asks %d question(s): give an answer to each.', count($request->questions)));
      }
      $request->answers = $answers;
    }
    else {
      $decision = Json::string($answer, 'decision');
      if (!in_array($decision, ['allow', 'deny'], TRUE)) {
        throw CockpitError::invalid('an approval is answered allow or deny.');
      }
      $request->decision = $decision;
      $request->message = mb_substr(trim(Json::string($answer, 'message')), 0, 2000);
    }
    $request->status = 'answered';
    $request->answeredBy = mb_substr($by->actorName(), 0, 190);
    $request->answeredByPerson = $by->isPerson();
    $request->answeredAt = Time::now();
    $request->session->interventions++;
    $said = $request->kind === SessionRequest::QUESTION
      ? 'answered: ' . implode(' / ', $request->answers)
      : ($request->decision === 'allow' ? 'approved ' : 'denied ') . ($request->title !== '' ? $request->title : $request->tool);
    $this->unit->atomic(function () use ($request, $by, $said): void {
      $this->note($request->session, $by, $said);
      $this->unit->raise(new SessionRequestAnswered($request, $by));
    });
    return $this->requestShape($request);
  }

  /**
   * Asks something of a session: a message, a pause, a stop and the rest.
   *
   * @param int $id
   *   The session.
   * @param string $type
   *   One of SessionCommand::TYPES.
   * @param array<string, string> $payload
   *   What goes with it: text, reason, mode or model.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who asks. A manager's.
   *
   * @return array<string, mixed>
   *   The session.
   */
  public function command(int $id, string $type, array $payload, ActorInterface $by): array {
    $session = $this->entity($id);
    if (!$by->isManager() || !$by->mayUse($session->project->id)) {
      throw CockpitError::forbidden('steering a session is a manager\'s.');
    }
    if (!in_array($type, SessionCommand::TYPES, TRUE)) {
      throw CockpitError::invalid(sprintf('a session takes %s, not "%s".', implode(', ', SessionCommand::TYPES), $type));
    }
    if (!$session->isOpen()) {
      throw CockpitError::conflict(sprintf('this session is %s.', $session->status));
    }
    if ($type === 'resume' && $session->status !== 'paused') {
      throw CockpitError::conflict('only a paused session is resumed.');
    }
    if ($type !== 'resume' && $type !== 'stop' && $session->status === 'paused') {
      throw CockpitError::conflict('this session is paused: a person has it. Resume it first.');
    }
    $kept = [];
    if ($type === 'message') {
      $kept['text'] = trim($payload['text'] ?? '');
      if ($kept['text'] === '') {
        throw CockpitError::invalid('a message needs its words.');
      }
    }
    elseif ($type === 'mode') {
      $kept['mode'] = $payload['mode'] ?? '';
      if (!in_array($kept['mode'], self::MODES, TRUE)) {
        throw CockpitError::invalid(sprintf('a session runs in %s: none of them skips permissions.', implode(', ', self::MODES)));
      }
    }
    elseif ($type === 'model') {
      $kept['model'] = trim($payload['model'] ?? '');
      if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\[\]-]{0,99}$/', $kept['model']) !== 1) {
        throw CockpitError::invalid('a model is named by its id, e.g. claude-opus-5-5.');
      }
    }
    elseif ($type === 'pause') {
      $kept['reason'] = mb_substr(trim($payload['reason'] ?? ''), 0, 500);
    }
    elseif ($type === 'resume') {
      $kept['text'] = mb_substr(trim($payload['text'] ?? ''), 0, 4000);
    }
    $session->interventions++;
    if ($type === 'stop') {
      // The supervisor may be gone. The session is stopped here and now, and
      // a supervisor that syncs again is told so.
      $session->status = 'stopped';
      $session->endedAt = Time::now();
      $this->withdraw($session);
    }
    $this->unit->atomic(function () use ($session, $type, $kept, $by): void {
      $this->unit->em->persist(new SessionCommand($session, $type, $kept, mb_substr($by->actorName(), 0, 190)));
      $words = [
        'message' => 'sent a message: ' . ($kept['text'] ?? ''),
        'pause' => 'paused it, to work in it by hand',
        'resume' => 'handed it back',
        'stop' => 'stopped it',
      ];
      $this->note($session, $by, $words[$type] ?? sprintf('set its %s to %s', $type, $kept[$type] ?? ''));
    });
    return $this->shape($session);
  }

  /**
   * Sessions, the latest first.
   *
   * @param int|null $projectId
   *   One project, or NULL for every project.
   * @param bool $openOnly
   *   Only the ones that have not ended.
   * @param \Droost\Cockpit\Entity\Seat|null $seat
   *   Only one seat's.
   * @param string|null $ticket
   *   Only one ticket's.
   * @param int $limit
   *   At most this many.
   *
   * @return list<\Droost\Cockpit\Entity\AgentSession>
   *   The sessions.
   */
  public function entities(?int $projectId, bool $openOnly = FALSE, ?Seat $seat = NULL, ?string $ticket = NULL, int $limit = 100): array {
    $query = $this->unit->em->createQueryBuilder()
      ->select('s')
      ->from(AgentSession::class, 's')
      ->orderBy('s.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projectId !== NULL) {
      $query->andWhere('s.project = :project')->setParameter('project', $projectId);
    }
    if ($openOnly) {
      $query->andWhere('s.status IN (:open)')->setParameter('open', AgentSession::OPEN);
    }
    if ($seat !== NULL) {
      $query->andWhere('s.seat = :seat')->setParameter('seat', $seat);
    }
    if ($ticket !== NULL) {
      $query->andWhere('s.ticketKey = :ticket')->setParameter('ticket', $ticket);
    }
    return $query->getQuery()->getResult();
  }

  /**
   * The requests waiting on a person, the oldest first.
   *
   * @param int|null $projectId
   *   One project, or NULL for every project.
   *
   * @return list<\Droost\Cockpit\Entity\SessionRequest>
   *   The requests.
   */
  public function waiting(?int $projectId = NULL): array {
    $query = $this->unit->em->createQueryBuilder()
      ->select('r', 's')
      ->from(SessionRequest::class, 'r')
      ->join('r.session', 's')
      ->where("r.status = 'open'")
      ->orderBy('r.id', 'ASC');
    if ($projectId !== NULL) {
      $query->andWhere('s.project = :project')->setParameter('project', $projectId);
    }
    return $query->getQuery()->getResult();
  }

  /**
   * A session's requests, the latest first.
   *
   * @return list<\Droost\Cockpit\Entity\SessionRequest>
   *   The requests.
   */
  public function requests(AgentSession $session, int $limit = 100): array {
    return $this->unit->em->getRepository(SessionRequest::class)->findBy(['session' => $session], ['id' => 'DESC'], $limit);
  }

  /**
   * A session's journal or its events, oldest first: the latest so many.
   *
   * @return list<\Droost\Cockpit\Entity\SessionEntry>
   *   The entries.
   */
  public function entries(AgentSession $session, string $stream, int $limit = 200): array {
    $entries = $this->unit->em->getRepository(SessionEntry::class)->findBy(['session' => $session, 'stream' => $stream], ['id' => 'DESC'], max(1, min(2000, $limit)));
    return array_reverse($entries);
  }

  /**
   * A session's entity, or the cockpit's "no session".
   */
  public function entity(int $id): AgentSession {
    $session = $this->unit->em->find(AgentSession::class, $id);
    if ($session === NULL) {
      throw CockpitError::notFound(sprintf('no session %d.', $id));
    }
    return $session;
  }

  /**
   * A request's entity, or the cockpit's "no request".
   */
  public function requestEntity(int $id): SessionRequest {
    $request = $this->unit->em->find(SessionRequest::class, $id);
    if ($request === NULL) {
      throw CockpitError::notFound(sprintf('no request %d.', $id));
    }
    return $request;
  }

  /**
   * Whether an actor may answer a session's requests.
   */
  public function mayAnswer(ActorInterface $by, AgentSession $session): void {
    if (!$by->isManager() || !$by->mayUse($session->project->id)) {
      throw CockpitError::forbidden('an answer is a person\'s: an agent\'s seat does not answer a request.');
    }
    if (!$by->isPerson() && !$this->seatsMayAnswer) {
      throw CockpitError::forbidden('here only a person signed in answers a session\'s request, since the answer goes into the agent\'s session as the human\'s. Show the person the request and point them to the cockpit\'s Questions page.');
    }
  }

  /**
   * A session as the cockpit answers it.
   *
   * @return array<string, mixed>
   *   The session.
   */
  public function shape(AgentSession $session): array {
    return [
      'id' => $session->id,
      'project' => $session->project->slug,
      'seat' => $session->seat->name,
      'ticket' => $session->ticketKey,
      'title' => $session->title,
      'status' => $session->status,
      'session_id' => $session->agentSessionId === '' ? NULL : $session->agentSessionId,
      'cwd' => $session->cwd,
      'host' => $session->host,
      'model' => $session->model,
      'permission_mode' => $session->permissionMode,
      'last_text' => $session->lastText,
      'headline' => $session->headline,
      'cost_usd' => $session->costUsd,
      'turns' => $session->turns,
      'interventions' => $session->interventions,
      'started_at' => Time::text($session->startedAt),
      'heartbeat_at' => Time::text($session->heartbeatAt),
      'ended_at' => Time::text($session->endedAt),
    ];
  }

  /**
   * A request as the cockpit answers it.
   *
   * @return array<string, mixed>
   *   The request.
   */
  public function requestShape(SessionRequest $request): array {
    return [
      'id' => $request->id,
      'session' => $request->session->id,
      'project' => $request->session->project->slug,
      'ticket' => $request->session->ticketKey,
      'seat' => $request->session->seat->name,
      'kind' => $request->kind,
      'status' => $request->status,
      'asked_at' => Time::text($request->askedAt),
    ] + ($request->kind === SessionRequest::QUESTION
      ? ['questions' => $request->questions, 'answers' => $request->answers]
      : [
        'tool' => $request->tool,
        'title' => $request->title,
        'reason' => $request->reason,
        'summary' => $request->summary,
        'decision' => $request->decision === '' ? NULL : $request->decision,
        'message' => $request->message,
      ])
      + [
        'answered_by' => $request->answeredBy === '' ? NULL : $request->answeredBy,
        'by_person' => $request->answeredByPerson,
      ];
  }

  /**
   * A seat's own session, or the cockpit's "no session".
   */
  private function own(Seat $seat, int $id): AgentSession {
    $session = $this->unit->em->find(AgentSession::class, $id);
    if ($session === NULL || $session->seat->id !== $seat->id) {
      throw CockpitError::notFound(sprintf('no session %d.', $id));
    }
    return $session;
  }

  /**
   * Withdraws what a session still has open.
   */
  private function withdraw(AgentSession $session): void {
    foreach ($this->unit->em->getRepository(SessionRequest::class)->findBy(['session' => $session, 'status' => 'open']) as $open) {
      $open->status = 'withdrawn';
    }
  }

  /**
   * Writes what a person did to a session's events.
   */
  private function note(AgentSession $session, ActorInterface $by, string $what): void {
    $who = $by->actorName() . ($by->isPerson() ? '' : ' (a seat)');
    $this->unit->em->persist(new SessionEntry($session, SessionEntry::EVENT, 'person', mb_substr($who . ' ' . $what, 0, 500), gmdate('Y-m-d\TH:i:s\Z')));
  }

  /**
   * Keeps the lines a sync brought, and no more than the cockpit keeps.
   *
   * @param \Droost\Cockpit\Entity\AgentSession $session
   *   The session.
   * @param string $stream
   *   Either journal or event.
   * @param list<string> $kinds
   *   The kinds the stream has.
   * @param mixed $lines
   *   What the sync brought.
   * @param string $kindKey
   *   Where a line says its kind.
   * @param string $bodyKey
   *   Where a line has its words.
   * @param int $most
   *   The most characters of a line's words.
   */
  private function record(AgentSession $session, string $stream, array $kinds, mixed $lines, string $kindKey, string $bodyKey, int $most): void {
    $count = 0;
    foreach (is_array($lines) ? $lines : [] as $line) {
      $line = Json::record($line);
      $kind = Json::string($line, $kindKey);
      $body = trim(Json::string($line, $bodyKey));
      if (!in_array($kind, $kinds, TRUE) || $kind === 'person' || $body === '' || ++$count > 200) {
        continue;
      }
      $this->unit->em->persist(new SessionEntry($session, $stream, $kind, mb_substr($body, 0, $most), mb_substr(Json::string($line, 'at'), 0, 40)));
    }
    if ($count > 0 && $stream === SessionEntry::EVENT) {
      $this->unit->em->flush();
      $keep = $this->unit->em->getConnection()->fetchOne(
        'SELECT id FROM session_entries WHERE session_id = ? AND stream = ? ORDER BY id DESC LIMIT 1 OFFSET ' . self::MAX_EVENTS,
        [$session->id, $stream],
      );
      if (is_numeric($keep)) {
        $this->unit->em->getConnection()->executeStatement('DELETE FROM session_entries WHERE session_id = ? AND stream = ? AND id <= ?', [
          $session->id,
          $stream,
          (int) $keep,
        ]);
      }
    }
  }

  /**
   * The whole numbers of a list.
   *
   * @return list<int>
   *   The numbers.
   */
  private static function ids(mixed $value): array {
    return array_values(array_filter(is_array($value) ? $value : [], is_int(...)));
  }

  /**
   * A question's questions, as the agent asked them and no more.
   *
   * @return list<array<string, mixed>>
   *   Each: question, header, options (label, description), multiSelect.
   */
  private static function questions(mixed $given): array {
    $questions = [];
    foreach (is_array($given) ? array_slice($given, 0, 8) : [] as $one) {
      $one = Json::record($one);
      $words = Json::string($one, 'question');
      if (trim($words) === '') {
        continue;
      }
      $options = [];
      foreach (is_array($one['options'] ?? NULL) ? array_slice($one['options'], 0, 12) : [] as $option) {
        $option = is_string($option) ? ['label' => $option] : Json::record($option);
        if (Json::string($option, 'label') !== '') {
          $options[] = [
            'label' => mb_substr(Json::string($option, 'label'), 0, 500),
            'description' => mb_substr(Json::string($option, 'description'), 0, 2000),
          ];
        }
      }
      $questions[] = [
        'question' => mb_substr($words, 0, 8000),
        'header' => mb_substr(Json::string($one, 'header'), 0, 100),
        'options' => $options,
        'multiSelect' => ($one['multiSelect'] ?? FALSE) === TRUE,
      ];
    }
    return $questions;
  }

}
