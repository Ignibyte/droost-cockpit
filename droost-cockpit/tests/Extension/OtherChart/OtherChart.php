<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\OtherChart;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Extension\PageComponentInterface;

/**
 * An extension's component that takes the name of one of the cockpit's own.
 *
 * It is not used: the cockpit's chart keeps its name.
 */
final class OtherChart implements PageComponentInterface {

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'chart';
  }

  /**
   * {@inheritdoc}
   */
  public function draws(): string {
    return 'Another chart.';
  }

  /**
   * {@inheritdoc}
   */
  public function takes(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function example(): string {
    return '{}';
  }

  /**
   * {@inheritdoc}
   */
  public function check(array $attributes): void {
  }

  /**
   * {@inheritdoc}
   */
  public function view(array $attributes, ?ActorInterface $reader): array {
    return [];
  }

}
