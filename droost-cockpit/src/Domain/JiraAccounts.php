<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;

/**
 * The Jira accounts the cockpit's environment names.
 *
 * An account is three lines that share a name: `COCKPIT_JIRA_<NAME>_SITE`,
 * the site's address; `COCKPIT_JIRA_<NAME>_USER`, the account that reads;
 * and `COCKPIT_JIRA_<NAME>_TOKEN`, its API token. Whoever runs the cockpit
 * writes them, in the real environment or in the uncommitted `.env.local`.
 * They are read here each time they are used and kept nowhere: not in the
 * database, not in the container, not in a log. A project names an account
 * by its name, in lower case, and nothing else of it.
 *
 * The site is the environment's so that a token is sent only to the host
 * the operator wrote beside it: no page, tool or command names a site.
 */
final class JiraAccounts {

  /**
   * An account's lines, by what each ends in.
   */
  public const LINES = ['SITE', 'USER', 'TOKEN'];

  /**
   * What is said when the environment names no account.
   */
  public const NONE = 'the cockpit\'s environment names no Jira account: it needs COCKPIT_JIRA_<NAME>_SITE, COCKPIT_JIRA_<NAME>_USER and COCKPIT_JIRA_<NAME>_TOKEN.';

  /**
   * The accounts named with all three lines, by name, in lower case.
   *
   * @return list<string>
   *   The names.
   */
  public function names(): array {
    $found = [];
    foreach ([$_SERVER, $_ENV, getenv()] as $lines) {
      foreach (array_keys($lines) as $line) {
        if (preg_match('/\ACOCKPIT_JIRA_([A-Z][A-Z0-9]{0,31})_SITE\z/', (string) $line, $m) === 1) {
          $found[strtolower($m[1])] = TRUE;
        }
      }
    }
    $names = [];
    foreach (array_keys($found) as $name) {
      if ($this->missing($name) === []) {
        $names[] = $name;
      }
    }
    sort($names);
    return $names;
  }

  /**
   * The lines an account lacks, each by its whole name.
   *
   * @return list<string>
   *   The lines that are not set, or are empty.
   */
  public function missing(string $name): array {
    $missing = [];
    foreach (self::LINES as $line) {
      if (self::line($name, $line) === '') {
        $missing[] = self::key($name, $line);
      }
    }
    return $missing;
  }

  /**
   * An account's site as the cockpit asks it: `https://` and a host.
   *
   * Anything else is refused, and the refusal does not repeat what the
   * line holds: an address may have a password written into it.
   */
  public function site(string $name): string {
    $this->known($name);
    $site = self::line($name, 'SITE');
    $parts = parse_url($site);
    $host = is_array($parts) && is_string($parts['host'] ?? NULL) ? strtolower($parts['host']) : '';
    $plain = is_array($parts)
      && strtolower($parts['scheme'] ?? '') === 'https'
      && preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/', $host) === 1
      && !isset($parts['user'])
      && !isset($parts['pass'])
      && in_array($parts['path'] ?? '', ['', '/'], TRUE)
      && !isset($parts['query'])
      && !isset($parts['fragment'])
      && !str_contains($site, '?')
      && !str_contains($site, '#');
    if (!$plain) {
      throw CockpitError::invalid(sprintf('%s is not an https address of a host and nothing more, as https://example.atlassian.net is: the cockpit asks no other.', self::key($name, 'SITE')));
    }
    return 'https://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
  }

  /**
   * An account's site's host, for a person to read.
   */
  public function host(string $name): string {
    return substr($this->site($name), strlen('https://'));
  }

  /**
   * An account, whole, for the one request that uses it.
   *
   * @return array{site: string, user: string, token: string}
   *   The site, the user and the token. Never to be printed or kept.
   */
  public function account(string $name): array {
    return [
      'site' => $this->site($name),
      'user' => self::line($name, 'USER'),
      'token' => self::line($name, 'TOKEN'),
    ];
  }

  /**
   * Refuses a name that is no account's, or an account that lacks a line.
   */
  public function known(string $name): void {
    if (preg_match('/\A[a-z][a-z0-9]{0,31}\z/', $name) !== 1) {
      throw CockpitError::invalid('a Jira account\'s name is a letter, then letters and digits: for COCKPIT_JIRA_MAIN_SITE it is main.');
    }
    $missing = $this->missing($name);
    if ($missing !== []) {
      throw CockpitError::invalid(sprintf('the cockpit\'s environment does not name the Jira account %s in full: %s %s not set.', $name, implode(', ', $missing), count($missing) === 1 ? 'is' : 'are'));
    }
  }

  /**
   * A line's whole name.
   */
  private static function key(string $name, string $line): string {
    return 'COCKPIT_JIRA_' . strtoupper($name) . '_' . $line;
  }

  /**
   * What a line holds, or '' when it is not set.
   */
  private static function line(string $name, string $line): string {
    $key = self::key($name, $line);
    $value = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);
    return is_string($value) ? trim($value) : '';
  }

}
