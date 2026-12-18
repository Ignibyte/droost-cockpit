<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;
use Droost\Cockpit\Support\Time;

/**
 * A ticket: one piece of work, owned by the cockpit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'tickets')]
#[ORM\UniqueConstraint(name: 'tickets_key', columns: ['project_id', 'ticket_key'])]
#[ORM\Index(name: 'tickets_queue', columns: ['project_id', 'status', 'priority', 'number'])]
class Ticket {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * One of backlog, ready, in_progress, review, done.
   */
  #[ORM\Column(length: 16)]
  public string $status = 'backlog';

  /**
   * Higher is sooner.
   */
  #[ORM\Column(type: Types::SMALLINT)]
  public int $priority = 0;

  /**
   * Its place in the queue as a person arranged it: higher is sooner.
   *
   * 0 for a ticket nobody placed, which comes after the placed ones, by
   * priority and then number.
   */
  #[ORM\Column]
  public int $queueRank = 0;

  /**
   * The tickets this one waits on, by their ids: it starts when each is done.
   *
   * @var list<string>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $waitsOn = [];

  /**
   * Its text, Markdown.
   */
  #[ORM\Column(type: Types::TEXT, length: 16777215)]
  public string $body = '';

  /**
   * Any other fields.
   *
   * @var array<string, mixed>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $extra = [];

  /**
   * The seat that holds it.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(name: 'assignee_seat_id', onDelete: 'SET NULL')]
  public ?Seat $assignee = NULL;

  /**
   * When that seat took it or was handed it.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $claimedAt = NULL;

  /**
   * The spec it builds, when it names one.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?Spec $spec = NULL;

  /**
   * Where it was read from: `jira`, or '' for a ticket of the cockpit's own.
   */
  #[ORM\Column(length: 16)]
  public string $source = '';

  /**
   * When it was last read from there.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $sourceReadAt = NULL;

  /**
   * Its status there, in that place's own name for it.
   */
  #[ORM\Column(length: 190)]
  public string $sourceStatus = '';

  /**
   * The kind of status that is, as last read: new, indeterminate or done.
   */
  #[ORM\Column(length: 16)]
  public string $sourceCategory = '';

  /**
   * Its address there.
   */
  #[ORM\Column(length: 255)]
  public string $sourceUrl = '';

  /**
   * Who filed it, by name.
   */
  #[ORM\Column(length: 190)]
  public string $createdBy = '';

  /**
   * When it was filed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When it last changed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $updatedAt;

  /**
   * When a person removed it: from then on it is on no page and in no answer.
   *
   * The row is kept, with its log and its diff, and its id is never given
   * to another ticket.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $removedAt = NULL;

  /**
   * Who removed it, by name.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $removedBy = NULL;

  public function __construct(
    /**
     * Its project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * Its number in the project.
     */
    #[ORM\Column]
    public int $number,
    /**
     * Its id as people write it, e.g. TICKET-12.
     */
    #[ORM\Column(name: 'ticket_key', length: 64)]
    public string $key,
    /**
     * Its title.
     */
    #[ORM\Column(length: 255)]
    public string $title,
    /**
     * What kind of work: feature, bug, chore, spike, docs.
     */
    #[ORM\Column(length: 32)]
    public string $type,
  ) {
    $this->createdAt = Time::now();
    $this->updatedAt = $this->createdAt;
  }

  /**
   * Whether it is read from Jira, in a project that reads Jira now.
   *
   * A project that was turned off again keeps where its tickets came from,
   * and they are ordinary tickets until it is turned on.
   */
  public function fromJira(): bool {
    return $this->source === 'jira' && $this->project->readsJira();
  }

  /**
   * When it was last read from Jira: itself, or with its project.
   *
   * A read of the project asks for what changed since the last, so a ticket
   * it did not name was as the cockpit has it then.
   */
  public function readAt(): ?\DateTimeImmutable {
    $project = $this->project->jiraReadAt;
    return $project !== NULL && ($this->sourceReadAt === NULL || $project > $this->sourceReadAt) ? $project : $this->sourceReadAt;
  }

}
