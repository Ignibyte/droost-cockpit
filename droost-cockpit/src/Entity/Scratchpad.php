<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A working document a seat wrote for the people, and a person can edit.
 *
 * A status write-up, a comparison, a plan to read: for one project or, with
 * no project, for all of them. It is rewritten in place, and its revision
 * counts the rewrites; the text it had before is not kept.
 */
#[ORM\Entity]
#[ORM\Table(name: 'scratchpads')]
class Scratchpad {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * Who last wrote it, by name.
   */
  #[ORM\Column(length: 190)]
  public string $updatedBy;

  /**
   * How many times it was written: 1, and one more with each rewrite.
   *
   * A rewrite names the revision its writer read, and is refused when the
   * scratchpad is no longer at it.
   */
  #[ORM\Column]
  public int $revision = 1;

  /**
   * When it was first written.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When it was last written.
   */
  #[ORM\Column]
  public \DateTimeImmutable $updatedAt;

  /**
   * When a person removed it: from then on it is on no page and in no answer.
   *
   * The row is kept.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $removedAt = NULL;

  /**
   * Who removed it, by name.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $removedBy = NULL;

  public function __construct(
    /**
     * The project it is about, or none for every project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Project $project,
    /**
     * One line.
     */
    #[ORM\Column(length: 120)]
    public string $title,
    /**
     * What it holds, in a few lines; may be empty.
     */
    #[ORM\Column(length: 400)]
    public string $summary,
    /**
     * Where its content came from and how old that is, one line; may be empty.
     */
    #[ORM\Column(length: 255)]
    public string $source,
    /**
     * The document, Markdown.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $body,
    /**
     * Who first wrote it, by name.
     */
    #[ORM\Column(length: 190)]
    public string $author,
    /**
     * Whether a person last wrote it, and not a seat.
     */
    #[ORM\Column]
    public bool $byPerson,
  ) {
    $this->updatedBy = $author;
    $this->createdAt = Time::now();
    $this->updatedAt = $this->createdAt;
  }

}
