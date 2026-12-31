<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

/**
 * A dashboard panel that says what its section is headed.
 *
 * On the dashboard a panel is a section that folds, under a heading. A panel
 * that implements this beside DashboardPanelInterface gives the heading's
 * words. One that does not is headed by its id, with its dashes as spaces
 * and its first letter a capital: `release-note` is "Release note".
 */
interface DashboardPanelTitleInterface {

  /**
   * The section's heading: a few plain words, shown as text.
   */
  public function title(): string;

}
