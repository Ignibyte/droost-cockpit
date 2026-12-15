<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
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
 * the questions agents ask, and approve specs. They do it in the projects
 * they are in; an admin is in every project.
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

  /**
   * The projects they were let into, each with who let them in.
   *
   * @var \Doctrine\Common\Collections\Collection<int, \Droost\Cockpit\Entity\Membership>
   */
  #[ORM\OneToMany(targetEntity: Membership::class, mappedBy: 'user')]
  public Collection $memberships;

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
    $this->memberships = new ArrayCollection();
  }

  /**
   * What the sign-in keeps of a person between two requests.
   *
   * Only what finds them again and tells whether their password or their
   * roles changed. The projects they are in are read again at each request,
   * so being let in or taken out holds from the next one.
   *
   * @return array{id: int, username: string, displayName: string, password: string, roles: list<string>}
   *   The values kept.
   */
  public function __serialize(): array {
    return [
      'id' => $this->id,
      'username' => $this->username,
      'displayName' => $this->displayName,
      'password' => $this->password,
      'roles' => $this->roles,
    ];
  }

  /**
   * The person as the sign-in kept them: in no project until read again.
   *
   * @param array<array-key, mixed> $kept
   *   What __serialize() answered.
   */
  public function __unserialize(array $kept): void {
    $this->id = is_int($kept['id'] ?? NULL) ? $kept['id'] : 0;
    $this->username = is_string($kept['username'] ?? NULL) ? $kept['username'] : '';
    $this->displayName = is_string($kept['displayName'] ?? NULL) ? $kept['displayName'] : '';
    $this->password = is_string($kept['password'] ?? NULL) ? $kept['password'] : '';
    $this->roles = array_values(array_filter(is_array($kept['roles'] ?? NULL) ? $kept['roles'] : [], is_string(...)));
    $this->memberships = new ArrayCollection();
  }

  /**
   * Whether they are an admin: in every project, and the one who lets in.
   */
  public function isAdmin(): bool {
    return in_array('ROLE_ADMIN', $this->roles, TRUE);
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
    if ($this->isAdmin()) {
      return TRUE;
    }
    foreach ($this->memberships as $membership) {
      if ($membership->project->id === $projectId) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
