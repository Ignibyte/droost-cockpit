<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\People;
use Droost\Cockpit\Domain\Unit;
use Droost\Cockpit\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * The people who sign in to the cockpit's pages, as a terminal adds them.
 *
 * A password is kept only as its hash. The rule for one, and what changes
 * one, are the people's own (Domain\People).
 */
final class Users {

  public function __construct(
    private readonly Unit $unit,
    private readonly UserPasswordHasherInterface $hasher,
    private readonly People $people,
  ) {}

  /**
   * Adds a person.
   *
   * @param string $username
   *   The name they sign in with, unique in the cockpit.
   * @param string $password
   *   Their password.
   * @param string $name
   *   Their name as the pages show it; their username when empty.
   * @param bool $admin
   *   Whether they have ROLE_ADMIN.
   */
  public function add(string $username, string $password, string $name = '', bool $admin = FALSE): User {
    $username = trim($username);
    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._@-]{0,99}$/', $username) !== 1) {
      throw CockpitError::invalid('a username is letters, digits, dots, dashes, underscores and @, at most 100.');
    }
    People::check($password);
    if ($this->find($username) !== NULL) {
      throw CockpitError::conflict(sprintf('there is already a user named %s.', $username));
    }
    $user = new User($username, trim($name) !== '' ? mb_substr(trim($name), 0, 190) : $username);
    $user->roles = $admin ? ['ROLE_ADMIN'] : [];
    $user->password = $this->hasher->hashPassword($user, $password);
    $this->unit->atomic(fn () => $this->unit->em->persist($user));
    return $user;
  }

  /**
   * A person by the name they sign in with, or NULL.
   */
  public function find(string $username): ?User {
    return $this->people->find($username);
  }

  /**
   * Everyone, by username.
   *
   * @return list<\Droost\Cockpit\Entity\User>
   *   The people.
   */
  public function all(): array {
    return $this->people->all();
  }

  /**
   * Whether the cockpit has nobody who can sign in yet.
   */
  public function none(): bool {
    return $this->unit->em->getRepository(User::class)->count() === 0;
  }

}
