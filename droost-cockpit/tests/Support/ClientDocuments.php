<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The web as the tests' HTTP client sees it: client documents a test puts.
 *
 * The test configuration names this as the HTTP client's answers, so the
 * cockpit reads an app's client document from here and never from the
 * network. An address nothing was put at answers 404.
 */
final class ClientDocuments {

  /**
   * Claude Code's client document, word for word as read on 2026-12-14.
   */
  public const CLAUDE_CODE = 'https://claude.ai/oauth/claude-code-client-metadata';

  /**
   * A made-up hosted Claude, at a claude.ai address.
   */
  public const CLAUDE = 'https://claude.ai/oauth/test-connector-metadata';

  /**
   * The hosted apps' redirect address.
   */
  public const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

  /**
   * What each address answers: its body, status and header lines.
   *
   * @var array<string, array{0: string, 1: int, 2: list<string>}>
   */
  private array $answers = [];

  /**
   * The addresses that were asked for, in order.
   *
   * @var list<string>
   */
  public array $asked = [];

  public function __construct() {
    $this->put(self::CLAUDE_CODE, '{"client_id":"https://claude.ai/oauth/claude-code-client-metadata","client_name":"Claude Code","client_uri":"https://claude.ai","redirect_uris":["http://localhost/callback","http://127.0.0.1/callback"],"grant_types":["authorization_code","refresh_token"],"response_types":["code"],"token_endpoint_auth_method":"none"}');
    $this->put(self::CLAUDE, (string) json_encode([
      'client_id' => self::CLAUDE,
      'client_name' => 'Claude',
      'redirect_uris' => [self::CALLBACK],
      'token_endpoint_auth_method' => 'none',
    ]));
  }

  /**
   * Puts an answer at an address.
   *
   * @param string $url
   *   The address.
   * @param string $body
   *   What it answers.
   * @param int $status
   *   Its status.
   * @param array<string, string> $headers
   *   Its headers.
   */
  public function put(string $url, string $body, int $status = 200, array $headers = ['content-type' => 'application/json']): void {
    $lines = [];
    foreach ($headers as $name => $value) {
      $lines[] = $name . ': ' . $value;
    }
    $this->answers[$url] = [$body, $status, $lines];
  }

  /**
   * Answers one request, as the HTTP client's stand-in asks.
   *
   * @param string $method
   *   The method.
   * @param string $url
   *   The address.
   * @param array<string, mixed> $options
   *   The request's options.
   */
  public function __invoke(string $method, string $url, array $options = []): ResponseInterface {
    $this->asked[] = $url;
    [$body, $status, $lines] = $this->answers[$url] ?? ['{"error":"not found"}', 404, []];
    return new MockResponse($body, ['http_code' => $status, 'response_headers' => $lines]);
  }

}
