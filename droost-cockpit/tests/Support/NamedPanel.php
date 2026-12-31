<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Support;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;

/**
 * A dashboard panel of a given id and title, on no dashboard.
 */
final class NamedPanel implements DashboardPanelInterface, DashboardPanelTitleInterface {

  public function __construct(private readonly string $id, private readonly string $title) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return $this->id;
  }

  /**
   * {@inheritdoc}
   */
  public function title(): string {
    return $this->title;
  }

  /**
   * {@inheritdoc}
   */
  public function weight(): int {
    return 0;
  }

  /**
   * {@inheritdoc}
   */
  public function width(): string {
    return 'half';
  }

  /**
   * {@inheritdoc}
   */
  public function render(?Project $project): ?string {
    return NULL;
  }

}
