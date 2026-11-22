<?php

declare(strict_types=1);

namespace Droost\Cockpit\Support;

/**
 * JSON in and out, with the types stated.
 */
final class Json {

  /**
   * Encodes a value on one line.
   */
  public static function encode(mixed $value): string {
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
  }

  /**
   * Encodes a value for a person to read.
   */
  public static function pretty(mixed $value): string {
    return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
  }

  /**
   * A JSON object as a string-keyed array; anything else as empty.
   *
   * @return array<string, mixed>
   *   The object.
   */
  public static function object(string $json): array {
    return self::record(json_decode($json, TRUE));
  }

  /**
   * A decoded value as a string-keyed array; anything else as empty.
   *
   * @return array<string, mixed>
   *   The record.
   */
  public static function record(mixed $value): array {
    $record = [];
    foreach (is_array($value) ? $value : [] as $key => $field) {
      $record[(string) $key] = $field;
    }
    return $record;
  }

  /**
   * A JSON array as a list; anything else as empty.
   *
   * @return list<mixed>
   *   The list.
   */
  public static function list(string $json): array {
    $value = json_decode($json, TRUE);
    return is_array($value) ? array_values($value) : [];
  }

  /**
   * A string out of a record, or a default.
   *
   * @param array<array-key, mixed> $record
   *   The record.
   * @param string $key
   *   The key.
   * @param string $default
   *   What to answer when the key holds no string.
   */
  public static function string(array $record, string $key, string $default = ''): string {
    $value = $record[$key] ?? NULL;
    return is_string($value) ? $value : $default;
  }

  /**
   * An integer out of a record, or a default.
   *
   * @param array<array-key, mixed> $record
   *   The record.
   * @param string $key
   *   The key.
   * @param int $default
   *   What to answer when the key holds no integer.
   */
  public static function int(array $record, string $key, int $default = 0): int {
    $value = $record[$key] ?? NULL;
    return is_int($value) ? $value : $default;
  }

}
