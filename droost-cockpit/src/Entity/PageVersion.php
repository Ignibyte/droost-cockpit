<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A page's words as they stood at one revision. Never rewritten.
 */
#[ORM\Entity]
#[ORM\Table(name: 'page_versions')]
#[ORM\UniqueConstraint(name: 'page_versions_revision', columns: ['page_id', 'revision'])]
class PageVersion {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When it was written.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  public function __construct(
    /**
     * The page.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Page $page,
    /**
     * The page's revision then, from 1.
     */
    #[ORM\Column]
    public int $revision,
    /**
     * The page's title then.
     */
    #[ORM\Column(length: 120)]
    public string $title,
    /**
     * The page's summary then.
     */
    #[ORM\Column(length: 400)]
    public string $summary,
    /**
     * The page's source line then.
     */
    #[ORM\Column(length: 255)]
    public string $source,
    /**
     * The page's content then.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $content,
    /**
     * Who wrote it, by name.
     */
    #[ORM\Column(length: 190)]
    public string $author,
    /**
     * Whether a person wrote it, and not a seat.
     */
    #[ORM\Column]
    public bool $byPerson,
  ) {
    $this->createdAt = Time::now();
  }

}
