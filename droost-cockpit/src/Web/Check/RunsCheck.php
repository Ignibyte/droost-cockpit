<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Check;

use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthCheckInterface;
use Droost\Cockpit\Extension\HealthFinding;

/**
 * The seat's runs under way.
 *
 * It finds one that waits on a person, and one that keeps failing its gates.
 */
final class RunsCheck implements HealthCheckInterface {

  /**
   * From this many attempts at one phase, a run is worth a look.
   */
  public const ATTEMPTS = 4;

  public function __construct(private readonly Runs $runs) {}

  /**
   * {@inheritdoc}
   */
  public function check(Seat $seat): ?HealthFinding {
    $waiting = [];
    $failing = [];
    foreach ($this->runs->entities($seat->projectId(), 'active', NULL, 50) as $run) {
      if ($run->seat?->id !== $seat->id) {
        continue;
      }
      if ($run->status === 'waiting') {
        $waiting[] = $run->ticketKey ?? $run->runId;
      }
      elseif ($run->attempts >= self::ATTEMPTS && $run->failing !== []) {
        $failing[] = sprintf('%s (%s, attempt %d)', $run->ticketKey ?? $run->runId, $run->phase, $run->attempts);
      }
    }
    if ($waiting !== []) {
      return new HealthFinding(HealthFinding::WARN, sprintf('Waiting on a person: %s.', implode(', ', $waiting)));
    }
    if ($failing !== []) {
      return new HealthFinding(HealthFinding::WARN, sprintf('Gates keep failing: %s.', implode(', ', $failing)));
    }
    return NULL;
  }

}
