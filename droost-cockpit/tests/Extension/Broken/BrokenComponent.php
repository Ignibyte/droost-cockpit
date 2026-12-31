<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Broken;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Extension\PageComponentInterface;

/**
 * An extension's component that fails while it draws.
 */
final class BrokenComponent implements PageComponentInterface {

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'broken';
  }

  /**
   * {@inheritdoc}
   */
  public function draws(): string {
    return 'Nothing: it fails.';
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
    throw new \RuntimeException('the stand-in fails, as a component with a fault would');
  }

}
