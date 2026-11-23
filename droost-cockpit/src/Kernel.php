<?php

declare(strict_types=1);

namespace Droost\Cockpit;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * The cockpit's kernel.
 */
class Kernel extends BaseKernel {

  use MicroKernelTrait;

  public function __construct(string $environment, bool $debug) {
    // Times are kept and compared in UTC, whatever the host's zone is.
    date_default_timezone_set('UTC');
    parent::__construct($environment, $debug);
  }

}
