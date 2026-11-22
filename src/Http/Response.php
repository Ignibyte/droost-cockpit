<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Droost\Cockpit\Support\Json;

/**
 * One HTTP answer.
 */
final class Response {

  /**
   * Makes an answer.
   *
   * @param int $status
   *   The status.
   * @param string $body
   *   The body.
   * @param array<string, string> $headers
   *   The headers.
   */
  public function __construct(
    public readonly int $status,
    public readonly string $body = '',
    public readonly array $headers = [],
  ) {}

  /**
   * A JSON answer. An empty array is answered as an object.
   *
   * @param int $status
   *   The status.
   * @param array<array-key, mixed>|object $body
   *   The body.
   * @param array<string, string> $headers
   *   Headers besides the content type.
   */
  public static function json(int $status, array|object $body, array $headers = []): self {
    return new self($status, Json::encode($body === [] ? new \stdClass() : $body), ['Content-Type' => 'application/json'] + $headers);
  }

  /**
   * An error in the API's shape: one line.
   *
   * @param int $status
   *   The status.
   * @param string $message
   *   The line.
   * @param array<string, string> $headers
   *   Headers besides the content type.
   */
  public static function error(int $status, string $message, array $headers = []): self {
    return self::json($status, ['error' => $message], $headers);
  }

  /**
   * Sends the answer.
   */
  public function send(): void {
    http_response_code($this->status);
    foreach ($this->headers as $name => $value) {
      header($name . ': ' . $value);
    }
    echo $this->body;
  }

}
