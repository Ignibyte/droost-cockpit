<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;

/**
 * A run event as droost relayed it (droost.run-event/1).
 *
 * Kept once each by its event_id within a project. The cockpit writes these
 * rows itself, with one statement that skips a duplicate, so this class is
 * for reading them.
 */
#[ORM\Entity(readOnly: TRUE)]
#[ORM\Table(name: 'events')]
#[ORM\UniqueConstraint(name: 'events_event', columns: ['project_id', 'event_id'])]
#[ORM\Index(name: 'events_run', columns: ['project_id', 'run_id', 'id'])]
#[ORM\Index(name: 'events_item', columns: ['project_id', 'work_item_id', 'id'])]
class RunEvent {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The project whose log it is from.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
  public Project $project;

  /**
   * The seat that sent it.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?Seat $seat = NULL;

  /**
   * Its id in the project's log.
   */
  #[ORM\Column(length: 64)]
  public string $eventId;

  /**
   * Its place in the project's log.
   */
  #[ORM\Column]
  public int $seq = 0;

  /**
   * The run it belongs to.
   */
  #[ORM\Column(length: 100)]
  public string $runId;

  /**
   * The ticket the run is for.
   */
  #[ORM\Column(length: 64, nullable: TRUE)]
  public ?string $workItemId = NULL;

  /**
   * What happened: run.started, phase.attempted, question.asked.
   */
  #[ORM\Column(length: 64)]
  public string $type;

  /**
   * When, as the project wrote it.
   */
  #[ORM\Column(length: 40)]
  public string $at;

  /**
   * The event's own record.
   *
   * @var array<string, mixed>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $payload = [];

  /**
   * When the cockpit got it.
   */
  #[ORM\Column]
  public \DateTimeImmutable $receivedAt;

}
