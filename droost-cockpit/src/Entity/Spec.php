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
#[ORM\UniqueConstraint(name: 'specs_slug', columns: ['project_id', 'slug', 'live'])]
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

  /**
   * When a person removed it: from then on it is on no page and in no answer.
   *
   * The row is kept, with its revisions.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $removedAt = NULL;

  /**
   * Who removed it, by name.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $removedBy = NULL;

  /**
   * TRUE while it is not removed, and NULL once it is.
   *
   * Its short name is unique in its project among the specs that are not
   * removed: the unique index holds this beside the name, and does not
   * compare NULLs, so a removed spec keeps its name and frees it.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?bool $live = TRUE;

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
