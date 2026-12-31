<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\TwinA;

use Droost\Cockpit\Extension\ForProjectsInterface;

/**
 * One of two extensions that give the same name: neither is on anywhere.
 */
final class Twin implements ForProjectsInterface {

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'twin';
  }

  /**
   * {@inheritdoc}
   */
  public function title(): string {
    return 'Twin A';
  }

}
