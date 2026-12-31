<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A project's own file as it last sent it.
 *
 * Its AGENTS.md, its droost wiki, its lever file.
 */
#[ORM\Entity]
#[ORM\Table(name: 'documents')]
#[ORM\UniqueConstraint(name: 'documents_path', columns: ['project_id', 'path'])]
#[ORM\Index(name: 'documents_text', columns: ['path', 'body'], flags: ['fulltext'])]
class Document {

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
   * Its size in bytes.
   */
  #[ORM\Column]
  public int $bytes;

  /**
   * When it was last read or sent, whether or not its text changed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $syncedAt;

  public function __construct(
    /**
     * Its project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * Its path inside the project.
     */
    #[ORM\Column(length: 255)]
    public string $path,
    /**
     * Its text.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $body,
  ) {
    $this->put($body);
  }

  /**
   * Takes the text the project now has.
   */
  public function put(string $body): void {
    $this->body = $body;
    $this->sha = hash('sha256', $body);
    $this->bytes = strlen($body);
    $this->syncedAt = Time::now();
  }

}
