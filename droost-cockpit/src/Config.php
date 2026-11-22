<?php

declare(strict_types=1);

namespace Droost\Cockpit;

/**
 * Where the cockpit's database is, read from the environment.
 *
 * COCKPIT_DB_DSN, COCKPIT_DB_USER and COCKPIT_DB_PASSWORD name it. With none
 * set the cockpit uses ddev's database service, which is what a checkout of
 * this project under ddev has.
 */
final class Config {

  /**
   * The version the cockpit reports to an MCP client and on its status page.
   */
  public const VERSION = '0.1.0';

  public function __construct(
    public readonly string $dsn,
    public readonly string $user,
    public readonly string $password,
    public readonly string $root,
  ) {}

  /**
   * The configuration the environment gives.
   *
   * @param array<string, string> $env
   *   The environment, or NULL for the process's own.
   */
  public static function fromEnvironment(?array $env = NULL): self {
    $read = static function (string $name) use ($env): string {
      if ($env !== NULL) {
        return $env[$name] ?? '';
      }
      $value = getenv($name);
      return is_string($value) ? $value : '';
    };
    $dsn = $read('COCKPIT_DB_DSN');

    return new self(
      $dsn !== '' ? $dsn : 'mysql:host=db;port=3306;dbname=db;charset=utf8mb4',
      $dsn !== '' ? $read('COCKPIT_DB_USER') : 'db',
      $dsn !== '' ? $read('COCKPIT_DB_PASSWORD') : 'db',
      dirname(__DIR__),
    );
  }

}
