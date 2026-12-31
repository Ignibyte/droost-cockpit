<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\NavItem;
use Droost\Cockpit\Extension\NavProviderInterface;

/**
 * The extension's links: one in the project's bar, one in the cockpit's.
 */
final class RegionalNav implements NavProviderInterface {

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
    yield new NavItem('All offices', 'regional_offices', [], 'link', 'Regional', 0);
    if ($project !== NULL) {
      yield new NavItem('Offices', 'regional_offices_project', ['project' => $project->slug], 'link', $project->name, 90);
    }
  }

}
