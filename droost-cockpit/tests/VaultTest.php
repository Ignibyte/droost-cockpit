<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Vaults;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Mcp\Server;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

/**
 * The Vault: the rules, the page, and that nothing else reaches it.
 *
 * Every password and value here is made up, most of them as the test runs,
 * so that none is a line of this file: the suite's error page prints the
 * lines of the test that asked.
 */
final class VaultTest extends CockpitTestCase {

  /**
   * The moment the rules are asked about: a clock that does not move.
   */
  private const NOW = '2026-12-16 12:00:00';

  /**
   * Argon2id's lowest cost. Only a test passes one: the pages never do.
   */
  private const CHEAP = ['ops' => 1, 'mem' => 8192];

  /**
   * The six routes of the Vault, by name.
   */
  private const ROUTES = [
    'cockpit_vault',
    'cockpit_vault_add',
    'cockpit_vault_password',
    'cockpit_vault_remove',
    'cockpit_vault_setup',
    'cockpit_vault_show',
  ];

  /**
   * The rules under test.
   */
  private Vaults $vaults;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->vaults = self::service(Vaults::class);
  }

  /**
   * The moment, or one some seconds after it.
   */
  private static function at(int $seconds = 0): \DateTimeImmutable {
    return new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC'))->modify(sprintf('+%d seconds', $seconds));
  }

  /**
   * A made-up password or value, new each time and written nowhere.
   */
  private static function made(string $what): string {
    return $what . ' ' . bin2hex(random_bytes(8));
  }

  /**
   * A person with a vault, set up at the tests' cost.
   *
   * @return array{0: \Droost\Cockpit\Entity\User, 1: string}
   *   The person and their vault password.
   */
  private function owner(string $username = 'rae', string $name = 'Rae', bool $admin = FALSE): array {
    $person = $this->person($username, $name, $admin);
    $password = self::made('made-up phrase');
    $this->vaults->setUp($person, $password, $password, self::CHEAP, self::at());
    return [$person, $password];
  }

  /**
   * What a rule refuses with: its status and its words.
   *
   * @param callable(): mixed $work
   *   What is asked of the rule.
   *
   * @return array{0: int, 1: string}
   *   The refusal's status and its line.
   */
  private static function refusal(callable $work): array {
    try {
      $work();
    }
    catch (CockpitError $refused) {
      return [$refused->status, $refused->getMessage()];
    }
    self::fail('the rule refused nothing');
  }

  /**
   * Every column of every row of the two tables, as bytes.
   */
  private function raw(): string {
    $connection = $this->cockpit->unit->em->getConnection();
    $held = '';
    foreach (['vaults', 'vault_items'] as $table) {
      foreach ($connection->fetchAllAssociative('SELECT * FROM ' . $table . ' ORDER BY id') as $row) {
        $held .= implode("\x1F", array_map(static fn (mixed $column): string => is_scalar($column) ? (string) $column : '', $row)) . "\n";
      }
    }
    return $held;
  }

  /**
   * Every row of every table but the Vault's two, to tell what changed.
   */
  private function others(): string {
    $connection = $this->cockpit->unit->em->getConnection();
    $held = [];
    foreach ($connection->fetchFirstColumn('SHOW TABLES') as $table) {
      $name = self::words($table);
      if ($name !== 'vaults' && $name !== 'vault_items') {
        $held[$name] = $connection->fetchAllAssociative('SELECT * FROM `' . $name . '` ORDER BY 1');
      }
    }
    return hash('sha256', (string) json_encode($held));
  }

  /**
   * One column of a person's vault row, as text; NULL where it is empty.
   */
  private function column(User $person, string $column): ?string {
    $value = $this->cockpit->unit->em->getConnection()->fetchOne('SELECT ' . $column . ' FROM vaults WHERE user_id = ?', [$person->id]);
    return is_scalar($value) ? (string) $value : NULL;
  }

  /**
   * A value a row holds, asserted to be a whole number.
   */
  private static function int(mixed $value): int {
    self::assertIsNumeric($value);
    return (int) $value;
  }

  /**
   * Whether text holds a secret: as typed, in base64 or in hexadecimal.
   */
  private static function holds(string $text, string $secret): bool {
    return str_contains($text, $secret) || str_contains($text, base64_encode($secret)) || stripos($text, bin2hex($secret)) !== FALSE;
  }

  /**
   * Catches every record the cockpit logs from here on.
   *
   * @return \Monolog\Handler\TestHandler
   *   The handler, on each of the cockpit's loggers.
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
      foreach ($record->context as $key => $value) {
        $text .= ' ' . $key . '=' . ($value instanceof \Throwable ? (string) $value : (string) json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
      }
      $text .= "\n";
    }
    return $text;
  }

  /**
   * What the sessions hold, as the test's storage wrote them to its files.
   *
   * @param int $since
   *   The time the test began: the files written since are its own.
   */
  private static function sessions(int $since): string {
    $dir = static::getContainer()->getParameter('kernel.cache_dir');
    $held = '';
    clearstatcache();
    foreach (glob($dir . '/sessions/*') ?: [] as $file) {
      if (filemtime($file) >= $since) {
        $held .= (string) file_get_contents($file);
      }
    }
    return $held;
  }

  /**
   * A form's token, from the page the browser is on.
   */
  private function formToken(string $form): string {
    $token = $this->browser->getCrawler()->filter($form . ' input[name=_token]')->first()->attr('value');
    self::assertIsString($token);
    self::assertNotSame('', $token);
    return $token;
  }

  /**
   * Sends a form as a browser on the network would: no caller holds it.
   *
   * The test browser's own call would be a frame of any error's trace, with
   * the posted fields among its arguments. A request over the network has
   * no such frame, so an error page is judged on this one.
   *
   * @param string $path
   *   The path.
   * @param array<string, string> $fields
   *   The posted fields. This method is itself a frame of the trace, so
   *   they are marked as the rules mark a password.
   */
  private function direct(string $path, #[\SensitiveParameter] array $fields): Response {
    $cookies = [];
    foreach ($this->browser->getCookieJar()->all() as $cookie) {
      $cookies[$cookie->getName()] = (string) $cookie->getValue();
    }
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    return $kernel->handle(Request::create($path, 'POST', $fields, $cookies));
  }

  /**
   * Asserts the last answer is for no cache.
   */
  private function assertNoStore(string $what, ?Response $response = NULL): void {
    $response ??= $this->browser->getResponse();
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $what . ' is sent with no-store');
  }

  /**
   * Two tables, one vault for a person, and gone with the person.
   */
  public function testTwoTablesAndPersonsVaultGoesWithThem(): void {
    $connection = $this->cockpit->unit->em->getConnection();
    $columns = static fn (string $table): array => array_map(static fn (mixed $name): string => self::words($name), $connection->fetchFirstColumn('SHOW COLUMNS FROM ' . $table));
    $vault = $columns('vaults');
    $items = $columns('vault_items');
    sort($vault);
    sort($items);
    self::assertSame([
      'created_at',
      'id',
      'locked_key',
      'mem_limit',
      'ops_limit',
      'public_key',
      'salt',
      'updated_at',
      'user_id',
      'wait_until',
      'wrong_tries',
    ], $vault);
    self::assertSame(['created_at', 'id', 'name', 'sealed', 'updated_at', 'vault_id'], $items);

    [$rae] = $this->owner();
    [$kit] = $this->owner('kit', 'Kit');
    $this->vaults->add($rae, 'Mail', self::made('value'), self::at());
    $this->vaults->add($rae, 'Bank', self::made('value'), self::at());
    $this->vaults->add($kit, 'Mail', self::made('value'), self::at());
    self::assertSame([2, 3], [$this->rows('vaults'), $this->rows('vault_items')]);

    // A person has at most one.
    try {
      $connection->executeStatement('INSERT INTO vaults (user_id, public_key, locked_key, salt, ops_limit, mem_limit, wrong_tries, created_at, updated_at) SELECT user_id, public_key, locked_key, salt, ops_limit, mem_limit, 0, created_at, updated_at FROM vaults WHERE user_id = ?', [$rae->id]);
      self::fail('a second vault was made for one person');
    }
    catch (UniqueConstraintViolationException) {
      self::assertSame(2, $this->rows('vaults'));
    }

    $connection->executeStatement('DELETE FROM users WHERE id = ?', [$rae->id]);
    self::assertSame(1, self::int($connection->fetchOne('SELECT COUNT(*) FROM vaults')));
    self::assertSame(1, self::int($connection->fetchOne('SELECT COUNT(*) FROM vault_items')));
    self::assertSame(['Mail'], array_column($this->vaults->names($kit), 'name'));
    self::assertSame($kit->id, self::int($connection->fetchOne('SELECT user_id FROM vaults')));
  }

  /**
   * Setting the vault password makes the vault, once.
   */
  public function testSetUpMakesVaultOnceAndRefusesPasswordThatWillNotDo(): void {
    $rae = $this->person('rae', 'Rae');
    $password = self::made('made-up phrase');
    $other = self::made('another phrase');
    self::assertFalse($this->vaults->has($rae));

    $short = 'a vault password is at least 12 characters. Nothing was saved.';
    $long = 'a vault password is at most 1024 characters. Nothing was saved.';
    $refused = [
      'not the same twice' => [$password, $other, 'the two vault passwords are not the same. Nothing was saved.'],
      'eleven characters' => [str_repeat('k', 11), str_repeat('k', 11), $short],
      'none' => ['', '', $short],
      'over the most' => [str_repeat('k', 1025), str_repeat('k', 1025), $long],
    ];
    foreach ($refused as $what => [$typed, $again, $words]) {
      self::assertSame([400, $words], self::refusal(fn () => $this->vaults->setUp($rae, $typed, $again, self::CHEAP)), $what);
      self::assertSame(0, $this->rows('vaults'), $what);
      self::assertFalse($this->vaults->has($rae));
    }

    // Twelve characters will do, and they are characters, not bytes; so
    // will the most.
    $kit = $this->person('kit', 'Kit');
    $this->vaults->setUp($kit, str_repeat('é', 12), str_repeat('é', 12), self::CHEAP);
    $ann = $this->person('ann', 'Ann');
    $this->vaults->setUp($ann, str_repeat('é', 1024), str_repeat('é', 1024), self::CHEAP);
    self::assertSame(2, $this->rows('vaults'));

    // With no cost given it is libsodium's moderate one.
    $this->vaults->setUp($rae, $password, $password, NULL, self::at());
    self::assertTrue($this->vaults->has($rae));
    self::assertSame(
      [SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE, 0, NULL, self::NOW, self::NOW],
      [
        (int) $this->column($rae, 'ops_limit'),
        (int) $this->column($rae, 'mem_limit'),
        (int) $this->column($rae, 'wrong_tries'),
        $this->column($rae, 'wait_until'),
        $this->column($rae, 'created_at'),
        $this->column($rae, 'updated_at'),
      ],
    );

    // The row is a key pair, the private key locked under the key
    // Argon2id makes of the password, the salt and the cost in the row.
    $salt = (string) base64_decode((string) $this->column($rae, 'salt'), TRUE);
    $locked = (string) base64_decode((string) $this->column($rae, 'locked_key'), TRUE);
    $public = (string) base64_decode((string) $this->column($rae, 'public_key'), TRUE);
    self::assertSame(SODIUM_CRYPTO_PWHASH_SALTBYTES, strlen($salt));
    self::assertSame(SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, strlen($public));
    $key = sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $password, $salt, SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    $secret = sodium_crypto_secretbox_open(substr($locked, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($locked, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
    self::assertIsString($secret, 'the vault password\'s Argon2id key opens the locked private key');
    self::assertSame($public, sodium_crypto_box_publickey_from_secretkey($secret), 'and it is the private key of the public one');

    // Once.
    $before = $this->everything();
    self::assertSame(
      [409, 'your vault already has a password: change it with the one it has. Nothing was saved.'],
      self::refusal(fn () => $this->vaults->setUp($rae, $other, $other, self::CHEAP)),
    );
    self::assertSame($before, $this->everything());
  }

  /**
   * Adding needs no password; a name or value that will not do is refused.
   */
  public function testAddNeedsNoPasswordAndRefusesNameOrValueThatWillNotDo(): void {
    $kit = $this->person('kit', 'Kit');
    self::assertSame(
      [409, 'you have no vault yet: set a vault password first. Nothing was saved.'],
      self::refusal(fn () => $this->vaults->add($kit, 'Mail', self::made('value'))),
    );
    self::assertSame([], $this->vaults->names($kit));

    [$rae] = $this->owner();
    $id = $this->vaults->add($rae, "  Mail, the work one \n", self::made('value'), self::at(60));
    $this->vaults->add($rae, 'bank', self::made('value'), self::at(120));
    $this->vaults->add($rae, 'Ärger 密', self::made('value'), self::at(180));
    $this->vaults->add($rae, str_repeat('n', 120), self::made('value'), self::at(180));
    $names = $this->vaults->names($rae);
    self::assertSame(['Ärger 密', 'bank', 'Mail, the work one', str_repeat('n', 120)], array_column($names, 'name'));
    self::assertSame(
      [
        'id' => $id,
        'name' => 'Mail, the work one',
        'created_at' => '2026-12-16 12:01:00',
        'updated_at' => '2026-12-16 12:01:00',
      ],
      $names[2],
      'a name, its dates and its id, and nothing else',
    );

    $name = 'give the item a name of at most 120 characters, on one line. Nothing was saved.';
    $value = 'give the item a value of at most 16,384 bytes of text. Nothing was saved.';
    $taken = 'your vault already has an item by that name: remove it first to replace it. Nothing was saved.';
    $refused = [
      'no name' => ['', 'v', 400, $name],
      'a name of spaces' => ["  \t ", 'v', 400, $name],
      'a name over the most' => [str_repeat('n', 121), 'v', 400, $name],
      'a name on two lines' => ["one\ntwo", 'v', 400, $name],
      'a name that is not UTF-8' => ["caf\xE9", 'v', 400, $name],
      'no value' => ['Other', '', 400, $value],
      'a value over the most' => ['Other', str_repeat('v', 16385), 400, $value],
      'a value that is not UTF-8' => ['Other', "caf\xE9", 400, $value],
      'the same name' => ['Mail, the work one', 'v', 409, $taken],
      'the same name in another case' => ['BANK', 'v', 409, $taken],
    ];
    $before = $this->everything();
    foreach ($refused as $what => [$asName, $asValue, $status, $words]) {
      self::assertSame([$status, $words], self::refusal(fn () => $this->vaults->add($rae, $asName, $asValue)), $what);
      self::assertSame($before, $this->everything(), $what . ' kept nothing');
    }

    // Another person may call theirs the same.
    [$ann] = $this->owner('ann', 'Ann');
    $this->vaults->add($ann, 'bank', self::made('value'));
    self::assertSame(['bank'], array_column($this->vaults->names($ann), 'name'));
    self::assertCount(4, $this->vaults->names($rae));
  }

  /**
   * Nothing of a value or of the vault password is in a row.
   */
  public function testNoValueAndNoPasswordIsInAnyColumn(): void {
    [$rae, $password] = $this->owner();
    $value = self::made('made-up value');
    $this->vaults->add($rae, 'First', $value);
    $this->vaults->add($rae, 'Twin', $value);
    $lines = "line one of it\nline two of it";
    $this->vaults->add($rae, 'Lines', $lines);

    $raw = $this->raw();
    self::assertStringContainsString('First', $raw, 'the rows are read: a name is in them');
    self::assertGreaterThan(400, strlen($raw));
    foreach (['the value' => $value, 'the vault password' => $password, 'a line of a value' => 'line two of it'] as $what => $secret) {
      self::assertFalse(self::holds($raw, $secret), $what . ' is in no column');
    }

    $sealed = $this->cockpit->unit->em->getConnection()->fetchFirstColumn("SELECT sealed FROM vault_items WHERE name IN ('First', 'Twin') ORDER BY id");
    self::assertCount(2, $sealed);
    self::assertNotSame($sealed[0], $sealed[1], 'one value sealed twice is not the same bytes');
    self::assertSame([$value, $value], [
      $this->vaults->show($rae, 1, $password, self::at())['value'],
      $this->vaults->show($rae, 2, $password, self::at())['value'],
    ]);
  }

  /**
   * The right password gives the value back exactly; a wrong one nothing.
   */
  public function testShowGivesValueBackExactlyForTheRightPasswordOnly(): void {
    [$rae, $password] = $this->owner();
    $values = [
      'Lines' => "first line\nsecond line\r\n\tindented, with a space after \n\nand a last one\n",
      'Signs' => 'pässwörd – 密码 🔑 <b>&amp;</b> "quoted" \\ /',
      'Longest' => str_repeat('k', 16384),
      'Longest to write down' => str_repeat("\x01", 16384),
      'One' => '0',
    ];
    $ids = [];
    foreach ($values as $name => $value) {
      $ids[$name] = $this->vaults->add($rae, $name, $value);
    }
    foreach ($values as $name => $value) {
      self::assertSame(['name' => $name, 'value' => $value], $this->vaults->show($rae, $ids[$name], $password, self::at()), $name);
    }

    $wrong = self::made('not the phrase');
    foreach (['a wrong one' => $wrong, 'none' => '', 'one too long' => str_repeat('k', 1025)] as $what => $typed) {
      // A right one between them, so the wrong ones are never five in a row.
      self::assertSame([403, 'that is not the vault password.'], self::refusal(fn () => $this->vaults->show($rae, $ids['One'], $typed, self::at())), $what);
      $this->vaults->show($rae, $ids['One'], $password, self::at());
    }

    // What is kept for an item was changed: it says so, and does not fail.
    $connection = $this->cockpit->unit->em->getConnection();
    $cannot = [409, 'this item cannot be opened: what is kept for it was changed or damaged.'];
    $moved = $connection->fetchOne('SELECT sealed FROM vault_items WHERE id = ?', [$ids['Signs']]);
    $connection->executeStatement('UPDATE vault_items SET sealed = ? WHERE id = ?', [$moved, $ids['Lines']]);
    self::assertSame($cannot, self::refusal(fn () => $this->vaults->show($rae, $ids['Lines'], $password, self::at())), 'a value moved under another name');
    foreach (['bm90IHNlYWxlZA==', 'not base64 at all !', ''] as $damaged) {
      $connection->executeStatement('UPDATE vault_items SET sealed = ? WHERE id = ?', [$damaged, $ids['One']]);
      self::assertSame($cannot, self::refusal(fn () => $this->vaults->show($rae, $ids['One'], $password, self::at())), 'damaged: ' . $damaged);
    }
    self::assertSame($values['Signs'], $this->vaults->show($rae, $ids['Signs'], $password, self::at())['value']);
  }

  /**
   * Five wrong passwords in a row and the vault waits a minute.
   */
  public function testFiveWrongPasswordsInRowMakeVaultWait(): void {
    [$rae, $password] = $this->owner();
    $value = self::made('value');
    $id = $this->vaults->add($rae, 'Mail', $value);
    $wrong = self::made('not the phrase');
    $try = fn (string $typed, int $seconds): array => self::refusal(fn () => $this->vaults->show($rae, $id, $typed, self::at($seconds)));
    $kept = fn (): array => [(int) $this->column($rae, 'wrong_tries'), $this->column($rae, 'wait_until')];

    // Four wrong, then the right one: the count is set back.
    foreach ([1, 2, 3, 4] as $n) {
      self::assertSame([403, 'that is not the vault password.'], $try($wrong, 0));
      self::assertSame([$n, NULL], $kept());
    }
    self::assertSame($value, $this->vaults->show($rae, $id, $password, self::at())['value']);
    self::assertSame([0, NULL], $kept());

    // Five wrong: the fifth is told it is wrong, and the vault waits.
    foreach ([1, 2, 3, 4, 5] as $n) {
      self::assertSame([403, 'that is not the vault password.'], $try($wrong, 0), 'wrong try ' . $n);
    }
    self::assertSame([0, '2026-12-16 12:01:00'], $kept(), 'the wait is in the vault\'s row');

    // Until then nothing is tried: the right one is refused and told how
    // long is left, and so is a wrong one, which is not counted.
    self::assertSame([409, 'too many wrong vault passwords: try again in 60 seconds.'], $try($password, 0));
    self::assertSame([409, 'too many wrong vault passwords: try again in 55 seconds.'], $try($password, 5));
    self::assertSame([409, 'too many wrong vault passwords: try again in 20 seconds.'], $try($wrong, 40));
    self::assertSame([409, 'too many wrong vault passwords: try again in 1 second.'], $try($password, 59));
    self::assertSame([0, '2026-12-16 12:01:00'], $kept(), 'a try during the wait is not counted and does not lengthen it');
    self::assertSame(
      [409, 'too many wrong vault passwords: try again in 30 seconds.'],
      self::refusal(fn () => $this->vaults->remove($rae, $id, $password, self::at(30))),
      'removing waits too',
    );
    self::assertSame(
      [409, 'too many wrong vault passwords: try again in 30 seconds.'],
      self::refusal(fn () => $this->vaults->changePassword($rae, $password, $wrong, $wrong, self::CHEAP, self::at(30))),
      'and so does changing the password',
    );
    self::assertSame(1, $this->rows('vault_items'));

    // The wait ends.
    self::assertSame($value, $this->vaults->show($rae, $id, $password, self::at(60))['value']);
    self::assertSame([0, NULL], $kept());
    // And a wrong one after it is the first of five again.
    self::assertSame([403, 'that is not the vault password.'], $try($wrong, 61));
    self::assertSame([1, NULL], $kept());
    $this->vaults->show($rae, $id, $password, self::at(61));

    // The count is one vault's: another person's is not touched.
    [$kit, $kits] = $this->owner('kit', 'Kit');
    $theirs = $this->vaults->add($kit, 'Mail', 'theirs');
    foreach ([1, 2, 3, 4, 5] as $n) {
      $try($wrong, 100);
    }
    self::assertSame('theirs', $this->vaults->show($kit, $theirs, $kits, self::at(100))['value']);

    // A try reads the vault's row locked: while another connection holds
    // it, even the right password waits. This one is given a second.
    $connection = $this->cockpit->unit->em->getConnection();
    $params = $connection->getParams();
    $read = static fn (string $key, string $default): string => is_scalar($params[$key] ?? NULL) ? (string) $params[$key] : $default;
    $other = new \PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $read('host', '127.0.0.1'), (int) $read('port', '3306'), $read('dbname', 'cockpit_test')), $read('user', 'root'), $read('password', ''), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    $connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
    $other->beginTransaction();
    $held = $other->query('SELECT id FROM vaults WHERE user_id = ' . $kit->id . ' FOR UPDATE');
    self::assertNotFalse($held);
    $held->fetchAll();
    $waited = FALSE;
    try {
      $this->vaults->show($kit, $theirs, $kits, self::at(200));
    }
    catch (LockWaitTimeoutException) {
      $waited = TRUE;
    }
    $other->rollBack();
    $connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 50');
    self::assertTrue($waited, 'the right password waited for the vault\'s row while another connection held it');
    self::assertSame('theirs', $this->vaults->show($kit, $theirs, $kits, self::at(200))['value']);
  }

  /**
   * Changing the password locks the key again and leaves the items be.
   */
  public function testChangePasswordLocksTheKeyAgainAndLeavesItems(): void {
    [$rae, $old] = $this->owner();
    $new = self::made('a newer phrase');
    $values = ['Mail' => self::made('value'), 'Lines' => "one\ntwo – drei"];
    $ids = [];
    foreach ($values as $name => $value) {
      $ids[$name] = $this->vaults->add($rae, $name, $value);
    }
    $connection = $this->cockpit->unit->em->getConnection();
    $items = static fn (): array => $connection->fetchAllAssociative('SELECT * FROM vault_items ORDER BY id');
    $vault = static fn (): array => $connection->fetchAssociative('SELECT * FROM vaults') ?: [];
    $before = [$items(), $vault()];

    $wrong = self::made('not the phrase');
    $most = str_repeat('k', 1025);
    $differ = 'the two vault passwords are not the same. Nothing was saved.';
    $refused = [
      'a wrong old one' => [$wrong, $new, $new, 403, 'that is not the vault password.'],
      'no old one' => ['', $new, $new, 403, 'that is not the vault password.'],
      'not the same twice' => [$old, $new, $new . 'x', 400, $differ],
      'too short' => [$old, 'short', 'short', 400, 'a vault password is at least 12 characters. Nothing was saved.'],
      'too long' => [$old, $most, $most, 400, 'a vault password is at most 1024 characters. Nothing was saved.'],
    ];
    foreach ($refused as $what => [$typed, $wanted, $again, $status, $words]) {
      self::assertSame([$status, $words], self::refusal(fn () => $this->vaults->changePassword($rae, $typed, $wanted, $again, self::CHEAP, self::at())), $what);
      self::assertSame($before[0], $items(), $what);
      self::assertSame(array_diff_key($before[1], ['wrong_tries' => 0]), array_diff_key($vault(), ['wrong_tries' => 0]), $what . ' left the lock as it was');
    }
    // A wrong old one is a wrong try, counted as any other.
    self::assertSame(2, (int) $this->column($rae, 'wrong_tries'));

    $this->vaults->changePassword($rae, $old, $new, $new, self::CHEAP, self::at(90));
    $after = $vault();
    self::assertSame($before[0], $items(), 'the items are as they were');
    self::assertSame($before[1]['public_key'], $after['public_key']);
    self::assertNotSame($before[1]['salt'], $after['salt']);
    self::assertNotSame($before[1]['locked_key'], $after['locked_key']);
    self::assertSame([self::NOW, '2026-12-16 12:01:30'], [$after['created_at'], $after['updated_at']]);
    self::assertSame(0, self::int($after['wrong_tries']));
    self::assertFalse(self::holds($this->raw(), $new));

    self::assertSame([403, 'that is not the vault password.'], self::refusal(fn () => $this->vaults->show($rae, $ids['Mail'], $old, self::at(90))), 'the old one no longer opens it');
    foreach ($values as $name => $value) {
      self::assertSame($value, $this->vaults->show($rae, $ids[$name], $new, self::at(90))['value'], $name);
    }

    $kit = $this->person('kit', 'Kit');
    self::assertSame(
      [409, 'you have no vault yet: set a vault password first. Nothing was saved.'],
      self::refusal(fn () => $this->vaults->changePassword($kit, $old, $new, $new, self::CHEAP)),
    );
  }

  /**
   * Removing deletes the row: nothing is hidden and kept.
   */
  public function testRemoveDeletesTheRowForGood(): void {
    [$rae, $password] = $this->owner();
    $id = $this->vaults->add($rae, 'Mail', self::made('value'));
    $stays = $this->vaults->add($rae, 'Bank', self::made('value'));
    $connection = $this->cockpit->unit->em->getConnection();
    $others = $this->others();

    $items = static fn (): array => $connection->fetchAllAssociative('SELECT * FROM vault_items ORDER BY id');
    $before = $items();
    self::assertSame([403, 'that is not the vault password.'], self::refusal(fn () => $this->vaults->remove($rae, $id, self::made('not the phrase'), self::at())));
    self::assertSame([403, 'that is not the vault password.'], self::refusal(fn () => $this->vaults->remove($rae, $id, '', self::at())));
    self::assertSame(2, $this->rows('vault_items'));
    self::assertSame($before, $items(), 'the items are as they were');
    self::assertSame(2, (int) $this->column($rae, 'wrong_tries'), 'and each was a wrong try');

    self::assertSame('Mail', $this->vaults->remove($rae, $id, $password, self::at()));
    self::assertSame(1, $this->rows('vault_items'));
    self::assertFalse($connection->fetchOne('SELECT 1 FROM vault_items WHERE id = ? OR name = ?', [$id, 'Mail']), 'no row has its id or its name');
    self::assertSame(['Bank'], array_column($this->vaults->names($rae), 'name'));
    self::assertSame(0, $this->rows('removals'), 'the Removed log has no line');
    self::assertSame($others, $this->others(), 'no other table differs: no copy was kept');
    self::assertStringNotContainsString('Mail', $this->raw());

    self::assertSame([404, 'no such item in your vault.'], self::refusal(fn () => $this->vaults->remove($rae, $id, $password, self::at())), 'it is not there to remove again');
    self::assertSame([404, 'no such item in your vault.'], self::refusal(fn () => $this->vaults->show($rae, $id, $password, self::at())));
    // The name is free again.
    self::assertGreaterThan($stays, $this->vaults->add($rae, 'Mail', self::made('value')));
  }

  /**
   * A person reaches their own vault and no other, an admin neither.
   */
  public function testPersonReachesTheirOwnVaultAndNoOther(): void {
    [$rae, $raes] = $this->owner();
    [$kit, $kits] = $this->owner('kit', 'Kit');
    [$ann, $anns] = $this->owner('ann', 'Ann', TRUE);
    $bare = $this->person('bo', 'Bo');
    $value = self::made('value');
    $id = $this->vaults->add($rae, 'Rae\'s mail', $value);
    $this->vaults->add($kit, 'Kit\'s mail', self::made('value'));
    self::assertTrue($ann->isAdmin());

    self::assertSame(['Rae\'s mail'], array_column($this->vaults->names($rae), 'name'));
    self::assertSame(['Kit\'s mail'], array_column($this->vaults->names($kit), 'name'));
    self::assertSame([], $this->vaults->names($ann));
    self::assertSame([], $this->vaults->names($bare));

    $none = [404, 'no such item in your vault.'];
    $before = $this->everything();
    $people = [
      'another person' => [$kit, $kits],
      'an admin' => [$ann, $anns],
      'someone with no vault' => [$bare, ''],
    ];
    foreach ($people as $who => [$person, $own]) {
      foreach (['their own vault password' => $own, 'the owner\'s' => $raes, 'none' => ''] as $with => $typed) {
        self::assertSame($none, self::refusal(fn () => $this->vaults->show($person, $id, $typed, self::at())), $who . ' shows it with ' . $with);
        self::assertSame($none, self::refusal(fn () => $this->vaults->remove($person, $id, $typed, self::at())), $who . ' removes it with ' . $with);
      }
      // The words an id nobody has gets.
      self::assertSame($none, self::refusal(fn () => $this->vaults->show($person, 999, $own, self::at())));
    }
    self::assertSame($before, $this->everything(), 'nothing changed, and no wrong try was counted');
    self::assertSame($value, $this->vaults->show($rae, $id, $raes, self::at())['value'], 'it is still there for its owner');
  }

  /**
   * Whoever is not a person signed in is refused before anything is read.
   */
  public function testSeatsAndTheOperatorAreRefusedBeforeAnythingIsRead(): void {
    $project = $this->project();
    [$rae, $password] = $this->owner();
    $id = $this->vaults->add($rae, 'Mail', self::made('value'));
    $own = $this->manager('raes-desk');
    $own->owner = $rae;
    $this->cockpit->unit->em->flush();
    $actors = [
      'an agent\'s seat' => $this->agent($project),
      'a manager\'s seat' => $this->manager(),
      'a person\'s own seat' => $own,
      'the operator' => new Operator(),
    ];
    $words = 'a vault is a person\'s alone: the person signed in to the cockpit\'s pages reaches their own, '
      . 'and no seat, tool or command reaches any.';
    $alone = [403, $words];
    $new = self::made('a newer phrase');

    $before = $this->everything();
    $handler = $this->listen();
    foreach ($actors as $who => $actor) {
      $asks = [
        'has' => fn () => $this->vaults->has($actor),
        'setUp' => fn () => $this->vaults->setUp($actor, $new, $new, self::CHEAP),
        'add' => fn () => $this->vaults->add($actor, 'Slipped in', 'v'),
        'names' => fn () => $this->vaults->names($actor),
        'show' => fn () => $this->vaults->show($actor, $id, $password, self::at()),
        'remove' => fn () => $this->vaults->remove($actor, $id, $password, self::at()),
        'changePassword' => fn () => $this->vaults->changePassword($actor, $password, $new, $new, self::CHEAP, self::at()),
      ];
      foreach ($asks as $rule => $ask) {
        self::assertSame($alone, self::refusal($ask), $who . ' asks ' . $rule);
      }
    }
    self::assertStringNotContainsStringIgnoringCase('vault', self::logged($handler), 'no query a refusal ran names a vault table');
    self::assertSame($before, $this->everything());

    // The same listening hears a person's own question, so the silence
    // above is the rule's.
    self::assertSame(['Mail'], array_column($this->vaults->names($rae), 'name'));
    self::assertStringContainsString('vault_items', self::logged($handler));
  }

  /**
   * The Vault link is in the cockpit's bar after To-do, and marked.
   */
  public function testVaultIsInTheBarAfterTodoAndMarked(): void {
    $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));

    $crawler = $this->browser->request('GET', '/');
    $links = $crawler->filter('.masthead > .topbar .nav__label')->each(static fn ($label): string => $label->text());
    $bar = ['Dashboard', 'Questions', 'Agents', 'Activity', 'Scratchpad', 'Research', 'Pages', 'To-do', 'Vault'];
    self::assertSame($bar, array_slice($links, 0, 9));
    self::assertSame('/vault', $crawler->filter('.topbar .nav__link')->eq(8)->attr('href'));
    self::assertSame(['Dashboard'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())));

    $crawler = $this->browser->request('GET', '/vault');
    self::assertResponseIsSuccessful();
    self::assertSame(['Vault'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())));
  }

  /**
   * With no vault yet the page asks for a vault password, and warns.
   */
  public function testFirstVisitAsksForVaultPasswordAndWarns(): void {
    $this->project();
    $rae = $this->member('rae', 'Rae');
    $this->browser->loginUser($rae);
    $password = self::made('made-up phrase');
    $other = self::made('another phrase');

    $crawler = $this->browser->request('GET', '/vault');
    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filter('.page-body form'));
    self::assertSame('post', $crawler->filter('#vault-setup')->attr('method'));
    self::assertSame('/vault/setup', $crawler->filter('#vault-setup')->attr('action'));
    self::assertSame(['password', 'again'], $crawler->filter('#vault-setup input[type=password]')->each(static fn ($input): ?string => $input->attr('name')));
    self::assertCount(0, $crawler->filter('#vault-setup input[type=password][value]'));
    $warning = $crawler->filter('#vault-warning')->text();
    self::assertStringContainsString('It cannot be recovered.', $warning);
    self::assertStringContainsString('If you lose it, the values in your vault are lost with it.', $warning);
    self::assertSelectorNotExists('#vault-add');
    self::assertSelectorNotExists('#vault-change');
    self::assertSelectorNotExists('#vault-items');
    $token = $this->formToken('#vault-setup');

    // A refusal shows the form again, with the rule's line and nothing of
    // what was typed.
    $typed = ['_token' => $token, 'password' => $password, 'again' => $other];
    $crawler = $this->browser->request('POST', '/vault/setup', $typed);
    self::assertResponseStatusCodeSame(400);
    self::assertSame('The two vault passwords are not the same. Nothing was saved.', $crawler->filter('#vault-refusal')->text());
    self::assertCount(1, $crawler->filter('#vault-setup'));
    $body = (string) $this->browser->getResponse()->getContent();
    self::assertStringNotContainsString($password, $body);
    self::assertStringNotContainsString($other, $body);
    self::assertCount(0, $crawler->filter('input[type=password][value]'));
    $this->browser->request('POST', '/vault/setup', ['_token' => $token, 'password' => 'short', 'again' => 'short']);
    self::assertResponseStatusCodeSame(400);
    self::assertSame(0, $this->rows('vaults'));

    // Set: at libsodium's moderate cost, since no page gives another.
    $this->browser->request('POST', '/vault/setup', ['_token' => $token, 'password' => $password, 'again' => $password]);
    self::assertResponseRedirects('/vault', 303);
    self::assertSame(1, $this->rows('vaults'));
    self::assertSame(
      [SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE],
      [(int) $this->column($rae, 'ops_limit'), (int) $this->column($rae, 'mem_limit')],
    );
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Your vault password is set.');
    self::assertStringNotContainsString($password, (string) $this->browser->getResponse()->getContent());
    self::assertSelectorNotExists('#vault-setup');
    self::assertCount(1, $crawler->filter('#vault-add'));
    self::assertSelectorTextContains('#vault-items', 'Your vault is empty.');

    // Once.
    $typed = ['_token' => $token, 'password' => $other, 'again' => $other];
    $crawler = $this->browser->request('POST', '/vault/setup', $typed);
    self::assertResponseStatusCodeSame(409);
    self::assertSame('Your vault already has a password: change it with the one it has. Nothing was saved.', $crawler->filter('#vault-refusal')->text());
    self::assertSame(1, $this->rows('vaults'));
  }

  /**
   * The page lists names and dates, never a value, and has its forms.
   */
  public function testPageListsNamesNeverValueAndHasItsForms(): void {
    $this->project();
    [$rae] = $this->owner();
    $this->cockpit->members->add($this->cockpit->projects->bySlug('demo'), $rae, new Operator());
    [$kit] = $this->owner('kit', 'Kit');
    $values = [self::made('value one'), self::made('value two'), self::made('value three')];
    $this->vaults->add($rae, 'mail <b>work</b>', $values[0]);
    $this->vaults->add($rae, 'Bank', $values[1], self::at());
    $this->vaults->add($kit, 'Kit\'s own', $values[2]);
    $this->browser->loginUser($rae);

    $crawler = $this->browser->request('GET', '/vault');
    self::assertResponseIsSuccessful();
    $body = (string) $this->browser->getResponse()->getContent();
    self::assertSame(['Bank', 'mail <b>work</b>'], $crawler->filter('#vault-items .vault__name')->each(static fn ($name): string => $name->text()));
    self::assertStringContainsString('mail &lt;b&gt;work&lt;/b&gt;', $body, 'a name is shown as text');
    self::assertStringNotContainsString('Kit\'s own', html_entity_decode($body));
    foreach ($values as $value) {
      self::assertStringNotContainsString($value, $body);
    }
    self::assertSame('2026-12-16 12:00 UTC', $crawler->filter('#vault-item-2 td')->eq(1)->filter('span')->attr('title'), 'each has the date it was added');
    self::assertStringContainsString('Do not put a secret in a name:', $crawler->filter('#vault-name-help')->text());
    self::assertStringContainsString('names and dates are not encrypted', $crawler->filter('#vault-name-help')->text());

    // The form to add: a name, and a value nobody reads over a shoulder.
    self::assertSame('post', $crawler->filter('#vault-add')->attr('method'));
    self::assertSame('/vault/add', $crawler->filter('#vault-add')->attr('action'));
    self::assertSame(['password', 'off', NULL], [
      $crawler->filter('#vault-add input[name=value]')->attr('type'),
      $crawler->filter('#vault-add input[name=value]')->attr('autocomplete'),
      $crawler->filter('#vault-add input[name=value]')->attr('value'),
    ]);
    self::assertCount(1, $crawler->filter('#vault-add input[name=name]'));
    // For each item, Show and Remove: each a POST that asks for the vault
    // password, with a token.
    foreach ([1, 2] as $id) {
      foreach (['show', 'remove'] as $does) {
        $form = $crawler->filter(sprintf('#vault-item-%d form[action="/vault/%d/%s"]', $id, $id, $does));
        self::assertCount(1, $form, $does . ' ' . $id);
        self::assertSame('post', $form->attr('method'));
        self::assertSame(['password', 'off', NULL], [
          $form->filter('input[name=password]')->attr('type'),
          $form->filter('input[name=password]')->attr('autocomplete'),
          $form->filter('input[name=password]')->attr('value'),
        ]);
        self::assertNotSame('', (string) $form->filter('input[name=_token]')->attr('value'));
      }
    }
    self::assertSame(['password', 'new', 'again'], $crawler->filter('#vault-change input[type=password]')->each(static fn ($input): ?string => $input->attr('name')));
    self::assertSame('post', $crawler->filter('#vault-change')->attr('method'));
    self::assertSame('/vault/password', $crawler->filter('#vault-change')->attr('action'));
    self::assertCount(0, $crawler->filter('.page-body form[method=get], .page-body form:not([method])'));
    self::assertCount(0, $crawler->filter('.page-body a[href*="?"]'), 'no link of the page carries anything in its address');

    // An add goes back to the page, where the name is listed.
    $token = $this->formToken('#vault-add');
    $value = self::made('value four');
    $this->browser->request('POST', '/vault/add', ['_token' => $token, 'name' => ' Router ', 'value' => $value]);
    self::assertResponseRedirects('/vault', 303);
    $crawler = $this->browser->followRedirect();
    self::assertSame(['Bank', 'mail <b>work</b>', 'Router'], $crawler->filter('#vault-items .vault__name')->each(static fn ($name): string => $name->text()));
    self::assertStringNotContainsString($value, (string) $this->browser->getResponse()->getContent());
    self::assertCount(3, $this->vaults->names($rae));

    // A refused one shows the page again with the rule's line and the name
    // that was typed, and never the value.
    $crawler = $this->browser->request('POST', '/vault/add', ['_token' => $token, 'name' => 'BANK', 'value' => $value]);
    self::assertResponseStatusCodeSame(409);
    self::assertSame('Your vault already has an item by that name: remove it first to replace it. Nothing was saved.', $crawler->filter('#vault-refusal')->text());
    self::assertSame('BANK', $crawler->filter('#vault-add input[name=name]')->attr('value'));
    self::assertNull($crawler->filter('#vault-add input[name=value]')->attr('value'));
    self::assertStringNotContainsString($value, (string) $this->browser->getResponse()->getContent());
    $typed = ['_token' => $token, 'name' => 'Too much', 'value' => str_repeat('v', 16385)];
    $crawler = $this->browser->request('POST', '/vault/add', $typed);
    self::assertResponseStatusCodeSame(400);
    self::assertSame('Give the item a value of at most 16,384 bytes of text. Nothing was saved.', $crawler->filter('#vault-refusal')->text());
    self::assertCount(3, $this->vaults->names($rae));
  }

  /**
   * A value is in the answer to the POST that carried the password.
   */
  public function testShowAnswersTheValueInThatAnswerAndNoOther(): void {
    $this->project();
    [$rae, $password] = $this->owner();
    $this->cockpit->members->add($this->cockpit->projects->bySlug('demo'), $rae, new Operator());
    $value = self::made("<b>bold</b> & \"quoted\"\nsecond line");
    $id = $this->vaults->add($rae, 'Mail', $value);
    $this->vaults->add($rae, 'Bank', self::made('value'));
    $this->browser->loginUser($rae);
    $this->browser->request('GET', '/vault');
    $token = $this->formToken('#vault-item-1 .vault__show');

    $crawler = $this->browser->request('POST', '/vault/' . $id . '/show', ['_token' => $token, 'password' => $password]);
    self::assertResponseStatusCodeSame(200);
    self::assertFalse($this->browser->getResponse()->isRedirection());
    self::assertSame('Mail', $crawler->filter('#vault-shown .card__title')->text());
    self::assertSame($value, $crawler->filter('#vault-value')->text(NULL, FALSE), 'the value, exactly');
    $body = (string) $this->browser->getResponse()->getContent();
    self::assertStringContainsString('&lt;b&gt;bold&lt;/b&gt; &amp; &quot;quoted&quot;', $body, 'any HTML in it is shown as text');
    self::assertStringNotContainsString('<b>bold</b>', $body);
    self::assertStringNotContainsString($password, $body);
    self::assertCount(0, $crawler->filter('input[type=password][value]'));
    self::assertSame(['Vault'], $crawler->filter('.masthead [aria-current="page"]')->each(static fn ($link): string => trim($link->text())));

    // The next page asks again.
    $crawler = $this->browser->request('GET', '/vault');
    self::assertSelectorNotExists('#vault-shown');
    self::assertStringNotContainsString('bold', (string) $this->browser->getResponse()->getContent());

    // A wrong password: the rule's line, its status, no value.
    $typed = ['_token' => $token, 'password' => self::made('not the phrase')];
    $crawler = $this->browser->request('POST', '/vault/' . $id . '/show', $typed);
    self::assertResponseStatusCodeSame(403);
    self::assertSame('That is not the vault password.', $crawler->filter('#vault-refusal')->text());
    self::assertSelectorNotExists('#vault-shown');
    self::assertStringNotContainsString('bold', (string) $this->browser->getResponse()->getContent());
    self::assertCount(1, $crawler->filter('#vault-item-' . $id . ' details[open] .vault__show'), 'the form that was refused is open');
    $crawler = $this->browser->request('POST', '/vault/' . $id . '/show', ['_token' => $token]);
    self::assertResponseStatusCodeSame(403);
    self::assertSame('That is not the vault password.', $crawler->filter('#vault-refusal')->text());
  }

  /**
   * The Remove form deletes for the password; the change form changes it.
   */
  public function testRemoveAndChangeFormsAskForTheVaultPassword(): void {
    $this->project();
    [$rae, $password] = $this->owner();
    $this->cockpit->members->add($this->cockpit->projects->bySlug('demo'), $rae, new Operator());
    $value = self::made('value');
    $id = $this->vaults->add($rae, 'Mail', $value);
    $stays = $this->vaults->add($rae, 'Bank', $value);
    $this->browser->loginUser($rae);
    $this->browser->request('GET', '/vault');
    $remove = $this->formToken('#vault-item-1 .vault__remove');
    $change = $this->formToken('#vault-change');
    $show = $this->formToken('#vault-item-1 .vault__show');
    $wrong = self::made('not the phrase');
    $new = self::made('a newer phrase');

    // Removing with a wrong password removes nothing.
    $crawler = $this->browser->request('POST', '/vault/' . $id . '/remove', ['_token' => $remove, 'password' => $wrong]);
    self::assertResponseStatusCodeSame(403);
    self::assertSame('That is not the vault password.', $crawler->filter('#vault-refusal')->text());
    self::assertSame(2, $this->rows('vault_items'));
    // With the right one the row is deleted.
    $this->browser->request('POST', '/vault/' . $id . '/remove', ['_token' => $remove, 'password' => $password]);
    self::assertResponseRedirects('/vault', 303);
    self::assertSame([$stays], array_column($this->vaults->names($rae), 'id'));
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', '“Mail” is removed from your vault, for good.');
    self::assertSame(['Bank'], $crawler->filter('#vault-items .vault__name')->each(static fn ($name): string => $name->text()));

    // Changing the vault password: each refusal changes nothing.
    $lock = $this->column($rae, 'locked_key');
    $refused = [
      [$wrong, $new, $new, 403, 'That is not the vault password.'],
      [$password, $new, $new . 'x', 400, 'The two vault passwords are not the same. Nothing was saved.'],
      [$password, 'short', 'short', 400, 'A vault password is at least 12 characters. Nothing was saved.'],
    ];
    foreach ($refused as [$typed, $wanted, $again, $status, $words]) {
      $fields = ['_token' => $change, 'password' => $typed, 'new' => $wanted, 'again' => $again];
      $crawler = $this->browser->request('POST', '/vault/password', $fields);
      self::assertResponseStatusCodeSame($status);
      self::assertSame($words, $crawler->filter('#vault-refusal')->text());
      self::assertSame($lock, $this->column($rae, 'locked_key'));
      $body = (string) $this->browser->getResponse()->getContent();
      self::assertStringNotContainsString($new, $body);
      self::assertStringNotContainsString($password, $body);
    }
    $fields = ['_token' => $change, 'password' => $password, 'new' => $new, 'again' => $new];
    $this->browser->request('POST', '/vault/password', $fields);
    self::assertResponseRedirects('/vault', 303);
    self::assertNotSame($lock, $this->column($rae, 'locked_key'));
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Your vault password is changed.');
    // The new one shows what was there; the old one does not.
    $crawler = $this->browser->request('POST', '/vault/' . $stays . '/show', ['_token' => $show, 'password' => $new]);
    self::assertSame($value, $crawler->filter('#vault-value')->text(NULL, FALSE));
    $this->browser->request('POST', '/vault/' . $stays . '/show', ['_token' => $show, 'password' => $password]);
    self::assertResponseStatusCodeSame(403);
  }

  /**
   * Every answer under /vault is for no cache.
   */
  public function testEveryAnswerUnderVaultIsNoStore(): void {
    $this->project();
    $rae = $this->member('rae', 'Rae');
    $password = self::made('made-up phrase');

    // The way to sign in.
    $this->browser->request('GET', '/vault');
    self::assertResponseRedirects('/login');
    $this->assertNoStore('the redirect to sign in');
    $this->browser->request('POST', '/vault/1/show', ['password' => $password]);
    self::assertResponseRedirects('/login');
    $this->assertNoStore('the redirect to sign in, from a form');

    // The set-up: its page, a refusal and its redirect.
    $this->browser->loginUser($rae);
    $this->browser->request('GET', '/vault');
    $this->assertNoStore('the page that asks for a vault password');
    $token = $this->formToken('#vault-setup');
    $this->browser->request('POST', '/vault/setup', ['_token' => $token, 'password' => $password, 'again' => 'x']);
    self::assertResponseStatusCodeSame(400);
    $this->assertNoStore('a refused set-up');
    $this->browser->request('POST', '/vault/setup', ['_token' => $token, 'password' => $password, 'again' => $password]);
    self::assertResponseRedirects('/vault', 303);
    $this->assertNoStore('a set-up');
    $id = $this->vaults->add($rae, 'Mail', self::made('value'));

    $this->browser->request('GET', '/vault');
    $this->assertNoStore('the page');
    $tokens = [
      'add' => $this->formToken('#vault-add'),
      'show' => $this->formToken('.vault__show'),
      'remove' => $this->formToken('.vault__remove'),
      'password' => $this->formToken('#vault-change'),
    ];
    $wrong = self::made('not the phrase');
    // The change's fields: the new password is the one called wrong above.
    $change = ['_token' => $tokens['password'], 'new' => $wrong, 'again' => $wrong];
    $asks = [
      'a shown value' => ['/vault/' . $id . '/show', ['_token' => $tokens['show'], 'password' => $password], 200],
      'a refused show' => ['/vault/' . $id . '/show', ['_token' => $tokens['show'], 'password' => $wrong], 403],
      'an item that is not there' => ['/vault/999/show', ['_token' => $tokens['show'], 'password' => $password], 404],
      'a form with no token' => ['/vault/' . $id . '/show', ['password' => $password], 403],
      'a refused add' => ['/vault/add', ['_token' => $tokens['add'], 'name' => '', 'value' => 'v'], 400],
      'an add' => ['/vault/add', ['_token' => $tokens['add'], 'name' => 'Bank', 'value' => 'v'], 303],
      'a refused change' => ['/vault/password', $change + ['password' => $wrong], 403],
      'a change' => ['/vault/password', $change + ['password' => $password], 303],
      'a refused remove' => ['/vault/' . $id . '/remove', ['_token' => $tokens['remove'], 'password' => $password], 403],
      'a remove' => ['/vault/' . $id . '/remove', ['_token' => $tokens['remove'], 'password' => $wrong], 303],
      'a set-up with no token' => ['/vault/setup', ['password' => $password, 'again' => $password], 403],
    ];
    foreach ($asks as $what => [$path, $fields, $status]) {
      $this->browser->request('POST', $path, $fields);
      self::assertResponseStatusCodeSame($status, $what);
      $this->assertNoStore($what);
    }
    $this->browser->request('GET', '/vault/nothing-here');
    self::assertResponseStatusCodeSame(404);
    $this->assertNoStore('a path under it that is no page');

    // It is the Vault's, and not every page's.
    $this->browser->request('GET', '/todo');
    self::assertStringNotContainsString('no-store', (string) $this->browser->getResponse()->headers->get('Cache-Control'));
  }

  /**
   * A form needs its page's token; the pages need a person signed in.
   */
  public function testFormsNeedTheirTokenAndThePageNeedsPerson(): void {
    $this->project();
    $rae = $this->member('rae', 'Rae');
    $password = self::made('made-up phrase');
    $new = self::made('a newer phrase');
    $this->vaults->setUp($rae, $password, $password, self::CHEAP);
    $id = $this->vaults->add($rae, 'Mail', self::made('value'));
    $posts = [
      'vault_setup' => ['/vault/setup', ['password' => $new, 'again' => $new]],
      'vault_add' => ['/vault/add', ['name' => 'Slipped in', 'value' => 'v']],
      'vault_show' => ['/vault/' . $id . '/show', ['password' => $password]],
      'vault_remove' => ['/vault/' . $id . '/remove', ['password' => $password]],
      'vault_password' => ['/vault/password', ['password' => $password, 'new' => $new, 'again' => $new]],
    ];

    // Nobody signed in: to the sign-in page, and nothing changes.
    $before = $this->everything();
    $this->browser->request('GET', '/vault');
    self::assertResponseRedirects('/login');
    foreach ($posts as [$path, $fields]) {
      $this->browser->request('POST', $path, $fields);
      self::assertResponseRedirects('/login', NULL, 'POST ' . $path . ' for a stranger');
    }
    self::assertSame($before, $this->everything());

    // Signed in: each form without its page's token, with another form's,
    // or with a made-up one is refused, and nothing changes.
    $this->browser->loginUser($rae);
    $this->browser->request('GET', '/vault');
    $tokens = [
      'vault_add' => $this->formToken('#vault-add'),
      'vault_show' => $this->formToken('.vault__show'),
      'vault_remove' => $this->formToken('.vault__remove'),
      'vault_password' => $this->formToken('#vault-change'),
    ];
    self::assertCount(4, array_unique($tokens), 'each form has a token of its own');
    foreach ($posts as $form => [$path, $fields]) {
      $others = array_values(array_diff_key($tokens, [$form => '']));
      foreach ([NULL, 'made-up', $others[0]] as $token) {
        $this->browser->request('POST', $path, $token === NULL ? $fields : $fields + ['_token' => $token]);
        self::assertResponseStatusCodeSame(403, 'POST ' . $path . ' with ' . ($token === NULL ? 'no token' : 'a token that is not its own'));
      }
    }
    self::assertSame($before, $this->everything());

    // An item that is not there, with the token: not found. A page under
    // it by GET: no such page.
    foreach (['show', 'remove'] as $does) {
      $fields = ['_token' => $tokens['vault_' . $does], 'password' => $password];
      $this->browser->request('POST', '/vault/999/' . $does, $fields);
      self::assertResponseStatusCodeSame(404);
      $this->browser->request('GET', '/vault/' . $id . '/' . $does);
      self::assertResponseStatusCodeSame(405);
    }
    self::assertSame($before, $this->everything());

    // The same forms do their work with their tokens: the refusals above
    // are the token's, and not forms that never work.
    $fields = ['_token' => $tokens['vault_remove'], 'password' => $password];
    $this->browser->request('POST', '/vault/' . $id . '/remove', $fields);
    self::assertResponseRedirects('/vault', 303);
    self::assertSame(0, $this->rows('vault_items'));
  }

  /**
   * No value and no vault password reaches a log, a session or a page.
   */
  public function testNoValueAndNoPasswordLeavesTheAnswerItBelongsTo(): void {
    // An error page is judged with its traces' arguments on, as PHP has
    // them unless its settings leave them out.
    self::assertNotFalse(ini_set('zend.exception_ignore_args', '0'));
    $demo = $this->project();
    $rae = $this->member('rae', 'Rae');
    $this->cockpit->tickets->create($demo, 'A ticket, so the logs have a line', 'task');
    $this->browser->loginUser($rae);
    $password = self::made('made-up phrase');
    $new = self::made('a newer phrase');
    $wrong = self::made('not the phrase');
    $value = self::made('made-up value');
    $name = self::made('Sealed thing');
    $secrets = [
      'the value' => $value,
      'the vault password' => $password,
      'the new vault password' => $new,
      'a wrong vault password' => $wrong,
    ];
    $handler = $this->listen();

    // Each answer, by what it was to, and what the session held after it:
    // a flash is in the session from the answer that set it to the page
    // that shows it.
    $began = time() - 1;
    $answers = [];
    $sessions = '';
    $ask = function (string $what, string $method, string $path, array $fields = []) use (&$answers, &$sessions, $began): void {
      $this->browser->request($method, $path, $fields);
      $response = $this->browser->getResponse();
      $answers[$what] = $response->getStatusCode() . ' ' . $response->headers . "\n" . (string) $response->getContent();
      $sessions .= self::sessions($began);
    };
    $ask('the first visit', 'GET', '/vault');
    $fields = ['_token' => $this->formToken('#vault-setup'), 'password' => $password, 'again' => $password];
    $ask('the set-up', 'POST', '/vault/setup', $fields);
    $ask('the page after it', 'GET', '/vault');
    $fields = ['_token' => $this->formToken('#vault-add'), 'name' => $name, 'value' => $value];
    $ask('the add', 'POST', '/vault/add', $fields);
    $ask('the list', 'GET', '/vault');
    $tokens = [
      'show' => $this->formToken('.vault__show'),
      'remove' => $this->formToken('.vault__remove'),
      'password' => $this->formToken('#vault-change'),
      'add' => $this->formToken('#vault-add'),
    ];
    $ask('a refused add', 'POST', '/vault/add', ['_token' => $tokens['add'], 'name' => $name, 'value' => $value]);
    $ask('the show', 'POST', '/vault/1/show', ['_token' => $tokens['show'], 'password' => $password]);
    $ask('the list after the show', 'GET', '/vault');
    $ask('a wrong try', 'POST', '/vault/1/show', ['_token' => $tokens['show'], 'password' => $wrong]);
    $change = ['_token' => $tokens['password'], 'new' => $new, 'again' => $new];
    $ask('a refused change', 'POST', '/vault/password', $change + ['password' => $wrong]);
    $ask('the change', 'POST', '/vault/password', $change + ['password' => $password]);
    $ask('the list after the change', 'GET', '/vault');
    // The cockpit's other pages, while the item is there.
    $ask('the dashboard', 'GET', '/');
    foreach (['tickets', 'runs', 'people', 'removed'] as $log) {
      $ask('the Activity page, ' . $log, 'GET', '/activity?log=' . $log);
    }
    $ask('the pages\' stream', 'GET', '/live?topics=tickets,runs,questions,agents,sessions');
    $ask('a search of what is known', 'GET', '/p/demo/knowledge?q=' . rawurlencode($name));
    $ask('the to-dos', 'GET', '/todo');
    $ask('the scratchpads', 'GET', '/scratchpad/all');
    // Error pages, asked as a browser on the network asks: an item that is
    // not there, and a form with no token, each with a password posted.
    $cannot = $this->direct('/vault/999/show', ['_token' => $tokens['show'], 'password' => $new]);
    $answers['an item that is not there'] = $cannot->getStatusCode() . ' ' . $cannot->headers . "\n" . (string) $cannot->getContent();
    $cannot = $this->direct('/vault/1/show', ['password' => $new]);
    $answers['a form with no token'] = $cannot->getStatusCode() . ' ' . $cannot->headers . "\n" . (string) $cannot->getContent();
    $ask('the remove', 'POST', '/vault/1/remove', ['_token' => $tokens['remove'], 'password' => $new]);
    $ask('the list after the remove', 'GET', '/vault');

    self::assertSame(
      '200 303 200 303 200 409 200 200 403 403 303 200 200 200 200 200 200 200 200 200 200 404 403 303 200',
      implode(' ', array_map(static fn (string $answer): string => substr($answer, 0, 3), array_values($answers))),
      'each step did what it was for',
    );
    self::assertSame(0, $this->rows('vault_items'));

    // The value is in the answer to its Show, and in no other.
    self::assertStringContainsString($value, $answers['the show']);
    foreach ($answers as $what => $answer) {
      foreach ($secrets as $which => $secret) {
        if ($what === 'the show' && $which === 'the value') {
          continue;
        }
        self::assertFalse(self::holds($answer, $secret), $which . ' is in ' . $what);
      }
      // The name is the person's too: on their Vault page, and nowhere else.
      // (The search's page says the words that were looked for.)
      $own = ['the show', 'a wrong try', 'a refused add', 'a refused change', 'the remove'];
      if (!str_contains($what, 'list') && !in_array($what, $own, TRUE) && $what !== 'a search of what is known') {
        self::assertStringNotContainsString($name, html_entity_decode($answer), 'the item\'s name is in ' . $what);
      }
    }
    self::assertStringContainsString($name, $answers['the list']);
    self::assertStringContainsString('Nothing found.', $answers['a search of what is known'], 'a search for the name finds nothing');
    // No address carried one: a redirect goes to /vault and nothing more.
    foreach (['the set-up', 'the add', 'the change', 'the remove'] as $what) {
      self::assertMatchesRegularExpression('#^303 .*^Location:\s+/vault\r?$#ms', $answers[$what], $what);
    }

    // What was logged: the queries are there, with their values, and
    // neither a value nor a password is.
    $logged = self::logged($handler);
    self::assertStringContainsString('INSERT INTO vault_items', $logged, 'the queries were heard');
    self::assertStringContainsString($name, $logged, 'with their values');
    self::assertStringContainsString('/vault/1/show', $logged, 'and so were the requests');
    // What the session held after each answer, a flash among it.
    $sessions .= self::sessions($began);
    self::assertStringContainsString('_csrf', $sessions, 'the sessions were read');
    self::assertStringContainsString('is removed from your vault, for good.', $sessions, 'a flash among them');
    // Every column of every table.
    $connection = $this->cockpit->unit->em->getConnection();
    $tables = '';
    foreach ($connection->fetchFirstColumn('SHOW TABLES') as $table) {
      foreach ($connection->fetchAllAssociative('SELECT * FROM `' . self::words($table) . '`') as $row) {
        $tables .= implode("\x1F", array_map(static fn (mixed $column): string => is_scalar($column) ? (string) $column : '', $row)) . "\n";
      }
    }
    self::assertStringContainsString('A ticket, so the logs have a line', $tables, 'the tables were read');
    foreach ($secrets as $which => $secret) {
      self::assertFalse(self::holds($logged, $secret), $which . ' was logged');
      self::assertFalse(self::holds($sessions, $secret), $which . ' is in a session');
      self::assertFalse(self::holds($tables, $secret), $which . ' is in a table');
    }
    self::assertStringNotContainsString($name, $tables, 'and the removed item\'s name is in no table');
  }

  /**
   * No tool, prompt, resource, command or API route reaches the vault.
   */
  public function testNoProgramReachesTheVault(): void {
    $project = $this->project();
    [$rae, $password] = $this->owner();
    $value = self::made('value');
    $this->vaults->add($rae, 'Mail', $value);
    $own = $this->manager('raes-desk');
    $own->owner = $rae;
    $this->cockpit->unit->em->flush();
    $seats = [
      'a manager\'s seat' => $this->manager(),
      'an agent\'s seat' => $this->agent($project),
      'the person\'s own seat' => $own,
    ];

    // What a seat is listed: no tool, prompt or resource of it.
    $server = self::service(Server::class);
    foreach ($seats as $who => $seat) {
      $tools = self::dig($server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat), 'result', 'tools');
      self::assertIsArray($tools);
      self::assertGreaterThan(20, count($tools));
      foreach ($tools as $tool) {
        self::assertStringNotContainsStringIgnoringCase('vault', self::words(self::dig($tool, 'name')), $who);
        self::assertStringNotContainsStringIgnoringCase('vault', self::words(self::dig($tool, 'description')), $who);
      }
      foreach (['tools/list', 'prompts/list', 'resources/list', 'resources/templates/list'] as $method) {
        $listed = (string) json_encode($server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method], $seat));
        self::assertStringNotContainsStringIgnoringCase('vault', $listed, $who . ' is listed nothing of it by ' . $method);
        self::assertStringNotContainsString($value, $listed);
      }
      foreach (['vault_list', 'vault_show', 'vault_add'] as $name) {
        $call = ['name' => $name, 'arguments' => ['id' => 1, 'password' => 'x']];
        $rpc = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => $call];
        $called = (string) json_encode($server->handle($rpc, $seat));
        self::assertStringNotContainsString('Mail', $called, $who . ' calls ' . $name);
        self::assertStringNotContainsString($value, $called);
      }
    }

    // No command.
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $commands = array_keys(new Application($kernel)->all());
    self::assertGreaterThan(20, count($commands));
    self::assertContains('cockpit:status', $commands);
    foreach ($commands as $command) {
      self::assertStringNotContainsStringIgnoringCase('vault', (string) $command);
    }

    // The only routes are the page's six.
    $routes = [];
    foreach (self::service(RouterInterface::class)->getRouteCollection() as $name => $route) {
      if (stripos($name, 'vault') !== FALSE || stripos($route->getPath(), 'vault') !== FALSE) {
        $routes[] = $name;
        self::assertStringStartsWith('/vault', $route->getPath());
        self::assertSame($name === 'cockpit_vault' ? ['GET'] : ['POST'], $route->getMethods(), $name);
      }
    }
    sort($routes);
    self::assertSame(self::ROUTES, $routes);

    // Cockpit, which the tools, the API and the commands hold, has no part
    // for it.
    foreach (new \ReflectionClass(Cockpit::class)->getProperties() as $property) {
      $type = $property->getType();
      self::assertStringNotContainsStringIgnoringCase('vault', $property->getName() . ' ' . ($type instanceof \ReflectionNamedType ? $type->getName() : ''));
    }
    foreach (new \ReflectionClass(Cockpit::class)->getMethods() as $method) {
      self::assertStringNotContainsStringIgnoringCase('vault', $method->getName());
    }
    // And every rule takes whoever asks, to refuse all but a person.
    foreach (new \ReflectionClass(Vaults::class)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
      if (!$method->isConstructor()) {
        $type = $method->getParameters()[0]->getType();
        self::assertSame(ActorInterface::class, $type instanceof \ReflectionNamedType ? $type->getName() : '', $method->getName());
      }
    }

    // A seat's token opens no page of it: the way to sign in, and nothing
    // shown or changed.
    $tokens = [
      'a manager\'s' => $this->token('desk-two', Seat::MANAGER, NULL),
      'an agent\'s' => $this->token('agent-two', Seat::AGENT, $project),
    ];
    $sealed = $this->raw();
    $before = $this->everything();
    foreach ($tokens as $whose => $token) {
      $asks = [
        ['GET', '/vault', NULL],
        ['POST', '/vault/1/show', 'password=' . rawurlencode($password)],
        ['POST', '/vault/1/remove', 'password=' . rawurlencode($password)],
        ['POST', '/vault/add', 'name=Slipped&value=v'],
        ['POST', '/vault/setup', 'password=x&again=x'],
        ['POST', '/vault/password', 'password=x&new=y&again=y'],
      ];
      foreach ($asks as [$method, $path, $body]) {
        $answer = $this->request($method, $path, $token, $body, $body === NULL ? [] : ['content-type' => 'application/x-www-form-urlencoded']);
        self::assertSame(302, $answer->status, $whose . ' token on ' . $method . ' ' . $path);
        self::assertStringEndsWith('/login', $answer->headers['Location'] ?? '');
        self::assertStringNotContainsString('Mail', $answer->body);
        self::assertStringNotContainsString($value, $answer->body);
      }
      self::assertSame($before, $this->everything(), $whose . ' token changed nothing');
      $answer = $this->request('GET', '/work-items/v1/vault', $token);
      self::assertSame([404, ['error' => 'no such route']], [$answer->status, self::body($answer)]);
      $answer = $this->request('POST', '/work-items/v1/vault/1/show', $token, ['password' => 'x']);
      self::assertSame([404, ['error' => 'no such route']], [$answer->status, self::body($answer)]);
      $before = $this->everything();
    }
    self::assertSame($sealed, $this->raw(), 'and the vault is as it was');
  }

}
