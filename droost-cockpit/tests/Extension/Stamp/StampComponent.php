<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Stamp;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Extension\Given;
use Droost\Cockpit\Extension\PageComponentInterface;

/**
 * An extension's component of a page: words, stamped with who reads them.
 *
 * Its folder holds this class, its template and its stylesheet, as a
 * component's folder in the cockpit's extensions/ does.
 */
final class StampComponent implements PageComponentInterface {

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'stamp';
  }

  /**
   * {@inheritdoc}
   */
  public function draws(): string {
    return 'Some words, and who is reading them.';
  }

  /**
   * {@inheritdoc}
   */
  public function takes(): array {
    return ['words' => 'what the stamp says, one line'];
  }

  /**
   * {@inheritdoc}
   */
  public function example(): string {
    return '{"words": "Seen"}';
  }

  /**
   * {@inheritdoc}
   */
  public function check(array $attributes): void {
    Given::only($attributes, ['words']);
    if (array_key_exists('words', $attributes)) {
      Given::word($attributes, 'words');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function view(array $attributes, ?ActorInterface $reader): array {
    return ['by' => $reader?->actorName() ?? 'nobody'];
  }

}
