<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Db\Database;
use Droost\Cockpit\Support\Json;

/**
 * The tickets: the cockpit owns them, and this is the only code that writes.
 *
 * A ticket is in one of five states, droost's own. It moves three ways: a
 * run's events move it (in_progress as the run starts, review as it
 * completes), a manager moves it, and nothing else does. `done` is a
 * person's word and never a run's.
 */
final class Tickets {

  public const STATES = ['backlog', 'ready', 'in_progress', 'review', 'done'];

  /**
   * The moves a ticket may make, from each state.
   *
   * The Drupal cockpit's six (triage, start, submit, accept, rework, reopen)
   * and two it lacked: a ready ticket can go back to the backlog, and a
   * ticket in progress can be put back in the queue when its run is given
   * up.
   */
  public const MOVES = [
    'backlog' => ['ready', 'in_progress'],
    'ready' => ['in_progress', 'backlog'],
    'in_progress' => ['review', 'ready'],
    'review' => ['done', 'in_progress'],
    'done' => ['ready'],
  ];

  public function __construct(private readonly Database $db) {}

  /**
   * Files a ticket, in backlog.
   *
   * @param int $projectId
   *   The project.
   * @param string $title
   *   Its title.
   * @param string $type
   *   What kind of work: feature, bug, chore, spike, docs, or the
   *   project's own word.
   * @param string $body
   *   Its text.
   * @param \Droost\Cockpit\Domain\Seat|null $by
   *   Who files it.
   * @param int $priority
   *   Higher is sooner.
   * @param array<string, mixed> $extra
   *   Any other fields.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function create(int $projectId, string $title, string $type, string $body = '', ?Seat $by = NULL, int $priority = 0, array $extra = []): array {
    $title = trim($title);
    $type = strtolower(trim($type));
    if ($title === '' || $type === '') {
      throw CockpitError::invalid('a ticket needs a title and a type.');
    }
    if (mb_strlen($title) > 255) {
      throw CockpitError::invalid('a ticket\'s title is at most 255 characters.');
    }
    if (preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $type) !== 1) {
      throw CockpitError::invalid('a ticket\'s type is one word: feature, bug, chore, spike, docs.');
    }
    $key = $this->db->transaction(function () use ($projectId, $title, $type, $body, $by, $priority, $extra): string {
      $project = $this->db->one('SELECT ticket_prefix, next_number FROM projects WHERE id = ? FOR UPDATE', [$projectId]);
      if ($project === NULL) {
        throw CockpitError::notFound('no such project.');
      }
      $number = (int) $project['next_number'];
      $key = $project['ticket_prefix'] . '-' . $number;
      $now = Database::now();
      $this->db->run('UPDATE projects SET next_number = ? WHERE id = ?', [$number + 1, $projectId]);
      $id = $this->db->insert('tickets', [
        'project_id' => $projectId,
        'number' => $number,
        'ticket_key' => $key,
        'title' => $title,
        'status' => 'backlog',
        'type' => $type,
        'priority' => max(-999, min(999, $priority)),
        'body' => $body,
        'extra' => Json::encode($extra === [] ? new \stdClass() : $extra),
        'created_by_seat_id' => $by?->id,
        'created_at' => $now,
        'updated_at' => $now,
      ]);
      $this->log($id, $by, 'created', NULL, 'backlog', '');
      return $key;
    });
    return $this->get($projectId, $key);
  }

  /**
   * One ticket.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function get(int $projectId, string $key): array {
    return $this->shape($this->row($projectId, $key));
  }

  /**
   * One ticket, or NULL when the project has none with the id.
   *
   * @return array<string, mixed>|null
   *   The ticket.
   */
  public function find(int $projectId, string $key): ?array {
    $row = $this->db->one(self::SELECT . ' WHERE t.project_id = ? AND t.ticket_key = ?', [$projectId, trim($key)]);
    return $row === NULL ? NULL : $this->shape($row);
  }

  /**
   * A project's tickets, the queue's order: priority, then number.
   *
   * @param int $projectId
   *   The project.
   * @param string|null $status
   *   One state, or NULL for all.
   * @param string|null $assignee
   *   A seat's name, or `none` for tickets nobody holds, or NULL for any.
   * @param string|null $text
   *   Words the title or text must hold.
   * @param int $limit
   *   At most this many.
   *
   * @return list<array<string, mixed>>
   *   The tickets.
   */
  public function list(int $projectId, ?string $status = NULL, ?string $assignee = NULL, ?string $text = NULL, int $limit = 500): array {
    if ($status !== NULL && !in_array($status, self::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('unknown state "%s": a ticket is %s.', $status, implode(', ', self::STATES)));
    }
    $where = ['t.project_id = :project'];
    $params = ['project' => $projectId];
    if ($status !== NULL) {
      $where[] = 't.status = :status';
      $params['status'] = $status;
    }
    if ($assignee === 'none') {
      $where[] = 't.assignee_seat_id IS NULL';
    }
    elseif ($assignee !== NULL && $assignee !== '') {
      $where[] = 's.name = :assignee';
      $params['assignee'] = $assignee;
    }
    if ($text !== NULL && trim($text) !== '') {
      $where[] = '(t.title LIKE :text1 OR t.body LIKE :text2 OR t.ticket_key = :text3)';
      $like = '%' . addcslashes(trim($text), '%_\\') . '%';
      $params += ['text1' => $like, 'text2' => $like, 'text3' => trim($text)];
    }
    $rows = $this->db->all(
      self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY t.priority DESC, t.number ASC LIMIT ' . max(1, min(1000, $limit)),
      $params,
    );
    return array_map($this->shape(...), $rows);
  }

  /**
   * Moves a ticket, on a manager's word.
   *
   * @param int $projectId
   *   The project.
   * @param string $key
   *   The ticket.
   * @param string $to
   *   The state.
   * @param \Droost\Cockpit\Domain\Seat $by
   *   Who moves it.
   * @param string $reason
   *   Why.
   *
   * @return array<string, mixed>
   *   The ticket as it now stands.
   */
  public function move(int $projectId, string $key, string $to, Seat $by, string $reason = ''): array {
    if (!$by->isManager()) {
      throw CockpitError::forbidden('a ticket moves on its run\'s events or on a manager\'s word: an agent\'s seat does not move one. Run it (droost run --ticket=<id>) and the cockpit moves it.');
    }
    $this->transition($projectId, $key, $to, $by, $by->name, trim($reason));
    return $this->get($projectId, $key);
  }

  /**
   * Moves a ticket because its run said so.
   *
   * A move that is not allowed is written to the ticket's log and changes
   * nothing.
   *
   * @param int $projectId
   *   The project.
   * @param string $key
   *   The ticket.
   * @param string $to
   *   The state.
   * @param \Droost\Cockpit\Domain\Seat|null $seat
   *   The seat whose run it is.
   * @param string $why
   *   The event, in a few words.
   */
  public function moveByRun(int $projectId, string $key, string $to, ?Seat $seat, string $why): void {
    $row = $this->db->one('SELECT id, status FROM tickets WHERE project_id = ? AND ticket_key = ?', [$projectId, $key]);
    if ($row === NULL || $row['status'] === $to) {
      return;
    }
    if (!in_array($to, self::MOVES[(string) $row['status']] ?? [], TRUE)) {
      $this->log((int) $row['id'], $seat, 'note', NULL, NULL, sprintf('%s; the ticket stays %s.', $why, $row['status']), 'droost');
      return;
    }
    $this->transition($projectId, $key, $to, $seat, 'droost', $why);
  }

  /**
   * Changes a ticket's words: its title, type, text, priority or extra.
   *
   * @param int $projectId
   *   The project.
   * @param string $key
   *   The ticket.
   * @param array<string, mixed> $changes
   *   Any of title, type, body, priority, extra (merged; null removes).
   * @param \Droost\Cockpit\Domain\Seat $by
   *   Who edits.
   *
   * @return array<string, mixed>
   *   The ticket as it now stands.
   */
  public function update(int $projectId, string $key, array $changes, Seat $by): array {
    $row = $this->row($projectId, $key);
    if (!$by->isManager() && !in_array($row['status'], ['backlog', 'ready'], TRUE)) {
      throw CockpitError::forbidden(sprintf('%s is %s: an agent edits a ticket only before work on it starts. Comment on it.', $key, $row['status']));
    }
    $set = [];
    $changed = [];
    if (is_string($changes['title'] ?? NULL) && trim($changes['title']) !== '') {
      $set['title'] = mb_substr(trim($changes['title']), 0, 255);
      $changed[] = 'title';
    }
    if (is_string($changes['type'] ?? NULL) && preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', strtolower(trim($changes['type']))) === 1) {
      $set['type'] = strtolower(trim($changes['type']));
      $changed[] = 'type';
    }
    if (is_string($changes['body'] ?? NULL)) {
      $set['body'] = $changes['body'];
      $changed[] = 'body';
    }
    if (is_int($changes['priority'] ?? NULL)) {
      if (!$by->isManager()) {
        throw CockpitError::forbidden('the order of the queue is a manager\'s: an agent\'s seat does not set a priority.');
      }
      $set['priority'] = max(-999, min(999, $changes['priority']));
      $changed[] = 'priority';
    }
    if (is_array($changes['extra'] ?? NULL)) {
      $extra = Json::object((string) $row['extra']);
      foreach ($changes['extra'] as $name => $value) {
        if ($value === NULL) {
          unset($extra[(string) $name]);
        }
        else {
          $extra[(string) $name] = $value;
        }
      }
      $set['extra'] = Json::encode($extra === [] ? new \stdClass() : $extra);
      $changed[] = 'extra';
    }
    if ($set === []) {
      throw CockpitError::invalid('nothing to change: give a title, type, body, priority or extra.');
    }
    $set['updated_at'] = Database::now();
    $assign = implode(', ', array_map(static fn (string $c): string => $c . ' = :' . $c, array_keys($set)));
    $this->db->run('UPDATE tickets SET ' . $assign . ' WHERE id = :id', $set + ['id' => (int) $row['id']]);
    $this->log((int) $row['id'], $by, 'edited', NULL, NULL, implode(', ', $changed));
    return $this->get($projectId, $key);
  }

  /**
   * Adds a comment to a ticket.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function comment(int $projectId, string $key, string $text, Seat $by): array {
    if (trim($text) === '') {
      throw CockpitError::invalid('a comment needs its text.');
    }
    $row = $this->row($projectId, $key);
    $this->log((int) $row['id'], $by, 'comment', NULL, NULL, trim($text));
    return $this->get($projectId, $key);
  }

  /**
   * Writes a line to a ticket's log on droost's behalf.
   */
  public function note(int $projectId, string $key, string $text, ?Seat $seat = NULL): void {
    $id = $this->db->value('SELECT id FROM tickets WHERE project_id = ? AND ticket_key = ?', [$projectId, $key]);
    if ($id !== NULL) {
      $this->log((int) $id, $seat, 'note', NULL, NULL, $text, 'droost');
    }
  }

  /**
   * Gives a ticket to a seat: the one named, or the next in the queue.
   *
   * Only a `ready` ticket nobody holds can be claimed, so two agents asking
   * at once get two tickets, or one of them gets none.
   *
   * @param int $projectId
   *   The project.
   * @param string|null $key
   *   The ticket, or NULL for the first ready one.
   * @param \Droost\Cockpit\Domain\Seat $seat
   *   Who takes it.
   *
   * @return array<string, mixed>|null
   *   The ticket, or NULL when the queue has nothing ready.
   */
  public function claim(int $projectId, ?string $key, Seat $seat): ?array {
    $claimed = $this->db->transaction(function () use ($projectId, $key, $seat): ?string {
      if ($key === NULL) {
        $row = $this->db->one(
          "SELECT id, ticket_key, status, assignee_seat_id FROM tickets WHERE project_id = ? AND status = 'ready' AND assignee_seat_id IS NULL ORDER BY priority DESC, number ASC LIMIT 1 FOR UPDATE",
          [$projectId],
        );
        if ($row === NULL) {
          return NULL;
        }
      }
      else {
        $row = $this->db->one('SELECT id, ticket_key, status, assignee_seat_id FROM tickets WHERE project_id = ? AND ticket_key = ? FOR UPDATE', [
          $projectId,
          trim($key),
        ]);
        if ($row === NULL) {
          throw CockpitError::notFound(sprintf('no ticket %s.', $key));
        }
        if ($row['assignee_seat_id'] !== NULL && (int) $row['assignee_seat_id'] === $seat->id) {
          return (string) $row['ticket_key'];
        }
        if ($row['assignee_seat_id'] !== NULL) {
          throw CockpitError::conflict(sprintf('%s is held by %s.', $key, (string) $this->db->value('SELECT name FROM seats WHERE id = ?', [(int) $row['assignee_seat_id']])));
        }
        if ($row['status'] !== 'ready') {
          throw CockpitError::conflict(sprintf('%s is %s: only a ready ticket is claimed. A manager moves it to ready.', $key, $row['status']));
        }
      }
      $now = Database::now();
      $this->db->run('UPDATE tickets SET assignee_seat_id = ?, claimed_at = ?, updated_at = ? WHERE id = ?', [
        $seat->id,
        $now,
        $now,
        (int) $row['id'],
      ]);
      $this->log((int) $row['id'], $seat, 'claimed', NULL, NULL, '');
      return (string) $row['ticket_key'];
    });
    return $claimed === NULL ? NULL : $this->get($projectId, $claimed);
  }

  /**
   * Hands a ticket to a seat, on a manager's word.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function assign(int $projectId, string $key, ?Seat $to, Seat $by): array {
    if (!$by->isManager()) {
      throw CockpitError::forbidden('handing a ticket to a seat is a manager\'s: an agent claims one for itself.');
    }
    $row = $this->row($projectId, $key);
    if ($to !== NULL && !$to->mayUse($projectId)) {
      throw CockpitError::invalid(sprintf('the seat %s is not in this project.', $to->name));
    }
    $now = Database::now();
    $this->db->run('UPDATE tickets SET assignee_seat_id = ?, claimed_at = ?, updated_at = ? WHERE id = ?', [
      $to?->id,
      $to === NULL ? NULL : $now,
      $now,
      (int) $row['id'],
    ]);
    $this->log((int) $row['id'], $by, $to === NULL ? 'released' : 'assigned', NULL, NULL, $to === NULL ? '' : 'to ' . $to->name);
    return $this->get($projectId, $key);
  }

  /**
   * Lets go of a ticket: the seat that holds it, or a manager.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function release(int $projectId, string $key, Seat $by, string $reason = ''): array {
    $row = $this->row($projectId, $key);
    if ($row['assignee_seat_id'] === NULL) {
      return $this->shape($row);
    }
    if (!$by->isManager() && (int) $row['assignee_seat_id'] !== $by->id) {
      throw CockpitError::forbidden(sprintf('%s is held by another seat.', $key));
    }
    $this->db->run('UPDATE tickets SET assignee_seat_id = NULL, claimed_at = NULL, updated_at = ? WHERE id = ?', [
      Database::now(),
      (int) $row['id'],
    ]);
    $this->log((int) $row['id'], $by, 'released', NULL, NULL, trim($reason));
    return $this->get($projectId, $key);
  }

  /**
   * Notes whose run a ticket is in, when nobody holds it.
   */
  public function holdFor(int $projectId, string $key, Seat $seat): void {
    $this->db->run(
      'UPDATE tickets SET assignee_seat_id = ?, claimed_at = ? WHERE project_id = ? AND ticket_key = ? AND assignee_seat_id IS NULL',
      [$seat->id, Database::now(), $projectId, $key],
    );
  }

  /**
   * What happened to a ticket, oldest first.
   *
   * @return list<array<string, mixed>>
   *   Each entry: at, actor, kind, from, to, text.
   */
  public function history(int $projectId, string $key, int $limit = 200): array {
    $row = $this->row($projectId, $key);
    $entries = [];
    foreach ($this->db->all('SELECT * FROM ticket_log WHERE ticket_id = ? ORDER BY id DESC LIMIT ' . max(1, min(1000, $limit)), [(int) $row['id']]) as $entry) {
      $entries[] = array_filter([
        'at' => (string) $entry['at'],
        'actor' => (string) $entry['actor'],
        'kind' => (string) $entry['kind'],
        'from' => $entry['from_status'],
        'to' => $entry['to_status'],
        'text' => (string) $entry['body'],
      ], static fn (mixed $value): bool => $value !== NULL && $value !== '');
    }
    return array_reverse($entries);
  }

  /**
   * The select every read uses.
   */
  private const SELECT = 'SELECT t.*, s.name AS assignee, p.slug AS project FROM tickets t JOIN projects p ON p.id = t.project_id LEFT JOIN seats s ON s.id = t.assignee_seat_id';

  /**
   * Applies a move the table allows, and logs it.
   */
  private function transition(int $projectId, string $key, string $to, ?Seat $seat, string $actor, string $reason): void {
    if (!in_array($to, self::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('unknown state "%s": a ticket is %s.', $to, implode(', ', self::STATES)));
    }
    $this->db->transaction(function () use ($projectId, $key, $to, $seat, $actor, $reason): void {
      $row = $this->db->one('SELECT id, status FROM tickets WHERE project_id = ? AND ticket_key = ? FOR UPDATE', [
        $projectId,
        trim($key),
      ]);
      if ($row === NULL) {
        throw CockpitError::notFound(sprintf('no ticket %s.', $key));
      }
      $from = (string) $row['status'];
      if ($from === $to) {
        return;
      }
      if (!in_array($to, self::MOVES[$from] ?? [], TRUE)) {
        throw CockpitError::conflict(sprintf('%s is %s, and from there a ticket goes to %s, not %s.', $key, $from, implode(' or ', self::MOVES[$from] ?? []), $to));
      }
      $this->db->run('UPDATE tickets SET status = ?, updated_at = ? WHERE id = ?', [
        $to,
        Database::now(),
        (int) $row['id'],
      ]);
      if ($to === 'done' || $to === 'backlog') {
        $this->db->run('UPDATE tickets SET assignee_seat_id = NULL, claimed_at = NULL WHERE id = ?', [(int) $row['id']]);
      }
      $this->log((int) $row['id'], $seat, 'moved', $from, $to, $reason, $actor);
    });
  }

  /**
   * A ticket's row, or the cockpit's "no ticket".
   *
   * @return array<string, scalar|null>
   *   The row.
   */
  private function row(int $projectId, string $key): array {
    $row = $this->db->one(self::SELECT . ' WHERE t.project_id = ? AND t.ticket_key = ?', [$projectId, trim($key)]);
    if ($row === NULL) {
      throw CockpitError::notFound(sprintf('no ticket %s.', $key));
    }
    return $row;
  }

  /**
   * Appends to a ticket's log.
   */
  private function log(int $ticketId, ?Seat $seat, string $kind, ?string $from, ?string $to, string $text, ?string $actor = NULL): void {
    $this->db->insert('ticket_log', [
      'ticket_id' => $ticketId,
      'seat_id' => $seat?->id,
      'actor' => $actor ?? ($seat === NULL ? 'cockpit' : $seat->name),
      'kind' => $kind,
      'from_status' => $from,
      'to_status' => $to,
      'body' => $text,
      'at' => Database::now(),
    ]);
  }

  /**
   * A ticket as the cockpit answers it.
   *
   * The first seven keys are droost's WorkItem. The rest are the cockpit's
   * own, which a `/work-items/v1` client ignores.
   *
   * @param array<string, scalar|null> $row
   *   Its row.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  private function shape(array $row): array {
    $extra = Json::object((string) $row['extra']);
    return [
      'id' => (string) $row['ticket_key'],
      'number' => (int) $row['number'],
      'title' => (string) $row['title'],
      'status' => (string) $row['status'],
      'type' => (string) $row['type'],
      'body' => (string) $row['body'],
      'extra' => $extra === [] ? new \stdClass() : $extra,
      'project' => (string) $row['project'],
      'priority' => (int) $row['priority'],
      'assignee' => $row['assignee'] === NULL ? NULL : (string) $row['assignee'],
      'created_at' => (string) $row['created_at'],
      'updated_at' => (string) $row['updated_at'],
    ];
  }

}
