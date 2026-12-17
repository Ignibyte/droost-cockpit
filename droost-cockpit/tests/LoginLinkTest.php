<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Controller\SecurityController;
use Droost\Cockpit\Domain\LoginLinks;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Vaults;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Http\LinkLogScrub;
use Droost\Cockpit\Mcp\Server;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Process\Process;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * One-time sign-in links: `cockpit user:login`, and /login/once/<token>.
 *
 * Every person here is made up, and every link is made in the test's own
 * database.
 */
final class LoginLinkTest extends CockpitTestCase {

  /**
   * The moment the rules are asked at, where a test passes one.
   */
  private const NOW = '2026-12-17 12:00:00';

  /**
   * The rules under test.
   */
  private LoginLinks $links;

  /**
   * Files and folders a test made, to take away after it.
   *
   * @var list<string>
   */
  private array $made = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->links = self::service(LoginLinks::class);
    // The form's limiter counts in a cache, which outlives a test.
    $counts = static::getContainer()->get('cache.rate_limiter');
    $counts->clear();
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    putenv('COCKPIT_BROWSER');
    foreach (array_reverse($this->made) as $path) {
      is_dir($path) ? @rmdir($path) : @unlink($path);
    }
    parent::tearDown();
  }

  /**
   * A moment, so many seconds after the test's own.
   */
  private static function at(int $seconds = 0): \DateTimeImmutable {
    return new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC'))->modify(sprintf('%+d seconds', $seconds));
  }

  /**
   * Makes a link as the operator does, and answers its token.
   */
  private function link(string $username, ?\DateTimeImmutable $now = NULL): string {
    return $this->links->make($username, new Operator(), $now);
  }

  /**
   * Runs a command and answers what it printed.
   *
   * @param list<string> $argv
   *   The arguments as a person types them after `cockpit`.
   *
   * @return array{exit: int, out: string, err: string}
   *   Its exit code and its two streams.
   */
  private function cockpit(array $argv): array {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $application = new Application($kernel);
    $application->setAutoExit(FALSE);
    $name = 'cockpit:' . array_shift($argv);
    $names = $application->has($name) ? array_keys($application->find($name)->getNativeDefinition()->getArguments()) : [];
    $input = ['command' => $name];
    foreach ($argv as $word) {
      if (preg_match('/^(--[a-z][a-z0-9-]*)(?:=(.*))?$/s', $word, $m) === 1) {
        $input[$m[1]] = $m[2] ?? TRUE;
      }
      else {
        $input[(string) array_shift($names)] = $word;
      }
    }
    $tester = new ApplicationTester($application);
    $exit = $tester->run($input, ['capture_stderr_separately' => TRUE, 'interactive' => FALSE]);
    return ['exit' => $exit, 'out' => $tester->getDisplay(), 'err' => $tester->getErrorOutput()];
  }

  /**
   * The token of the link a command printed first.
   */
  private static function printed(string $out): string {
    self::assertSame(1, preg_match('#^\S+/login/once/(\S+)$#m', $out, $found), 'a link is printed');
    return $found[1];
  }

  /**
   * The browser's session, by the id its cookie holds.
   */
  private function sessionId(): string {
    $id = '';
    foreach ($this->browser->getCookieJar()->all() as $cookie) {
      if (stripos($cookie->getName(), 'sess') !== FALSE) {
        $id = (string) $cookie->getValue();
      }
    }
    return $id;
  }

  /**
   * Asks a link's address, and checks what every answer of it says.
   *
   * @param string $token
   *   The token after /login/once/.
   * @param string $to
   *   Where the answer sends the browser.
   * @param array<string, string> $server
   *   What the request says of where it comes from.
   */
  private function open(string $token, string $to, array $server = []): void {
    $this->browser->request('GET', '/login/once/' . $token, [], [], $server);
    self::assertResponseRedirects($to);
    $headers = $this->browser->getResponse()->headers;
    self::assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
    self::assertSame('no-referrer', $headers->get('Referrer-Policy'));
  }

  /**
   * Whether the browser is signed in, and as whom ('' for nobody).
   */
  private function signedInAs(): string {
    $crawler = $this->browser->request('GET', '/');
    if ($this->browser->getResponse()->isRedirect()) {
      self::assertResponseRedirects('/login');
      return '';
    }
    self::assertResponseIsSuccessful();
    return trim($crawler->filter('.user-menu__name')->text());
  }

  /**
   * What the sign-in form says in its alerts, the browser sent there.
   *
   * @return list<string>
   *   Each alert's words.
   */
  private function formSays(): array {
    $crawler = $this->browser->request('GET', '/login');
    self::assertResponseIsSuccessful();
    return array_map(trim(...), $crawler->filter('.flash--error')->each(static fn ($node): string => $node->text()));
  }

  /**
   * A value of a link's row, by its token.
   */
  private function kept(string $token, string $column): mixed {
    self::assertContains($column, ['id', 'user_id', 'token_hash', 'created_at', 'expires_at', 'used_at']);
    return $this->cockpit->unit->em->getConnection()->fetchOne('SELECT ' . $column . ' FROM login_links WHERE token_hash = ?', [hash('sha256', $token)]);
  }

  /**
   * Every row of every table, as text.
   */
  private function tables(): string {
    $connection = $this->cockpit->unit->em->getConnection();
    $held = [];
    foreach ($connection->fetchFirstColumn('SHOW TABLES') as $table) {
      $name = self::words($table);
      $held[$name] = $connection->fetchAllAssociative('SELECT * FROM `' . $name . '`');
    }
    return (string) json_encode($held, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
  }

  /**
   * Catches every record the cockpit logs from here on.
   */
  private function listen(): TestHandler {
    $handler = new TestHandler();
    $on = [];
    foreach (['', '.app', '.request', '.doctrine', '.security', '.php', '.console', '.cache', '.router', '.deprecation'] as $channel) {
      $id = 'monolog.logger' . $channel;
      $logger = static::getContainer()->has($id) ? static::getContainer()->get($id) : NULL;
      if ($logger instanceof Logger) {
        $logger->pushHandler($handler);
        $on[] = $channel;
      }
    }
    self::assertContains('.doctrine', $on, 'the logger Doctrine writes its queries to is listened to');
    self::assertContains('.request', $on, 'the logger of requests is listened to');
    return $handler;
  }

  /**
   * Every record a handler caught, as text: its line and what came with it.
   */
  private static function logged(TestHandler $handler): string {
    $text = '';
    foreach ($handler->getRecords() as $record) {
      $text .= $record->channel . ': ' . $record->message;
      foreach ($record->context + $record->extra as $key => $value) {
        $text .= ' ' . $key . '=' . ($value instanceof \Throwable ? (string) $value : (string) json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
      }
      $text .= "\n";
    }
    return $text;
  }

  /**
   * A program of the test's that writes down the one thing it is given.
   *
   * @return array{0: string, 1: string}
   *   The program, and the file it writes to.
   */
  private function standIn(string $name = 'browser'): array {
    $dir = sys_get_temp_dir() . '/cockpit-link-' . bin2hex(random_bytes(6));
    mkdir($dir, 0700);
    $given = $dir . '/given';
    $program = $dir . '/' . $name;
    file_put_contents($program, "#!/bin/sh\nprintf '%s' \"\$1\" > " . escapeshellarg($given) . "\n");
    chmod($program, 0700);
    array_push($this->made, $dir, $given, $program);
    return [$program, $given];
  }

  /**
   * The command prints one link and how long it lasts.
   */
  public function testCommandPrintsOneLinkAndHowLongItLasts(): void {
    $this->person('rae', 'Rae');
    $origin = substr(self::service(UrlGeneratorInterface::class)->generate('cockpit_login', [], UrlGeneratorInterface::ABSOLUTE_URL), 0, -strlen('/login'));
    self::assertMatchesRegularExpression('#^https?://[^/]+$#', $origin);

    $first = $this->cockpit(['user:login', 'rae', '--url=https://cockpit.example:8787/']);
    self::assertSame(0, $first['exit'], $first['err']);
    self::assertSame('', $first['err']);
    $lines = explode("\n", rtrim($first['out']));
    self::assertCount(2, $lines);
    self::assertMatchesRegularExpression('#^https://cockpit\.example:8787/login/once/[A-Za-z0-9_-]{43}$#', $lines[0]);
    self::assertSame('It signs rae in once, within 5 minutes.', $lines[1]);
    $token = self::printed($first['out']);
    self::assertSame(32, strlen((string) base64_decode(strtr($token, '-_', '+/'), TRUE)));

    $second = $this->cockpit(['user:login', 'rae']);
    self::assertSame(0, $second['exit'], $second['err']);
    self::assertStringStartsWith($origin . '/login/once/', $second['out']);
    self::assertNotSame($token, self::printed($second['out']));
    self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', self::printed($second['out']));
  }

  /**
   * A person the cockpit does not have gets no link.
   */
  public function testUnknownPersonIsRefusedInPlainWords(): void {
    $this->person('rae', 'Rae');
    $before = $this->everything();
    foreach ([['user:login', 'nobody'], ['user:login', 'nobody', '--open']] as $argv) {
      $refused = $this->cockpit($argv);
      self::assertSame(1, $refused['exit']);
      self::assertSame("no user named nobody.\n", $refused['err']);
      self::assertSame('', $refused['out']);
    }
    self::assertSame($before, $this->everything());
    self::assertSame(0, $this->rows('login_links'));
    self::assertSame(0, $this->rows('person_log'));
  }

  /**
   * The table keeps a token's hash and its times, and never the token.
   */
  public function testTableKeepsTheHashAndNeverTheToken(): void {
    $rae = $this->person('rae', 'Rae');
    $this->person('kit', 'Kit');
    $connection = $this->cockpit->unit->em->getConnection();
    $columns = $connection->fetchFirstColumn('SHOW COLUMNS FROM login_links');
    sort($columns);
    self::assertSame(['created_at', 'expires_at', 'id', 'token_hash', 'used_at', 'user_id'], $columns);

    $token = self::printed($this->cockpit(['user:login', 'rae'])['out']);
    $this->link('kit');
    $row = $connection->fetchAssociative('SELECT * FROM login_links WHERE user_id = ?', [$rae->id]);
    self::assertIsArray($row);
    self::assertSame(hash('sha256', $token), $row['token_hash']);
    self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', self::words($row['token_hash']));
    self::assertNull($row['used_at']);
    self::assertSame(300, strtotime(self::words($row['expires_at'])) - strtotime(self::words($row['created_at'])));
    $tables = $this->tables();
    self::assertStringContainsString(hash('sha256', $token), $tables, 'the tables were read');
    self::assertStringNotContainsString($token, $tables);

    $connection->executeStatement('DELETE FROM users WHERE id = ?', [$rae->id]);
    self::assertSame(1, $this->rows('login_links'), 'theirs went with them, and Kit\'s stays');
    self::assertFalse($connection->fetchOne('SELECT id FROM login_links WHERE user_id = ?', [$rae->id]));
  }

  /**
   * A good link signs the person in as the form does.
   */
  public function testGoodLinkSignsThePersonInAsTheFormDoes(): void {
    $rae = $this->person('rae', 'Rae');
    self::assertNull($this->cockpit->unit->em->getConnection()->fetchOne('SELECT last_login_at FROM users WHERE id = ?', [$rae->id]));
    $token = $this->link('rae');
    self::assertSame([], $this->formSays());
    $before = $this->sessionId();
    self::assertNotSame('', $before, 'the browser has a session before it signs in');
    $began = time();

    $this->open($token, '/');
    self::assertNotSame('', $this->sessionId());
    self::assertNotSame($before, $this->sessionId(), 'the session\'s id is renewed');
    self::assertSame('Rae', $this->signedInAs());
    $last = $this->cockpit->unit->em->getConnection()->fetchOne('SELECT last_login_at FROM users WHERE id = ?', [$rae->id]);
    self::assertIsString($last);
    $at = new \DateTimeImmutable($last, new \DateTimeZone('UTC'))->getTimestamp();
    self::assertGreaterThanOrEqual($began, $at);
    self::assertLessThanOrEqual(time(), $at);
    self::assertNotNull($this->kept($token, 'used_at'));
  }

  /**
   * A link works once, and only one of two takes gets the person.
   */
  public function testLinkWorksOnce(): void {
    $this->person('rae', 'Rae');
    $token = $this->link('rae');
    $this->open($token, '/');
    self::assertSame('Rae', $this->signedInAs());

    // The same browser, signed out; then another.
    $this->browser->getCookieJar()->clear();
    $this->open($token, '/login');
    self::assertSame('', $this->signedInAs());
    $this->browser->getCookieJar()->clear();
    $this->open($token, '/login');
    self::assertSame('', $this->signedInAs());

    // Two takes of one token: the row is given to one.
    $handler = $this->listen();
    $again = $this->link('rae');
    $first = $this->links->take($again);
    $second = $this->links->take($again);
    self::assertInstanceOf(User::class, $first);
    self::assertSame('rae', $first->username);
    self::assertNull($second);
    self::assertMatchesRegularExpression('/UPDATE login_links SET used_at = \S+ WHERE token_hash = \S+ AND used_at IS NULL AND expires_at > /', self::logged($handler));
  }

  /**
   * A link runs out five minutes after it was made.
   */
  public function testLinkRunsOutAfterFiveMinutes(): void {
    $this->person('rae', 'Rae');
    $late = $this->link('rae', self::at());
    self::assertNull($this->links->take($late, self::at(300)));
    self::assertNull($this->links->take($late, self::at(301)));
    self::assertNull($this->kept($late, 'used_at'));
    $rae = $this->links->take($late, self::at(299));
    self::assertInstanceOf(User::class, $rae);
    self::assertSame('rae', $rae->username);

    // Through the route, by the clock: one made six minutes ago.
    $old = $this->link('rae', new \DateTimeImmutable('-6 minutes', new \DateTimeZone('UTC')));
    $this->open($old, '/login');
    self::assertSame('', $this->signedInAs());
  }

  /**
   * A new link ends the person's earlier ones, and nobody else's.
   */
  public function testNewLinkEndsThePersonsEarlierOnes(): void {
    $this->person('rae', 'Rae');
    $this->person('kit', 'Kit');
    $earlier = $this->link('rae');
    $kits = $this->link('kit');
    $new = $this->link('rae');
    self::assertSame(2, $this->rows('login_links'));

    $this->open($earlier, '/login');
    self::assertSame('', $this->signedInAs());
    $this->open($new, '/');
    self::assertSame('Rae', $this->signedInAs());
    $this->browser->getCookieJar()->clear();
    $this->open($kits, '/');
    self::assertSame('Kit', $this->signedInAs());
  }

  /**
   * Used, run out and never made are told in the same one sentence.
   */
  public function testThreeLinksThatDoNotWorkSayTheSameSentence(): void {
    $this->person('rae', 'Rae');
    $this->person('kit', 'Kit');
    $used = $this->link('rae');
    $this->open($used, '/');
    $this->browser->getCookieJar()->clear();
    $ranOut = $this->link('kit', new \DateTimeImmutable('-10 minutes', new \DateTimeZone('UTC')));
    $never = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

    $sentence = 'That sign-in link does not work: it was used, has run out or was never made.';
    foreach (['used' => $used, 'run out' => $ranOut, 'never made' => $never] as $which => $token) {
      $this->open($token, '/login');
      self::assertSame([$sentence], $this->formSays(), $which);
      self::assertSame([], $this->formSays(), 'and not when the form is asked again');
    }
  }

  /**
   * The route answers GET only.
   */
  public function testRouteAnswersGetOnly(): void {
    $this->person('rae', 'Rae');
    $token = $this->link('rae');
    foreach (['POST', 'PUT', 'DELETE'] as $method) {
      $this->browser->request($method, '/login/once/' . $token);
      self::assertResponseStatusCodeSame(405, $method);
      self::assertSame('', $this->signedInAs());
    }
    self::assertNull($this->kept($token, 'used_at'));
    $this->open($token, '/');
  }

  /**
   * Five links that do not work, and the address waits, a good link's too.
   */
  public function testRouteIsThrottledAsTheFormIs(): void {
    $this->person('rae', 'Rae');
    $token = $this->link('rae');
    for ($try = 1; $try <= 5; $try++) {
      $this->open('no-such-link-' . $try . '-' . bin2hex(random_bytes(8)), '/login');
      self::assertSame([SecurityController::NO_SUCH_LINK], $this->formSays());
    }
    $this->open($token, '/login');
    $says = $this->formSays();
    self::assertCount(1, $says);
    self::assertStringContainsString('Too many sign-in links that do not work were tried from here. Wait ', $says[0]);
    self::assertMatchesRegularExpression('/Wait (1[0-6]|[1-9]) minutes?, then make a new one\.$/', $says[0]);
    self::assertSame('', $this->signedInAs());
    self::assertNull($this->kept($token, 'used_at'), 'the good link was not looked at');

    // The count is the address's: from another one the link works.
    $this->open($token, '/', ['REMOTE_ADDR' => '203.0.113.9']);
    self::assertSame('Rae', $this->signedInAs());
  }

  /**
   * The token reaches no log, table, session or event.
   */
  public function testTokenReachesNoLogTableSessionOrEvent(): void {
    $this->person('rae', 'Rae');
    $began = time();
    $handler = $this->listen();
    $raised = [];
    $dispatcher = self::service(EventDispatcherInterface::class);
    foreach (glob(dirname(__DIR__) . '/src/Event/*.php') ?: [] as $file) {
      $class = 'Droost\\Cockpit\\Event\\' . basename($file, '.php');
      $dispatcher->addListener($class, static function (object $event) use (&$raised): void {
        $raised[] = $event::class;
      });
    }

    $made = $this->cockpit(['user:login', 'rae', '--url=https://cockpit.example']);
    self::assertSame(0, $made['exit'], $made['err']);
    $token = self::printed($made['out']);
    $this->browser->request('POST', '/login/once/' . $token);
    self::assertResponseStatusCodeSame(405);
    $this->browser->request('GET', '/login/once/' . $token . '/more');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/login/once/' . $token . '?from=mail');
    self::assertResponseRedirects('/');
    self::assertSame('Rae', $this->signedInAs());
    $this->browser->getCookieJar()->clear();
    $this->open($token, '/login');
    self::assertSame([SecurityController::NO_SUCH_LINK], $this->formSays());

    $logged = self::logged($handler);
    self::assertStringContainsString('Matched route', $logged, 'the router was heard');
    self::assertStringContainsString('cockpit_login_once', $logged);
    self::assertStringContainsString('/login/once/' . LinkLogScrub::GONE, $logged, 'and so was the link\'s address, without its token');
    self::assertStringContainsString('UPDATE login_links', $logged, 'Doctrine\'s queries were heard');
    self::assertStringContainsString('Method Not Allowed', $logged, 'the refused POST was heard');
    self::assertStringContainsString('NotFoundHttpException', $logged, 'and the address with no route');
    self::assertStringNotContainsString($token, $logged, 'the token is in no record');
    self::assertStringNotContainsString(substr($token, 0, 20), $logged, 'nor its beginning');

    self::assertStringNotContainsString($token, $this->tables());
    $sessions = '';
    clearstatcache();
    foreach (glob(self::words(static::getContainer()->getParameter('kernel.cache_dir')) . '/sessions/*') ?: [] as $file) {
      if (filemtime($file) >= $began) {
        $sessions .= (string) file_get_contents($file);
      }
    }
    self::assertStringContainsString('_security_main', $sessions, 'the sessions were read');
    self::assertStringNotContainsString($token, $sessions);
    self::assertSame([], $raised, 'making and using a link raises no event of the cockpit\'s');
  }

  /**
   * The people's log says a link was made and used, without the token.
   */
  public function testPeopleLogSaysMadeAndUsedWithoutTheToken(): void {
    $rae = $this->person('rae', 'Rae');
    $connection = $this->cockpit->unit->em->getConnection();
    $token = self::printed($this->cockpit(['user:login', 'rae'])['out']);
    self::assertSame(
      [['operator', 'link_made', 'rae', NULL, $rae->id]],
      array_map(array_values(...), $connection->fetchAllAssociative('SELECT actor, kind, about_name, user_id, about_id FROM person_log ORDER BY id')),
    );

    $this->open('never-made-' . bin2hex(random_bytes(8)), '/login');
    self::assertSame(1, $this->rows('person_log'), 'a link that does not work writes none');
    $this->open($token, '/');
    self::assertSame(
      [['operator', 'link_made', 'rae', NULL, $rae->id], ['Rae', 'link_used', 'rae', $rae->id, $rae->id]],
      array_map(array_values(...), $connection->fetchAllAssociative('SELECT actor, kind, about_name, user_id, about_id FROM person_log ORDER BY id')),
    );
    $this->browser->getCookieJar()->clear();
    $this->open($token, '/login');
    self::assertSame(2, $this->rows('person_log'), 'nor does one used before');
    $log = (string) json_encode($connection->fetchAllAssociative('SELECT * FROM person_log'));
    self::assertStringNotContainsString($token, $log);
    self::assertStringNotContainsString(hash('sha256', $token), $log);

    $this->browser->loginUser($this->cockpit->people->entity('rae'));
    $this->browser->request('GET', '/activity?log=people');
    self::assertResponseIsSuccessful();
    $page = (string) preg_replace('/\s+/', ' ', strip_tags((string) $this->browser->getResponse()->getContent()));
    self::assertStringContainsString('made a one-time sign-in link for rae at the command line', $page);
    self::assertStringContainsString('signed in with a one-time sign-in link', $page);
    self::assertStringNotContainsString($token, $page);
  }

  /**
   * With --open the link goes to the browser's program and is not printed.
   */
  public function testOpenGivesTheLinkToTheBrowserAndPrintsNoToken(): void {
    $this->person('rae', 'Rae');
    [$program, $given] = $this->standIn();
    putenv('COCKPIT_BROWSER=' . $program);
    $opened = $this->cockpit(['user:login', 'rae', '--open', '--url=http://localhost']);
    self::assertSame(0, $opened['exit'], $opened['err']);
    self::assertFileExists($given);
    $link = (string) file_get_contents($given);
    self::assertMatchesRegularExpression('#^http://localhost/login/once/[A-Za-z0-9_-]{43}$#', $link);
    $token = substr($link, strlen('http://localhost/login/once/'));
    foreach ([$opened['out'], $opened['err']] as $stream) {
      self::assertStringNotContainsString($token, $stream);
      self::assertStringNotContainsString('/login/once', $stream);
    }
    self::assertSame("Opened a one-time sign-in link for rae in the browser. It works once, within 5 minutes.\n", $opened['out']);
    $this->open($token, '/');
    self::assertSame('Rae', $this->signedInAs());

    // A machine with nothing that opens one: refused, and no link is made.
    $links = $this->rows('login_links');
    $log = $this->rows('person_log');
    putenv('COCKPIT_BROWSER=' . dirname($program) . '/no-such-program');
    $refused = $this->cockpit(['user:login', 'rae', '--open']);
    self::assertSame(1, $refused['exit']);
    self::assertSame('', $refused['out']);
    self::assertStringContainsString('nothing here opens a link in a browser', $refused['err']);
    self::assertStringContainsString('without --open', $refused['err']);
    self::assertSame([$links, $log], [$this->rows('login_links'), $this->rows('person_log')]);

    // A program that fails: said, and still no token.
    $fails = dirname($program) . '/fails';
    file_put_contents($fails, "#!/bin/sh\nexit 3\n");
    chmod($fails, 0700);
    $this->made[] = $fails;
    putenv('COCKPIT_BROWSER=' . $fails);
    $failed = $this->cockpit(['user:login', 'rae', '--open']);
    self::assertSame(1, $failed['exit']);
    self::assertSame('', $failed['out']);
    self::assertStringContainsString('the browser did not open', $failed['err']);
    self::assertStringNotContainsString('/login/once', $failed['err']);
  }

  /**
   * The add-on's host command passes the address, and opens on the host.
   */
  public function testAddOnsHostCommandOpensOnTheHostAndPrintsNoToken(): void {
    $script = dirname(__DIR__, 2) . '/commands/host/cockpit';
    self::assertFileExists($script);
    [$open, $given] = $this->standIn('open');
    $bin = dirname($open);
    copy($open, $bin . '/xdg-open');
    chmod($bin . '/xdg-open', 0700);
    $asked = $bin . '/asked';
    $token = 'c3RhbmQtaW4tdG9rZW4tZm9yLXRoZS1ob3N0LWNvbW1hbmQ';
    $link = 'https://demo.ddev.site:8787/login/once/' . $token;
    // Docker's stand-in: the container is running, and its command prints
    // what the cockpit's would.
    file_put_contents($bin . '/docker', "#!/bin/sh\nif [ \"\$1\" = inspect ]; then echo true; exit 0; fi\n"
      . "printf '%s\\n' \"\$*\" >> " . escapeshellarg($asked) . "\n"
      . "printf '%s\\n%s\\n' " . escapeshellarg($link) . " 'It signs rae in once, within 5 minutes.'\n");
    chmod($bin . '/docker', 0700);
    array_push($this->made, $bin . '/xdg-open', $asked, $bin . '/docker');
    $run = static function (array $words) use ($script, $bin): Process {
      $process = new Process(array_merge(['bash', $script], $words), NULL, [
        'PATH' => $bin . ':' . getenv('PATH'),
        'DDEV_SITENAME' => 'demo',
        'DDEV_PRIMARY_URL' => 'https://demo.ddev.site',
        'DDEV_APPROOT' => $bin,
      ]);
      $process->run();
      return $process;
    };

    $opened = $run(['user:login', 'rae', '--open']);
    self::assertSame(0, $opened->getExitCode(), $opened->getErrorOutput());
    self::assertSame($link, (string) file_get_contents($given), 'the host\'s opener was given the link the container printed');
    foreach ([$opened->getOutput(), $opened->getErrorOutput()] as $stream) {
      self::assertStringNotContainsString($token, $stream);
      self::assertStringNotContainsString('/login/once', $stream);
    }
    self::assertStringContainsString('Opened a one-time sign-in link for rae', $opened->getOutput());
    self::assertStringContainsString('php /app/bin/cockpit user:login rae --url=https://demo.ddev.site:8787', (string) file_get_contents($asked));
    self::assertStringNotContainsString('--open', (string) file_get_contents($asked), 'the container is not asked to open anything');

    unlink($given);
    unlink($asked);
    $printed = $run(['user:login', 'rae']);
    self::assertSame(0, $printed->getExitCode(), $printed->getErrorOutput());
    self::assertStringContainsString('php /app/bin/cockpit user:login rae --url=https://demo.ddev.site:8787', (string) file_get_contents($asked));
    self::assertStringStartsWith($link . "\n", $printed->getOutput());
    self::assertFileDoesNotExist($given, 'nothing is opened unless asked');
  }

  /**
   * Nothing but the command on the host makes a link.
   */
  public function testOnlyTheCommandOnTheHostMakesLink(): void {
    $project = $this->project();
    $rae = $this->person('rae', 'Rae', TRUE);

    // What a seat is listed.
    $server = self::service(Server::class);
    foreach (['a manager\'s seat' => $this->manager(), 'an agent\'s seat' => $this->agent($project)] as $who => $seat) {
      $tools = self::dig($server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat), 'result', 'tools');
      self::assertIsArray($tools);
      self::assertGreaterThan(20, count($tools));
      foreach (['tools/list', 'prompts/list', 'resources/list', 'resources/templates/list'] as $method) {
        $listed = (string) json_encode($server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method], $seat));
        self::assertDoesNotMatchRegularExpression('/sign-in link|login.?link|one-time|user:login|login\W+once/i', $listed, $who . ' is listed nothing of it by ' . $method);
      }
    }

    // The one route, which takes a link and makes none.
    $routes = [];
    foreach (self::service(RouterInterface::class)->getRouteCollection() as $name => $route) {
      if (stripos($name, 'once') !== FALSE || stripos($route->getPath(), 'once') !== FALSE || stripos($name, 'login_link') !== FALSE) {
        $routes[$name] = [$route->getPath(), $route->getMethods()];
      }
    }
    self::assertSame(['cockpit_login_once' => ['/login/once/{token}', ['GET']]], $routes);
    $this->browser->loginUser($rae);
    $before = $this->rows('login_links');
    $this->browser->request('GET', '/login/once/' . bin2hex(random_bytes(16)));
    self::assertSame($before, $this->rows('login_links'));

    // Cockpit, which the tools, the API and the extensions hold.
    foreach (new \ReflectionClass(Cockpit::class)->getProperties() as $property) {
      $type = $property->getType();
      self::assertStringNotContainsStringIgnoringCase('link', $property->getName() . ' ' . ($type instanceof \ReflectionNamedType ? $type->getName() : ''));
    }

    // The source: who names the rules, and who calls make().
    $root = dirname(__DIR__);
    $names = [];
    $makes = [];
    $read = 0;
    foreach ([$root . '/src', $root . '/extensions'] as $folder) {
      $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
      foreach ($files as $file) {
        if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
          continue;
        }
        $read++;
        $source = (string) file_get_contents($file->getPathname());
        $path = substr($file->getPathname(), strlen($root) + 1);
        if (preg_match('/LoginLinks?\b|login_links/', $source) === 1) {
          $names[] = $path;
        }
        if (preg_match('/links\s*->\s*make\s*\(/i', $source) === 1) {
          $makes[] = $path;
        }
      }
    }
    sort($names);
    self::assertGreaterThan(100, $read);
    self::assertSame([
      'src/Command/UserLoginCommand.php',
      'src/Controller/SecurityController.php',
      'src/Domain/LoginLinks.php',
      'src/Entity/LoginLink.php',
    ], $names);
    self::assertSame(['src/Command/UserLoginCommand.php'], $makes);
    self::assertStringNotContainsString('make(', (string) file_get_contents($root . '/src/Controller/SecurityController.php'));

    // And the rule itself takes the operator only.
    foreach (['a person, an admin' => $rae, 'a manager\'s seat' => $this->manager('other')] as $who => $actor) {
      try {
        $this->links->make('rae', $actor);
        self::fail($who . ' made a link');
      }
      catch (CockpitError $refused) {
        self::assertSame(403, $refused->status, $who);
        self::assertStringContainsString('at the command line on the cockpit\'s host', $refused->getMessage());
      }
    }
    self::assertSame($before, $this->rows('login_links'));
  }

  /**
   * Signing in by a link does not open the person's Vault.
   */
  public function testLinkDoesNotOpenTheVault(): void {
    $rae = $this->person('rae', 'Rae');
    $vaults = self::service(Vaults::class);
    $password = 'a made-up vault phrase ' . bin2hex(random_bytes(4));
    $value = 'made-up-value-' . bin2hex(random_bytes(8));
    $vaults->setUp($rae, $password, $password, ['ops' => 1, 'mem' => 8192]);
    $id = $vaults->add($rae, 'Mail', $value);

    $this->open($this->link('rae'), '/');
    $crawler = $this->browser->request('GET', '/vault');
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Mail', (string) $this->browser->getResponse()->getContent());
    self::assertStringNotContainsString($value, (string) $this->browser->getResponse()->getContent());
    $form = $crawler->filter('form[action="/vault/' . $id . '/show"]');
    self::assertCount(1, $form);
    self::assertCount(1, $form->filter('input[name=password]'), 'the vault password is asked');
    $token = $form->filter('input[name=_token]')->attr('value');
    foreach ([[], ['password' => '']] as $typed) {
      $this->browser->request('POST', '/vault/' . $id . '/show', ['_token' => $token] + $typed);
      self::assertResponseStatusCodeSame(403);
      self::assertStringNotContainsString($value, (string) $this->browser->getResponse()->getContent());
    }
    $this->browser->request('POST', '/vault/' . $id . '/show', ['_token' => $token, 'password' => $password]);
    self::assertResponseIsSuccessful();
    self::assertStringContainsString($value, (string) $this->browser->getResponse()->getContent());
  }

}
