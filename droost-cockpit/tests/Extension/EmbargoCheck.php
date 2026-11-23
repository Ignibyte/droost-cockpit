<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\ReadinessCheckInterface;
use Droost\Cockpit\Extension\ReadinessFinding;

/**
 * An extension's readiness check: a ticket marked [embargo] does not start.
 */
final class EmbargoCheck implements ReadinessCheckInterface {

  /**
   * {@inheritdoc}
   */
  public function check(Ticket $ticket): ?ReadinessFinding {
    return str_contains($ticket->title, '[embargo]')
      ? ReadinessFinding::fail('It is under embargo until the announcement.', 'It starts by itself once the embargo is lifted.')
      : NULL;
  }

}
