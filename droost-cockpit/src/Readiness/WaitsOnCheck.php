<?php

declare(strict_types=1);

namespace Droost\Cockpit\Readiness;

use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\ReadinessCheckInterface;
use Droost\Cockpit\Extension\ReadinessFinding;

/**
 * Every ticket this one waits on is done.
 */
final class WaitsOnCheck implements ReadinessCheckInterface {

  public function __construct(private readonly Tickets $tickets) {}

  /**
   * {@inheritdoc}
   */
  public function check(Ticket $ticket): ?ReadinessFinding {
    if ($ticket->waitsOn === []) {
      return NULL;
    }
    $open = [];
    foreach ($ticket->waitsOn as $key) {
      $other = $this->tickets->find($ticket->project->id, $key);
      if ($other === NULL) {
        $open[] = sprintf('%s (no such ticket)', $key);
      }
      elseif ($other['status'] !== 'done') {
        $open[] = sprintf('%s (%s)', $key, str_replace('_', ' ', is_string($other['status']) ? $other['status'] : ''));
      }
    }
    if ($open === []) {
      return ReadinessFinding::pass(sprintf('What it waits on is done: %s.', implode(', ', $ticket->waitsOn)));
    }
    return ReadinessFinding::fail(
      sprintf('It waits on %s.', implode(', ', $open)),
      'It starts by itself when those are done. To start it sooner, take them off the ticket.',
    );
  }

}
