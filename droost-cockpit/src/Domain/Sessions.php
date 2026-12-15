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
use Droost\Cockpit\Event\SessionChanged;
use Droost\Cockpit\Event\SessionRequestAnswered;
use Droost\Cockpit\Event\SessionRequested;
use Droost\Cockpit\Event\SessionStuck;
use Droost\Cockpit\Support\Json;
use Droost\Cockpit\Support\Time;

/**
 * Agent sessions a supervisor hosts, and what they wait on a person for.
 *
 * A supervisor opens a session and syncs it every second or two. A question
 * the agent asks its human, and a step that needs approval, are raised here
 * as requests. The answer goes back into the agent's own session as the
 * human's, so a manager gives it: a person signed in, or the person through
 * their desktop app. An agent's seat never does. A question a person put
 * the answer to on record is answered from the record, and the session's
 * events say so. A question near to one on record is offered that answer,
 * and waits for a person as any other.
 *
 * The cockpit also watches each open session, and notices one that is
 * stuck: its supervisor went silent, the agent has done nothing for a long
 * while, or it does one step over and over.
 */
final class Sessions {

  /**
   * The permission modes a session may be put in. None skips permissions.
   */
  public const MODES = ['default', 'acceptEdits', 'auto'];

  /**
   * The modes a Codex session may be put in: acceptEdits has no match.
   */
  public const CODEX_MODES = ['auto', 'default'];

  /**
   * Why a Codex session is not put in acceptEdits.
   */
  public const NO_ACCEPT_EDITS = 'a Codex session runs in auto or default: acceptEdits has no match in Codex, whose sandbox already lets it change files in its folder without asking.';

  /**
   * The most lines of events the cockpit keeps for one session.
   */
  public const MAX_EVENTS = 2000;

  /**
   * A supervisor that has not synced for this many seconds went silent.
   */
  public const SILENT = 120;

  /**
   * One command run this many times in a row, with nothing between, repeats.
   */
  public const REPEATS = 5;

  /**
   * The same failure this many times in a row repeats.
   */
  public const FAILURES = 3;

  /**
   * Constructs the service.
   *
   * @param \Droost\Cockpit\Domain\Unit $unit
   *   The unit of work.
   * @param \Droost\Cockpit\Domain\Answers $answers
   *   The answers on record.
   * @param bool $personOnlyAnswers
   *   Whether only a person signed in answers a request, and a manager's
   *   seat (a desktop app) does not.
   * @param int $quietMinutes
   *   How long an agent may be in a turn without a step before the cockpit
   *   calls it quiet.
   */
  public function __construct(
    private readonly Unit $unit,
    private readonly Answers $answers,
    private readonly bool $personOnlyAnswers,
    private readonly int $quietMinutes,
  ) {}

  /**
   * Opens a session for a seat.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat whose supervisor hosts it.
   * @param array<string, mixed> $given
   *   What the supervisor says of it: ticket, title, cwd, host, model,
   *   permission_mode.
   * @param float|null $budgetUsd
   *   What the session may cost, when the queue that gave the ticket says.
   *
   * @return array<string, mixed>
   *   The session.
   */
  public function open(Seat $seat, array $given, ?float $budgetUsd = NULL): array {
    if ($seat->project === NULL) {
      throw CockpitError::forbidden('a session is opened from a seat bound to a project.');
    }
    $key = trim(Json::string($given, 'ticket'));
    if ($key !== '') {
      $ticket = $this->unit->em->getRepository(Ticket::class)->findOneBy([
        'project' => $seat->project,
        'key' => $key,
        'removedAt' => NULL,
      ]);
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
    if ($seat->agent === Seat::CODEX && !in_array($mode, self::CODEX_MODES, TRUE)) {
      throw CockpitError::invalid(self::NO_ACCEPT_EDITS);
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
    // A session keeps the agent its seat named when it was opened. A Codex
    // session's cost is not known in dollars, so no limit on it holds.
    $session->agent = $seat->agent;
    $session->budgetUsd = $session->agent === Seat::CODEX ? NULL : $budgetUsd;
    $this->unit->atomic(function () use ($session): void {
      $this->unit->em->persist($session);
      $this->unit->raise(new SessionChanged($session, SessionChanged::OPENED));
    });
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
    $was = [$session->status, $session->stuck];
    return $this->unit->atomic(function () use ($session, $given, $was): array {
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
      // Where it works: a supervisor that gives a ticket a worktree of its
      // own says so here, since the queue opened the session before it knew
      // the ticket.
      if (is_string($given['cwd'] ?? NULL) && trim($given['cwd']) !== '') {
        $session->cwd = mb_substr($given['cwd'], 0, 500);
      }
      if (is_string($given['permission_mode'] ?? NULL) && in_array($given['permission_mode'], self::modes($session), TRUE)) {
        $session->permissionMode = $given['permission_mode'];
      }
      // Codex reports tokens, not dollars: a Codex session's cost is not
      // known, and nothing a supervisor says counts it.
      $costs = ['narrator_cost_usd' => 'narratorCostUsd'];
      if ($session->agent !== Seat::CODEX) {
        $costs['cost_usd'] = 'costUsd';
      }
      foreach ($costs as $key => $property) {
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
      $steps = $this->record($session, SessionEntry::EVENT, SessionEntry::EVENT_KINDS, $given['events'] ?? NULL, 'type', 'summary', 500);
      $lines = $this->record($session, SessionEntry::JOURNAL, SessionEntry::JOURNAL_KINDS, $given['journal'] ?? NULL, 'kind', 'plain', 2000);
      if ($steps > 0) {
        $session->activityAt = $now;
      }
      $this->watch($session);
      if ($steps + $lines > 0) {
        $this->unit->raise(new SessionChanged($session, SessionChanged::LINES));
      }
      if ($was !== [$session->status, $session->stuck]) {
        $this->unit->raise(new SessionChanged($session, $session->isOpen() ? SessionChanged::STATE : SessionChanged::ENDED));
      }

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
        $commands[] = ['id' => $command->id, 'type' => $command->type, 'by' => $command->askedBy] + $command->payload;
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
          + [
            'by' => $request->answeredBy,
            'by_person' => $request->answeredByPerson,
            'from_record' => $request->fromRecord !== [],
          ];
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
    $session->heartbeatAt = Time::now();
    $recorded = $kind === SessionRequest::QUESTION ? $this->onRecord($session, $request->questions) : [];
    if ($recorded !== []) {
      // Every question it asks has an answer a person put on record: the
      // session does not wait, and its events say where the answer is from.
      $request->status = 'answered';
      $request->answeredBy = 'the record';
      $request->answeredAt = Time::now();
      $said = [];
      foreach ($recorded as $i => $one) {
        $request->answers[] = $one->answer;
        $request->fromRecord[] = $one->id;
        $one->uses++;
        $one->lastUsedAt = $request->answeredAt;
        $said[] = sprintf('"%s": "%s" (%s said so)', mb_substr(Json::string($request->questions[$i], 'question'), 0, 120), mb_substr($one->answer, 0, 120), $one->recordedBy);
      }
      $this->unit->atomic(function () use ($request, $said): void {
        $this->unit->em->persist($request);
        $this->say($request->session, 'Answered from the record. ' . implode('; ', $said));
        $this->unit->raise(new SessionRequestAnswered($request, new TheRecord()));
      });
      return $this->requestShape($request);
    }
    $session->status = 'waiting';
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
   *   For a question, `answers`: one string for each of its questions; and
   *   `remember` (true) to put each answer on record, so the same question
   *   is answered from the record from then on. For an approval, `decision`
   *   (allow or deny) and an optional `message`.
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
    $gaveOffered = FALSE;
    if ($request->kind === SessionRequest::QUESTION) {
      $answers = [];
      foreach (is_array($answer['answers'] ?? NULL) ? $answer['answers'] : [] as $one) {
        $answers[] = is_string($one) ? trim($one) : '';
      }
      if (count($answers) !== count($request->questions) || in_array('', $answers, TRUE)) {
        throw CockpitError::invalid(sprintf('it asks %d question(s): give an answer to each.', count($request->questions)));
      }
      // Worked out before anything goes on record, or the answer just kept
      // would be found as the offer.
      $offers = $this->answers->offers($request->session->project, $request->questions);
      if (($answer['remember'] ?? FALSE) === TRUE) {
        // Each is looked at before any is kept: all go on record, or none.
        foreach ($request->questions as $i => $asked) {
          if (($asked['multiSelect'] ?? FALSE) === TRUE) {
            throw CockpitError::invalid('a question that takes several answers is not put on record: answer it without remembering.');
          }
          $this->answers->check($request->session->project, Json::string($asked, 'question'), $answers[$i], $by);
        }
        foreach ($request->questions as $i => $asked) {
          $this->answers->save($request->session->project, Json::string($asked, 'question'), $answers[$i], $by);
        }
      }
      $request->answers = $answers;
      // Taken or not is read from the answer given, whichever way it came.
      foreach ($offers as $i => $offer) {
        if ($offer === NULL) {
          continue;
        }
        if (Answers::even($answers[$i]) === Answers::even($offer->recorded->answer)) {
          $offer->recorded->offerTaken++;
          $request->offerTaken[$i] = $offer->recorded->id;
          $gaveOffered = TRUE;
        }
        else {
          $offer->recorded->offerTurnedDown++;
        }
      }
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
      ? 'answered: ' . implode(' / ', $request->answers) . ($gaveOffered ? ' (the answer on record it was offered)' : '')
      : ($request->decision === 'allow' ? 'approved ' : 'denied ') . ($request->title !== '' ? $request->title : $request->tool);
    $this->unit->atomic(function () use ($request, $by, $said): void {
      $this->note($request->session, $by, $said);
      $this->unit->raise(new SessionRequestAnswered($request, $by));
    });
    return $this->requestShape($request);
  }

  /**
   * Answers a request with the answers on record it is offered, as the human.
   *
   * Each of its questions has to have an offer as they stand now. The answer
   * is the person's own, given in one step; it is not from the record.
   *
   * @param int $id
   *   The request.
   * @param bool $remember
   *   Whether to put the answers on record for the asked words as well.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who answers.
   *
   * @return array<string, mixed>
   *   The request as it now stands.
   */
  public function giveOffered(int $id, bool $remember, ActorInterface $by): array {
    $request = $this->requestEntity($id);
    $this->mayAnswer($by, $request->session);
    if ($request->status !== 'open') {
      throw CockpitError::conflict(sprintf('that request is %s.', $request->status));
    }
    $answers = [];
    foreach ($this->offers($request) as $offer) {
      if ($offer === NULL) {
        throw CockpitError::conflict('an answer on record is not offered for each of its questions now: answer it in your own words.');
      }
      $answers[] = $offer->recorded->answer;
    }
    if ($answers === []) {
      throw CockpitError::conflict('no answer on record is offered for it: answer it in your own words.');
    }
    return $this->answer($id, ['answers' => $answers, 'remember' => $remember], $by);
  }

  /**
   * The answers on record offered for each question of a waiting request.
   *
   * Worked out as it is looked at, so one retired since is not offered and
   * one put on record since is.
   *
   * @return list<\Droost\Cockpit\Domain\Offer|null>
   *   One for each question, in their order, NULL where none is offered;
   *   empty for an approval and for a request that is not open.
   */
  public function offers(SessionRequest $request): array {
    if ($request->kind !== SessionRequest::QUESTION || $request->status !== 'open') {
      return [];
    }
    return $this->answers->offers($request->session->project, $request->questions);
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
      if (!in_array($kept['mode'], self::modes($session), TRUE)) {
        throw CockpitError::invalid(self::NO_ACCEPT_EDITS);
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
    if ($session->stuck !== '') {
      // A person has looked: what the cockpit noticed is theirs now, and it
      // looks for a repeat only in what the agent does from here on.
      $session->stuck = '';
      $session->stuckDetail = '';
      $session->stuckAt = NULL;
      $session->watchFrom = $this->lastEntry($session);
    }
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
      $this->unit->raise(new SessionChanged($session, SessionChanged::LINES));
      if ($type === 'stop') {
        $this->unit->raise(new SessionChanged($session, SessionChanged::ENDED));
      }
    });
    return $this->shape($session);
  }

  /**
   * Sessions, the latest first.
   *
   * @param int|list<int>|null $projectId
   *   One project, or some (none finds nothing), or NULL for every project.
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
  public function entities(int|array|null $projectId, bool $openOnly = FALSE, ?Seat $seat = NULL, ?string $ticket = NULL, int $limit = 100): array {
    if ($projectId === []) {
      return [];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('s')
      ->from(AgentSession::class, 's')
      ->join('s.project', 'p')
      ->where('p.removedAt IS NULL')
      ->orderBy('s.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projectId !== NULL) {
      $query->andWhere('s.project IN (:projects)')->setParameter('projects', (array) $projectId);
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
   * @param int|list<int>|null $projectId
   *   One project, or some (none finds nothing), or NULL for every project.
   *
   * @return list<\Droost\Cockpit\Entity\SessionRequest>
   *   The requests.
   */
  public function waiting(int|array|null $projectId = NULL): array {
    if ($projectId === []) {
      return [];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('r', 's')
      ->from(SessionRequest::class, 'r')
      ->join('r.session', 's')
      ->join('s.project', 'p')
      ->where("r.status = 'open'")
      ->andWhere('p.removedAt IS NULL')
      ->orderBy('r.id', 'ASC');
    if ($projectId !== NULL) {
      $query->andWhere('s.project IN (:projects)')->setParameter('projects', (array) $projectId);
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
   *
   * A session of a removed project is not found.
   */
  public function entity(int $id): AgentSession {
    $session = $this->unit->em->find(AgentSession::class, $id);
    if ($session === NULL || $session->project->removedAt !== NULL) {
      throw CockpitError::notFound(sprintf('no session %d.', $id));
    }
    return $session;
  }

  /**
   * A request's entity, or the cockpit's "no request".
   *
   * A request of a removed project's session is not found.
   */
  public function requestEntity(int $id): SessionRequest {
    $request = $this->unit->em->find(SessionRequest::class, $id);
    if ($request === NULL || $request->session->project->removedAt !== NULL) {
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
    if (!$by->isPerson() && $this->personOnlyAnswers) {
      throw CockpitError::forbidden('here only a person signed in answers a session\'s request, since the answer goes into the agent\'s session as the human\'s. Show the person the request and point them to the cockpit\'s Questions page.');
    }
  }

  /**
   * Whether a request's answer can be put on record.
   *
   * A question can, unless it takes several answers or is one the workflow
   * asks. A step that needs approval never can.
   */
  public function recordable(SessionRequest $request): bool {
    if ($request->kind !== SessionRequest::QUESTION) {
      return FALSE;
    }
    foreach ($request->questions as $asked) {
      if (($asked['multiSelect'] ?? FALSE) === TRUE || $this->answers->isWorkflows($request->session->project, Json::string($asked, 'question'))) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Says the record's answer to a request, or an offered answer, was wrong.
   *
   * The answers on record it came from are retired, and the agent is told,
   * with the right answer when one is given. An answer on record a person
   * was offered and gave is counted as taken and wrong, and stays on record
   * for its own words: it was wrong for other words. What went on record
   * for the asked words as it was given comes off.
   *
   * @param int $id
   *   The request.
   * @param string $right
   *   The right answer, or '' to only retire what was on record.
   * @param bool $record
   *   Whether to put the right answer on record in its place.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who overrules.
   *
   * @return array<string, mixed>
   *   The request as it now stands.
   */
  public function overrule(int $id, string $right, bool $record, ActorInterface $by): array {
    $request = $this->requestEntity($id);
    $session = $request->session;
    $this->mayAnswer($by, $session);
    if ($request->fromRecord === [] && $request->offerTaken === []) {
      throw CockpitError::conflict('that request was not answered from the record, nor with an answer on record a person was offered.');
    }
    if ($request->overruledAt !== NULL) {
      throw CockpitError::conflict('that answer was overruled already.');
    }
    $right = trim($right);
    if ($record && ($right === '' || count($request->questions) !== 1)) {
      throw CockpitError::invalid('to put the right answer on record, give it; and a request that asked several questions is answered again one by one.');
    }
    if ($record) {
      $this->answers->check($session->project, Json::string($request->questions[0], 'question'), $right, $by);
    }
    $now = Time::now();
    $asked = [];
    foreach ($request->questions as $one) {
      $asked[] = mb_substr(Json::string($one, 'question'), 0, 300);
    }
    foreach ($request->fromRecord as $recordedId) {
      $recorded = $this->answers->entity($recordedId);
      $recorded->overruled++;
      if ($recorded->retiredAt === NULL) {
        $recorded->retiredAt = $now;
        $recorded->retiredBy = mb_substr($by->actorName(), 0, 190);
      }
    }
    foreach ($request->offerTaken as $i => $recordedId) {
      $offered = $this->answers->entity($recordedId);
      $offered->offerTakenWrong++;
      $words = Json::string($request->questions[$i] ?? [], 'question');
      $kept = $this->answers->standing($session->project, $words);
      if ($kept !== NULL && $kept->id !== $offered->id && Answers::even($kept->answer) === Answers::even($request->answers[$i] ?? '')) {
        $kept->retiredAt = $now;
        $kept->retiredBy = mb_substr($by->actorName(), 0, 190);
      }
    }
    $request->overruledAt = $now;
    $session->interventions++;
    $told = $session->isOpen() && $session->status !== 'paused';
    $this->unit->atomic(function () use ($request, $session, $right, $record, $by, $asked, $told): void {
      if ($record) {
        // The wrong answer is written as retired first, so the right one is
        // kept beside it and not over it.
        $this->unit->em->flush();
        $this->answers->save($session->project, Json::string($request->questions[0], 'question'), $right, $by);
      }
      if ($told) {
        $text = sprintf(
          'A person says the answer you were given%s was wrong. The question was: %s. %s Go back over what you did on the strength of the wrong answer.',
          $request->fromRecord !== [] ? ' from the record' : '',
          implode(' / ', $asked),
          $right !== '' ? 'The right answer is: ' . $right . '.' : 'Ask it again when you need the answer.',
        );
        $this->unit->em->persist(new SessionCommand($session, 'message', ['text' => $text], mb_substr($by->actorName(), 0, 190)));
      }
      $this->note($session, $by, ($request->fromRecord !== [] ? 'said the record\'s answer was wrong' : 'said the answer on record that was given was wrong') . ($right !== '' ? ': it is ' . $right : ''));
    });
    return $this->requestShape($request);
  }

  /**
   * How a session is stuck, as far as the cockpit can tell; NULL when not.
   *
   * @return array{kind: string, detail: string, since: string|null}|null
   *   The kind (one of AgentSession::STUCK), what was seen, and since when.
   */
  public function stuck(AgentSession $session): ?array {
    if (!$session->isOpen()) {
      return NULL;
    }
    $silent = Time::ago($session->heartbeatAt) ?? 0;
    if ($silent > self::SILENT && $session->stuck !== 'silent') {
      return [
        'kind' => 'silent',
        'detail' => sprintf('Its supervisor last synced %s ago: it has stopped, or lost the network.', self::span($silent)),
        'since' => Time::text($session->heartbeatAt),
      ];
    }
    return $session->stuck === '' ? NULL : [
      'kind' => $session->stuck,
      'detail' => $session->stuckDetail,
      'since' => Time::text($session->stuckAt),
    ];
  }

  /**
   * Looks over every open session for one whose supervisor went silent.
   *
   * A silent session cannot say so itself, so something has to look: the
   * `cockpit:watch` command does, every minute.
   *
   * @return int
   *   How many were newly noticed.
   */
  public function lookForSilence(): int {
    $noticed = 0;
    foreach ($this->entities(NULL, TRUE, NULL, NULL, 500) as $session) {
      $silent = Time::ago($session->heartbeatAt) ?? 0;
      if ($silent > self::SILENT && $session->stuck !== 'silent') {
        $this->unit->atomic(fn () => $this->flag($session, 'silent', sprintf('Its supervisor last synced %s ago: it has stopped, or lost the network.', self::span($silent)), FALSE));
        $noticed++;
      }
    }
    return $noticed;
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
      'agent' => $session->agent,
      'model' => $session->model,
      'permission_mode' => $session->permissionMode,
      'last_text' => $session->lastText,
      'headline' => $session->headline,
      'cost_usd' => $session->costUsd,
      'budget_usd' => $session->budgetUsd,
      'stuck' => $this->stuck($session),
      'turns' => $session->turns,
      'interventions' => $session->interventions,
      'started_at' => Time::text($session->startedAt),
      'heartbeat_at' => Time::text($session->heartbeatAt),
      'ended_at' => Time::text($session->endedAt),
    ];
  }

  /**
   * The modes a session may be put in: a Codex session has no acceptEdits.
   *
   * @return list<string>
   *   The modes, as the session's page offers them.
   */
  public static function modes(AgentSession $session): array {
    return $session->agent === Seat::CODEX ? self::CODEX_MODES : ['auto', 'default', 'acceptEdits'];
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
        'from_record' => $request->fromRecord !== [],
        'offer_taken' => $request->offerTaken !== [],
        'overruled' => $request->overruledAt !== NULL,
      ]
      + ($request->kind === SessionRequest::QUESTION && $request->status === 'open'
        ? ['offers' => array_map(static fn (?Offer $offer): ?array => $offer?->shape(), $this->offers($request))]
        : []);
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
   * The answers on record for every question of a request, or none.
   *
   * @param \Droost\Cockpit\Entity\AgentSession $session
   *   The session that asks.
   * @param list<array<string, mixed>> $questions
   *   What it asks.
   *
   * @return list<\Droost\Cockpit\Entity\RecordedAnswer>
   *   One for each question, in their order; empty when any has none.
   */
  private function onRecord(AgentSession $session, array $questions): array {
    $recorded = [];
    foreach ($questions as $asked) {
      $one = $this->answers->match($session->project, $asked);
      if ($one === NULL) {
        return [];
      }
      $recorded[] = $one;
    }
    return $recorded;
  }

  /**
   * Looks at a session that just synced: is it quiet, or repeating itself?
   */
  private function watch(AgentSession $session): void {
    if ($session->stuck === 'silent') {
      // It synced: its supervisor is back.
      $session->stuck = '';
      $session->stuckDetail = '';
      $session->stuckAt = NULL;
    }
    if (!$session->isOpen() || $session->status === 'paused') {
      return;
    }
    if ($session->stuck !== 'repeating') {
      $repeat = $this->repeat($session);
      if ($repeat !== NULL) {
        // Paused for a person: an agent that goes round in a circle spends
        // money and gets nowhere, and a pause loses nothing.
        $this->unit->em->persist(new SessionCommand($session, 'pause', ['reason' => $repeat], 'the cockpit'));
        $this->flag($session, 'repeating', $repeat, TRUE);
        return;
      }
    }
    $quiet = in_array($session->status, ['starting', 'running'], TRUE)
      ? (Time::ago($session->activityAt ?? $session->startedAt) ?? 0)
      : 0;
    if ($quiet > $this->quietMinutes * 60) {
      if ($session->stuck === '') {
        $last = $this->unit->em->getRepository(SessionEntry::class)->findOneBy([
          'session' => $session,
          'stream' => SessionEntry::EVENT,
          'kind' => 'tool',
        ], ['id' => 'DESC']);
        $this->flag($session, 'quiet', sprintf(
          'In a turn, and no step for %s.%s It may be a long command, or it may hang.',
          self::span($quiet),
          $last === NULL ? '' : ' The last was: ' . mb_substr($last->body, 0, 200) . '.',
        ), FALSE);
      }
    }
    elseif ($session->stuck === 'quiet') {
      $session->stuck = '';
      $session->stuckDetail = '';
      $session->stuckAt = NULL;
    }
  }

  /**
   * What a session does over and over, in one line; NULL when nothing.
   */
  private function repeat(AgentSession $session): ?string {
    // A command, not an edit: one file is rightly changed many times over.
    // Claude Code's commands are Bash steps, Codex's are Shell steps.
    $command = $this->same($session, 'tool', self::REPEATS);
    foreach (['Bash ', 'Shell '] as $step) {
      if ($command !== NULL && str_starts_with($command, $step)) {
        return sprintf('It ran one command %d times in a row, with no other step between: %s', self::REPEATS, mb_substr($command, strlen($step), 300));
      }
    }
    $failure = $this->same($session, 'tool_error', self::FAILURES);
    if ($failure !== NULL) {
      return sprintf('The same step failed %d times in a row with the same words: %s', self::FAILURES, mb_substr($failure, 0, 300));
    }
    return NULL;
  }

  /**
   * The words a session's latest events of one kind all share, or NULL.
   *
   * @param \Droost\Cockpit\Entity\AgentSession $session
   *   The session.
   * @param string $kind
   *   The kind of event.
   * @param int $count
   *   How many of the latest have to be the same.
   */
  private function same(AgentSession $session, string $kind, int $count): ?string {
    /** @var list<\Droost\Cockpit\Entity\SessionEntry> $entries */
    $entries = $this->unit->em->createQuery('SELECT e FROM ' . SessionEntry::class . ' e WHERE e.session = :session AND e.stream = :stream AND e.kind = :kind AND e.id > :from ORDER BY e.id DESC')
      ->setParameter('session', $session)
      ->setParameter('stream', SessionEntry::EVENT)
      ->setParameter('kind', $kind)
      ->setParameter('from', $session->watchFrom)
      ->setMaxResults($count)
      ->getResult();
    $bodies = array_values(array_unique(array_map(static fn (SessionEntry $e): string => $e->body, $entries)));
    return count($entries) === $count && count($bodies) === 1 ? $bodies[0] : NULL;
  }

  /**
   * Notes that a session is stuck, in its events and to whoever listens.
   */
  private function flag(AgentSession $session, string $kind, string $detail, bool $paused): void {
    $session->stuck = $kind;
    $session->stuckDetail = mb_substr($detail, 0, 500);
    $session->stuckAt = Time::now();
    $this->say($session, ($paused ? 'Paused it for a person. ' : 'Noticed: ') . $detail);
    $this->unit->raise(new SessionStuck($session, $kind, $session->stuckDetail, $paused));
  }

  /**
   * Writes what the cockpit itself did to a session's events.
   */
  private function say(AgentSession $session, string $what): void {
    $this->unit->em->persist(new SessionEntry($session, SessionEntry::EVENT, 'cockpit', mb_substr($what, 0, 500), gmdate('Y-m-d\TH:i:s\Z')));
  }

  /**
   * The id of a session's latest event, or 0.
   */
  private function lastEntry(AgentSession $session): int {
    $id = $this->unit->em->createQuery('SELECT MAX(e.id) FROM ' . SessionEntry::class . ' e WHERE e.session = :session')
      ->setParameter('session', $session)
      ->getSingleScalarResult();
    return is_numeric($id) ? (int) $id : 0;
  }

  /**
   * A span of seconds in words: 3 min, 2 h.
   */
  private static function span(int $seconds): string {
    return $seconds < 5400 ? sprintf('%d min', max(1, intdiv($seconds, 60))) : sprintf('%d h', (int) round($seconds / 3600));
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
   *
   * @return int
   *   How many lines were kept.
   */
  private function record(AgentSession $session, string $stream, array $kinds, mixed $lines, string $kindKey, string $bodyKey, int $most): int {
    $count = 0;
    foreach (is_array($lines) ? $lines : [] as $line) {
      $line = Json::record($line);
      $kind = Json::string($line, $kindKey);
      $body = trim(Json::string($line, $bodyKey));
      // What a person did and what the cockpit did are written here, never
      // taken from a supervisor.
      if (!in_array($kind, $kinds, TRUE) || in_array($kind, ['person', 'cockpit'], TRUE) || $body === '' || $count >= 200) {
        continue;
      }
      $count++;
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
    return $count;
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
