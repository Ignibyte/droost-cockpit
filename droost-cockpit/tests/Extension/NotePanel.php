<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Web\Workbench;

/**
 * An extension's dashboard panel.
 */
final class NotePanel implements DashboardPanelInterface {

  public function __construct(private readonly Workbench $workbench) {}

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
    // Given no project it speaks of every one, and asks which those are.
    $names = array_map(static fn (Project $one): string => $one->name, $project === NULL ? $this->workbench->projects() : [$project]);
    return sprintf(
      '<div class="card"><div class="card__body">The next release is on 1 December.<span id="release-for">%s</span></div></div>',
      htmlspecialchars($names === [] ? '' : ' For ' . implode(', ', $names) . '.'),
    );
  }

}
