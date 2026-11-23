<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

/**
 * What one readiness check found for a ticket.
 */
final class ReadinessFinding {

  /**
   * Constructs the finding.
   *
   * @param bool $passes
   *   Whether the ticket may start as far as this check goes.
   * @param string $text
   *   One line a person reads: what was looked at and how it stands.
   * @param string $fix
   *   For one that does not pass: what a person does about it.
   */
  public function __construct(
    public readonly bool $passes,
    public readonly string $text,
    public readonly string $fix = '',
  ) {}

  /**
   * A finding that lets the ticket start.
   */
  public static function pass(string $text): self {
    return new self(TRUE, $text);
  }

  /**
   * A finding that keeps the ticket from starting.
   */
  public static function fail(string $text, string $fix): self {
    return new self(FALSE, $text, $fix);
  }

  /**
   * The finding as the cockpit's APIs give it.
   *
   * @return array{passes: bool, text: string, fix: string}
   *   The finding.
   */
  public function shape(): array {
    return ['passes' => $this->passes, 'text' => $this->text, 'fix' => $this->fix];
  }

}
