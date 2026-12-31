<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A person's edit of what an agent is told: a project's AGENTS.md or CLAUDE.md.
 *
 * The cockpit keeps the edit and writes it into no checkout. It waits until
 * the project sends the file with the edit's text, until a person withdraws
 * it, or until a later edit of the same file replaces it. Its text is never
 * rewritten.
 */
#[ORM\Entity]
#[ORM\Table(name: 'document_edits')]
#[ORM\Index(name: 'document_edits_file', columns: ['project_id', 'path', 'state'])]
class DocumentEdit {

  public const WAITING = 'waiting';
  public const LANDED = 'landed';
  public const WITHDRAWN = 'withdrawn';
  public const REPLACED = 'replaced';

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The sha256 of its text.
   */
  #[ORM\Column(length: 64, options: ['fixed' => TRUE])]
  public string $sha;

  /**
   * When it was saved.
   */
  #[ORM\Column]
  public \DateTimeImmutable $savedAt;

  /**
   * What became of it: one of the four states.
   */
  #[ORM\Column(length: 16)]
  public string $state = self::WAITING;

  /**
   * When it stopped waiting.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $endedAt = NULL;

  /**
   * Who withdrew it, by name.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $endedBy = NULL;

  public function __construct(
    /**
     * Its project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * The file's path inside the project.
     */
    #[ORM\Column(length: 255)]
    public string $path,
    /**
     * Its text: the whole file as the person wants it.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $body,
    /**
     * The sha256 of the project's file it was written against.
     */
    #[ORM\Column(length: 64, options: ['fixed' => TRUE])]
    public string $baseSha,
    /**
     * Who saved it, by name.
     */
    #[ORM\Column(length: 190)]
    public string $author,
  ) {
    $this->sha = hash('sha256', $body);
    $this->savedAt = Time::now();
  }

  /**
   * Stops it waiting.
   *
   * @param string $state
   *   What became of it: LANDED, WITHDRAWN or REPLACED.
   * @param string|null $by
   *   Who withdrew it; NULL otherwise.
   */
  public function end(string $state, ?string $by = NULL): void {
    $this->state = $state;
    $this->endedAt = Time::now();
    $this->endedBy = $by;
  }

}
