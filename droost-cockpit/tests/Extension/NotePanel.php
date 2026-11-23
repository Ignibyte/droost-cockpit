<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;

/**
 * An extension's dashboard panel.
 */
final class NotePanel implements DashboardPanelInterface {

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'release-note';
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 5;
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
    return '<div class="card"><div class="card__body">The next release is on 1 December.</div></div>';
  }

}
