<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Support\Time;

/**
 * The Vault: a person's passwords and other secrets, kept sealed.
 *
 * It is each person's own, and a person's alone. Every rule here takes
 * whoever asks and refuses all but a person signed in, before anything is
 * read; a person reaches their own vault and no other, an admin included.
 * This service is not on Cockpit, which the MCP tools, the API and the
 * commands hold: only the Vault page calls it. It sends no event and
 * writes no line in any log.
 *
 * What is encrypted, and how (libsodium, nothing home-made):
 *   - A vault has a key pair. Adding an item seals its name and value to
 *     the public key (crypto_box_seal), so adding needs no password.
 *   - The private key is kept locked (crypto_secretbox) under a key made
 *     from the vault password with Argon2id (crypto_pwhash). The salt and
 *     the cost are kept beside it, so the cost can be raised later.
 *   - Showing an item means giving the vault password, every time: it
 *     unlocks the private key for that one call, and nothing unlocked is
 *     kept anywhere.
 *   - The password is never stored. Lose it and the values are gone.
 *
 * What is not encrypted: an item's name and its dates, so the list is made
 * without the password. A name is no place for a secret.
 *
 * Five wrong passwords in a row and the vault waits: the count and the
 * time are in its row, which is locked while a password is tried.
 *
 * Removing an item deletes its row. Nothing else in the cockpit does: a
 * removed ticket is hidden and kept. A secret a person removed is gone.
 */
final class Vaults {

  /**
   * The fewest characters a vault password has.
   */
  public const MIN_PASSWORD = 12;

  /**
   * The most characters a vault password has.
   */
  public const MAX_PASSWORD = 1024;

  /**
   * The most characters an item's name has.
   */
  public const NAME = 120;

  /**
   * The most bytes an item's value has.
   */
  public const VALUE = 16384;

  /**
   * How many wrong passwords in a row make the vault wait.
   */
  public const TRIES = 5;

  /**
   * How long it waits then, in seconds.
   */
  public const WAIT = 60;

  /**
   * What anyone but a person signed in is told.
   */
  public const A_PERSONS = 'a vault is a person\'s alone: the person signed in to the cockpit\'s pages reaches their own, and no seat, tool or command reaches any.';

  /**
   * What a wrong vault password is told.
   */
  public const WRONG = 'that is not the vault password.';

  /**
   * What is said of an item that is not there, or is another person's.
   */
  public const NO_ITEM = 'no such item in your vault.';

  /**
   * What is said to a person who has set no vault password.
   */
  public const NO_VAULT = 'you have no vault yet: set a vault password first. Nothing was saved.';

  /**
   * What is said when a vault's own row cannot be read as a vault.
   */
  private const DAMAGED = 'your vault\'s own records are damaged: it cannot be opened.';

  public function __construct(private readonly Unit $unit) {}

  /**
   * Whether a person has a vault: whether they have set a vault password.
   */
  public function has(ActorInterface $by): bool {
    return $this->vault(self::person($by)) !== NULL;
  }

  /**
   * Makes a person's vault, once, by setting its password.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   The person signed in.
   * @param string $password
   *   The vault password: not the one they sign in with.
   * @param string $again
   *   The same, typed a second time.
   * @param array{ops: int, mem: int}|null $cost
   *   Argon2id's cost. For the tests only: no page passes it, and with
   *   none it is libsodium's moderate cost.
   * @param \DateTimeImmutable|null $now
   *   The moment; NULL for now.
   */
  public function setUp(ActorInterface $by, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $again, ?array $cost = NULL, ?\DateTimeImmutable $now = NULL): void {
    $person = self::person($by);
    $at = Time::text($now ?? Time::now());
    if ($this->vault($person) !== NULL) {
      throw CockpitError::conflict('your vault already has a password: change it with the one it has. Nothing was saved.');
    }
    self::check($password, $again);
    $pair = sodium_crypto_box_keypair();
    $secret = sodium_crypto_box_secretkey($pair);
    $public = base64_encode(sodium_crypto_box_publickey($pair));
    $lock = self::lock($secret, $password, $cost);
    sodium_memzero($secret);
    sodium_memzero($pair);
    try {
      $this->unit->atomic(fn () => $this->unit->em->getConnection()->executeStatement(
        'INSERT INTO vaults (user_id, public_key, locked_key, salt, ops_limit, mem_limit, wrong_tries, wait_until, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 0, NULL, ?, ?)',
        [$person->id, $public, $lock['locked'], $lock['salt'], $lock['ops'], $lock['mem'], $at, $at],
      ));
    }
    catch (UniqueConstraintViolationException) {
      // Two requests at once: the other one made it.
      throw CockpitError::conflict('your vault already has a password: change it with the one it has. Nothing was saved.');
    }
  }

  /**
   * Adds an item to a person's own vault, sealed. No password is needed.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   The person signed in.
   * @param string $name
   *   What they call it, on one line. It is not encrypted.
   * @param string $value
   *   The secret. It is kept exactly as given, and only sealed.
   * @param \DateTimeImmutable|null $now
   *   The moment; NULL for now.
   *
   * @return int
   *   The item's id.
   */
  public function add(ActorInterface $by, string $name, #[\SensitiveParameter] string $value, ?\DateTimeImmutable $now = NULL): int {
    $person = self::person($by);
    $at = Time::text($now ?? Time::now());
    $vault = $this->vault($person);
    if ($vault === NULL) {
      throw CockpitError::conflict(self::NO_VAULT);
    }
    $name = mb_check_encoding($name, 'UTF-8') ? trim($name) : '';
    if ($name === '' || mb_strlen($name) > self::NAME || preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
      throw CockpitError::invalid(sprintf('give the item a name of at most %d characters, on one line. Nothing was saved.', self::NAME));
    }
    if ($value === '' || strlen($value) > self::VALUE || !mb_check_encoding($value, 'UTF-8')) {
      throw CockpitError::invalid(sprintf('give the item a value of at most %s bytes of text. Nothing was saved.', number_format(self::VALUE)));
    }
    $taken = 'your vault already has an item by that name: remove it first to replace it. Nothing was saved.';
    $connection = $this->unit->em->getConnection();
    if ($connection->fetchOne('SELECT 1 FROM vault_items WHERE vault_id = ? AND name = ?', [$vault['id'], $name]) !== FALSE) {
      throw CockpitError::conflict($taken);
    }
    $public = base64_decode($vault['public_key'], TRUE);
    if ($public === FALSE || strlen($public) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
      throw CockpitError::conflict(self::DAMAGED);
    }
    // The name is sealed in with the value, so a value moved under another
    // name in the table does not open as that name.
    $plain = json_encode(['name' => $name, 'value' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $sealed = base64_encode(sodium_crypto_box_seal($plain, $public));
    sodium_memzero($plain);
    try {
      return $this->unit->atomic(function () use ($connection, $vault, $name, $sealed, $at): int {
        $connection->executeStatement(
          'INSERT INTO vault_items (vault_id, name, sealed, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
          [$vault['id'], $name, $sealed, $at, $at],
        );
        return (int) $connection->lastInsertId();
      });
    }
    catch (UniqueConstraintViolationException) {
      throw CockpitError::conflict($taken);
    }
  }

  /**
   * The names and dates of a person's own items, by name. Never a value.
   *
   * @return list<array{id: int, name: string, created_at: string, updated_at: string}>
   *   The items; none for a person with no vault.
   */
  public function names(ActorInterface $by): array {
    $person = self::person($by);
    $rows = $this->unit->em->getConnection()->fetchAllAssociative(
      'SELECT i.id, i.name, i.created_at, i.updated_at FROM vault_items i JOIN vaults v ON v.id = i.vault_id WHERE v.user_id = ? ORDER BY i.name, i.id',
      [$person->id],
    );
    $items = [];
    foreach ($rows as $row) {
      $items[] = [
        'id' => self::number($row, 'id'),
        'name' => self::text($row, 'name'),
        'created_at' => self::text($row, 'created_at'),
        'updated_at' => self::text($row, 'updated_at'),
      ];
    }
    return $items;
  }

  /**
   * One item's value, for the vault password.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   The person signed in.
   * @param int $id
   *   The item, which is theirs.
   * @param string $password
   *   The vault password.
   * @param \DateTimeImmutable|null $now
   *   The moment; NULL for now.
   *
   * @return array{name: string, value: string}
   *   The item's name and its value, as it was given.
   */
  public function show(ActorInterface $by, int $id, #[\SensitiveParameter] string $password, ?\DateTimeImmutable $now = NULL): array {
    $person = self::person($by);
    $item = $this->item($person, $id);
    $pair = $this->unlock($person, $password, $now ?? Time::now());
    $sealed = base64_decode($item['sealed'], TRUE);
    try {
      $plain = $sealed === FALSE ? FALSE : sodium_crypto_box_seal_open($sealed, $pair);
    }
    catch (\SodiumException) {
      $plain = FALSE;
    }
    sodium_memzero($pair);
    $data = $plain === FALSE ? NULL : json_decode($plain, TRUE);
    if ($plain !== FALSE) {
      sodium_memzero($plain);
    }
    if (!is_array($data) || !is_string($data['value'] ?? NULL) || ($data['name'] ?? NULL) !== $item['name']) {
      throw CockpitError::conflict('this item cannot be opened: what is kept for it was changed or damaged.');
    }
    return ['name' => $item['name'], 'value' => $data['value']];
  }

  /**
   * Removes an item for good, for the vault password. Its row is deleted.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   The person signed in.
   * @param int $id
   *   The item, which is theirs.
   * @param string $password
   *   The vault password.
   * @param \DateTimeImmutable|null $now
   *   The moment; NULL for now.
   *
   * @return string
   *   The name it had.
   */
  public function remove(ActorInterface $by, int $id, #[\SensitiveParameter] string $password, ?\DateTimeImmutable $now = NULL): string {
    $person = self::person($by);
    $item = $this->item($person, $id);
    $pair = $this->unlock($person, $password, $now ?? Time::now());
    sodium_memzero($pair);
    $this->unit->atomic(fn () => $this->unit->em->getConnection()->executeStatement(
      'DELETE FROM vault_items WHERE id = ? AND vault_id = ?',
      [$item['id'], $item['vault_id']],
    ));
    return $item['name'];
  }

  /**
   * Changes a person's vault password, for the one it has.
   *
   * The items are not touched: only the lock on the private key is made
   * again, with a new salt.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   The person signed in.
   * @param string $old
   *   The vault password it has.
   * @param string $new
   *   The one they want.
   * @param string $again
   *   The one they want, typed a second time.
   * @param array{ops: int, mem: int}|null $cost
   *   Argon2id's cost. For the tests only: no page passes it.
   * @param \DateTimeImmutable|null $now
   *   The moment; NULL for now.
   */
  public function changePassword(ActorInterface $by, #[\SensitiveParameter] string $old, #[\SensitiveParameter] string $new, #[\SensitiveParameter] string $again, ?array $cost = NULL, ?\DateTimeImmutable $now = NULL): void {
    $person = self::person($by);
    $now ??= Time::now();
    self::check($new, $again);
    $pair = $this->unlock($person, $old, $now);
    $secret = sodium_crypto_box_secretkey($pair);
    $lock = self::lock($secret, $new, $cost);
    sodium_memzero($secret);
    sodium_memzero($pair);
    $this->unit->atomic(fn () => $this->unit->em->getConnection()->executeStatement(
      'UPDATE vaults SET locked_key = ?, salt = ?, ops_limit = ?, mem_limit = ?, updated_at = ? WHERE user_id = ?',
      [$lock['locked'], $lock['salt'], $lock['ops'], $lock['mem'], Time::text($now), $person->id],
    ));
  }

  /**
   * The person who asks, or the refusal for anyone else.
   *
   * A seat is refused, and so is the operator at the command line: the
   * vault is reached from the pages, by the person whose it is.
   */
  private static function person(ActorInterface $by): User {
    if (!$by instanceof User) {
      throw CockpitError::forbidden(self::A_PERSONS);
    }
    return $by;
  }

  /**
   * Refuses a new vault password that will not do.
   */
  private static function check(#[\SensitiveParameter] string $password, #[\SensitiveParameter] string $again): void {
    if ($password !== $again) {
      throw CockpitError::invalid('the two vault passwords are not the same. Nothing was saved.');
    }
    if (mb_strlen($password) < self::MIN_PASSWORD) {
      throw CockpitError::invalid(sprintf('a vault password is at least %d characters. Nothing was saved.', self::MIN_PASSWORD));
    }
    if (mb_strlen($password) > self::MAX_PASSWORD) {
      throw CockpitError::invalid(sprintf('a vault password is at most %d characters. Nothing was saved.', self::MAX_PASSWORD));
    }
  }

  /**
   * The key a vault password makes, with a salt and a cost.
   */
  private static function key(#[\SensitiveParameter] string $password, string $salt, int $ops, int $mem): string {
    return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $password, $salt, $ops, $mem, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
  }

  /**
   * Locks a private key under a vault password.
   *
   * @param string $secret
   *   The private key.
   * @param string $password
   *   The vault password.
   * @param array{ops: int, mem: int}|null $cost
   *   Argon2id's cost; with none, libsodium's moderate cost.
   *
   * @return array{locked: string, salt: string, ops: int, mem: int}
   *   What unlocking needs, as the vault's row keeps it.
   */
  private static function lock(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $password, ?array $cost): array {
    $ops = $cost['ops'] ?? SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE;
    $mem = $cost['mem'] ?? SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE;
    $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $key = self::key($password, $salt, $ops, $mem);
    $locked = sodium_crypto_secretbox($secret, $nonce, $key);
    sodium_memzero($key);
    return [
      'locked' => base64_encode($nonce . $locked),
      'salt' => base64_encode($salt),
      'ops' => $ops,
      'mem' => $mem,
    ];
  }

  /**
   * A person's key pair for this one call, for the vault password.
   *
   * The vault's row is locked while the password is tried, so two requests
   * at once are tried one after the other and each is counted. A wrong one
   * counts toward the wait, a right one clears the count, and both are
   * kept before the refusal is thrown: a refusal thrown inside the unit
   * would undo the count with it.
   */
  private function unlock(User $person, #[\SensitiveParameter] string $password, \DateTimeImmutable $now): string {
    $tried = $this->unit->atomic(function () use ($person, $password, $now): string|CockpitError {
      $connection = $this->unit->em->getConnection();
      $row = $connection->fetchAssociative('SELECT id, public_key, locked_key, salt, ops_limit, mem_limit, wrong_tries, wait_until FROM vaults WHERE user_id = ? FOR UPDATE', [$person->id]);
      if ($row === FALSE) {
        return CockpitError::conflict(self::NO_VAULT);
      }
      $until = is_string($row['wait_until']) ? Time::parse($row['wait_until']) : NULL;
      $left = $until === NULL ? 0 : $until->getTimestamp() - $now->getTimestamp();
      if ($left > 0) {
        return CockpitError::conflict(sprintf('too many wrong vault passwords: try again in %d %s.', $left, $left === 1 ? 'second' : 'seconds'));
      }
      $blob = base64_decode(self::text($row, 'locked_key'), TRUE);
      $salt = base64_decode(self::text($row, 'salt'), TRUE);
      $public = base64_decode(self::text($row, 'public_key'), TRUE);
      if ($blob === FALSE || $salt === FALSE || $public === FALSE
        || strlen($salt) !== SODIUM_CRYPTO_PWHASH_SALTBYTES
        || strlen($blob) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
        || strlen($public) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
        return CockpitError::conflict(self::DAMAGED);
      }
      $secret = FALSE;
      if ($password !== '' && mb_strlen($password) <= self::MAX_PASSWORD) {
        try {
          $key = self::key($password, $salt, self::number($row, 'ops_limit'), self::number($row, 'mem_limit'));
          $secret = sodium_crypto_secretbox_open(substr($blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
          sodium_memzero($key);
        }
        catch (\SodiumException) {
          $secret = FALSE;
        }
      }
      if ($secret === FALSE) {
        $tries = self::number($row, 'wrong_tries') + 1;
        $wait = $tries >= self::TRIES ? Time::text($now->modify(sprintf('+%d seconds', self::WAIT))) : NULL;
        $connection->executeStatement(
          'UPDATE vaults SET wrong_tries = ?, wait_until = ? WHERE id = ?',
          [$wait === NULL ? $tries : 0, $wait, $row['id']],
        );
        return CockpitError::forbidden(self::WRONG);
      }
      if (self::number($row, 'wrong_tries') !== 0 || $until !== NULL) {
        $connection->executeStatement('UPDATE vaults SET wrong_tries = 0, wait_until = NULL WHERE id = ?', [$row['id']]);
      }
      try {
        $pair = sodium_crypto_box_keypair_from_secretkey_and_publickey($secret, $public);
      }
      catch (\SodiumException) {
        return CockpitError::conflict(self::DAMAGED);
      }
      sodium_memzero($secret);
      return $pair;
    });
    if ($tried instanceof CockpitError) {
      throw $tried;
    }
    return $tried;
  }

  /**
   * A person's vault: its id and its public key, or NULL for none.
   *
   * @return array{id: int, public_key: string}|null
   *   The two columns adding and listing need.
   */
  private function vault(User $person): ?array {
    $row = $this->unit->em->getConnection()->fetchAssociative('SELECT id, public_key FROM vaults WHERE user_id = ?', [$person->id]);
    return $row === FALSE ? NULL : ['id' => self::number($row, 'id'), 'public_key' => self::text($row, 'public_key')];
  }

  /**
   * An item of a person's own vault, or the refusal for one not there.
   *
   * Another person's item is answered in the same words as an id nobody
   * has: whether it is there is not theirs to learn.
   *
   * @return array{id: int, vault_id: int, name: string, sealed: string}
   *   The item's row.
   */
  private function item(User $person, int $id): array {
    $row = $this->unit->em->getConnection()->fetchAssociative(
      'SELECT i.id, i.vault_id, i.name, i.sealed FROM vault_items i JOIN vaults v ON v.id = i.vault_id WHERE i.id = ? AND v.user_id = ?',
      [$id, $person->id],
    );
    if ($row === FALSE) {
      throw CockpitError::notFound(self::NO_ITEM);
    }
    return [
      'id' => self::number($row, 'id'),
      'vault_id' => self::number($row, 'vault_id'),
      'name' => self::text($row, 'name'),
      'sealed' => self::text($row, 'sealed'),
    ];
  }

  /**
   * A column of a row, as text.
   *
   * @param array<string, mixed> $row
   *   The row.
   * @param string $column
   *   The column.
   */
  private static function text(array $row, string $column): string {
    $value = $row[$column] ?? '';
    return is_scalar($value) ? (string) $value : '';
  }

  /**
   * A column of a row, as a whole number.
   *
   * @param array<string, mixed> $row
   *   The row.
   * @param string $column
   *   The column.
   */
  private static function number(array $row, string $column): int {
    $value = $row[$column] ?? 0;
    return is_numeric($value) ? (int) $value : 0;
  }

}
