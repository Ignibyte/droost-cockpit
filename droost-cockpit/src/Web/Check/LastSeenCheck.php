<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web\Check;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthCheckInterface;
use Droost\Cockpit\Extension\HealthFinding;
use Droost\Cockpit\Support\Time;

/**
 * When the seat last talked to the cockpit.
 */
final class LastSeenCheck implements HealthCheckInterface {

  /**
   * Seen within this many seconds, a seat is online.
   */
  public const ONLINE = 150;

  /**
   * Seen within this many seconds, a seat is idle.
   */
  public const IDLE = 1800;

  /**
   * Seen within this many seconds, a seat is stale; after, offline.
   */
  public const STALE = 86400;

  /**
   * {@inheritdoc}
   */
  public function check(Seat $seat): HealthFinding {
    $ago = Time::ago($seat->lastSeenAt);
    if ($ago === NULL) {
      return new HealthFinding(HealthFinding::WARN, 'It has never talked to the cockpit.', 'offline');
    }
    $words = self::words($ago);
    if ($ago <= self::ONLINE) {
      return new HealthFinding(HealthFinding::OK, $ago < 20 ? 'Seen just now.' : sprintf('Last seen %s ago.', $words), 'online');
    }
    if ($ago <= self::IDLE) {
      return new HealthFinding(HealthFinding::OK, sprintf('Last seen %s ago.', $words), 'idle');
    }
    if ($ago <= self::STALE) {
      return new HealthFinding(HealthFinding::WARN, sprintf('Not seen for %s.', $words), 'stale');
    }
    return new HealthFinding(HealthFinding::WARN, sprintf('Not seen for %s.', $words), 'offline');
  }

  /**
   * A number of seconds in words.
   */
  public static function words(int $seconds): string {
    return match (TRUE) {
      $seconds < 90 => $seconds . ' s',
      $seconds < 5400 => (int) round($seconds / 60) . ' min',
      $seconds < 129600 => (int) round($seconds / 3600) . ' h',
      default => (int) round($seconds / 86400) . ' d',
    };
  }

}
