<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\Entity\Seat;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One thing the cockpit looks at to say how an agent is.
 *
 * An agent's health is the worst of what its checks find. The cockpit's own
 * checks are each one of these, and an extension adds one by having a class
 * that implements this.
 */
#[AutoconfigureTag('cockpit.health_check')]
interface HealthCheckInterface {

  /**
   * What the check finds for a seat, or NULL when it has nothing to say.
   */
  public function check(Seat $seat): ?HealthFinding;

}
