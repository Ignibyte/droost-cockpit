<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * A spec's words as they stood at one change. Never rewritten.
 */
#[ORM\Entity]
#[ORM\Table(name: 'spec_revisions')]
#[ORM\UniqueConstraint(name: 'spec_revisions_number', columns: ['spec_id', 'number'])]
class SpecRevision {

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
     * The spec.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Spec $spec,
    /**
     * Its number, from 1.
     */
    #[ORM\Column]
    public int $number,
    /**
     * The spec's title then.
     */
    #[ORM\Column(length: 255)]
    public string $title,
    /**
     * The spec's text then.
     */
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $body,
    /**
     * Who wrote it, by name.
     */
    #[ORM\Column(length: 190)]
    public string $author,
    /**
     * Whether a person signed in wrote it, and not a program.
     */
    #[ORM\Column]
    public bool $byPerson,
    /**
     * What changed, in a line.
     */
    #[ORM\Column(length: 255)]
    public string $note = '',
  ) {
    $this->createdAt = Time::now();
  }

}
