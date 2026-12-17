<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Takes a one-time sign-in link's token out of what the cockpit logs.
 *
 * A link's address is its secret (/login/once/<token>), and Symfony's
 * router logs each request's address and its route's parameters. Every
 * record passes through here before a handler writes it: the address is
 * cut after /login/once/, and the token of the link being asked is taken
 * out wherever else it stands, a parameter and an error's words among them.
 *
 * What is outside the cockpit is not reached from here: a web server's
 * access log, a browser's history.
 */
#[AsMonologProcessor]
final class LinkLogScrub {

  /**
   * What stands in a record where a token stood.
   */
  public const GONE = '(one-time-link)';

  /**
   * The fewest characters a token is taken out by itself.
   *
   * Something shorter someone typed after /login/once/ is no token, and is
   * in too many other words to take out of them.
   */
  private const SHORTEST = 16;

  public function __construct(private readonly RequestStack $requests) {}

  /**
   * Answers the record with no link's token in it.
   */
  public function __invoke(LogRecord $record): LogRecord {
    $token = $this->asked();
    $message = self::clean($record->message, $token);
    $context = self::cleaned($record->context, $token);
    $extra = self::cleaned($record->extra, $token);
    if ($message === $record->message && $context === $record->context && $extra === $record->extra) {
      return $record;
    }
    return $record->with(message: $message, context: $context, extra: $extra);
  }

  /**
   * The token of the link the request asks, or '' when it asks none.
   */
  private function asked(): string {
    $path = $this->requests->getMainRequest()?->getPathInfo() ?? '';
    if (preg_match('#^/login/once/([^/]+)#', $path, $found) !== 1) {
      return '';
    }
    return strlen($found[1]) >= self::SHORTEST ? $found[1] : '';
  }

  /**
   * A text with no link's token in it.
   */
  private static function clean(string $text, #[\SensitiveParameter] string $token): string {
    if ($token !== '') {
      $text = str_replace([$token, rawurldecode($token)], self::GONE, $text);
    }
    if (!str_contains($text, '/login/once')) {
      return $text;
    }
    return preg_replace('#/login/once(/|\\\\/|%2F)[^\s"\'<>?\#&\\\\/]+#i', '/login/once/' . self::GONE, $text) ?? self::GONE;
  }

  /**
   * What came with a record, with no link's token in it.
   *
   * An error whose words hold one is given as its words, cleaned: the error
   * itself cannot be changed.
   *
   * @param array<array-key, mixed> $values
   *   The values.
   * @param string $token
   *   The token of the link being asked, or '' for none.
   *
   * @return array<array-key, mixed>
   *   The same values, cleaned.
   */
  private static function cleaned(array $values, #[\SensitiveParameter] string $token): array {
    foreach ($values as $key => $value) {
      if (is_string($value)) {
        $values[$key] = self::clean($value, $token);
      }
      elseif (is_array($value)) {
        $values[$key] = self::cleaned($value, $token);
      }
      elseif ($value instanceof \Throwable) {
        $words = (string) $value;
        $clean = self::clean($words, $token);
        if ($clean !== $words) {
          $values[$key] = $clean;
        }
      }
    }
    return $values;
  }

}
