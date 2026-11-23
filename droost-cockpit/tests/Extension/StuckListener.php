<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Event\SessionStuck;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * An extension's listener: keeps what the cockpit said of a stuck session.
 *
 * The place an extension would send a person a message.
 */
final class StuckListener {

  /**
   * What was heard, as "kind paused|flagged".
   *
   * @var list<string>
   */
  public array $heard = [];

  /**
   * Notes a session the cockpit found stuck.
   */
  #[AsEventListener]
  public function onStuck(SessionStuck $event): void {
    $this->heard[] = sprintf('%s %s', $event->kind, $event->paused ? 'paused' : 'flagged');
  }

}
