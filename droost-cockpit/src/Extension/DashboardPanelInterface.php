<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\Entity\Project;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One panel on the cockpit's dashboard.
 *
 * Every panel on the dashboard is one of these, the cockpit's own included.
 * An extension adds a panel by having a class that implements this. A panel
 * is shown as a section that folds, under a heading: a panel that also
 * implements DashboardPanelTitleInterface gives the heading's words, and one
 * that does not is headed by its id.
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
   * A word for its width, which the dashboard no longer lays anything out by.
   *
   * Every panel has the dashboard's whole width, whatever this answers. It
   * is still asked for, so that a panel written when `full`, `half` and
   * `third` shared a row loads as it is.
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
