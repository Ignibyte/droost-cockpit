<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;

/**
 * The extension's dashboard panel.
 */
final class RegionalPanel implements DashboardPanelInterface {

  /**
   * How many times the cockpit asked it to draw.
   */
  public int $asked = 0;

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'regional-offices';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 90;
  }

  /**
   * {@inheritdoc}
   */
  public function width(): string {
    return 'third';
  }

  /**
   * {@inheritdoc}
   */
  public function render(?Project $project): string {
    $this->asked++;
    return '<div class="card"><div class="card__body">The offices are open.</div></div>';
  }

}
