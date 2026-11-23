<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

/**
 * What the cockpit answered a test's request.
 */
final class Answer {

  /**
   * Constructs the answer.
   *
   * @param int $status
   *   The HTTP status.
   * @param array<string, string> $headers
   *   The headers, by name.
   * @param string $body
   *   The body.
   */
  public function __construct(
    public readonly int $status,
    public readonly array $headers,
    public readonly string $body,
  ) {}

}
