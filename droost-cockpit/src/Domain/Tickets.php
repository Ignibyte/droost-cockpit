<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\AgentSession;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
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
 *
 * A person may remove a ticket. It is then hidden and kept: on no page and
 * in no answer, with its log, its diff and its runs still in the database,
 * and its id never given to another ticket.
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

  /**
   * Jira's kind of status that each state is of.
   *
   * Ready and review are the cockpit's own: Jira has no word for "a person
   * said build it" nor for "the run's gates passed".
   */
  public const JIRA_KIND = [
    'backlog' => 'new',
    'ready' => 'new',
    'in_progress' => 'indeterminate',
    'review' => 'indeterminate',
    'done' => 'done',
  ];

  public function __construct(
    private readonly Unit $unit,
    private readonly Removals $removals,
  ) {}

  /**
   * What is said to whoever would file a ticket in a project that reads Jira.
   */
  public static function filedInJira(Project $project): string {
    return sprintf('the tickets of %s are read from Jira, and Jira is the truth: file it there, in the Jira project %s, and the next read brings it here.', $project->slug, $project->jiraProject);
  }

  /**
   * What is said to whoever would edit a ticket read from Jira.
   */
  public static function editedInJira(Ticket $ticket): string {
    return sprintf('%s is read from Jira, and Jira is the truth: edit it there (%s), and the next read brings it here. A comment, the seat that holds it, its place in the queue and its spec are the cockpit\'s own.', $ticket->key, $ticket->sourceUrl);
  }

  /**
   * The moves a manager may make of a ticket, from the state it is in.
   *
   * For a ticket read from Jira, none into done and none out of it: Jira
   * says when a ticket is done and when it is open again.
   *
   * @return list<string>
   *   The states it may go to.
   */
  public static function movesOf(Ticket $ticket): array {
    $moves = self::MOVES[$ticket->status] ?? [];
    if (!$ticket->fromJira()) {
      return $moves;
    }
    return $ticket->status === 'done' ? [] : array_values(array_diff($moves, ['done']));
  }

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
   * @param \Droost\Cockpit\Domain\ActorInterface|null $by
   *   Who files it.
   * @param int $priority
   *   Higher is sooner.
   * @param array<string, mixed> $extra
   *   Any other fields.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function create(int $projectId, string $title, string $type, string $body = '', ?ActorInterface $by = NULL, int $priority = 0, array $extra = []): array {
    Members::within($projectId, $by);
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
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
      // A ticket filed here would take a number Jira may give out later.
      if ($project->readsJira()) {
        throw CockpitError::forbidden(self::filedInJira($project));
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
   * @param int $priority
   *   Its place in the order: higher is sooner.
   * @param list<string> $waitsOn
   *   The ids of the tickets it waits on, which the caller has made sense
   *   of: each one of the tickets brought in, and none waiting on another.
   *
   * @return bool
   *   Whether it was brought in; FALSE when the project has that number,
   *   a removed ticket's included.
   */
  public function import(int $projectId, int $number, string $title, string $type, string $status, string $body, array $extra, int $priority = 0, array $waitsOn = []): bool {
    if (!in_array($status, self::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('unknown state "%s": a ticket is %s.', $status, implode(', ', self::STATES)));
    }
    return $this->unit->atomic(function () use ($projectId, $number, $title, $type, $status, $body, $extra, $priority, $waitsOn): bool {
      $project = $this->unit->em->find(Project::class, $projectId, LockMode::PESSIMISTIC_WRITE);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
      $key = $project->ticketPrefix . '-' . $number;
      // A removed ticket keeps its number: it is not brought back.
      if ($this->unit->em->getRepository(Ticket::class)->findOneBy(['project' => $projectId, 'key' => $key]) !== NULL) {
        return FALSE;
      }
      $ticket = new Ticket($project, $number, $key, mb_substr(trim($title), 0, 255), strtolower(trim($type)));
      $ticket->status = $status;
      $ticket->body = $body;
      $ticket->extra = $extra;
      $ticket->priority = max(-999, min(999, $priority));
      $ticket->waitsOn = array_slice($waitsOn, 0, 20);
      $ticket->createdBy = 'import';
      $project->nextNumber = max($project->nextNumber, $number + 1);
      $this->unit->em->persist($ticket);
      $this->log($ticket, NULL, 'created', NULL, $status, 'imported', 'import');
      return TRUE;
    });
  }

  /**
   * Brings a ticket the cockpit has up to what its file now says.
   *
   * For a project whose tickets are files and the cockpit a mirror of them:
   * the file is the truth, so its state is set as it is and not through the
   * table of moves, and no listener may refuse it. Only what differs
   * changes. The log says, as `import`, a move from the state the ticket
   * had to the file's and the words that were edited; a ticket that becomes
   * done or goes back to the backlog lets go of its seat and its place in
   * the queue, as a move does. Its comments, log, runs and diff are kept.
   *
   * @param int $projectId
   *   The project.
   * @param int $number
   *   The ticket's number.
   * @param string $title
   *   The file's title.
   * @param string $type
   *   The file's type.
   * @param string $status
   *   The file's state.
   * @param string $body
   *   The file's text.
   * @param int $priority
   *   The file's place in the order, as the cockpit counts it: higher is
   *   sooner. A place a person gave it in the queue gives way to it.
   * @param list<string> $waitsOn
   *   The ids of the tickets the file says it waits on, made sense of.
   *
   * @return list<string>|null
   *   What changed, each in a word or two ([] for nothing), or NULL when the
   *   project has no such ticket, or has it removed.
   */
  public function bringUpToDate(int $projectId, int $number, string $title, string $type, string $status, string $body, int $priority, array $waitsOn): ?array {
    if (!in_array($status, self::STATES, TRUE)) {
      throw CockpitError::invalid(sprintf('unknown state "%s": a ticket is %s.', $status, implode(', ', self::STATES)));
    }
    return $this->unit->atomic(function () use ($projectId, $number, $title, $type, $status, $body, $priority, $waitsOn): ?array {
      $ticket = $this->locked('t.project = :project AND t.number = :number', [
        'project' => $projectId,
        'number' => $number,
      ]);
      if ($ticket === NULL) {
        return NULL;
      }
      $changed = [];
      $title = mb_substr(trim($title), 0, 255);
      if ($title !== '' && $title !== $ticket->title) {
        $ticket->title = $title;
        $changed[] = 'title';
      }
      $type = strtolower(trim($type));
      if (preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $type) === 1 && $type !== $ticket->type) {
        $ticket->type = $type;
        $changed[] = 'type';
      }
      if ($body !== $ticket->body) {
        $ticket->body = $body;
        $changed[] = 'body';
      }
      $priority = max(-999, min(999, $priority));
      if ($priority !== $ticket->priority || $ticket->queueRank !== 0) {
        $ticket->priority = $priority;
        $ticket->queueRank = 0;
        $changed[] = 'order';
      }
      $waitsOn = array_slice($waitsOn, 0, 20);
      if ($waitsOn !== $ticket->waitsOn) {
        $ticket->waitsOn = $waitsOn;
        $changed[] = 'what it waits on';
      }
      $from = $ticket->status;
      if ($changed === [] && $from === $status) {
        return [];
      }
      $ticket->updatedAt = Time::now();
      if ($changed !== []) {
        $this->log($ticket, NULL, 'edited', NULL, NULL, implode(', ', $changed), 'import');
        $this->unit->raise(new TicketChanged($ticket, NULL, 'edited', implode(', ', $changed)));
      }
      if ($from !== $status) {
        $ticket->status = $status;
        if ($status === 'done' || $status === 'backlog') {
          $ticket->assignee = NULL;
          $ticket->claimedAt = NULL;
          $ticket->queueRank = 0;
        }
        $this->log($ticket, NULL, 'moved', $from, $status, 'as its file says', 'import');
        $this->unit->raise(new TicketMoved($ticket, NULL, $from, $status, 'as its file says', FALSE));
        $changed[] = 'state';
      }
      return $changed;
    });
  }

  /**
   * Brings a ticket in from Jira, or up to what Jira now says.
   *
   * Jira is the truth of its words: its title, type and text are set as
   * read. Its state is Jira's when the ticket is new here and when Jira's
   * kind of status has changed since it was last read; otherwise the state
   * is left, so a manager's ready and a run's in progress and review stand
   * until Jira moves. A ticket the cockpit had before it read Jira is taken
   * over, and its state set only when Jira is further on. A ticket a
   * person removed here is not brought back. The log says each change as
   * `jira`; its comments, log, runs and diff are kept.
   *
   * @param int $projectId
   *   The project.
   * @param int $number
   *   The ticket's number in Jira.
   * @param array{title: string, type: string, body: string, state: string, status: string, category: string, url: string} $read
   *   What Jira said: its summary, its issue type as one word, its
   *   description as Markdown, the state its kind of status is, its
   *   status by name, that kind (new, indeterminate or done), and its
   *   address in Jira.
   * @param \DateTimeImmutable $at
   *   When it was read.
   *
   * @return string
   *   One of new, changed, unchanged, removed.
   */
  public function readFromJira(int $projectId, int $number, array $read, \DateTimeImmutable $at): string {
    if (!in_array($read['state'], self::STATES, TRUE) || !in_array($read['category'], self::JIRA_KIND, TRUE)) {
      throw CockpitError::invalid(sprintf('unknown state "%s": a ticket is %s.', $read['state'], implode(', ', self::STATES)));
    }
    return $this->unit->atomic(function () use ($projectId, $number, $read, $at): string {
      $project = $this->unit->em->find(Project::class, $projectId, LockMode::PESSIMISTIC_WRITE);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
      $key = $project->ticketPrefix . '-' . $number;
      $title = mb_substr(trim($read['title']), 0, 255);
      $type = preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $read['type']) === 1 ? $read['type'] : 'feature';
      $status = mb_substr($read['status'], 0, 190);
      $url = mb_substr($read['url'], 0, 255);
      $had = $this->unit->em->getRepository(Ticket::class)->findOneBy(['project' => $projectId, 'key' => $key]);
      if ($had !== NULL && $had->removedAt !== NULL) {
        return 'removed';
      }
      if ($had === NULL) {
        $ticket = new Ticket($project, $number, $key, $title === '' ? $key : $title, $type);
        $ticket->status = $read['state'];
        $ticket->body = $read['body'];
        $ticket->createdBy = 'jira';
        $ticket->source = 'jira';
        $ticket->sourceReadAt = $at;
        $ticket->sourceStatus = $status;
        $ticket->sourceCategory = $read['category'];
        $ticket->sourceUrl = $url;
        $project->nextNumber = max($project->nextNumber, $number + 1);
        $this->unit->em->persist($ticket);
        $this->log($ticket, NULL, 'created', NULL, $read['state'], 'read from Jira', 'jira');
        return 'new';
      }
      $ticket = $this->locked('t.project = :project AND t.number = :number', [
        'project' => $projectId,
        'number' => $number,
      ]);
      if ($ticket === NULL) {
        return 'removed';
      }
      $changed = [];
      if ($title !== '' && $title !== $ticket->title) {
        $ticket->title = $title;
        $changed[] = 'title';
      }
      if ($type !== $ticket->type) {
        $ticket->type = $type;
        $changed[] = 'type';
      }
      if ($read['body'] !== $ticket->body) {
        $ticket->body = $read['body'];
        $changed[] = 'body';
      }
      $mine = self::JIRA_KIND[$ticket->status];
      $order = ['new' => 0, 'indeterminate' => 1, 'done' => 2];
      $taken = $ticket->source !== 'jira';
      $moves = $taken
        ? $order[$read['category']] > $order[$mine]
        : $read['category'] !== $ticket->sourceCategory && $read['category'] !== $mine;
      $told = $status !== $ticket->sourceStatus || $url !== $ticket->sourceUrl;
      $ticket->source = 'jira';
      $ticket->sourceReadAt = $at;
      $ticket->sourceStatus = $status;
      $ticket->sourceCategory = $read['category'];
      $ticket->sourceUrl = $url;
      if ($taken) {
        $this->log($ticket, NULL, 'note', NULL, NULL, 'read from Jira from now on', 'jira');
      }
      if ($changed === [] && !$moves) {
        return $taken || $told ? 'changed' : 'unchanged';
      }
      $ticket->updatedAt = Time::now();
      if ($changed !== []) {
        $this->log($ticket, NULL, 'edited', NULL, NULL, implode(', ', $changed), 'jira');
        $this->unit->raise(new TicketChanged($ticket, NULL, 'edited', implode(', ', $changed)));
      }
      if ($moves) {
        $from = $ticket->status;
        $ticket->status = $read['state'];
        if ($read['state'] === 'done' || $read['state'] === 'backlog') {
          $ticket->assignee = NULL;
          $ticket->claimedAt = NULL;
          $ticket->queueRank = 0;
        }
        $why = sprintf('as Jira says: %s', $status);
        $this->log($ticket, NULL, 'moved', $from, $read['state'], $why, 'jira');
        $this->unit->raise(new TicketMoved($ticket, NULL, $from, $read['state'], $why, FALSE));
      }
      return 'changed';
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
   * A project's tickets, the queue's order.
   *
   * The ones a person placed come first, as placed; then by priority, then
   * by number.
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
      ->andWhere('t.removedAt IS NULL')
      ->setParameter('project', $projectId)
      ->orderBy('t.queueRank', 'DESC')
      ->addOrderBy('t.priority', 'DESC')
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
    return $query->getQuery()->getResult();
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
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who moves it.
   * @param string $reason
   *   Why.
   *
   * @return array<string, mixed>
   *   The ticket as it now stands.
   */
  public function move(int $projectId, string $key, string $to, ActorInterface $by, string $reason = ''): array {
    Members::within($projectId, $by);
    if (!$by->isManager()) {
      throw CockpitError::forbidden('a ticket moves on its run\'s events or on a manager\'s word: an agent\'s seat does not move one. Run it (droost run --ticket=<id>) and the cockpit moves it.');
    }
    $ticket = $this->lookup($projectId, $key);
    if ($ticket !== NULL && $ticket->fromJira() && $ticket->status !== $to && ($to === 'done' || $ticket->status === 'done')) {
      throw CockpitError::forbidden(sprintf('%s is read from Jira, and Jira is the truth: Jira says when a ticket is done and when it is open again. Close or reopen it there (%s), and the next read brings it here.', $ticket->key, $ticket->sourceUrl));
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
   *   Any of title, type, body, priority, extra (merged; null removes) and
   *   waits_on (the ids of the tickets it waits on; [] for none).
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who edits.
   *
   * @return array<string, mixed>
   *   The ticket as it now stands.
   */
  public function update(int $projectId, string $key, array $changes, ActorInterface $by): array {
    Members::within($projectId, $by);
    $ticket = $this->entity($projectId, $key);
    if ($ticket->fromJira()) {
      throw CockpitError::forbidden(self::editedInJira($ticket));
    }
    // Ready is the person's word to build it as it reads: from then on its
    // text is a manager's to change, so what starts is what they approved.
    if (!$by->isManager() && $ticket->status !== 'backlog') {
      throw CockpitError::forbidden(sprintf('%s is %s: an agent edits a ticket only while it is in the backlog, before a person said to build it. Comment on it.', $key, $ticket->status));
    }
    if (is_int($changes['priority'] ?? NULL) && !$by->isManager()) {
      throw CockpitError::forbidden('the order of the queue is a manager\'s: an agent\'s seat does not set a priority.');
    }
    if (is_array($changes['waits_on'] ?? NULL) && !$by->isManager()) {
      throw CockpitError::forbidden('what a ticket waits on decides when it starts, and that is a manager\'s: an agent\'s seat does not set it.');
    }
    // Looked up before anything is changed: a ticket it cannot wait on
    // refuses the whole edit.
    $waitsOn = is_array($changes['waits_on'] ?? NULL) ? $this->others($ticket, $changes['waits_on']) : NULL;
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
    if ($waitsOn !== NULL && $waitsOn !== $ticket->waitsOn) {
      $ticket->waitsOn = $waitsOn;
      $changed[] = 'what it waits on';
    }
    if ($changed === []) {
      throw CockpitError::invalid('nothing to change: give a title, type, body, priority, extra or waits_on.');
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
  public function comment(int $projectId, string $key, string $text, ActorInterface $by): array {
    Members::within($projectId, $by);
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
   * Places a ready ticket in the queue, on a manager's word.
   *
   * @param int $projectId
   *   The project.
   * @param string $key
   *   The ticket.
   * @param string $where
   *   One of top, up, down, bottom; or the id of the ticket to put it before.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who arranges.
   *
   * @return list<string>
   *   The queue as it now stands: the ready tickets' ids, the next first.
   */
  public function place(int $projectId, string $key, string $where, ActorInterface $by): array {
    Members::within($projectId, $by);
    if (!$by->isManager()) {
      throw CockpitError::forbidden('the order of the queue is a manager\'s: an agent\'s seat does not arrange it.');
    }
    $ticket = $this->entity($projectId, $key);
    if ($ticket->status !== 'ready') {
      throw CockpitError::conflict(sprintf('%s is %s: the queue holds the ready tickets.', $key, $ticket->status));
    }
    $queue = array_values(array_filter($this->entities($projectId, 'ready', NULL, NULL, 1000), static fn (Ticket $t): bool => $t->id !== $ticket->id));
    $at = array_search($ticket->id, array_map(static fn (Ticket $t): int => $t->id, $this->entities($projectId, 'ready', NULL, NULL, 1000)), TRUE);
    $at = is_int($at) ? $at : 0;
    $where = trim($where);
    if ($where === 'top') {
      $to = 0;
    }
    elseif ($where === 'bottom') {
      $to = count($queue);
    }
    elseif ($where === 'up') {
      $to = max(0, $at - 1);
    }
    elseif ($where === 'down') {
      $to = min(count($queue), $at + 1);
    }
    else {
      $to = NULL;
      foreach ($queue as $i => $other) {
        if ($other->key === $where) {
          $to = $i;
        }
      }
      if ($to === NULL) {
        throw CockpitError::invalid(sprintf('place it top, up, down or bottom, or before a ready ticket: "%s" is none of those.', $where));
      }
    }
    array_splice($queue, $to, 0, [$ticket]);
    // Every ready ticket gets its place, so the order holds as it is shown.
    $rank = count($queue);
    foreach ($queue as $placed) {
      $placed->queueRank = $rank--;
    }
    $ticket->updatedAt = Time::now();
    $this->unit->atomic(function () use ($ticket, $by, $to): void {
      $this->log($ticket, $by, 'edited', NULL, NULL, sprintf('place in the queue: %d', $to + 1));
      $this->unit->raise(new TicketChanged($ticket, $by, 'edited', 'place in the queue'));
    });
    return array_map(static fn (Ticket $t): string => $t->key, $queue);
  }

  /**
   * Hands a ticket to a seat, on a manager's word.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  public function assign(int $projectId, string $key, ?Seat $to, ActorInterface $by): array {
    Members::within($projectId, $by);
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
  public function release(int $projectId, string $key, ActorInterface $by, string $reason = ''): array {
    Members::within($projectId, $by);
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
  public function linkSpec(int $projectId, string $key, ?Spec $spec, ActorInterface $by): array {
    Members::within($projectId, $by);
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
   * Removes a ticket, on a person's word: it is hidden, and kept.
   *
   * Refused while another ticket waits on it, while it is in progress, and
   * while an agent's session is open on it; the refusal says what to do
   * first. A seat that holds it lets go of it. Its runs and sessions stay
   * on their own pages, and its id is never given to another ticket.
   *
   * @param int $projectId
   *   The project.
   * @param string $key
   *   The ticket.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes it: a person in the project.
   * @param string $reason
   *   Why, for the removals log.
   */
  public function remove(int $projectId, string $key, ActorInterface $by, string $reason = ''): Removal {
    Removals::byPerson($by);
    Members::within($projectId, $by);
    return $this->unit->atomic(function () use ($projectId, $key, $by, $reason): Removal {
      // The project's row first, as the queue takes it before it hands a
      // ticket over: a removal and a hand-over of the same ticket wait for
      // each other and never cross.
      $project = $this->unit->em->find(Project::class, $projectId, LockMode::PESSIMISTIC_WRITE);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
      $ticket = $this->locked('t.project = :project AND t.key = :key', ['project' => $projectId, 'key' => trim($key)]);
      if ($ticket === NULL) {
        throw CockpitError::notFound(sprintf('no ticket %s.', $key));
      }
      if ($ticket->status === 'in_progress') {
        throw CockpitError::conflict(sprintf('%s is in progress: move it on, or back to the queue, first.', $ticket->key));
      }
      $open = $this->unit->em->createQuery('SELECT s.id FROM ' . AgentSession::class . ' s WHERE s.project = :project AND s.ticketKey = :key AND s.status IN (:open) ORDER BY s.id')
        ->setParameter('project', $projectId)
        ->setParameter('key', $ticket->key)
        ->setParameter('open', AgentSession::OPEN)
        ->getSingleColumnResult();
      $open = array_map(static fn (mixed $one): string => is_scalar($one) ? (string) $one : '', $open);
      if ($open !== []) {
        throw CockpitError::conflict(sprintf(count($open) === 1 ? 'an agent\'s session is open on %s (session %s): stop that session first.' : 'agents\' sessions are open on %s (sessions %s): stop those sessions first.', $ticket->key, implode(', ', $open)));
      }
      $waiting = $this->waitingOn($ticket);
      if ($waiting !== []) {
        throw CockpitError::conflict(sprintf('%s %s on %s: take %s off what %s waits on first.', implode(', ', $waiting), count($waiting) === 1 ? 'waits' : 'wait', $ticket->key, $ticket->key, count($waiting) === 1 ? 'it' : 'each'));
      }
      $held = $ticket->assignee?->name;
      $ticket->assignee = NULL;
      $ticket->claimedAt = NULL;
      $ticket->queueRank = 0;
      $ticket->removedAt = Time::now();
      $ticket->removedBy = mb_substr($by->actorName(), 0, 190);
      $ticket->updatedAt = $ticket->removedAt;
      $this->log($ticket, $by, 'removed', NULL, NULL, trim($reason));
      return $this->removals->record(Removal::TICKET, $ticket->key, $ticket->title, $project, $by, $reason, $held === NULL ? '' : sprintf('%s let go of it', $held));
    });
  }

  /**
   * The ids of the tickets of its project that wait on a ticket.
   *
   * @return list<string>
   *   The ids, by number; removed tickets are not among them.
   */
  private function waitingOn(Ticket $ticket): array {
    // What a ticket waits on is kept as JSON: a quoted id finds the rows to
    // look at, and each is read to be sure.
    $candidates = $this->unit->em->createQuery('SELECT t FROM ' . Ticket::class . ' t WHERE t.project = :project AND t.removedAt IS NULL AND t.waitsOn LIKE :quoted ORDER BY t.number')
      ->setParameter('project', $ticket->project)
      ->setParameter('quoted', '%' . addcslashes((string) json_encode($ticket->key), '%_\\') . '%')
      ->getResult();
    $waiting = [];
    foreach ($candidates as $other) {
      if ($other->id !== $ticket->id && in_array($ticket->key, $other->waitsOn, TRUE)) {
        $waiting[] = $other->key;
      }
    }
    return $waiting;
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
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who sends it.
   *
   * @return array<string, mixed>
   *   The diff's numbers: files, additions, deletions, truncated.
   */
  public function putDiff(int $projectId, string $key, string $diff, string $base, string $head, ActorInterface $by): array {
    Members::within($projectId, $by);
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
   * A removed ticket's lines are kept and not given, nor those of a removed
   * project's tickets.
   *
   * @param int|list<int>|null $projectId
   *   One project, or some (none finds nothing), or NULL for every project.
   * @param int $limit
   *   At most this many.
   * @param \Droost\Cockpit\Entity\Seat|null $seat
   *   Only what one seat did, and what droost did in that seat's runs.
   *
   * @return list<\Droost\Cockpit\Entity\TicketLog>
   *   The entries, each with its ticket.
   */
  public function activity(int|array|null $projectId, int $limit = 50, ?Seat $seat = NULL): array {
    if ($projectId === []) {
      return [];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('l', 't')
      ->from(TicketLog::class, 'l')
      ->join('l.ticket', 't')
      ->join('t.project', 'p')
      ->where('t.removedAt IS NULL')
      ->andWhere('p.removedAt IS NULL')
      ->orderBy('l.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projectId !== NULL) {
      $query->andWhere('t.project IN (:projects)')->setParameter('projects', (array) $projectId);
    }
    if ($seat !== NULL) {
      $query->andWhere('l.seat = :seat')->setParameter('seat', $seat);
    }
    return $query->getQuery()->getResult();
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
      'waits_on' => $ticket->waitsOn,
      'created_at' => Time::text($ticket->createdAt),
      'updated_at' => Time::text($ticket->updatedAt),
    ] + ($ticket->fromJira() ? [
      'source' => [
        'from' => 'jira',
        'status' => $ticket->sourceStatus,
        'url' => $ticket->sourceUrl,
        'read_at' => Time::text($ticket->readAt()),
        'note' => 'Read from Jira, which is the truth: it is not edited here.',
      ],
    ] : []);
  }

  /**
   * The tickets one waits on, as given: each one there, and not itself.
   *
   * @param \Droost\Cockpit\Entity\Ticket $ticket
   *   The ticket that waits.
   * @param array<mixed> $given
   *   The ids.
   *
   * @return list<string>
   *   The ids, each once.
   */
  private function others(Ticket $ticket, array $given): array {
    $keys = [];
    foreach ($given as $one) {
      $key = is_string($one) ? trim($one) : '';
      if ($key === '' || in_array($key, $keys, TRUE)) {
        continue;
      }
      $other = $this->lookup($ticket->project->id, $key);
      if ($other === NULL) {
        throw CockpitError::invalid(sprintf('no ticket %s to wait on.', $key));
      }
      if ($other->id === $ticket->id) {
        throw CockpitError::invalid('a ticket does not wait on itself.');
      }
      if (in_array($ticket->key, $other->waitsOn, TRUE)) {
        throw CockpitError::invalid(sprintf('%s waits on %s already: the two would wait on each other.', $other->key, $ticket->key));
      }
      $keys[] = $other->key;
    }
    if (count($keys) > 20) {
      throw CockpitError::invalid('a ticket waits on 20 others at most.');
    }
    return $keys;
  }

  /**
   * A ticket's entity, or NULL; a removed ticket is not found.
   */
  private function lookup(int $projectId, string $key): ?Ticket {
    return $this->unit->em->getRepository(Ticket::class)->findOneBy([
      'project' => $projectId,
      'key' => trim($key),
      'removedAt' => NULL,
    ]);
  }

  /**
   * The first ticket a condition finds, its row locked and read afresh.
   *
   * A removed ticket is never found.
   *
   * @param string $where
   *   The condition, in DQL over `t`.
   * @param array<string, int|string> $params
   *   Its values.
   */
  private function locked(string $where, array $params): ?Ticket {
    $query = $this->unit->em->createQuery('SELECT t FROM ' . Ticket::class . ' t WHERE t.removedAt IS NULL AND (' . $where . ') ORDER BY t.queueRank DESC, t.priority DESC, t.number ASC')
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
  private function transition(int $projectId, string $key, string $to, ?ActorInterface $by, string $actor, string $reason, bool $byRun): Ticket {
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
        $ticket->queueRank = 0;
      }
      $this->log($ticket, $by, 'moved', $from, $to, $reason, $actor);
      $this->unit->raise(new TicketMoved($ticket, $by, $from, $to, $reason, $byRun));
      return $ticket;
    });
  }

  /**
   * Appends to a ticket's log.
   */
  private function log(Ticket $ticket, ?ActorInterface $by, string $kind, ?string $from, ?string $to, string $text, ?string $actor = NULL): void {
    $entry = new TicketLog($ticket, mb_substr($actor ?? ($by === NULL ? 'cockpit' : $by->actorName()), 0, 190), $kind, $text);
    $entry->seat = $by instanceof Seat ? $by : NULL;
    $entry->user = $by instanceof User ? $by : NULL;
    $entry->fromStatus = $from;
    $entry->toStatus = $to;
    $this->unit->em->persist($entry);
  }

}
