<?php

/**
 * @file
 * Writes down the arguments it was started with, for a test to read.
 *
 * `php arguments.php <file> <argument>…` writes to the file, as JSON, the
 * arguments after it and what COCKPIT_ANSWER holds.
 */

declare(strict_types=1);

$arguments = is_array($_SERVER['argv'] ?? NULL) ? array_values($_SERVER['argv']) : [];
$file = is_string($arguments[1] ?? NULL) ? $arguments[1] : '';
file_put_contents($file, json_encode([
  'arguments' => array_slice($arguments, 2),
  'answer' => getenv('COCKPIT_ANSWER'),
]));
