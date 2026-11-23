<?php

declare(strict_types=1);

namespace Droost\Cockpit\Readiness;

use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\ReadinessCheckInterface;
use Droost\Cockpit\Extension\ReadinessFinding;

/**
 * No agent has started the ticket and let go of it without a run.
 *
 * An agent that takes a ticket and starts no run lets go of it, and says
 * why. Given out again as it is, the ticket would be started over and over.
 * It stays back until a manager does something with it: hands it to an
 * agent, places it in the queue, edits it or moves it.
 */
final class GaveUpCheck implements ReadinessCheckInterface {

  public function __construct(private readonly Tickets $tickets) {}

  /**
   * {@inheritdoc}
   */
  public function check(Ticket $ticket): ?ReadinessFinding {
    foreach (array_reverse($this->tickets->logs($ticket, 30)) as $entry) {
      $agents = $entry->seat !== NULL && !$entry->seat->isManager();
      if ($entry->kind === 'released' && $agents) {
        return ReadinessFinding::fail(
          sprintf('%s took it and let go of it%s.', $entry->actor, $entry->body !== '' ? ': ' . rtrim($entry->body, '.') : ' without a run'),
          'Look at what happened, on the ticket. Then hand it to an agent or place it in the queue again, and it starts.',
        );
      }
      // What an agent or the workflow wrote does not count as a person
      // having looked; anything a manager did does.
      if (!$agents && $entry->kind !== 'note') {
        return NULL;
      }
    }
    return NULL;
  }

}
