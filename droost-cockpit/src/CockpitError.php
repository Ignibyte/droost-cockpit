<?php

declare(strict_types=1);

namespace Droost\Cockpit;

/**
 * Something the cockpit refuses, with the one line it says and why.
 *
 * `status` is the HTTP status an API answers with. An MCP tool answers the
 * line as an error result.
 */
final class CockpitError extends \RuntimeException {

  private function __construct(string $message, public readonly int $status) {
    parent::__construct($message);
  }

  /**
   * A request that is not well formed.
   */
  public static function invalid(string $message): self {
    return new self($message, 400);
  }

  /**
   * No token, or one the cockpit does not know.
   */
  public static function unauthorised(string $message = 'a bearer token is required, and this one is unknown'): self {
    return new self($message, 401);
  }

  /**
   * A seat that is known and may not do this.
   */
  public static function forbidden(string $message): self {
    return new self($message, 403);
  }

  /**
   * Nothing by that name.
   */
  public static function notFound(string $message): self {
    return new self($message, 404);
  }

  /**
   * The thing is not in a state that allows this.
   */
  public static function conflict(string $message): self {
    return new self($message, 409);
  }

  /**
   * More than one request may carry.
   */
  public static function tooLarge(string $message): self {
    return new self($message, 413);
  }

}
