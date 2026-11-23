<?php

declare(strict_types=1);

namespace Droost\Cockpit\Readiness;

use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\ReadinessCheckInterface;
use Droost\Cockpit\Extension\ReadinessFinding;

/**
 * The ticket says what is wanted: it has text, or a spec that does.
 */
final class DescribedCheck implements ReadinessCheckInterface {

  /**
   * The fewest words of text that say something.
   */
  public const WORDS = 5;

  /**
   * {@inheritdoc}
   */
  public function check(Ticket $ticket): ?ReadinessFinding {
    if ($ticket->spec !== NULL) {
      return NULL;
    }
    $words = preg_split('/\s+/u', trim($ticket->body), -1, PREG_SPLIT_NO_EMPTY);
    $count = $words === FALSE ? 0 : count($words);
    if ($count >= self::WORDS) {
      return ReadinessFinding::pass('It says what is wanted.');
    }
    return ReadinessFinding::fail(
      $count === 0 ? 'It has a title and no text: an agent would have to guess what is wanted.' : 'Its text is a few words: an agent would have to guess what is wanted.',
      'Write on the ticket what is wanted and how to tell it is done, or link the spec it builds.',
    );
  }

}
