<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * A log a test can read: every line written to it, as it would be printed.
 *
 * The test configuration gives it to the service that reads Jira, so a
 * test can look in what the cockpit logs for words that must not be there.
 */
final class Lines extends AbstractLogger {

  /**
   * The lines, in order: the level, the message and its context as JSON.
   *
   * @var list<string>
   */
  public array $lines = [];

  /**
   * {@inheritdoc}
   *
   * @param mixed $level
   *   The level.
   * @param string|\Stringable $message
   *   The message.
   * @param array<array-key, mixed> $context
   *   Its context.
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    $this->lines[] = sprintf('%s %s %s', is_scalar($level) ? (string) $level : '', (string) $message, (string) json_encode($context));
  }

}
