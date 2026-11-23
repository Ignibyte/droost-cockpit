<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Event\TicketMoved;
use Droost\Cockpit\Event\TicketMoving;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * An extension's listener: a ticket marked [frozen] is not accepted as done.
 *
 * It also keeps the moves it was told of, so a test can see when it was.
 */
final class FreezeListener {

  /**
   * The moves heard, as "KEY from>to".
   *
   * @var list<string>
   */
  public array $heard = [];

  /**
   * Refuses a frozen ticket's move to done.
   */
  #[AsEventListener]
  public function onMoving(TicketMoving $event): void {
    if ($event->to === 'done' && str_contains($event->ticket->title, '[frozen]')) {
      $event->refuse(sprintf('%s is frozen until the release: an extension says so.', $event->ticket->key));
    }
  }

  /**
   * Notes a move that was kept.
   */
  #[AsEventListener]
  public function onMoved(TicketMoved $event): void {
    $this->heard[] = sprintf('%s %s>%s', $event->ticket->key, $event->from, $event->to);
  }

}
