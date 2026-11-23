<?php

declare(strict_types=1);

namespace Droost\Cockpit\Readiness;

use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\ReadinessCheckInterface;
use Droost\Cockpit\Extension\ReadinessFinding;

/**
 * The spec the ticket builds is approved: not a draft, not retired.
 */
final class SpecCheck implements ReadinessCheckInterface {

  /**
   * {@inheritdoc}
   */
  public function check(Ticket $ticket): ?ReadinessFinding {
    $spec = $ticket->spec;
    if ($spec === NULL) {
      return NULL;
    }
    if ($spec->status === 'approved') {
      return ReadinessFinding::pass(sprintf('Its spec %s is approved.', $spec->slug));
    }
    return ReadinessFinding::fail(
      sprintf('Its spec %s is %s.', $spec->slug, $spec->status === 'draft' ? 'a draft' : $spec->status),
      $spec->status === 'draft' ? 'Read the spec and approve it, or change it first.' : 'Link a spec that stands, or none.',
    );
  }

}
