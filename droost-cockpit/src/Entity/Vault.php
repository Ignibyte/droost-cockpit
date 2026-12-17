<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A person's vault: what unlocking it needs, and never its password.
 *
 * One person has at most one. It holds a public key, to which each item is
 * sealed, and the private key locked under a key made from the vault
 * password. The password itself is kept nowhere.
 *
 * It is the person's alone, and the rules are in Domain\Vaults, which reads
 * and writes these rows itself. Nothing else in the cockpit does.
 */
#[ORM\Entity]
#[ORM\Table(name: 'vaults')]
class Vault {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * How many wrong vault passwords were typed in a row.
   */
  #[ORM\Column]
  public int $wrongTries = 0;

  /**
   * Until when no password is tried, after too many wrong ones.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $waitUntil = NULL;

  /**
   * When the vault password was first set.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When the vault password was last set or changed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $updatedAt;

  /**
   * Constructs a vault.
   *
   * @param \Droost\Cockpit\Entity\User $user
   *   The person whose it is. Deleting them deletes it.
   * @param string $publicKey
   *   The key items are sealed to, in base64.
   * @param string $lockedKey
   *   The private key, locked under the vault password's key: a nonce and
   *   the box, in base64.
   * @param string $salt
   *   The salt the vault password's key is made with, in base64.
   * @param int $opsLimit
   *   Argon2id's cost in passes, as it was when the key was locked.
   * @param int $memLimit
   *   Argon2id's cost in bytes of memory, as it was when the key was locked.
   */
  public function __construct(
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public User $user,
    #[ORM\Column(length: 64)]
    public string $publicKey,
    #[ORM\Column(length: 255)]
    public string $lockedKey,
    #[ORM\Column(length: 32)]
    public string $salt,
    #[ORM\Column]
    public int $opsLimit,
    #[ORM\Column]
    public int $memLimit,
  ) {
    $this->createdAt = Time::now();
    $this->updatedAt = $this->createdAt;
  }

}
