<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * One thing a person removed.
 *
 * A ticket, a spec, a scratchpad, a piece of research, a page, a to-do, a
 * seat or a project.
 *
 * Never rewritten. It keeps the thing's name and its project's slug as
 * text, so a line still reads when another thing has taken the name.
 */
#[ORM\Entity]
#[ORM\Table(name: 'removals')]
#[ORM\Index(name: 'removals_at', columns: ['at'])]
class Removal {

  public const TICKET = 'ticket';
  public const SPEC = 'spec';
  public const SEAT = 'seat';
  public const PROJECT = 'project';
  public const SCRATCHPAD = 'scratchpad';
  public const TODO = 'todo';
  public const RESEARCH = 'research';
  public const PAGE = 'page';
  public const KINDS = [
    self::TICKET,
    self::SPEC,
    self::SEAT,
    self::PROJECT,
    self::SCRATCHPAD,
    self::TODO,
    self::RESEARCH,
    self::PAGE,
  ];

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The project it was in, or the project itself; none for a seat of none.
   *
   * Who reads the line is decided by this; the line's words name the
   * project from projectSlug, never from here.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?Project $project = NULL;

  /**
   * The person who removed it, when a person signed in did.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?User $user = NULL;

  /**
   * When.
   */
  #[ORM\Column]
  public \DateTimeImmutable $at;

  public function __construct(
    /**
     * What kind of thing: one of KINDS.
     */
    #[ORM\Column(length: 16)]
    public string $kind,
    /**
     * Which one: a ticket's id, a short name, a slug, a number.
     */
    #[ORM\Column(length: 190)]
    public string $name,
    /**
     * Its title: a ticket's or a spec's, a project's name; a seat has none.
     */
    #[ORM\Column(length: 255)]
    public string $title,
    /**
     * The slug of the project it was in, or '' for a seat of none.
     */
    #[ORM\Column(length: 64)]
    public string $projectSlug,
    /**
     * Who removed it, by name: a person, or the operator at the command line.
     */
    #[ORM\Column(length: 190)]
    public string $actor,
    /**
     * Why, in the words they typed.
     */
    #[ORM\Column(type: Types::TEXT)]
    public string $reason = '',
    /**
     * What went with it: "with 2 revisions", "let go of TICKET-3".
     */
    #[ORM\Column(length: 255)]
    public string $note = '',
  ) {
    $this->at = Time::now();
  }

}
