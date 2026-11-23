<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

/**
 * One link in the cockpit's navigation.
 */
final class NavItem {

  /**
   * Constructs the link.
   *
   * @param string $label
   *   Its words.
   * @param string $route
   *   The name of the route it goes to.
   * @param array<string, scalar> $parameters
   *   The route's parameters.
   * @param string $icon
   *   The name of its icon (templates/_icons.html.twig).
   * @param string $section
   *   The group it is in: '' for the first group of the cockpit's bar, the
   *   project's name for the project's bar, any other name for a group of
   *   its own in the cockpit's bar.
   * @param int $weight
   *   Its place in its group: lower comes first.
   * @param int|null $count
   *   A number to show beside it, when there is one worth showing.
   * @param string $match
   *   The start of the route names it is the current link for; '' for its
   *   own route only.
   */
  public function __construct(
    public readonly string $label,
    public readonly string $route,
    public readonly array $parameters = [],
    public readonly string $icon = 'link',
    public readonly string $section = '',
    public readonly int $weight = 0,
    public readonly ?int $count = NULL,
    public readonly string $match = '',
  ) {}

}
