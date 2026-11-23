<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

/**
 * What one health check found.
 */
final class HealthFinding {

  public const OK = 'ok';
  public const WARN = 'warn';
  public const DANGER = 'danger';

  /**
   * Constructs the finding.
   *
   * @param string $level
   *   One of OK, WARN, DANGER.
   * @param string $text
   *   One line a person reads.
   * @param string|null $status
   *   What to call the agent on account of this finding, when the finding
   *   decides it: online, working, idle, stale, offline, blocked.
   */
  public function __construct(
    public readonly string $level,
    public readonly string $text,
    public readonly ?string $status = NULL,
  ) {}

}
