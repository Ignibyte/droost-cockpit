<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Db\Database;

/**
 * The seats and their tokens.
 *
 * A token is 64 hex digits from random_bytes(), shown once when the seat is
 * made and kept only as its sha256.
 */
final class Seats {

  public function __construct(private readonly Database $db) {}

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
   * @return array{seat: \Droost\Cockpit\Domain\Seat, token: string}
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
    if ($this->db->value('SELECT id FROM seats WHERE name = ?', [$name]) !== NULL) {
      throw CockpitError::conflict(sprintf('there is already a seat named %s.', $name));
    }
    $token = bin2hex(random_bytes(32));
    $id = $this->db->insert('seats', [
      'project_id' => $projectId,
      'name' => $name,
      'role' => $role,
      'host' => mb_substr(trim($host), 0, 40),
      'token_hash' => hash('sha256', $token),
      'created_at' => Database::now(),
    ]);
    return ['seat' => new Seat($id, $projectId, $name, $role, trim($host)), 'token' => $token];
  }

  /**
   * Gives a seat a new token: the old one stops working.
   *
   * @return string
   *   The new token, which is not shown again.
   */
  public function rotate(string $name): string {
    $token = bin2hex(random_bytes(32));
    if ($this->db->run('UPDATE seats SET token_hash = ? WHERE name = ? AND revoked_at IS NULL', [
      hash('sha256', $token),
      $name,
    ]) === 0) {
      throw CockpitError::notFound(sprintf('no seat named %s.', $name));
    }
    return $token;
  }

  /**
   * The seat a token belongs to, noting that it was seen.
   */
  public function authenticate(string $token): ?Seat {
    if ($token === '') {
      return NULL;
    }
    $row = $this->db->one('SELECT * FROM seats WHERE token_hash = ? AND revoked_at IS NULL', [hash('sha256', $token)]);
    if ($row === NULL) {
      return NULL;
    }
    $this->db->run('UPDATE seats SET last_seen_at = ? WHERE id = ?', [Database::now(), (int) $row['id']]);
    return self::seat($row);
  }

  /**
   * A seat by its name.
   */
  public function byName(string $name): ?Seat {
    $row = $this->db->one('SELECT * FROM seats WHERE name = ? AND revoked_at IS NULL', [$name]);
    return $row === NULL ? NULL : self::seat($row);
  }

  /**
   * Notes that a seat was seen, for one that did not come by token.
   */
  public function touch(Seat $seat): void {
    $this->db->run('UPDATE seats SET last_seen_at = ? WHERE id = ?', [Database::now(), $seat->id]);
  }

  /**
   * Ends a seat: its token stops working.
   */
  public function revoke(string $name): void {
    if ($this->db->run('UPDATE seats SET revoked_at = ? WHERE name = ? AND revoked_at IS NULL', [Database::now(), $name]) === 0) {
      throw CockpitError::notFound(sprintf('no seat named %s.', $name));
    }
  }

  /**
   * The seats, with what each is doing.
   *
   * @param int|null $projectId
   *   One project's seats and the managers bound to none, or NULL for all.
   *
   * @return list<array<string, mixed>>
   *   Each seat: name, role, host, project, when it was last seen, and the
   *   tickets it holds.
   */
  public function list(?int $projectId = NULL): array {
    $rows = $this->db->all(
      'SELECT s.*, p.slug AS project FROM seats s LEFT JOIN projects p ON p.id = s.project_id WHERE s.revoked_at IS NULL'
      . ($projectId === NULL ? '' : ' AND (s.project_id = :p OR s.project_id IS NULL)') . ' ORDER BY s.name',
      $projectId === NULL ? [] : ['p' => $projectId],
    );
    $seats = [];
    foreach ($rows as $row) {
      $holding = [];
      foreach ($this->db->all("SELECT ticket_key FROM tickets WHERE assignee_seat_id = ? AND status <> 'done' ORDER BY number", [(int) $row['id']]) as $ticket) {
        $holding[] = (string) $ticket['ticket_key'];
      }
      $seats[] = [
        'name' => (string) $row['name'],
        'role' => (string) $row['role'],
        'host' => (string) $row['host'],
        'project' => $row['project'] === NULL ? NULL : (string) $row['project'],
        'last_seen_at' => $row['last_seen_at'] === NULL ? NULL : (string) $row['last_seen_at'],
        'holding' => $holding,
      ];
    }
    return $seats;
  }

  /**
   * A seat from its row.
   *
   * @param array<string, scalar|null> $row
   *   The row.
   */
  private static function seat(array $row): Seat {
    return new Seat(
      (int) $row['id'],
      $row['project_id'] === NULL ? NULL : (int) $row['project_id'],
      (string) $row['name'],
      (string) $row['role'],
      (string) $row['host'],
    );
  }

}
