<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\ReadinessCheckInterface;
use Droost\Cockpit\Extension\ReadinessFinding;

/**
 * The extension's check before a ticket starts: [office closed] holds it.
 */
final class OfficeCheck implements ReadinessCheckInterface {

  /**
   * Each ticket the cockpit asked it about, as "project KEY".
   *
   * @var list<string>
   */
  public array $asked = [];

  /**
   * {@inheritdoc}
   */
  public function check(Ticket $ticket): ?ReadinessFinding {
    $this->asked[] = $ticket->project->slug . ' ' . $ticket->key;
    return str_contains($ticket->title, '[office closed]')
      ? ReadinessFinding::fail('Its office is closed.', 'It starts by itself once the office opens.')
      : NULL;
  }

}
