<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Schema;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * A test over a real database: the kernel's test one, emptied for each test.
 *
 * The database is the one .env.test names with `_test` added to its name
 * (cockpit_test under ddev), or the one DATABASE_URL names. Its schema is
 * made by the migrations, once for the suite.
 */
abstract class CockpitTestCase extends WebTestCase {

  /**
   * The cockpit under test.
   */
  protected Cockpit $cockpit;

  /**
   * A browser for the cockpit's pages.
   */
  protected KernelBrowser $browser;

  /**
   * Whether this run has brought the schema up.
   */
  private static bool $migrated = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->browser = static::createClient();
    // One container for the whole test, so the entities a test holds stay
    // the ones the cockpit works on.
    $this->browser->disableReboot();
    $em = self::service(EntityManagerInterface::class);
    $connection = $em->getConnection();

    if (!self::$migrated) {
      // The server is asked for the database before anything uses it.
      $params = $connection->getParams();
      $read = static fn (string $key, string $default): string => is_scalar($params[$key] ?? NULL) ? (string) $params[$key] : $default;
      $server = new \PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $read('host', '127.0.0.1'), (int) $read('port', '3306')), $read('user', 'root'), $read('password', ''));
      $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $read('dbname', 'cockpit_test')) . '` CHARACTER SET utf8mb4');
      $server = NULL;
      $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
      foreach ($connection->fetchFirstColumn('SHOW TABLES') as $table) {
        $connection->executeStatement('DROP TABLE `' . (is_string($table) ? $table : '') . '`');
      }
      $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
      self::service(Schema::class)->migrate();
      self::$migrated = TRUE;
    }
    else {
      $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
      foreach ($connection->fetchFirstColumn('SHOW TABLES') as $table) {
        if ($table !== 'doctrine_migration_versions') {
          $connection->executeStatement('TRUNCATE TABLE `' . (is_string($table) ? $table : '') . '`');
        }
      }
      $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }
    $this->cockpit = self::service(Cockpit::class);
  }

  /**
   * A service of the cockpit, by its class.
   *
   * @param class-string<T> $class
   *   The class.
   *
   * @return T
   *   The service.
   *
   * @template T of object
   */
  protected static function service(string $class): object {
    $service = static::getContainer()->get($class);
    if (!$service instanceof $class) {
      self::fail(sprintf('the container has no %s', $class));
    }
    return $service;
  }

  /**
   * How many rows a table has, for one project or for all.
   */
  protected function rows(string $table, ?int $projectId = NULL): int {
    $sql = 'SELECT COUNT(*) FROM `' . $table . '`' . ($projectId === NULL ? '' : ' WHERE project_id = ' . $projectId);
    $count = $this->cockpit->unit->em->getConnection()->fetchOne($sql);
    return is_numeric($count) ? (int) $count : 0;
  }

  /**
   * Every row of every table, to tell whether a request changed anything.
   */
  protected function everything(): string {
    $connection = $this->cockpit->unit->em->getConnection();
    $held = [];
    foreach ($connection->fetchFirstColumn('SHOW TABLES') as $table) {
      $name = self::words($table);
      $held[$name] = $connection->fetchAllAssociative('SELECT * FROM `' . $name . '` ORDER BY 1');
    }
    return hash('sha256', (string) json_encode($held));
  }

  /**
   * Several values of one array, by their keys, in the order asked for.
   *
   * @return list<mixed>
   *   The value under each key; NULL where there is none.
   */
  protected static function pick(mixed $from, string ...$keys): array {
    return array_map(static fn (string $key): mixed => self::dig($from, $key), array_values($keys));
  }

  /**
   * A person who signs in to the pages: in no project, unless an admin.
   */
  protected function person(string $username = 'chad', string $name = 'Chad', bool $admin = FALSE): User {
    $user = new User($username, $name);
    $user->roles = $admin ? ['ROLE_ADMIN'] : [];
    $this->cockpit->unit->em->persist($user);
    $this->cockpit->unit->em->flush();
    return $user;
  }

  /**
   * A person who is no admin and is in a project, let in by the operator.
   */
  protected function member(string $username = 'chad', string $name = 'Chad', string $project = 'demo'): User {
    $user = $this->person($username, $name);
    $this->cockpit->members->add($this->cockpit->projects->bySlug($project), $user, new Operator());
    return $user;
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
   * Sends the cockpit a request, as a program would.
   *
   * @param string $method
   *   The HTTP method.
   * @param string $path
   *   The path, with its query.
   * @param string $token
   *   A bearer token, or '' for none.
   * @param mixed $body
   *   The body: a string as it is, anything else as JSON.
   * @param array<string, string> $headers
   *   More headers, by lower-case name.
   */
  protected function request(string $method, string $path, string $token = '', mixed $body = NULL, array $headers = []): Answer {
    $server = [];
    foreach (($token === '' ? [] : ['authorization' => 'Bearer ' . $token]) + $headers as $name => $value) {
      $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
    }
    $content = is_string($body) ? $body : ($body === NULL ? '' : (string) json_encode($body));
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $response = $kernel->handle(Request::create($path, $method, [], [], [], $server, $content));
    $answered = [];
    foreach ($response->headers->all() as $name => $values) {
      $answered[implode('-', array_map(ucfirst(...), explode('-', (string) $name)))] = (string) ($values[0] ?? '');
    }
    $answered['WWW-Authenticate'] = $answered['Www-Authenticate'] ?? '';
    if ($answered['WWW-Authenticate'] === '') {
      unset($answered['WWW-Authenticate']);
    }
    return new Answer($response->getStatusCode(), $answered, (string) $response->getContent());
  }

  /**
   * An answer's JSON body.
   *
   * @return array<string, mixed>
   *   The decoded object.
   */
  protected static function body(Answer $response): array {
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
   * A value asserted to be text.
   */
  protected static function words(mixed $value): string {
    self::assertIsString($value);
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
