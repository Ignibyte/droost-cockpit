<?php

/**
 * @file
 * Loads the cockpit's classes: Composer's autoloader, or this one.
 *
 * The cockpit has no runtime packages, so a copy of this directory runs with
 * no `composer install`: that is what lets a ddev add-on drop it into a
 * project.
 */

declare(strict_types=1);

$composer = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($composer)) {
  require_once $composer;
  return;
}

spl_autoload_register(static function (string $class): void {
  $prefix = 'Droost\\Cockpit\\';
  if (!str_starts_with($class, $prefix)) {
    return;
  }
  $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
  if (is_file($file)) {
    require_once $file;
  }
});
