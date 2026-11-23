<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthCheckInterface;
use Droost\Cockpit\Extension\HealthFinding;

/**
 * An extension's health check.
 */
final class SlowCheck implements HealthCheckInterface {

  /**
   * {@inheritdoc}
   */
  public function check(Seat $seat): ?HealthFinding {
    return $seat->host === 'old-laptop' ? new HealthFinding(HealthFinding::WARN, 'It runs on the old laptop, which is slow.') : NULL;
  }

}
