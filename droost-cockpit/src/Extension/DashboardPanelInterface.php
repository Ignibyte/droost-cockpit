<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\Entity\Project;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One panel on the cockpit's dashboard.
 *
 * Every panel on the dashboard is one of these, the cockpit's own included.
 * An extension adds a panel by having a class that implements this.
 */
#[AutoconfigureTag('cockpit.dashboard_panel')]
interface DashboardPanelInterface {

  /**
   * A short name, unique among the panels: letters, digits and dashes.
   */
  public function id(): string;

  /**
   * Its place on the dashboard: lower is higher up.
   */
  public function weight(): int;

  /**
   * How wide it is: full, half or third of the dashboard.
   */
  public function width(): string;

  /**
   * The panel's HTML, or NULL when it has nothing to show now.
   *
   * @param \Droost\Cockpit\Entity\Project|null $project
   *   One project's dashboard, or NULL for the cockpit's. For the cockpit's,
   *   a panel shows the projects the person may use and no other:
   *   Workbench::projects() gives them, and Workbench::ids() their ids.
   */
  public function render(?Project $project): ?string;

}
