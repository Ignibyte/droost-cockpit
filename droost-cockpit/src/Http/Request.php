<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

/**
 * One HTTP request, as the cockpit reads it.
 */
final class Request {

  /**
   * Makes a request.
   *
   * @param string $method
   *   The method, upper case.
   * @param string $path
   *   The path, without the query.
   * @param array<string, string> $query
   *   The query's string values.
   * @param array<string, string> $headers
   *   The headers, names lower case.
   * @param string $body
   *   The body as sent.
   */
  public function __construct(
    public readonly string $method,
    public readonly string $path,
    public readonly array $query = [],
    public readonly array $headers = [],
    public readonly string $body = '',
  ) {}

  /**
   * The request PHP is serving.
   */
  public static function fromGlobals(): self {
    $uri = is_string($_SERVER['REQUEST_URI'] ?? NULL) ? $_SERVER['REQUEST_URI'] : '/';
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $parsed);
    $query = [];
    foreach ($parsed as $key => $value) {
      if (is_string($value)) {
        $query[(string) $key] = $value;
      }
    }
    $headers = [];
    foreach ($_SERVER as $key => $value) {
      if (!is_string($value)) {
        continue;
      }
      if (str_starts_with($key, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
      }
      elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
        $headers[strtolower(str_replace('_', '-', $key))] = $value;
      }
    }
    $path = parse_url($uri, PHP_URL_PATH);
    return new self(
      strtoupper(is_string($_SERVER['REQUEST_METHOD'] ?? NULL) ? $_SERVER['REQUEST_METHOD'] : 'GET'),
      is_string($path) ? $path : '/',
      $query,
      $headers,
      (string) file_get_contents('php://input'),
    );
  }

  /**
   * A header's value, or ''.
   */
  public function header(string $name): string {
    return $this->headers[strtolower($name)] ?? '';
  }

  /**
   * The bearer token, or ''.
   */
  public function bearer(): string {
    $header = $this->header('authorization');
    return stripos($header, 'Bearer ') === 0 ? trim(substr($header, 7)) : '';
  }

}
