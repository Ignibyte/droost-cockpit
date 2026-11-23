<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Entity\KnowledgeEntry;

/**
 * Someone wrote an entry down.
 */
final class KnowledgeAdded {

  public function __construct(public readonly KnowledgeEntry $entry) {}

}
