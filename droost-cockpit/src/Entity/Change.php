<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * That something changed: which project, and which kind of thing.
 *
 * Written once the change is kept, and read by the pages' stream (/live),
 * which tells an open page to fetch what it shows again. It says only that
 * something changed, never what: no words of the change are kept here. The
 * highest id is the cursor a page was rendered at. Rows older than an hour
 * are removed as new ones are written.
 */
#[ORM\Entity]
#[ORM\Table(name: 'changes')]
#[ORM\Index(name: 'changes_at', columns: ['at'])]
class Change {

  /**
   * The row's id: the cursor.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When it was noted.
   */
  #[ORM\Column]
  public \DateTimeImmutable $at;

  public function __construct(
    /**
     * The project it is in, or none for a seat of every project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Project $project,
    /**
     * The kind of thing that changed.
     *
     * Tickets, runs, questions, agents, sessions, or one session's journal
     * as journal:<its id>.
     */
    #[ORM\Column(length: 64)]
    public string $topic,
  ) {
    $this->at = Time::now();
  }

}
