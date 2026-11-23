<?php

declare(strict_types=1);

namespace Droost\Cockpit\Support;

/**
 * The cockpit's times: UTC, and one way of writing them.
 */
final class Time {

  /**
   * The time now, UTC, to the second.
   */
  public static function now(): \DateTimeImmutable {
    return new \DateTimeImmutable('@' . time())->setTimezone(new \DateTimeZone('UTC'));
  }

  /**
   * A time as the cockpit's APIs write it, or NULL for none.
   *
   * @return ($time is null ? null : string)
   *   For example 2026-11-22 15:43:10.
   */
  public static function text(?\DateTimeInterface $time): ?string {
    return $time?->format('Y-m-d H:i:s');
  }

  /**
   * How long ago a time was, in seconds; NULL for no time.
   */
  public static function ago(?\DateTimeInterface $time): ?int {
    return $time === NULL ? NULL : max(0, time() - $time->getTimestamp());
  }

  /**
   * A time a project wrote (ISO 8601, or the cockpit's own), or NULL.
   */
  public static function parse(?string $text): ?\DateTimeImmutable {
    if ($text === NULL || trim($text) === '') {
      return NULL;
    }
    try {
      return new \DateTimeImmutable($text, new \DateTimeZone('UTC'));
    }
    catch (\Exception) {
      return NULL;
    }
  }

}
