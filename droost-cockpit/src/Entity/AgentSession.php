<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * One agent session a supervisor hosts: a seat working, usually on a ticket.
 *
 * The supervisor says how it stands on every sync. The cockpit keeps that,
 * and what a person asked of the session in between.
 */
#[ORM\Entity]
#[ORM\Table(name: 'agent_sessions')]
#[ORM\Index(name: 'agent_sessions_open', columns: ['project_id', 'status'])]
#[ORM\Index(name: 'agent_sessions_ticket', columns: ['project_id', 'ticket_key'])]
class AgentSession {

  /**
   * The states of a session that has not ended.
   */
  public const OPEN = ['starting', 'running', 'waiting', 'idle', 'paused'];

  /**
   * The states of one that has.
   */
  public const ENDED = ['done', 'stopped', 'error'];

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * One of OPEN or ENDED.
   */
  #[ORM\Column(length: 16)]
  public string $status = 'starting';

  /**
   * The agent session's own id, once the supervisor knows it.
   */
  #[ORM\Column(length: 100)]
  public string $agentSessionId = '';

  /**
   * The model it runs on.
   */
  #[ORM\Column(length: 100)]
  public string $model = '';

  /**
   * How it treats a step nobody allowed: default, acceptEdits or auto.
   */
  #[ORM\Column(length: 32)]
  public string $permissionMode = '';

  /**
   * The agent's own last words.
   */
  #[ORM\Column(type: Types::TEXT)]
  public string $lastText = '';

  /**
   * One line on how it ended, from its report.
   */
  #[ORM\Column(length: 500)]
  public string $headline = '';

  /**
   * Its report, Markdown, written as it ended.
   */
  #[ORM\Column(type: Types::TEXT, length: 16777215)]
  public string $report = '';

  /**
   * What the agent's work has cost, in US dollars.
   */
  #[ORM\Column]
  public float $costUsd = 0.0;

  /**
   * What writing its journal has cost, in US dollars.
   */
  #[ORM\Column]
  public float $narratorCostUsd = 0.0;

  /**
   * How many turns it has taken.
   */
  #[ORM\Column]
  public int $turns = 0;

  /**
   * How many times a person stepped in: an answer, a message, a pause.
   */
  #[ORM\Column]
  public int $interventions = 0;

  /**
   * The command a person runs to work in a paused session by hand.
   */
  #[ORM\Column(length: 500)]
  public string $breakGlass = '';

  /**
   * When it was opened.
   */
  #[ORM\Column]
  public \DateTimeImmutable $startedAt;

  /**
   * When its supervisor last synced.
   */
  #[ORM\Column]
  public \DateTimeImmutable $heartbeatAt;

  /**
   * When it ended.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $endedAt = NULL;

  public function __construct(
    /**
     * Its project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * The seat whose supervisor hosts it.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Seat $seat,
    /**
     * The ticket it works on, when it works on one.
     */
    #[ORM\Column(length: 64, nullable: TRUE)]
    public ?string $ticketKey,
    /**
     * A few words for it.
     */
    #[ORM\Column(length: 255)]
    public string $title,
    /**
     * The directory it works in, on its own machine.
     */
    #[ORM\Column(length: 500)]
    public string $cwd,
    /**
     * The machine it runs on, as that machine names itself.
     */
    #[ORM\Column(length: 190)]
    public string $host,
  ) {
    $this->startedAt = Time::now();
    $this->heartbeatAt = $this->startedAt;
  }

  /**
   * Whether it has not ended.
   */
  public function isOpen(): bool {
    return in_array($this->status, self::OPEN, TRUE);
  }

}
