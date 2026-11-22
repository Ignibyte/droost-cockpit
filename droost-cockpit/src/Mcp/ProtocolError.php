<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

/**
 * A JSON-RPC error: its code is the protocol's, its message is one line.
 */
final class ProtocolError extends \RuntimeException {

  // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found -- It exists so that the code is a required argument.
  public function __construct(string $message, int $code) {
    parent::__construct($message, $code);
  }

}
