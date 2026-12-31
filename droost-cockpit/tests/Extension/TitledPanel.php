<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;

/**
 * An extension's dashboard panel that says what its section is headed.
 *
 * Its title holds markup, and its width is a word the dashboard never knew.
 */
final class TitledPanel implements DashboardPanelInterface, DashboardPanelTitleInterface {

  /**
   * What it gives as its title.
   */
  public const TITLE = 'Tides <b>& times</b>';

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'tide-times';
  }

  /**
   * {@inheritdoc}
   */
  public function title(): string {
    return self::TITLE;
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 6;
  }

  /**
   * {@inheritdoc}
   */
  public function width(): string {
    return 'as-wide-as-a-barn';
  }

  /**
   * {@inheritdoc}
   */
  public function render(?Project $project): string {
    return '<div class="card"><div class="card__body">High water is at noon.</div></div>';
  }

}
