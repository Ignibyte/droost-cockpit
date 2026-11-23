<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Spec;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Entity\TicketDiff;
use Droost\Cockpit\Entity\TicketLog;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Event\TicketChanged;
use Droost\Cockpit\Event\TicketCommented;
use Droost\Cockpit\Event\TicketCreated;
use Droost\Cockpit\Event\TicketMoved;
use Droost\Cockpit\Event\TicketMoving;
use Droost\Cockpit\Support\Time;

/**
 * The tickets: the cockpit owns them, and this is the only code that writes.
 *
 * A ticket is in one of five states, droost's own. It moves three ways: a
 * run's events move it (in_progress as the run starts, review as it
 * completes), a manager moves it (a person signed in, or a person's desktop
 * app), and nothing else does. `done` is a person's word and never a run's.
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

  public function __construct(private readonly Unit $unit) {}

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
   * @param \Droost\Cockpit\Domain\Actor|null $by
   *   Who files it.
   * @param int $priority
   *   Higher is sooner.
   * @param array<string, mixed> $extra
   *   Any other fields.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function create(int $projectId, string $title, string $type, string $body = '', ?Actor $by = NULL, int $priority = 0, array $extra = []): array {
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
    $ticket = $this->unit->atomic(function () use ($projectId, $title, $type, $body, $by, $priority, $extra): Ticket {
      // The project's row is locked while its next number is taken, so two
      // tickets filed at once get two numbers.
      $project = $this->unit->em->find(Project::class, $projectId, LockMode::PESSIMISTIC_WRITE);
      if ($project === NULL) {
        throw CockpitError::notFound('no such project.');
      }
      $number = $project->nextNumber;
      $project->nextNumber = $number + 1;
      $ticket = new Ticket($project, $number, $project->ticketPrefix . '-' . $number, $title, $type);
      $ticket->priority = max(-999, min(999, $priority));
      $ticket->body = $body;
      $ticket->extra = $extra;
      $ticket->createdBy = $by === NULL ? 'cockpit' : $by->actorName();
      $this->unit->em->persist($ticket);
      $this->log($ticket, $by, 'created', NULL, 'backlog', '');
      $this->unit->raise(new TicketCreated($ticket, $by));
      return $ticket;
    });
    return $this->shape($ticket);
  }

  /**
   * Files a ticket with a number and a state it already has elsewhere.
   *
   * For bringing a project's own tickets in. The project's next number is
   * kept above every number brought in.
   *
   * @param int $projectId
   *   The project.
   * @param int $number
   *   The ticket's number.
   * @param string $title
   *   Its title.
   * @param string $type
   *   Its type.
   * @param string $status
   *   Its state.
   * @param string $body
   *   Its text.
   * @param array<string, mixed> $extra
   *   Any other fields.
   *
   * @return bool
   *   Whether it was brought in; FALSE when the project has that number.
   */
  public function import(int $projectId, int $number, string $title, string $type, string $status, string $body, array $extra): bool {
    if (!in_array($status, self::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('unknown state "%s": a ticket is %s.', $status, implode(', ', self::STATES)));
    }
    return $this->unit->atomic(function () use ($projectId, $number, $title, $type, $status, $body, $extra): bool {
      $project = $this->unit->em->find(Project::class, $projectId, LockMode::PESSIMISTIC_WRITE);
      if ($project === NULL) {
        throw CockpitError::notFound('no such project.');
      }
      $key = $project->ticketPrefix . '-' . $number;
      if ($this->find($projectId, $key) !== NULL) {
        return FALSE;
      }
      $ticket = new Ticket($project, $number, $key, mb_substr(trim($title), 0, 255), strtolower(trim($type)));
      $ticket->status = $status;
      $ticket->body = $body;
      $ticket->extra = $extra;
      $ticket->createdBy = 'import';
      $project->nextNumber = max($project->nextNumber, $number + 1);
      $this->unit->em->persist($ticket);
      $this->log($ticket, NULL, 'created', NULL, $status, 'imported', 'import');
      return TRUE;
    });
  }

  /**
   * One ticket.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function get(int $projectId, string $key): array {
    return $this->shape($this->entity($projectId, $key));
  }

  /**
   * One ticket, or NULL when the project has none with the id.
   *
   * @return array<string, mixed>|null
   *   The ticket.
   */
  public function find(int $projectId, string $key): ?array {
    $ticket = $this->lookup($projectId, $key);
    return $ticket === NULL ? NULL : $this->shape($ticket);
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
    return array_map($this->shape(...), $this->entities($projectId, $status, $assignee, $text, $limit));
  }

  /**
   * A project's tickets as entities, the queue's order.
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
   * @return list<\Droost\Cockpit\Entity\Ticket>
   *   The tickets.
   */
  public function entities(int $projectId, ?string $status = NULL, ?string $assignee = NULL, ?string $text = NULL, int $limit = 500): array {
    if ($status !== NULL && !in_array($status, self::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('unknown state "%s": a ticket is %s.', $status, implode(', ', self::STATES)));
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('t', 's')
      ->from(Ticket::class, 't')
      ->leftJoin('t.assignee', 's')
      ->where('t.project = :project')
      ->setParameter('project', $projectId)
      ->orderBy('t.priority', 'DESC')
      ->addOrderBy('t.number', 'ASC')
      ->setMaxResults(max(1, min(1000, $limit)));
    if ($status !== NULL) {
      $query->andWhere('t.status = :status')->setParameter('status', $status);
    }
    if ($assignee === 'none') {
      $query->andWhere('t.assignee IS NULL');
    }
    elseif ($assignee !== NULL && $assignee !== '') {
      $query->andWhere('s.name = :assignee')->setParameter('assignee', $assignee);
    }
    if ($text !== NULL && trim($text) !== '') {
      $query->andWhere('t.title LIKE :like OR t.body LIKE :like OR t.key = :exact')
        ->setParameter('like', '%' . addcslashes(trim($text), '%_\\') . '%')
        ->setParameter('exact', trim($text));
    }
    return array_values(array_filter($query->getQuery()->getResult(), static fn (mixed $ticket): bool => $ticket instanceof Ticket));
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
   * @param \Droost\Cockpit\Domain\Actor $by
   *   Who moves it.
   * @param string $reason
   *   Why.
   *
   * @return array<string, mixed>
   *   The ticket as it now stands.
   */
  public function move(int $projectId, string $key, string $to, Actor $by, string $reason = ''): array {
    if (!$by->isManager()) {
      throw CockpitError::forbidden('a ticket moves on its run\'s events or on a manager\'s word: an agent\'s seat does not move one. Run it (droost run --ticket=<id>) and the cockpit moves it.');
    }
    return $this->shape($this->transition($projectId, $key, $to, $by, $by->actorName(), trim($reason), FALSE));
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
   * @param \Droost\Cockpit\Entity\Seat|null $seat
   *   The seat whose run it is.
   * @param string $why
   *   The event, in a few words.
   */
  public function moveByRun(int $projectId, string $key, string $to, ?Seat $seat, string $why): void {
    $ticket = $this->lookup($projectId, $key);
    if ($ticket === NULL || $ticket->status === $to) {
      return;
    }
    if (!in_array($to, self::MOVES[$ticket->status] ?? [], TRUE)) {
      $this->unit->atomic(fn () => $this->log($ticket, $seat, 'note', NULL, NULL, sprintf('%s; the ticket stays %s.', $why, $ticket->status), 'droost'));
      return;
    }
    try {
      $this->transition($projectId, $key, $to, $seat, 'droost', $why, TRUE);
    }
    catch (CockpitError $refused) {
      // A listener refused the move. The run's events are still kept.
      $this->unit->atomic(fn () => $this->log($ticket, $seat, 'note', NULL, NULL, sprintf('%s; the ticket stays %s: %s', $why, $ticket->status, $refused->getMessage()), 'droost'));
    }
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
   * @param \Droost\Cockpit\Domain\Actor $by
   *   Who edits.
   *
   * @return array<string, mixed>
   *   The ticket as it now stands.
   */
  public function update(int $projectId, string $key, array $changes, Actor $by): array {
    $ticket = $this->entity($projectId, $key);
    if (!$by->isManager() && !in_array($ticket->status, ['backlog', 'ready'], TRUE)) {
      throw CockpitError::forbidden(sprintf('%s is %s: an agent edits a ticket only before work on it starts. Comment on it.', $key, $ticket->status));
    }
    if (is_int($changes['priority'] ?? NULL) && !$by->isManager()) {
      throw CockpitError::forbidden('the order of the queue is a manager\'s: an agent\'s seat does not set a priority.');
    }
    $changed = [];
    if (is_string($changes['title'] ?? NULL) && trim($changes['title']) !== '') {
      $ticket->title = mb_substr(trim($changes['title']), 0, 255);
      $changed[] = 'title';
    }
    if (is_string($changes['type'] ?? NULL) && preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', strtolower(trim($changes['type']))) === 1) {
      $ticket->type = strtolower(trim($changes['type']));
      $changed[] = 'type';
    }
    if (is_string($changes['body'] ?? NULL)) {
      $ticket->body = $changes['body'];
      $changed[] = 'body';
    }
    if (is_int($changes['priority'] ?? NULL)) {
      $ticket->priority = max(-999, min(999, $changes['priority']));
      $changed[] = 'priority';
    }
    if (is_array($changes['extra'] ?? NULL)) {
      $extra = $ticket->extra;
      foreach ($changes['extra'] as $name => $value) {
        if ($value === NULL) {
          unset($extra[(string) $name]);
        }
        else {
          $extra[(string) $name] = $value;
        }
      }
      $ticket->extra = $extra;
      $changed[] = 'extra';
    }
    if ($changed === []) {
      throw CockpitError::invalid('nothing to change: give a title, type, body, priority or extra.');
    }
    $ticket->updatedAt = Time::now();
    $this->unit->atomic(function () use ($ticket, $by, $changed): void {
      $this->log($ticket, $by, 'edited', NULL, NULL, implode(', ', $changed));
      $this->unit->raise(new TicketChanged($ticket, $by, 'edited', implode(', ', $changed)));
    });
    return $this->shape($ticket);
  }

  /**
   * Adds a comment to a ticket.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function comment(int $projectId, string $key, string $text, Actor $by): array {
    if (trim($text) === '') {
      throw CockpitError::invalid('a comment needs its text.');
    }
    $ticket = $this->entity($projectId, $key);
    $this->unit->atomic(function () use ($ticket, $by, $text): void {
      $this->log($ticket, $by, 'comment', NULL, NULL, trim($text));
      $this->unit->raise(new TicketCommented($ticket, $by, trim($text)));
    });
    return $this->shape($ticket);
  }

  /**
   * Writes a line to a ticket's log on droost's behalf.
   */
  public function note(int $projectId, string $key, string $text, ?Seat $seat = NULL): void {
    $ticket = $this->lookup($projectId, $key);
    if ($ticket !== NULL) {
      $this->unit->atomic(fn () => $this->log($ticket, $seat, 'note', NULL, NULL, $text, 'droost'));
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
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who takes it.
   *
   * @return array<string, mixed>|null
   *   The ticket, or NULL when the queue has nothing ready.
   */
  public function claim(int $projectId, ?string $key, Seat $seat): ?array {
    $claimed = $this->unit->atomic(function () use ($projectId, $key, $seat): ?Ticket {
      if ($key === NULL) {
        $ticket = $this->locked("t.project = :project AND t.status = 'ready' AND t.assignee IS NULL", ['project' => $projectId]);
        if ($ticket === NULL) {
          return NULL;
        }
      }
      else {
        $ticket = $this->locked('t.project = :project AND t.key = :key', ['project' => $projectId, 'key' => trim($key)]);
        if ($ticket === NULL) {
          throw CockpitError::notFound(sprintf('no ticket %s.', $key));
        }
        if ($ticket->assignee !== NULL && $ticket->assignee->id === $seat->id) {
          return $ticket;
        }
        if ($ticket->assignee !== NULL) {
          throw CockpitError::conflict(sprintf('%s is held by %s.', $key, $ticket->assignee->name));
        }
        if ($ticket->status !== 'ready') {
          throw CockpitError::conflict(sprintf('%s is %s: only a ready ticket is claimed. A manager moves it to ready.', $key, $ticket->status));
        }
      }
      $ticket->assignee = $seat;
      $ticket->claimedAt = Time::now();
      $ticket->updatedAt = $ticket->claimedAt;
      $this->log($ticket, $seat, 'claimed', NULL, NULL, '');
      $this->unit->raise(new TicketChanged($ticket, $seat, 'claimed'));
      return $ticket;
    });
    return $claimed === NULL ? NULL : $this->shape($claimed);
  }

  /**
   * Hands a ticket to a seat, on a manager's word.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function assign(int $projectId, string $key, ?Seat $to, Actor $by): array {
    if (!$by->isManager()) {
      throw CockpitError::forbidden('handing a ticket to a seat is a manager\'s: an agent claims one for itself.');
    }
    $ticket = $this->entity($projectId, $key);
    if ($to !== NULL && !$to->mayUse($projectId)) {
      throw CockpitError::invalid(sprintf('the seat %s is not in this project.', $to->name));
    }
    $now = Time::now();
    $ticket->assignee = $to;
    $ticket->claimedAt = $to === NULL ? NULL : $now;
    $ticket->updatedAt = $now;
    $this->unit->atomic(function () use ($ticket, $to, $by): void {
      $this->log($ticket, $by, $to === NULL ? 'released' : 'assigned', NULL, NULL, $to === NULL ? '' : 'to ' . $to->name);
      $this->unit->raise(new TicketChanged($ticket, $by, $to === NULL ? 'released' : 'assigned', $to === NULL ? '' : $to->name));
    });
    return $this->shape($ticket);
  }

  /**
   * Lets go of a ticket: the seat that holds it, or a manager.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function release(int $projectId, string $key, Actor $by, string $reason = ''): array {
    $ticket = $this->entity($projectId, $key);
    if ($ticket->assignee === NULL) {
      return $this->shape($ticket);
    }
    if (!$by->isManager() && !($by instanceof Seat && $ticket->assignee->id === $by->id)) {
      throw CockpitError::forbidden(sprintf('%s is held by another seat.', $key));
    }
    $ticket->assignee = NULL;
    $ticket->claimedAt = NULL;
    $ticket->updatedAt = Time::now();
    $this->unit->atomic(function () use ($ticket, $by, $reason): void {
      $this->log($ticket, $by, 'released', NULL, NULL, trim($reason));
      $this->unit->raise(new TicketChanged($ticket, $by, 'released', trim($reason)));
    });
    return $this->shape($ticket);
  }

  /**
   * Notes whose run a ticket is in, when nobody holds it.
   */
  public function holdFor(int $projectId, string $key, Seat $seat): void {
    $ticket = $this->lookup($projectId, $key);
    if ($ticket !== NULL && $ticket->assignee === NULL) {
      $ticket->assignee = $seat;
      $ticket->claimedAt = Time::now();
      $this->unit->atomic(static fn () => NULL);
    }
  }

  /**
   * Says which spec a ticket builds, or that it builds none.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function linkSpec(int $projectId, string $key, ?Spec $spec, Actor $by): array {
    $ticket = $this->entity($projectId, $key);
    if ($spec !== NULL && $spec->project->id !== $projectId) {
      throw CockpitError::invalid(sprintf('the spec %s is another project\'s.', $spec->slug));
    }
    $ticket->spec = $spec;
    $ticket->updatedAt = Time::now();
    $this->unit->atomic(function () use ($ticket, $spec, $by): void {
      $this->log($ticket, $by, 'edited', NULL, NULL, $spec === NULL ? 'spec removed' : 'spec ' . $spec->slug);
      $this->unit->raise(new TicketChanged($ticket, $by, 'edited', 'spec'));
    });
    return $this->shape($ticket);
  }

  /**
   * Keeps the change a ticket's work has made to the code.
   *
   * A newer diff replaces the one the cockpit had.
   *
   * @param int $projectId
   *   The project.
   * @param string $key
   *   The ticket.
   * @param string $diff
   *   A unified diff.
   * @param string $base
   *   What it is measured from.
   * @param string $head
   *   Where it is at.
   * @param \Droost\Cockpit\Domain\Actor $by
   *   Who sends it.
   *
   * @return array<string, mixed>
   *   The diff's numbers: files, additions, deletions, truncated.
   */
  public function putDiff(int $projectId, string $key, string $diff, string $base, string $head, Actor $by): array {
    $ticket = $this->entity($projectId, $key);
    $truncated = strlen($diff) > TicketDiff::MAX_BYTES;
    if ($truncated) {
      $diff = mb_strcut($diff, 0, TicketDiff::MAX_BYTES);
    }
    $numbers = Diff::numbers($diff);
    $kept = $this->diff($ticket);
    $new = $kept === NULL;
    $kept ??= new TicketDiff($ticket);
    $kept->body = $diff;
    $kept->base = mb_substr(trim($base), 0, 190);
    $kept->head = mb_substr(trim($head), 0, 190);
    $kept->files = $numbers['files'];
    $kept->additions = $numbers['additions'];
    $kept->deletions = $numbers['deletions'];
    $kept->truncated = $truncated;
    $kept->sentBy = $by->actorName();
    $kept->at = Time::now();
    $this->unit->atomic(function () use ($kept, $new, $ticket, $by): void {
      if ($new) {
        $this->unit->em->persist($kept);
      }
      $this->unit->raise(new TicketChanged($ticket, $by, 'diff'));
    });
    return $numbers + ['truncated' => $truncated];
  }

  /**
   * The change a ticket's work has made, as last sent, or NULL.
   */
  public function diff(Ticket $ticket): ?TicketDiff {
    return $this->unit->em->getRepository(TicketDiff::class)->findOneBy(['ticket' => $ticket]);
  }

  /**
   * What happened to a ticket, oldest first.
   *
   * @return list<array<string, mixed>>
   *   Each entry: at, actor, kind, from, to, text.
   */
  public function history(int $projectId, string $key, int $limit = 200): array {
    $entries = [];
    foreach ($this->logs($this->entity($projectId, $key), $limit) as $entry) {
      $entries[] = array_filter([
        'at' => Time::text($entry->at),
        'actor' => $entry->actor,
        'kind' => $entry->kind,
        'from' => $entry->fromStatus,
        'to' => $entry->toStatus,
        'text' => $entry->body,
      ], static fn (mixed $value): bool => $value !== NULL && $value !== '');
    }
    return $entries;
  }

  /**
   * A ticket's log, oldest first: the latest so many entries.
   *
   * @return list<\Droost\Cockpit\Entity\TicketLog>
   *   The entries.
   */
  public function logs(Ticket $ticket, int $limit = 200): array {
    $entries = $this->unit->em->getRepository(TicketLog::class)->findBy(['ticket' => $ticket], ['id' => 'DESC'], max(1, min(1000, $limit)));
    return array_reverse($entries);
  }

  /**
   * The latest things that happened to tickets, newest first.
   *
   * @param int|null $projectId
   *   One project, or NULL for every project.
   * @param int $limit
   *   At most this many.
   * @param string|null $actor
   *   Only what one actor did, by name.
   *
   * @return list<\Droost\Cockpit\Entity\TicketLog>
   *   The entries, each with its ticket.
   */
  public function activity(?int $projectId, int $limit = 50, ?string $actor = NULL): array {
    $query = $this->unit->em->createQueryBuilder()
      ->select('l', 't')
      ->from(TicketLog::class, 'l')
      ->join('l.ticket', 't')
      ->orderBy('l.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projectId !== NULL) {
      $query->andWhere('t.project = :project')->setParameter('project', $projectId);
    }
    if ($actor !== NULL && $actor !== '') {
      $query->andWhere('l.actor = :actor')->setParameter('actor', $actor);
    }
    return array_values(array_filter($query->getQuery()->getResult(), static fn (mixed $entry): bool => $entry instanceof TicketLog));
  }

  /**
   * A ticket's entity, or the cockpit's "no ticket".
   */
  public function entity(int $projectId, string $key): Ticket {
    $ticket = $this->lookup($projectId, $key);
    if ($ticket === NULL) {
      throw CockpitError::notFound(sprintf('no ticket %s.', $key));
    }
    return $ticket;
  }

  /**
   * A ticket as the cockpit answers it.
   *
   * The first seven keys are droost's WorkItem. The rest are the cockpit's
   * own, which a `/work-items/v1` client ignores.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function shape(Ticket $ticket): array {
    return [
      'id' => $ticket->key,
      'number' => $ticket->number,
      'title' => $ticket->title,
      'status' => $ticket->status,
      'type' => $ticket->type,
      'body' => $ticket->body,
      'extra' => $ticket->extra === [] ? new \stdClass() : $ticket->extra,
      'project' => $ticket->project->slug,
      'priority' => $ticket->priority,
      'assignee' => $ticket->assignee?->name,
      'spec' => $ticket->spec?->slug,
      'created_at' => Time::text($ticket->createdAt),
      'updated_at' => Time::text($ticket->updatedAt),
    ];
  }

  /**
   * A ticket's entity, or NULL.
   */
  private function lookup(int $projectId, string $key): ?Ticket {
    return $this->unit->em->getRepository(Ticket::class)->findOneBy(['project' => $projectId, 'key' => trim($key)]);
  }

  /**
   * The first ticket a condition finds, its row locked and read afresh.
   *
   * @param string $where
   *   The condition, in DQL over `t`.
   * @param array<string, int|string> $params
   *   Its values.
   */
  private function locked(string $where, array $params): ?Ticket {
    $query = $this->unit->em->createQuery('SELECT t FROM ' . Ticket::class . ' t WHERE ' . $where . ' ORDER BY t.priority DESC, t.number ASC')
      ->setMaxResults(1)
      ->setLockMode(LockMode::PESSIMISTIC_WRITE)
      ->setHint(Query::HINT_REFRESH, TRUE);
    foreach ($params as $name => $value) {
      $query->setParameter($name, $value);
    }
    $ticket = $query->getOneOrNullResult();
    return $ticket instanceof Ticket ? $ticket : NULL;
  }

  /**
   * Applies a move the table allows, and logs it.
   */
  private function transition(int $projectId, string $key, string $to, ?Actor $by, string $actor, string $reason, bool $byRun): Ticket {
    if (!in_array($to, self::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('unknown state "%s": a ticket is %s.', $to, implode(', ', self::STATES)));
    }
    return $this->unit->atomic(function () use ($projectId, $key, $to, $by, $actor, $reason, $byRun): Ticket {
      $ticket = $this->locked('t.project = :project AND t.key = :key', ['project' => $projectId, 'key' => trim($key)]);
      if ($ticket === NULL) {
        throw CockpitError::notFound(sprintf('no ticket %s.', $key));
      }
      $from = $ticket->status;
      if ($from === $to) {
        return $ticket;
      }
      if (!in_array($to, self::MOVES[$from] ?? [], TRUE)) {
        throw CockpitError::conflict(sprintf('%s is %s, and from there a ticket goes to %s, not %s.', $key, $from, implode(' or ', self::MOVES[$from] ?? []), $to));
      }
      $refusal = $this->unit->ask(new TicketMoving($ticket, $by, $from, $to, $reason, $byRun))->refusal();
      if ($refusal !== NULL) {
        throw CockpitError::conflict($refusal);
      }
      $ticket->status = $to;
      $ticket->updatedAt = Time::now();
      if ($to === 'done' || $to === 'backlog') {
        $ticket->assignee = NULL;
        $ticket->claimedAt = NULL;
      }
      $this->log($ticket, $by, 'moved', $from, $to, $reason, $actor);
      $this->unit->raise(new TicketMoved($ticket, $by, $from, $to, $reason, $byRun));
      return $ticket;
    });
  }

  /**
   * Appends to a ticket's log.
   */
  private function log(Ticket $ticket, ?Actor $by, string $kind, ?string $from, ?string $to, string $text, ?string $actor = NULL): void {
    $entry = new TicketLog($ticket, mb_substr($actor ?? ($by === NULL ? 'cockpit' : $by->actorName()), 0, 190), $kind, $text);
    $entry->seat = $by instanceof Seat ? $by : NULL;
    $entry->user = $by instanceof User ? $by : NULL;
    $entry->fromStatus = $from;
    $entry->toStatus = $to;
    $this->unit->em->persist($entry);
  }

}
