<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\CockpitError;

/**
 * An env file a seat's token is kept in: `NAME=value` lines.
 *
 * The file is the person's alone to read, and is never written through a
 * symlink.
 */
final class EnvFile {

  /**
   * Whether an env file sets a variable.
   */
  public static function has(string $file, string $name): bool {
    return is_file($file) && preg_match('/^' . preg_quote($name, '/') . '=.+$/m', (string) file_get_contents($file)) === 1;
  }

  /**
   * Sets a variable in an env file, replacing the line that set it.
   */
  public static function set(string $file, string $name, string $value): void {
    if (is_link($file)) {
      throw CockpitError::invalid(sprintf('%s is a symlink: the token is not written through one.', $file));
    }
    $lines = is_file($file) ? preg_split('/\R/', rtrim((string) file_get_contents($file))) : [];
    $kept = array_values(array_filter($lines === FALSE ? [] : $lines, static fn (string $line): bool => $line !== '' && !str_starts_with($line, $name . '=')));
    $kept[] = $name . '=' . $value;
    // A new file is closed to everyone else before the token is in it.
    if (!is_file($file) && @touch($file)) {
      @chmod($file, 0600);
    }
    if (@file_put_contents($file, implode("\n", $kept) . "\n") === FALSE) {
      throw CockpitError::invalid(sprintf('could not write %s.', $file));
    }
    @chmod($file, 0600);
  }

}
