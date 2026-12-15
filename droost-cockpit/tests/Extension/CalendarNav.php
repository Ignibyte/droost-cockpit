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
   * The slug of each project the cockpit handed it, in order; '' for none.
   *
   * @var list<string>
   */
  public array $handed = [];

  /**
   * {@inheritdoc}
   */
  public function items(?Project $project): iterable {
    $this->handed[] = $project === NULL ? '' : $project->slug;
    yield new NavItem('Release calendar', 'cockpit_extensions', [], 'clock', 'Release', 0);
  }

}
