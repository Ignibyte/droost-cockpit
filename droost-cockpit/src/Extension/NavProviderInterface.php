<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\Entity\Project;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Gives the cockpit's navigation links.
 *
 * The cockpit's own links come from one of these. An extension adds a link
 * to a page of its own by having a class that implements this.
 */
#[AutoconfigureTag('cockpit.nav_provider')]
interface NavProviderInterface {

  /**
   * The links.
   *
   * @param \Droost\Cockpit\Entity\Project|null $project
   *   The project the person is looking at, when there is one. It is always
   *   one they may use.
   *
   * @return iterable<\Droost\Cockpit\Extension\NavItem>
   *   Each link.
   */
  public function items(?Project $project): iterable;

}
