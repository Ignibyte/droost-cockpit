<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * The change a ticket's work has made to the code, as it was last sent.
 *
 * One per ticket: a newer one replaces it. A unified diff, cut short when
 * it is very long.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ticket_diffs')]
class TicketDiff {

  /**
   * The most bytes of diff the cockpit keeps for a ticket: 1 MiB.
   */
  public const MAX_BYTES = 1048576;

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * What the change is measured from: a branch or a commit.
   */
  #[ORM\Column(length: 190)]
  public string $base = '';

  /**
   * The commit or branch it is at.
   */
  #[ORM\Column(length: 190)]
  public string $head = '';

  /**
   * The unified diff.
   */
  #[ORM\Column(type: Types::TEXT, length: 16777215)]
  public string $body = '';

  /**
   * How many files it changes.
   */
  #[ORM\Column]
  public int $files = 0;

  /**
   * How many lines it adds.
   */
  #[ORM\Column]
  public int $additions = 0;

  /**
   * How many lines it removes.
   */
  #[ORM\Column]
  public int $deletions = 0;

  /**
   * Whether the diff was longer than the cockpit keeps.
   */
  #[ORM\Column]
  public bool $truncated = FALSE;

  /**
   * Who sent it, by name.
   */
  #[ORM\Column(length: 190)]
  public string $sentBy = '';

  /**
   * When it was sent.
   */
  #[ORM\Column]
  public \DateTimeImmutable $at;

  public function __construct(
    /**
     * The ticket.
     */
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: FALSE, unique: TRUE, onDelete: 'CASCADE')]
    public Ticket $ticket,
  ) {
    $this->at = Time::now();
  }

}
