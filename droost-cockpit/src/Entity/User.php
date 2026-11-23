<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;
use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Support\Time;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A person who signs in to the cockpit's pages.
 *
 * What a person does there is a person's word: they move tickets, answer
 * the questions agents ask, and approve specs.
 */
#[ORM\Entity]
#[ORM\Table(name: 'users')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, ActorInterface {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * Their roles beside ROLE_USER, e.g. ROLE_ADMIN.
   *
   * @var list<string>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $roles = [];

  /**
   * When they were added.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When they last signed in.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $lastLoginAt = NULL;

  public function __construct(
    /**
     * The name they sign in with.
     */
    #[ORM\Column(length: 100, unique: TRUE)]
    public string $username,
    /**
     * Their name as the pages show it.
     */
    #[ORM\Column(length: 190)]
    public string $displayName,
    /**
     * Their password's hash.
     */
    #[ORM\Column(length: 255)]
    public string $password = '',
  ) {
    $this->createdAt = Time::now();
  }

  /**
   * {@inheritdoc}
   */
  public function getUserIdentifier(): string {
    return $this->username !== '' ? $this->username : 'user';
  }

  /**
   * {@inheritdoc}
   */
  public function getRoles(): array {
    return array_values(array_unique(array_merge($this->roles, ['ROLE_USER'])));
  }

  /**
   * {@inheritdoc}
   */
  public function getPassword(): string {
    return $this->password;
  }

  /**
   * {@inheritdoc}
   */
  public function eraseCredentials(): void {
  }

  /**
   * {@inheritdoc}
   */
  public function actorName(): string {
    return $this->displayName !== '' ? $this->displayName : $this->username;
  }

  /**
   * {@inheritdoc}
   */
  public function isManager(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function isPerson(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function mayUse(int $projectId): bool {
    return TRUE;
  }

}
