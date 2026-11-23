<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\NavItem;
use Droost\Cockpit\Extension\NavProviderInterface;

/**
 * An extension's navigation link.
 */
final class CalendarNav implements NavProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function items(?Project $project): iterable {
    yield new NavItem('Release calendar', 'cockpit_extensions', [], 'clock', 'Release', 0);
  }

}
