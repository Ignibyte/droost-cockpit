<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\CockpitError;

/**
 * A tool call's arguments, read with their types.
 *
 * A model sends a number as a string now and then, and a string as a
 * number: what can be read as the type asked for is, and the rest is
 * refused in words the model can act on.
 */
final class Args {

  /**
   * Makes the reader.
   *
   * @param array<string, mixed> $values
   *   The arguments as sent.
   */
  public function __construct(private readonly array $values) {}

  /**
   * A string that must be given.
   */
  public function string(string $name): string {
    $value = $this->optionalString($name);
    if ($value === NULL || trim($value) === '') {
      throw CockpitError::invalid(sprintf('this needs "%s".', $name));
    }
    return $value;
  }

  /**
   * A string, or NULL when it is not given.
   */
  public function optionalString(string $name): ?string {
    $value = $this->values[$name] ?? NULL;
    if ($value === NULL) {
      return NULL;
    }
    if (is_int($value) || is_float($value)) {
      return (string) $value;
    }
    if (!is_string($value)) {
      throw CockpitError::invalid(sprintf('"%s" is a string.', $name));
    }
    return $value;
  }

  /**
   * An integer that must be given.
   */
  public function int(string $name): int {
    $value = $this->optionalInt($name);
    if ($value === NULL) {
      throw CockpitError::invalid(sprintf('this needs "%s", a whole number.', $name));
    }
    return $value;
  }

  /**
   * An integer, or NULL when it is not given.
   */
  public function optionalInt(string $name): ?int {
    $value = $this->values[$name] ?? NULL;
    if ($value === NULL || $value === '') {
      return NULL;
    }
    if (is_int($value)) {
      return $value;
    }
    if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
      return (int) trim($value);
    }
    if (is_float($value) && floor($value) === $value) {
      return (int) $value;
    }
    throw CockpitError::invalid(sprintf('"%s" is a whole number.', $name));
  }

  /**
   * A yes or no, or the default when it is not given.
   */
  public function bool(string $name, bool $default = FALSE): bool {
    $value = $this->values[$name] ?? NULL;
    if ($value === NULL) {
      return $default;
    }
    if (is_bool($value)) {
      return $value;
    }
    if (in_array($value, ['true', 'yes', 1, '1'], TRUE)) {
      return TRUE;
    }
    if (in_array($value, ['false', 'no', 0, '0'], TRUE)) {
      return FALSE;
    }
    throw CockpitError::invalid(sprintf('"%s" is true or false.', $name));
  }

  /**
   * Whether an argument was given at all, null included.
   */
  public function has(string $name): bool {
    return array_key_exists($name, $this->values);
  }

  /**
   * A number, or NULL when it is not given or given as null.
   */
  public function optionalNumber(string $name): ?float {
    $value = $this->values[$name] ?? NULL;
    if ($value === NULL || $value === '') {
      return NULL;
    }
    if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
      return (float) (is_string($value) ? trim($value) : $value);
    }
    throw CockpitError::invalid(sprintf('"%s" is a number.', $name));
  }

  /**
   * An object, or NULL when it is not given.
   *
   * @return array<string, mixed>|null
   *   The object's keys and values.
   */
  public function optionalObject(string $name): ?array {
    $value = $this->values[$name] ?? NULL;
    if ($value === NULL) {
      return NULL;
    }
    if (!is_array($value) || ($value !== [] && array_is_list($value))) {
      throw CockpitError::invalid(sprintf('"%s" is an object.', $name));
    }
    $object = [];
    foreach ($value as $key => $field) {
      $object[(string) $key] = $field;
    }
    return $object;
  }

  /**
   * A list of strings, or an empty list when the argument is not given.
   *
   * @return list<string>
   *   The strings.
   */
  public function strings(string $name): array {
    $value = $this->values[$name] ?? [];
    if (!is_array($value)) {
      throw CockpitError::invalid(sprintf('%s is a list of strings.', $name));
    }
    $strings = [];
    foreach ($value as $one) {
      if (!is_string($one)) {
        throw CockpitError::invalid(sprintf('%s is a list of strings.', $name));
      }
      $strings[] = $one;
    }
    return $strings;
  }

}
