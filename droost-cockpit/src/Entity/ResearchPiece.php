<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A piece of research: what a seat found when asked to look into something.
 *
 * Kept as a scratchpad is, for one project or, with no project, for all of
 * them, and rewritten in place at a revision that counts the rewrites. What
 * it holds that a scratchpad does not ask for is kept in parts of its own:
 * the question, the sources, what is verified, what is only inferred, how
 * old the data is and the decisions left open.
 */
#[ORM\Entity]
#[ORM\Table(name: 'research')]
class ResearchPiece {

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
   * piece is no longer at it.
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
     * The question that was asked.
     */
    #[ORM\Column(type: Types::TEXT, length: 65535)]
    public string $question,
    /**
     * The sources that were checked, Markdown; may be empty.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $sources,
    /**
     * What is verified, Markdown; may be empty.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $verified,
    /**
     * What is only inferred, Markdown; may be empty.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $inferred,
    /**
     * How old the data is, one line; may be empty.
     */
    #[ORM\Column(length: 255)]
    public string $age,
    /**
     * The decisions left open, Markdown; may be empty.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $decisions,
    /**
     * The findings: the write-up itself, Markdown; may be empty.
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
