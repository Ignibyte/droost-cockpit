<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\AgentSession;
use Droost\Cockpit\Entity\Connection;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Event\SeatReported;
use Droost\Cockpit\Support\Time;

/**
 * The seats and their tokens.
 *
 * A token is 64 hex digits from random_bytes(), shown once when the seat is
 * made and kept only as its sha256. A seat that is ended keeps its row, and
 * its name is free for a new seat. A person's seat, which an app they let
 * in signs in to (Connectors), has no token: none opens it, and none is
 * given to it.
 */
final class Seats {

  /**
   * What a seat may say it is doing.
   */
  public const STATES = ['idle', 'working', 'waiting', 'blocked', 'stopping'];

  /**
   * The most one session may be allowed to cost, in US dollars.
   */
  public const BUDGET_MOST = 100000;

  /**
   * What is said of a value that is not an amount of money.
   */
  public const NO_AMOUNT = 'what one session may cost is a number of US dollars from 0 to 100000; 0 or nothing is no limit.';

  /**
   * What is said of a limit on a seat that starts Codex.
   */
  public const CODEX_BUDGET = 'The seat starts Codex, which reports tokens, not dollars: the limit cannot hold while it does.';

  public function __construct(
    private readonly Unit $unit,
    private readonly Tickets $tickets,
    private readonly Removals $removals,
  ) {}

  /**
   * Makes a seat and its token.
   *
   * @param string $name
   *   Its name, unique among the seats that have not been ended.
   * @param string $role
   *   Seat::MANAGER or Seat::AGENT.
   * @param int|null $projectId
   *   The project it is bound to; NULL only for a manager, who then sees
   *   every project.
   * @param string $host
   *   What sits in it: claude-desktop, codex-desktop, claude-code, codex….
   * @param string $agent
   *   Which agent an agent's seat's supervisor starts: one of Seat::AGENTS.
   *   A manager's seat hosts none, and is given no other than the default.
   *
   * @return array{seat: \Droost\Cockpit\Entity\Seat, token: string}
   *   The seat, and the token, which is not shown again.
   */
  public function create(string $name, string $role, ?int $projectId, string $host = '', string $agent = Seat::CLAUDE_CODE): array {
    $name = trim($name);
    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $name) !== 1) {
      throw CockpitError::invalid('a seat\'s name is letters, digits, dots, dashes and underscores, at most 100.');
    }
    if (!in_array($role, Seat::ROLES, TRUE)) {
      throw CockpitError::invalid(sprintf('a seat\'s role is %s, not "%s".', implode(' or ', Seat::ROLES), $role));
    }
    if ($role === Seat::AGENT && $projectId === NULL) {
      throw CockpitError::invalid('an agent\'s seat is bound to one project.');
    }
    self::checkAgent($agent);
    if ($role === Seat::MANAGER && $agent !== Seat::CLAUDE_CODE) {
      throw CockpitError::invalid('a manager\'s seat is a person\'s desktop app and hosts no agent: only an agent\'s seat says which agent its supervisor starts.');
    }
    if ($this->byName($name) !== NULL) {
      throw CockpitError::conflict(sprintf('there is already a seat named %s.', $name));
    }
    $project = NULL;
    if ($projectId !== NULL) {
      $project = $this->unit->em->find(Project::class, $projectId);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
    }
    $token = bin2hex(random_bytes(32));
    $seat = new Seat($name, $role, $project, mb_substr(trim($host), 0, 40), hash('sha256', $token));
    $seat->agent = $agent;
    $this->unit->atomic(fn () => $this->unit->em->persist($seat));
    return ['seat' => $seat, 'token' => $token];
  }

  /**
   * Gives a seat a new token: the old one stops working.
   *
   * @return string
   *   The new token, which is not shown again.
   */
  public function rotate(string $name): string {
    $seat = $this->byName($name);
    if ($seat === NULL) {
      throw CockpitError::notFound(sprintf('no seat named %s.', $name));
    }
    if ($seat->owner !== NULL) {
      throw CockpitError::conflict(sprintf('the seat %s is signed in to by an app %s let in, and has no token of its own: the app signs in again instead.', $seat->name, $seat->owner->username));
    }
    $token = bin2hex(random_bytes(32));
    $seat->tokenHash = hash('sha256', $token);
    $this->unit->atomic(static fn () => NULL);
    return $token;
  }

  /**
   * Changes which agent an agent's seat's supervisor starts.
   *
   * An admin's, as making a seat is. Refused for a manager's seat, which
   * hosts no agent, and while the seat is at work: a session it hosts is
   * open, or a ticket it holds is in progress. The supervisor reads the
   * agent from the queue's answer, so a change holds from its next ticket.
   *
   * @param string $name
   *   The seat.
   * @param string $agent
   *   One of Seat::AGENTS.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who changes it.
   */
  public function setAgent(string $name, string $agent, ActorInterface $by): Seat {
    if (!$by->isPerson() || ($by instanceof User && !$by->isAdmin())) {
      throw CockpitError::forbidden('only an admin chooses which agent a seat\'s supervisor starts.');
    }
    $seat = $this->byName($name);
    if ($seat === NULL) {
      throw CockpitError::notFound(sprintf('no seat named %s.', $name));
    }
    if ($seat->role !== Seat::AGENT) {
      throw CockpitError::invalid(sprintf('the seat %s is a manager\'s: it is a person\'s desktop app and hosts no agent.', $seat->name));
    }
    self::checkAgent($agent);
    if ($seat->agent === $agent) {
      return $seat;
    }
    $this->refuseAtWork($seat);
    $seat->agent = $agent;
    $this->unit->atomic(static fn () => NULL);
    $this->unit->raise(new SeatReported($seat));
    return $seat;
  }

  /**
   * Sets what one session of an agent's seat may cost, or takes it away.
   *
   * An admin's, as choosing the seat's agent is. Refused for a manager's
   * seat, which hosts no session. The queue reads it as it opens a session,
   * so a change holds from the seat's next session, and one that is open
   * keeps what it was opened with: nothing waits on the seat being idle.
   * A limit on a seat that starts Codex is kept and does not hold, since a
   * Codex session's cost is not known in dollars; self::budgetLine() says
   * so.
   *
   * @param string $name
   *   The seat.
   * @param mixed $amount
   *   A number of US dollars from 0 to self::BUDGET_MOST; 0 or NULL is no
   *   limit. Anything else is refused.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who sets it.
   */
  public function setSessionBudget(string $name, mixed $amount, ActorInterface $by): Seat {
    if (!$by->isPerson() || ($by instanceof User && !$by->isAdmin())) {
      throw CockpitError::forbidden('only an admin sets what one session of a seat may cost.');
    }
    $seat = $this->byName($name);
    if ($seat === NULL) {
      throw CockpitError::notFound(sprintf('no seat named %s.', $name));
    }
    if ($seat->role !== Seat::AGENT) {
      throw CockpitError::invalid(sprintf('the seat %s is a manager\'s: it is a person\'s desktop app and hosts no session, so there is no cost to limit.', $seat->name));
    }
    if ($amount !== NULL && !is_int($amount) && !is_float($amount)) {
      throw CockpitError::invalid(self::NO_AMOUNT);
    }
    if ($amount !== NULL && (!is_finite((float) $amount) || $amount < 0 || $amount > self::BUDGET_MOST)) {
      throw CockpitError::invalid(self::NO_AMOUNT);
    }
    $budget = $amount === NULL || round((float) $amount, 2) === 0.0 ? NULL : round((float) $amount, 2);
    if ($seat->sessionBudgetUsd === $budget) {
      return $seat;
    }
    $seat->sessionBudgetUsd = $budget;
    $this->unit->atomic(static fn () => NULL);
    $this->unit->raise(new SeatReported($seat));
    return $seat;
  }

  /**
   * In one line, what holds for the cost of a seat's sessions.
   */
  public static function budgetLine(Seat $seat): string {
    if ($seat->sessionBudgetUsd === NULL) {
      return sprintf('A session of the seat %s is not paused for its cost: no limit is set.', $seat->name);
    }
    $line = sprintf('A session of the seat %s is paused when it has cost $%s, from the next one it opens.', $seat->name, number_format($seat->sessionBudgetUsd, 2));
    return $seat->agent === Seat::CODEX ? $line . ' ' . self::CODEX_BUDGET : $line;
  }

  /**
   * The seat a token belongs to, noting that it was seen.
   */
  public function authenticate(string $token): ?Seat {
    if ($token === '') {
      return NULL;
    }
    $seat = $this->unit->em->getRepository(Seat::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);
    if ($seat === NULL || $seat->revokedAt !== NULL || $seat->owner !== NULL) {
      return NULL;
    }
    $this->touch($seat);
    return $seat;
  }

  /**
   * A seat by its name; an ended seat is not found.
   */
  public function byName(string $name): ?Seat {
    $seat = $this->unit->em->getRepository(Seat::class)->findOneBy(['name' => trim($name), 'live' => TRUE]);
    return $seat === NULL || $seat->revokedAt !== NULL ? NULL : $seat;
  }

  /**
   * Notes that a seat was seen.
   */
  public function touch(Seat $seat): void {
    $seat->lastSeenAt = Time::now();
    $this->unit->em->flush();
  }

  /**
   * Takes what a seat says it is doing: its heartbeat.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat.
   * @param string $state
   *   One of STATES.
   * @param string $note
   *   One line with it.
   * @param array<string, mixed> $about
   *   What it says about itself (machine, version, command), merged in.
   */
  public function report(Seat $seat, string $state, string $note = '', array $about = []): void {
    if (!in_array($state, self::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('a seat is %s, not "%s".', implode(', ', self::STATES), $state));
    }
    $kept = $seat->about;
    foreach ($about as $key => $value) {
      if (is_scalar($value) && strlen((string) $key) <= 40) {
        $kept[(string) $key] = is_string($value) ? mb_substr($value, 0, 255) : $value;
      }
    }
    $note = mb_substr(trim($note), 0, 255);
    $changed = $seat->state !== $state || $seat->stateNote !== $note;
    $seat->state = $state;
    $seat->stateNote = $note;
    $seat->stateAt = Time::now();
    $seat->lastSeenAt = $seat->stateAt;
    $seat->about = array_slice($kept, 0, 20, TRUE);
    $this->unit->atomic(static fn () => NULL);
    $this->unit->raise(new SeatReported($seat, $changed));
  }

  /**
   * Removes a seat: it is ended, and its token stops working.
   *
   * An admin's on the seat's page, or the operator's at the command line.
   * A person's seat takes its connections with it: no app signs in to it
   * again. Refused while a session of it is open or a ticket it holds is in
   * progress: that is work under way. Each ticket it holds is let go of,
   * under the remover's name, and its name is free for a new seat.
   *
   * @param string $name
   *   The seat.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes it.
   * @param string $reason
   *   Why, for the removals log.
   */
  public function revoke(string $name, ActorInterface $by, string $reason = ''): Removal {
    Removals::byAdmin($by, 'a seat');
    $seat = $this->byName($name);
    if ($seat === NULL) {
      throw CockpitError::notFound(sprintf('no seat named %s.', $name));
    }
    $this->refuseAtWork($seat);
    $held = $this->holding($seat);
    return $this->unit->atomic(function () use ($seat, $held, $by, $reason): Removal {
      foreach ($held as $ticket) {
        $this->tickets->release($ticket->project->id, $ticket->key, $by, sprintf('the seat %s was removed', $seat->name));
      }
      $seat->revokedAt = Time::now();
      $seat->revokedBy = mb_substr($by->actorName(), 0, 190);
      $seat->live = NULL;
      $this->unit->em->createQuery('UPDATE ' . Connection::class . ' c SET c.endedAt = :now, c.accessHash = NULL, c.refreshHash = NULL WHERE c.seat = :seat AND c.endedAt IS NULL')
        ->setParameter('now', $seat->revokedAt)
        ->setParameter('seat', $seat)
        ->execute();
      $keys = array_map(static fn (Ticket $ticket): string => $ticket->key, $held);
      return $this->removals->record(Removal::SEAT, $seat->name, '', $seat->project, $by, $reason, $keys === [] ? '' : 'let go of ' . implode(', ', $keys));
    });
  }

  /**
   * The seats, with what each is doing.
   *
   * @param int|list<int>|null $projectId
   *   One project's seats or some projects', and the managers bound to none;
   *   or NULL for all.
   * @param bool $unbound
   *   Whether the managers bound to no project are among them.
   *
   * @return list<array<string, mixed>>
   *   Each seat: name, role, host, the agent its supervisor starts and
   *   what one session may cost, NULL for no limit (an agent's seat),
   *   project, when it was last seen, what it says it is
   *   doing, and the tickets it holds.
   */
  public function list(int|array|null $projectId = NULL, bool $unbound = TRUE): array {
    $seats = [];
    foreach ($this->all($projectId, $unbound) as $seat) {
      $seats[] = [
        'name' => $seat->name,
        'role' => $seat->role,
        'host' => $seat->host,
        'agent' => $seat->role === Seat::AGENT ? $seat->agent : NULL,
        'session_budget_usd' => $seat->role === Seat::AGENT ? $seat->sessionBudgetUsd : NULL,
        'project' => $seat->project?->slug,
        'last_seen_at' => Time::text($seat->lastSeenAt),
        'state' => $seat->state === '' ? NULL : $seat->state,
        'holding' => array_map(static fn (Ticket $ticket): string => $ticket->key, $this->holding($seat)),
      ];
    }
    return $seats;
  }

  /**
   * The seats that have not been ended, by name.
   *
   * @param int|list<int>|null $projectId
   *   One project's seats or some projects', and the managers bound to none;
   *   or NULL for all.
   * @param bool $unbound
   *   Whether the managers bound to no project are among them.
   *
   * @return list<\Droost\Cockpit\Entity\Seat>
   *   The seats.
   */
  public function all(int|array|null $projectId = NULL, bool $unbound = TRUE): array {
    $query = $this->unit->em->createQueryBuilder()
      ->select('s')
      ->from(Seat::class, 's')
      ->where('s.revokedAt IS NULL')
      ->orderBy('s.name');
    $bound = $projectId === NULL ? 's.project IS NOT NULL' : ($projectId === [] ? '1 = 0' : 's.project IN (:projects)');
    $query->andWhere($unbound ? ($projectId === NULL ? '1 = 1' : $bound . ' OR s.project IS NULL') : $bound);
    if ($projectId !== NULL && $projectId !== []) {
      $query->setParameter('projects', (array) $projectId);
    }
    return $query->getQuery()->getResult();
  }

  /**
   * The tickets a seat holds that are not done, by number.
   *
   * @return list<\Droost\Cockpit\Entity\Ticket>
   *   The tickets; none removed, and none of a removed project.
   */
  public function holding(Seat $seat): array {
    return $this->unit->em->createQuery('SELECT t FROM ' . Ticket::class . " t JOIN t.project p WHERE t.assignee = :seat AND t.status <> 'done' AND t.removedAt IS NULL AND p.removedAt IS NULL ORDER BY t.number")
      ->setParameter('seat', $seat)
      ->getResult();
  }

  /**
   * Refuses a seat at work.
   *
   * A seat is at work while a session it hosts is open, or a ticket it holds
   * is in progress.
   */
  private function refuseAtWork(Seat $seat): void {
    $open = $this->unit->em->createQuery('SELECT s.id FROM ' . AgentSession::class . ' s WHERE s.seat = :seat AND s.status IN (:open) ORDER BY s.id')
      ->setParameter('seat', $seat)
      ->setParameter('open', AgentSession::OPEN)
      ->getSingleColumnResult();
    $open = array_map(static fn (mixed $one): string => is_scalar($one) ? (string) $one : '', $open);
    if ($open !== []) {
      throw CockpitError::conflict(sprintf(count($open) === 1 ? 'the seat %s hosts session %s, which is open: stop it on its page first.' : 'the seat %s hosts sessions %s, which are open: stop each on its page first.', $seat->name, implode(', ', $open)));
    }
    $working = array_values(array_filter($this->holding($seat), static fn (Ticket $ticket): bool => $ticket->status === 'in_progress'));
    if ($working !== []) {
      throw CockpitError::conflict(sprintf('the seat %s holds %s in progress: move %s on, or back to the queue, first.', $seat->name, implode(', ', array_map(static fn (Ticket $ticket): string => $ticket->key, $working)), count($working) === 1 ? 'it' : 'them'));
    }
  }

  /**
   * Refuses a value that is no agent a supervisor starts.
   */
  private static function checkAgent(string $agent): void {
    if (!in_array($agent, Seat::AGENTS, TRUE)) {
      throw CockpitError::invalid(sprintf('a seat\'s agent is %s, not "%s".', implode(' or ', Seat::AGENTS), $agent));
    }
  }

}
