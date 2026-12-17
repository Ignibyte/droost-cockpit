<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A one-time sign-in link, as the cockpit keeps it: never its token.
 *
 * `cockpit user:login` makes one on the cockpit's host. It signs one person
 * in once, within a few minutes. The row holds the SHA-256 of the token the
 * link carries; the token itself is printed once and kept nowhere.
 *
 * The rules are in Domain\LoginLinks, which reads and writes these rows
 * itself. Nothing else in the cockpit does.
 */
#[ORM\Entity]
#[ORM\Table(name: 'login_links')]
class LoginLink {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When it signed the person in; none while it has not.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $usedAt = NULL;

  /**
   * Constructs a link.
   *
   * @param \Droost\Cockpit\Entity\User $user
   *   The person it signs in. Deleting them deletes it.
   * @param string $tokenHash
   *   The SHA-256 of its token, in hexadecimal.
   * @param \DateTimeImmutable $createdAt
   *   When it was made.
   * @param \DateTimeImmutable $expiresAt
   *   From when it signs nobody in.
   */
  public function __construct(
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public User $user,
    #[ORM\Column(length: 64, unique: TRUE)]
    public string $tokenHash,
    #[ORM\Column]
    public \DateTimeImmutable $createdAt,
    #[ORM\Column]
    public \DateTimeImmutable $expiresAt,
  ) {}

}
