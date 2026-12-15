<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Event\Removed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * An extension's listener: keeps what it heard was removed.
 *
 * The place an extension would take a removed thing off a page of its own.
 */
final class RemovalListener {

  /**
   * What was heard, as "kind name in project by actor".
   *
   * @var list<string>
   */
  public array $heard = [];

  /**
   * Notes a removal.
   */
  #[AsEventListener]
  public function onRemoved(Removed $event): void {
    $removal = $event->removal;
    $this->heard[] = sprintf('%s %s in %s by %s', $removal->kind, $removal->name, $removal->projectSlug === '' ? 'no project' : $removal->projectSlug, $event->actor->actorName());
  }

}
