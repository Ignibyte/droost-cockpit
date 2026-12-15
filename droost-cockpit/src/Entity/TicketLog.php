<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * One thing that happened to a ticket. Never rewritten.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ticket_log')]
#[ORM\Index(name: 'ticket_log_at', columns: ['at'])]
class TicketLog {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The seat that did it, when a seat did.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?Seat $seat = NULL;

  /**
   * The person who did it, when a person did.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?User $user = NULL;

  /**
   * The state it left, for a move.
   */
  #[ORM\Column(length: 16, nullable: TRUE)]
  public ?string $fromStatus = NULL;

  /**
   * The state it reached, for a move.
   */
  #[ORM\Column(length: 16, nullable: TRUE)]
  public ?string $toStatus = NULL;

  /**
   * When.
   */
  #[ORM\Column]
  public \DateTimeImmutable $at;

  public function __construct(
    /**
     * The ticket.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Ticket $ticket,
    /**
     * Who did it, by name: a seat, a person, droost or the cockpit.
     */
    #[ORM\Column(length: 190)]
    public string $actor,
    /**
     * What happened.
     *
     * One of created, moved, edited, comment, note, claimed, assigned,
     * released, removed.
     */
    #[ORM\Column(length: 16)]
    public string $kind,
    /**
     * Its words: a comment, a reason, what was edited.
     */
    #[ORM\Column(type: Types::TEXT)]
    public string $body = '',
  ) {
    $this->at = Time::now();
  }

}
