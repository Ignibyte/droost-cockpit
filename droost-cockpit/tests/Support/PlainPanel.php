<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Support;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;

/**
 * A dashboard panel of a given id that says no title, on no dashboard.
 */
final class PlainPanel implements DashboardPanelInterface {

  public function __construct(private readonly string $id) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return $this->id;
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
