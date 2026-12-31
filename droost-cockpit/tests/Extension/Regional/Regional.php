<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Extension\ForProjectsInterface;

/**
 * Says the stand-in extension in this namespace is for projects.
 *
 * Every other class here is part of it, and each keeps whether the cockpit
 * asked it, so a test can see that it was not.
 */
final class Regional implements ForProjectsInterface {

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'regional';
  }

  /**
   * {@inheritdoc}
   */
  public function title(): string {
    return 'Regional offices';
  }

}
