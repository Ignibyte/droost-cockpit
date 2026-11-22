<?php

/**
 * @file
 * The cockpit's front controller: every HTTP request comes through here.
 *
 * Under nginx or Apache, send every path to this file. Under PHP's own
 * server: php -S 0.0.0.0:8787 -t public public/index.php.
 */

declare(strict_types=1);

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Http\Kernel;
use Droost\Cockpit\Http\Request;

require dirname(__DIR__) . '/src/autoload.php';

$kernel = new Kernel(static function (): Cockpit {
  static $cockpit = NULL;
  return $cockpit ??= Cockpit::boot();
});
$kernel->handle(Request::fromGlobals())->send();
