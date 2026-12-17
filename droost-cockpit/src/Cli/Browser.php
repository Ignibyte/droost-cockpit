<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The program that opens an address in a browser, where a command runs.
 *
 * `open` on a Mac, `xdg-open` elsewhere, or the program COCKPIT_BROWSER
 * names. A container has none: there the add-on's host command opens the
 * address itself.
 */
final class Browser {

  /**
   * The program, as a path, or NULL when this machine has none.
   */
  public function program(): ?string {
    $named = getenv('COCKPIT_BROWSER');
    $finder = new ExecutableFinder();
    foreach (is_string($named) && $named !== '' ? [$named] : ['open', 'xdg-open'] as $name) {
      if (str_contains($name, '/')) {
        if (is_file($name) && is_executable($name)) {
          return $name;
        }
        continue;
      }
      $found = $finder->find($name);
      if ($found !== NULL) {
        return $found;
      }
    }
    return NULL;
  }

  /**
   * Gives the program an address, and answers whether it took it.
   */
  public function open(#[\SensitiveParameter] string $address): bool {
    $program = $this->program();
    if ($program === NULL) {
      return FALSE;
    }
    $process = new Process([$program, $address]);
    $process->setTimeout(20);
    try {
      return $process->run() === 0;
    }
    catch (\Throwable) {
      return FALSE;
    }
  }

}
