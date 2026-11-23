<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A spec: what is to be built, in words a person approved.
 *
 * Every change to its words is kept as a revision. A seat may write a new
 * revision; approving one is a person's.
 */
#[ORM\Entity]
#[ORM\Table(name: 'specs')]
#[ORM\UniqueConstraint(name: 'specs_slug', columns: ['project_id', 'slug'])]
class Spec {

  public const STATES = ['draft', 'approved', 'retired'];

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * Its text now, Markdown.
   */
  #[ORM\Column(type: Types::TEXT, length: 16777215)]
  public string $body = '';

  /**
   * One of draft, approved, retired.
   */
  #[ORM\Column(length: 16)]
  public string $status = 'draft';

  /**
   * The number of its latest revision.
   */
  #[ORM\Column]
  public int $revision = 0;

  /**
   * The number of the revision a person approved, or none.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?int $approvedRevision = NULL;

  /**
   * Who approved it, by name.
   */
  #[ORM\Column(length: 190)]
  public string $approvedBy = '';

  /**
   * Who last changed it, by name.
   */
  #[ORM\Column(length: 190)]
  public string $updatedBy = '';

  /**
   * When it was first written.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When it last changed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $updatedAt;

  public function __construct(
    /**
     * Its project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * Its short name in the project.
     */
    #[ORM\Column(length: 100)]
    public string $slug,
    /**
     * Its title.
     */
    #[ORM\Column(length: 255)]
    public string $title,
  ) {
    $this->createdAt = Time::now();
    $this->updatedAt = $this->createdAt;
  }

}
