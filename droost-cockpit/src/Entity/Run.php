<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;

/**
 * A droost run as its events describe it.
 *
 * Derived: every column can be rebuilt from the events.
 */
#[ORM\Entity]
#[ORM\Table(name: 'runs')]
#[ORM\UniqueConstraint(name: 'runs_run', columns: ['project_id', 'run_id'])]
#[ORM\Index(name: 'runs_status', columns: ['project_id', 'status'])]
#[ORM\Index(name: 'runs_ticket', columns: ['project_id', 'ticket_key'])]
class Run {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The seat whose run it is.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?Seat $seat = NULL;

  /**
   * One of running, waiting, completed, reset, abandoned.
   */
  #[ORM\Column(length: 16)]
  public string $status = 'running';

  /**
   * The phase it is in.
   */
  #[ORM\Column(length: 64)]
  public string $phase = '';

  /**
   * How many attempts its phase has had.
   */
  #[ORM\Column]
  public int $attempts = 0;

  /**
   * The gates failing now.
   *
   * @var list<array<string, mixed>>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $failing = [];

  /**
   * What it started with: preset, mode, effort.
   *
   * @var array<string, mixed>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $levers = [];

  /**
   * How it ended.
   *
   * @var array<string, mixed>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $outcome = [];

  /**
   * When it ended, as the project wrote it.
   */
  #[ORM\Column(length: 40, nullable: TRUE)]
  public ?string $endedAt = NULL;

  /**
   * When its latest event happened.
   */
  #[ORM\Column(length: 40)]
  public string $lastEventAt;

  public function __construct(
    /**
     * Its project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * Its id in the project.
     */
    #[ORM\Column(length: 100)]
    public string $runId,
    /**
     * Either run or intake.
     */
    #[ORM\Column(length: 16)]
    public string $kind,
    /**
     * The ticket it is for.
     */
    #[ORM\Column(length: 64, nullable: TRUE)]
    public ?string $ticketKey,
    /**
     * When it started, as the project wrote it.
     */
    #[ORM\Column(length: 40)]
    public string $startedAt,
  ) {
    $this->lastEventAt = $startedAt;
  }

}
