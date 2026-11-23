<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Event\SeatReported;
use Droost\Cockpit\Support\Time;

/**
 * The seats and their tokens.
 *
 * A token is 64 hex digits from random_bytes(), shown once when the seat is
 * made and kept only as its sha256.
 */
final class Seats {

  /**
   * What a seat may say it is doing.
   */
  public const STATES = ['idle', 'working', 'waiting', 'blocked', 'stopping'];

  public function __construct(private readonly Unit $unit) {}

  /**
   * Makes a seat and its token.
   *
   * @param string $name
   *   Its name, unique in the cockpit.
   * @param string $role
   *   Seat::MANAGER or Seat::AGENT.
   * @param int|null $projectId
   *   The project it is bound to; NULL only for a manager, who then sees
   *   every project.
   * @param string $host
   *   What sits in it: claude-desktop, codex-desktop, claude-code, codex….
   *
   * @return array{seat: \Droost\Cockpit\Entity\Seat, token: string}
   *   The seat, and the token, which is not shown again.
   */
  public function create(string $name, string $role, ?int $projectId, string $host = ''): array {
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
    if ($this->unit->em->getRepository(Seat::class)->findOneBy(['name' => $name]) !== NULL) {
      throw CockpitError::conflict(sprintf('there is already a seat named %s.', $name));
    }
    $project = NULL;
    if ($projectId !== NULL) {
      $project = $this->unit->em->find(Project::class, $projectId);
      if ($project === NULL) {
        throw CockpitError::notFound('no such project.');
      }
    }
    $token = bin2hex(random_bytes(32));
    $seat = new Seat($name, $role, $project, mb_substr(trim($host), 0, 40), hash('sha256', $token));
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
    $token = bin2hex(random_bytes(32));
    $seat->tokenHash = hash('sha256', $token);
    $this->unit->atomic(static fn () => NULL);
    return $token;
  }

  /**
   * The seat a token belongs to, noting that it was seen.
   */
  public function authenticate(string $token): ?Seat {
    if ($token === '') {
      return NULL;
    }
    $seat = $this->unit->em->getRepository(Seat::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);
    if ($seat === NULL || $seat->revokedAt !== NULL) {
      return NULL;
    }
    $this->touch($seat);
    return $seat;
  }

  /**
   * A seat by its name; an ended seat is not found.
   */
  public function byName(string $name): ?Seat {
    $seat = $this->unit->em->getRepository(Seat::class)->findOneBy(['name' => trim($name)]);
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
    $seat->state = $state;
    $seat->stateNote = mb_substr(trim($note), 0, 255);
    $seat->stateAt = Time::now();
    $seat->lastSeenAt = $seat->stateAt;
    $seat->about = array_slice($kept, 0, 20, TRUE);
    $this->unit->atomic(static fn () => NULL);
    $this->unit->raise(new SeatReported($seat));
  }

  /**
   * Ends a seat: its token stops working.
   */
  public function revoke(string $name): void {
    $seat = $this->byName($name);
    if ($seat === NULL) {
      throw CockpitError::notFound(sprintf('no seat named %s.', $name));
    }
    $seat->revokedAt = Time::now();
    $this->unit->atomic(static fn () => NULL);
  }

  /**
   * The seats, with what each is doing.
   *
   * @param int|null $projectId
   *   One project's seats and the managers bound to none, or NULL for all.
   *
   * @return list<array<string, mixed>>
   *   Each seat: name, role, host, project, when it was last seen, what it
   *   says it is doing, and the tickets it holds.
   */
  public function list(?int $projectId = NULL): array {
    $seats = [];
    foreach ($this->all($projectId) as $seat) {
      $seats[] = [
        'name' => $seat->name,
        'role' => $seat->role,
        'host' => $seat->host,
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
   * @param int|null $projectId
   *   One project's seats and the managers bound to none, or NULL for all.
   *
   * @return list<\Droost\Cockpit\Entity\Seat>
   *   The seats.
   */
  public function all(?int $projectId = NULL): array {
    $query = $this->unit->em->createQueryBuilder()
      ->select('s')
      ->from(Seat::class, 's')
      ->where('s.revokedAt IS NULL')
      ->orderBy('s.name');
    if ($projectId !== NULL) {
      $query->andWhere('s.project = :project OR s.project IS NULL')->setParameter('project', $projectId);
    }
    return array_values(array_filter($query->getQuery()->getResult(), static fn (mixed $seat): bool => $seat instanceof Seat));
  }

  /**
   * The tickets a seat holds that are not done, by number.
   *
   * @return list<\Droost\Cockpit\Entity\Ticket>
   *   The tickets.
   */
  public function holding(Seat $seat): array {
    $tickets = $this->unit->em->createQuery('SELECT t FROM ' . Ticket::class . " t WHERE t.assignee = :seat AND t.status <> 'done' ORDER BY t.number")
      ->setParameter('seat', $seat)
      ->getResult();
    return array_values(array_filter($tickets, static fn (mixed $ticket): bool => $ticket instanceof Ticket));
  }

}
