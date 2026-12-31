<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthFinding;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * How an agent is: what every health check finds for its seat.
 */
final class Health {

  /**
   * What an agent can be called, the worst first.
   */
  public const STATUSES = ['blocked', 'offline', 'stale', 'idle', 'online', 'working'];

  /**
   * Constructs the service.
   *
   * @param iterable<\Droost\Cockpit\Extension\HealthCheckInterface> $checks
   *   The checks.
   * @param \Droost\Cockpit\Domain\Extensions $extensions
   *   Which projects an extension that is for projects is on for.
   */
  public function __construct(
    #[AutowireIterator('cockpit.health_check')]
    private readonly iterable $checks,
    private readonly Extensions $extensions,
  ) {}

  /**
   * A seat's health.
   *
   * @return array{status: string, level: string, findings: list<\Droost\Cockpit\Extension\HealthFinding>}
   *   What to call it (one of STATUSES), how bad its worst finding is (ok,
   *   warn or danger), and the findings.
   */
  public function of(Seat $seat): array {
    $findings = [];
    foreach ($this->checks as $check) {
      // An extension that is off for the seat's project is not asked; nor,
      // for a seat bound to none, one that is on for no project it reaches.
      if (!$this->extensions->askedOf($check, $seat)) {
        continue;
      }
      $finding = $check->check($seat);
      if ($finding !== NULL) {
        $findings[] = $finding;
      }
    }
    $order = [HealthFinding::OK => 0, HealthFinding::WARN => 1, HealthFinding::DANGER => 2];
    $level = HealthFinding::OK;
    $status = NULL;
    foreach ($findings as $finding) {
      if (($order[$finding->level] ?? 0) > $order[$level]) {
        $level = $finding->level;
      }
      // Among the names the findings give, the worst one stands.
      if ($finding->status !== NULL && ($status === NULL || array_search($finding->status, self::STATUSES, TRUE) < array_search($status, self::STATUSES, TRUE))) {
        $status = $finding->status;
      }
    }
    return ['status' => $status ?? 'offline', 'level' => $level, 'findings' => $findings];
  }

}
