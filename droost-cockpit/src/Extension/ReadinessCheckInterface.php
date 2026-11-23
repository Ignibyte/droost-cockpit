<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\Entity\Ticket;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One thing the cockpit looks at before it gives an agent a ticket to start.
 *
 * A ready ticket is given to an agent only when every check passes it. One
 * that fails stays in the queue, with what is missing shown beside it, and
 * the tickets after it are not held up. The cockpit's own checks are each
 * one of these, and an extension adds one by having a class that implements
 * this.
 */
#[AutoconfigureTag('cockpit.readiness_check')]
interface ReadinessCheckInterface {

  /**
   * What the check finds for a ticket, or NULL when it has nothing to say.
   */
  public function check(Ticket $ticket): ?ReadinessFinding;

}
