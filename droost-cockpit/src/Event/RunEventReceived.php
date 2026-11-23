<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Run;
use Droost\Cockpit\Entity\Seat;

/**
 * A project relayed a run event the cockpit did not have yet.
 *
 * `type` is droost's own (run.started, phase.attempted, question.asked,
 * run.completed and the rest), and `payload` is the event's record as the
 * project wrote it.
 */
final class RunEventReceived {

  /**
   * Constructs the event.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param \Droost\Cockpit\Entity\Seat|null $seat
   *   The seat that sent it.
   * @param \Droost\Cockpit\Entity\Run|null $run
   *   The run as it stands after this event.
   * @param string $type
   *   The event's type.
   * @param array<string, mixed> $payload
   *   Its payload.
   * @param string|null $ticket
   *   The ticket the run is for.
   */
  public function __construct(
    public readonly Project $project,
    public readonly ?Seat $seat,
    public readonly ?Run $run,
    public readonly string $type,
    public readonly array $payload,
    public readonly ?string $ticket,
  ) {}

}
