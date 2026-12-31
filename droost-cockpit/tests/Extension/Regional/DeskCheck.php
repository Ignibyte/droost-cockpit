<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthCheckInterface;
use Droost\Cockpit\Extension\HealthFinding;

/**
 * The extension's health check: it has a line for every seat it is asked of.
 */
final class DeskCheck implements HealthCheckInterface {

  /**
   * The name of each seat the cockpit asked it about.
   *
   * @var list<string>
   */
  public array $asked = [];

  /**
   * {@inheritdoc}
   */
  public function check(Seat $seat): HealthFinding {
    $this->asked[] = $seat->name;
    return new HealthFinding(HealthFinding::WARN, 'Its office has no desk for it.');
  }

}
