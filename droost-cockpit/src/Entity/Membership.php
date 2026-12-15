<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A person who is in a project: they see it and work in it.
 *
 * A person is in a project or is not. An admin is in every project and has
 * no row for it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_members')]
#[ORM\UniqueConstraint(name: 'project_members_one', columns: ['project_id', 'user_id'])]
class Membership {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When they were let in.
   */
  #[ORM\Column]
  public \DateTimeImmutable $addedAt;

  public function __construct(
    /**
     * The project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * The person.
     */
    #[ORM\ManyToOne(inversedBy: 'memberships')]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public User $user,
    /**
     * Who let them in, by name: an admin, or the operator.
     */
    #[ORM\Column(length: 190)]
    public string $addedBy,
  ) {
    $this->addedAt = Time::now();
  }

}
