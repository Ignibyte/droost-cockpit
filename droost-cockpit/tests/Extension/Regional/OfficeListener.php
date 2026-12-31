<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Event\TicketCreated;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The extension's listener: it hears of a ticket filed in any project.
 */
final class OfficeListener {

  /**
   * Each ticket heard of, as "project KEY".
   *
   * @var list<string>
   */
  public array $heard = [];

  /**
   * Notes a ticket that was filed.
   */
  #[AsEventListener]
  public function onCreated(TicketCreated $event): void {
    $this->heard[] = $event->ticket->project->slug . ' ' . $event->ticket->key;
  }

}
