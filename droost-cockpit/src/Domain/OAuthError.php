<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

/**
 * What the token endpoint refuses, as OAuth names it.
 *
 * `error` is one of RFC 6749's codes (invalid_grant, invalid_request,
 * unsupported_grant_type) or RFC 8707's invalid_target; the message is the
 * cockpit's one line, sent as `error_description`. The answer is a 400.
 */
final class OAuthError extends \RuntimeException {

  public function __construct(public readonly string $error, string $message) {
    parent::__construct($message);
  }

  /**
   * A code or a refresh token the cockpit will not take.
   */
  public static function grant(string $message): self {
    return new self('invalid_grant', $message);
  }

}
