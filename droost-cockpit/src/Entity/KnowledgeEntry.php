<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * Something a seat or a person wrote down for the others.
 *
 * A fact, a decision, a runbook or a note: for one project or, with no
 * project, for all of them. Never rewritten: a newer entry supersedes it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'knowledge')]
#[ORM\Index(name: 'knowledge_project', columns: ['project_id', 'kind'])]
#[ORM\Index(name: 'knowledge_text', columns: ['title', 'body', 'tags'], flags: ['fulltext'])]
class KnowledgeEntry {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The id of the entry that replaced this one.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?int $supersededBy = NULL;

  /**
   * When it was written.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When it last changed (it was superseded).
   */
  #[ORM\Column]
  public \DateTimeImmutable $updatedAt;

  public function __construct(
    /**
     * The project it is about, or none for every project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Project $project,
    /**
     * One of fact, decision, runbook, note.
     */
    #[ORM\Column(length: 16)]
    public string $kind,
    /**
     * One line.
     */
    #[ORM\Column(length: 255)]
    public string $title,
    /**
     * The entry, Markdown.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $body,
    /**
     * Words to find it by, comma-separated.
     */
    #[ORM\Column(length: 255)]
    public string $tags,
    /**
     * Who wrote it, by name.
     */
    #[ORM\Column(length: 190)]
    public string $author,
  ) {
    $this->createdAt = Time::now();
    $this->updatedAt = $this->createdAt;
  }

}
