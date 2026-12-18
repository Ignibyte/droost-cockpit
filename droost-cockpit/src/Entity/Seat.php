<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;
use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Support\Time;

/**
 * One program that talks to the cockpit: an agent, or a desktop app.
 *
 * A manager is a person's desktop app: it may do everything, in every
 * project when it is bound to none. An agent works tickets in one project:
 * it reads, files, claims and comments, and never moves a ticket, since a
 * ticket moves on its run's events or on a person's word.
 *
 * A manager's seat may belong to a person: the one an app they let in signs
 * in to (Connectors). It reaches what its person reaches, asked each time,
 * and has no token of its own.
 */
#[ORM\Entity]
#[ORM\Table(name: 'seats')]
#[ORM\UniqueConstraint(name: 'seats_name', columns: ['name', 'live'])]
class Seat implements ActorInterface {

  public const MANAGER = 'manager';
  public const AGENT = 'agent';
  public const ROLES = [self::MANAGER, self::AGENT];

  public const CLAUDE_CODE = 'claude-code';
  public const CODEX = 'codex';

  /**
   * The agents an agent's seat's supervisor may start.
   */
  public const AGENTS = [self::CLAUDE_CODE, self::CODEX];

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When it was made.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When it last talked to the cockpit.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $lastSeenAt = NULL;

  /**
   * When it was ended; its token stopped working then.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $revokedAt = NULL;

  /**
   * Who ended it, by name.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $revokedBy = NULL;

  /**
   * TRUE while it has not been ended, and NULL once it is.
   *
   * Its name is unique among the seats that have not been ended: the unique
   * index holds this beside the name, and does not compare NULLs, so an
   * ended seat keeps its name, shown on its old sessions, and frees it.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?bool $live = TRUE;

  /**
   * What it last said it was doing: idle, working, waiting, blocked.
   */
  #[ORM\Column(length: 16)]
  public string $state = '';

  /**
   * One line it gave with that.
   */
  #[ORM\Column(length: 255)]
  public string $stateNote = '';

  /**
   * When it last said so.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $stateAt = NULL;

  /**
   * What it said about itself: its machine, its version, its command.
   *
   * @var array<string, mixed>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $about = [];

  /**
   * Which agent its supervisor starts: claude-code or codex.
   *
   * A manager's seat hosts no agent, and keeps the default. The free-text
   * host describes a seat for a person; this is what the supervisor reads.
   */
  #[ORM\Column(length: 16, options: ['default' => self::CLAUDE_CODE])]
  public string $agent = self::CLAUDE_CODE;

  /**
   * What one session of an agent's seat may cost in US dollars, or NULL.
   *
   * NULL until a person sets it, and NULL is no limit. The queue gives it
   * to the supervisor with each ticket, and the supervisor pauses a session
   * that has cost that much.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?float $sessionBudgetUsd = NULL;

  /**
   * The person it belongs to, when an app they let in signs in to it.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'CASCADE')]
  public ?User $owner = NULL;

  public function __construct(
    /**
     * Its name, unique among the seats that have not been ended.
     */
    #[ORM\Column(length: 100)]
    public string $name,
    /**
     * Either manager or agent.
     */
    #[ORM\Column(length: 16)]
    public string $role,
    /**
     * The project it is bound to; none only for a manager.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Project $project,
    /**
     * What sits in it: claude-desktop, codex, claude-code.
     */
    #[ORM\Column(length: 40)]
    public string $host,
    /**
     * The sha256 of its token.
     */
    #[ORM\Column(length: 64, unique: TRUE, options: ['fixed' => TRUE])]
    public string $tokenHash,
  ) {
    $this->createdAt = Time::now();
  }

  /**
   * The id of the project it is bound to, or NULL.
   */
  public function projectId(): ?int {
    return $this->project?->id;
  }

  /**
   * {@inheritdoc}
   */
  public function actorName(): string {
    return $this->name;
  }

  /**
   * {@inheritdoc}
   */
  public function isManager(): bool {
    return $this->role === self::MANAGER;
  }

  /**
   * {@inheritdoc}
   */
  public function isPerson(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function mayUse(int $projectId): bool {
    // A person's seat answers as its person, read again at each request: a
    // person taken out of a project takes their app out with them.
    if ($this->owner !== NULL) {
      return $this->owner->mayUse($projectId);
    }
    return $this->project === NULL ? $this->isManager() : $this->project->id === $projectId;
  }

}
