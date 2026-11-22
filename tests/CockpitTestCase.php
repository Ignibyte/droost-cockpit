<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Config;
use Droost\Cockpit\Db\Database;
use Droost\Cockpit\Domain\Seat;
use Droost\Cockpit\Http\Kernel;
use Droost\Cockpit\Http\Request;
use Droost\Cockpit\Http\Response;
use PHPUnit\Framework\TestCase;

/**
 * A test over a real database: MySQL owns the tickets, so MySQL is tested.
 *
 * COCKPIT_TEST_DSN, _USER and _PASSWORD name a database the suite may empty.
 * With none set it is `cockpit_test` on ddev's database service, made as
 * root. The schema is migrated once a process and every table is emptied
 * before each test.
 */
abstract class CockpitTestCase extends TestCase {

  /**
   * The cockpit under test.
   */
  protected Cockpit $cockpit;

  /**
   * Whether this process has migrated the test database.
   */
  private static bool $migrated = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $dsn = getenv('COCKPIT_TEST_DSN');
    $user = getenv('COCKPIT_TEST_USER');
    $password = getenv('COCKPIT_TEST_PASSWORD');
    if (!is_string($dsn) || $dsn === '') {
      $root = new \PDO('mysql:host=db;port=3306;charset=utf8mb4', 'root', 'root');
      $root->exec('CREATE DATABASE IF NOT EXISTS cockpit_test CHARACTER SET utf8mb4');
      $dsn = 'mysql:host=db;port=3306;dbname=cockpit_test;charset=utf8mb4';
      $user = 'root';
      $password = 'root';
    }
    $config = new Config($dsn, is_string($user) ? $user : '', is_string($password) ? $password : '', dirname(__DIR__) . '/droost-cockpit');
    $db = Database::connect($config->dsn, $config->user, $config->password);
    $this->cockpit = new Cockpit($db, $config);

    if (!self::$migrated) {
      $db->run('SET FOREIGN_KEY_CHECKS = 0');
      foreach ($db->all('SHOW TABLES') as $row) {
        $db->run('DROP TABLE `' . (string) reset($row) . '`');
      }
      $db->run('SET FOREIGN_KEY_CHECKS = 1');
      $this->cockpit->migrator()->migrate();
      self::$migrated = TRUE;
      return;
    }
    $db->run('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->all('SHOW TABLES') as $row) {
      $table = (string) reset($row);
      if ($table !== 'migrations') {
        $db->run('TRUNCATE TABLE `' . $table . '`');
      }
    }
    $db->run('SET FOREIGN_KEY_CHECKS = 1');
  }

  /**
   * A project, by its id.
   */
  protected function project(string $slug = 'demo'): int {
    $this->cockpit->projects->create($slug);
    return $this->cockpit->projects->id($slug);
  }

  /**
   * A manager's seat, bound to no project unless one is given.
   */
  protected function manager(string $name = 'desk', ?int $projectId = NULL): Seat {
    return $this->cockpit->seats->create($name, Seat::MANAGER, $projectId, 'claude-desktop')['seat'];
  }

  /**
   * An agent's seat in a project.
   */
  protected function agent(int $projectId, string $name = 'agent'): Seat {
    return $this->cockpit->seats->create($name, Seat::AGENT, $projectId, 'claude-code')['seat'];
  }

  /**
   * A seat's token: a new seat is made, and its token answered.
   */
  protected function token(string $name, string $role, ?int $projectId): string {
    return $this->cockpit->seats->create($name, $role, $projectId)['token'];
  }

  /**
   * Sends a request through the kernel, as the front controller would.
   *
   * @param string $method
   *   The method.
   * @param string $path
   *   The path, with its query.
   * @param string $token
   *   The bearer token, or ''.
   * @param mixed $body
   *   A value to send as JSON, or a string to send as it is, or NULL.
   * @param array<string, string> $headers
   *   More headers, names lower case.
   */
  protected function request(string $method, string $path, string $token = '', mixed $body = NULL, array $headers = []): Response {
    parse_str((string) parse_url($path, PHP_URL_QUERY), $parsed);
    $query = [];
    foreach ($parsed as $key => $value) {
      if (is_string($value)) {
        $query[(string) $key] = $value;
      }
    }
    $kernel = new Kernel(fn (): Cockpit => $this->cockpit);
    return $kernel->handle(new Request(
      $method,
      (string) parse_url($path, PHP_URL_PATH),
      $query,
      ($token === '' ? [] : ['authorization' => 'Bearer ' . $token]) + $headers,
      is_string($body) ? $body : ($body === NULL ? '' : (string) json_encode($body)),
    ));
  }

  /**
   * An answer's JSON body.
   *
   * @return array<string, mixed>
   *   The decoded object.
   */
  protected static function body(Response $response): array {
    $decoded = json_decode($response->body, TRUE);
    self::assertIsArray($decoded, 'the answer is JSON: ' . $response->body);
    $body = [];
    foreach ($decoded as $key => $value) {
      $body[(string) $key] = $value;
    }
    return $body;
  }

  /**
   * A value inside nested arrays, each step asserted to be there.
   */
  protected static function dig(mixed $value, string|int ...$path): mixed {
    foreach ($path as $key) {
      self::assertIsArray($value, sprintf('there is an array to read %s from', $key));
      self::assertArrayHasKey($key, $value);
      $value = $value[$key];
    }
    return $value;
  }

  /**
   * A value asserted to be a whole number.
   */
  protected static function whole(mixed $value): int {
    self::assertIsInt($value);
    return $value;
  }

  /**
   * A run event, as droost writes one.
   *
   * @param int $seq
   *   Its place in the log.
   * @param string $type
   *   Its type.
   * @param array<string, mixed> $payload
   *   Its payload.
   * @param string $run
   *   The run.
   * @param string|null $ticket
   *   The bound ticket.
   *
   * @return array<string, mixed>
   *   The event.
   */
  protected static function event(int $seq, string $type, array $payload = [], string $run = 'run-8c2d4e6f1a3b', ?string $ticket = 'TICKET-1'): array {
    return [
      'schema' => 'droost.run-event/1',
      'event_id' => sprintf('evt-%016x', crc32($run) * 1000 + $seq),
      'seq' => $seq,
      'run_id' => $run,
      'work_item_id' => $ticket,
      'at' => sprintf('2026-11-22T15:%02d:00+00:00', $seq % 60),
      'type' => $type,
      'payload' => $payload,
    ];
  }

}
