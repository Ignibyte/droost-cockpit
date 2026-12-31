<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Support\Json;

/**
 * What a page gave a component or a source, read and refused in one way.
 *
 * A component's check() uses these so that its refusals read as the
 * cockpit's own do. Each throws the reason alone.
 */
final class Given {

  /**
   * Refuses an attribute that is not one of those taken.
   *
   * @param array<array-key, mixed> $given
   *   The attributes the page gave.
   * @param list<string> $takes
   *   The names that are taken.
   *
   * @throws \Droost\Cockpit\CockpitError
   *   When the page gave another.
   */
  public static function only(array $given, array $takes): void {
    foreach (array_keys($given) as $name) {
      if (!in_array($name, $takes, TRUE)) {
        throw CockpitError::invalid(sprintf('it has %s, which it does not take.', Json::encode((string) $name)));
      }
    }
  }

  /**
   * One attribute that is needed: a line of words, with something in it.
   *
   * @param array<array-key, mixed> $given
   *   The attributes the page gave.
   * @param string $name
   *   The attribute.
   * @param int $most
   *   The most characters it has.
   *
   * @throws \Droost\Cockpit\CockpitError
   *   When it is not there, is not words, is empty or is too long.
   */
  public static function word(array $given, string $name, int $most = 120): string {
    $value = $given[$name] ?? NULL;
    $line = is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
    if ($line === '' || mb_strlen($line) > $most || preg_match('/[\x00-\x1F\x7F]/', $line) === 1) {
      throw CockpitError::invalid(sprintf('it needs %s: one line of at most %d characters.', Json::encode($name), $most));
    }
    return $line;
  }

}
