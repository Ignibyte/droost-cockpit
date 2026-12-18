<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Support;

use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Jira as the tests see it: a stand-in for its REST API, version 3.
 *
 * The test configuration gives this to a MockHttpClient as the service
 * that asks Jira, so a read is answered from here and never from a
 * network. A test puts issues in it, or tells it to refuse, to fail or to
 * redirect; it keeps what each request was.
 *
 * It answers the two addresses the cockpit asks: the search, which gives
 * the issues of the project the JQL names, those updated in the last so
 * many minutes when the JQL says so, a page at a time; and one issue by
 * its key. Any other address answers 404, and any method but GET 405.
 */
final class JiraSite {

  /**
   * The site the stand-in is: no such site exists.
   */
  public const SITE = 'https://example.atlassian.net';

  /**
   * The issues, by key.
   *
   * @var array<string, array<string, mixed>>
   */
  private array $issues = [];

  /**
   * How many minutes ago each issue was updated, by key.
   *
   * @var array<string, int>
   */
  private array $updated = [];

  /**
   * Every request, in order.
   *
   * @var list<array{method: string, url: string, headers: list<string>, body: string}>
   */
  public array $asked = [];

  /**
   * What every request is answered with instead; NULL to answer as Jira.
   *
   * @var array{status: int, body: string, headers: list<string>}|null
   */
  private ?array $instead = NULL;

  /**
   * The words of the error every request fails with; NULL for none.
   */
  private ?string $breaks = NULL;

  /**
   * How many issues one page of the search holds.
   */
  public int $page = 100;

  /**
   * Puts an issue, or replaces the one with its key.
   *
   * @param string $key
   *   Its key.
   * @param string $summary
   *   Its summary.
   * @param string $category
   *   The key of its status's category: new, indeterminate or done.
   * @param string $status
   *   Its status by name.
   * @param string $type
   *   Its issue type by name.
   * @param mixed $description
   *   Its description: a document, or nothing.
   * @param int $minutesAgo
   *   How long ago it was updated.
   */
  public function put(string $key, string $summary, string $category = 'new', string $status = 'To Do', string $type = 'Story', mixed $description = NULL, int $minutesAgo = 0): void {
    $this->issues[$key] = [
      'id' => (string) (10000 + count($this->issues)),
      'key' => $key,
      'fields' => [
        'summary' => $summary,
        'description' => $description,
        'issuetype' => ['name' => $type],
        'status' => ['name' => $status, 'statusCategory' => ['key' => $category]],
      ],
    ];
    $this->updated[$key] = $minutesAgo;
  }

  /**
   * Says an issue was last updated so many minutes ago.
   */
  public function age(string $key, int $minutesAgo): void {
    $this->updated[$key] = $minutesAgo;
  }

  /**
   * Answers every request with a status and a body, as a Jira that refuses.
   *
   * @param int $status
   *   The status.
   * @param string $body
   *   The body.
   * @param list<string> $headers
   *   Header lines.
   */
  public function answers(int $status, string $body = '{"errorMessages":["no"]}', array $headers = []): void {
    $this->instead = ['status' => $status, 'body' => $body, 'headers' => $headers];
    $this->breaks = NULL;
  }

  /**
   * Fails every request as an HTTP client does, with these words.
   */
  public function breaks(string $words): void {
    $this->breaks = $words;
    $this->instead = NULL;
  }

  /**
   * Answers as Jira again.
   */
  public function works(): void {
    $this->instead = NULL;
    $this->breaks = NULL;
  }

  /**
   * Forgets what was asked.
   */
  public function forget(): void {
    $this->asked = [];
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
    $headers = [];
    foreach (is_array($options['headers'] ?? NULL) ? $options['headers'] : [] as $line) {
      $headers[] = is_string($line) ? $line : '';
    }
    $this->asked[] = [
      'method' => $method,
      'url' => $url,
      'headers' => $headers,
      'body' => is_string($options['body'] ?? NULL) ? $options['body'] : '',
    ];
    if ($this->breaks !== NULL) {
      throw new TransportException($this->breaks);
    }
    if ($this->instead !== NULL) {
      return new MockResponse($this->instead['body'], [
        'http_code' => $this->instead['status'],
        'response_headers' => $this->instead['headers'],
      ]);
    }
    $json = static fn (mixed $body, int $status = 200): MockResponse => new MockResponse((string) json_encode($body), [
      'http_code' => $status,
      'response_headers' => ['content-type: application/json'],
    ]);
    if ($method !== 'GET') {
      return $json(['errorMessages' => ['method not allowed']], 405);
    }
    $path = (string) parse_url($url, PHP_URL_PATH);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    if (!str_starts_with($url, self::SITE . '/')) {
      return $json(['errorMessages' => ['no such site']], 404);
    }
    if (preg_match('#\A/rest/api/3/issue/([A-Z][A-Z0-9]*-\d+)\z#', $path, $m) === 1) {
      return isset($this->issues[$m[1]])
        ? $json($this->issues[$m[1]])
        : $json(['errorMessages' => ['Issue does not exist or you do not have permission to see it.']], 404);
    }
    if ($path !== '/rest/api/3/search/jql') {
      return $json(['errorMessages' => ['no such address']], 404);
    }
    $jql = is_string($query['jql'] ?? NULL) ? $query['jql'] : '';
    if (preg_match('/\Aproject = "([A-Z][A-Z0-9]*)"/', $jql, $named) !== 1) {
      return $json(['errorMessages' => ['the JQL is not understood']], 400);
    }
    $within = preg_match('/ AND updated >= -(\d+)m/', $jql, $since) === 1 ? (int) $since[1] : NULL;
    $found = [];
    foreach ($this->issues as $key => $issue) {
      if (str_starts_with($key, $named[1] . '-') && ($within === NULL || $this->updated[$key] <= $within)) {
        $found[] = $issue;
      }
    }
    if ($found === [] && !$this->has($named[1])) {
      return $json(['errorMessages' => ["The value '" . $named[1] . "' does not exist for the field 'project'."]], 400);
    }
    $from = is_numeric($query['nextPageToken'] ?? NULL) ? (int) $query['nextPageToken'] : 0;
    $answer = ['issues' => array_slice($found, $from, $this->page)];
    if ($from + $this->page < count($found)) {
      $answer['nextPageToken'] = (string) ($from + $this->page);
    }
    return $json($answer);
  }

  /**
   * Whether the site has an issue of a project.
   */
  private function has(string $project): bool {
    foreach (array_keys($this->issues) as $key) {
      if (str_starts_with($key, $project . '-')) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
