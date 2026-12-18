<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A page a seat wrote through a tool: a report, a summary, a table of figures.
 *
 * Kept as a piece of research is, for one project or, with no project, for
 * all of them, at a revision that counts the rewrites. Its content is
 * Markdown and charts, and never markup or script. The row holds the page
 * as it stands; every version it had, this one among them, is a PageVersion.
 */
#[ORM\Entity]
#[ORM\Table(name: 'pages')]
class Page {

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
   * page is no longer at it.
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
   * The row and its versions are kept.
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
     * What it holds: Markdown, with a chart's figures in a block of its own.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $content,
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
