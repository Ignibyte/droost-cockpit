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
   * @param bool $waits
   *   For one that does not pass: whether it will pass by itself, with
   *   nothing for a person to do. Such a ticket is not brought to them.
   */
  public function __construct(
    public readonly bool $passes,
    public readonly string $text,
    public readonly string $fix = '',
    public readonly bool $waits = FALSE,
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
   * A finding that keeps the ticket from starting for now, and needs nobody.
   *
   * It will pass by itself: the ticket waits on work that is under way.
   * The queue passes the ticket over, and nobody is told it needs them.
   */
  public static function wait(string $text, string $fix = ''): self {
    return new self(FALSE, $text, $fix, TRUE);
  }

  /**
   * The finding as the cockpit's APIs give it.
   *
   * @return array{passes: bool, text: string, fix: string, waits: bool}
   *   The finding.
   */
  public function shape(): array {
    return ['passes' => $this->passes, 'text' => $this->text, 'fix' => $this->fix, 'waits' => $this->waits];
  }

}
