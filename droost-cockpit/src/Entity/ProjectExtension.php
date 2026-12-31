<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * Whether an extension that is for projects is on for one project.
 *
 * An extension with no row for a project is off for it. A row that is
 * turned off stays, and says who turned it off and when. The extension is
 * kept by its name alone: a row whose extension the cockpit no longer has
 * is read by nothing.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_extensions')]
#[ORM\UniqueConstraint(name: 'project_extensions_one', columns: ['name', 'project_id'])]
class ProjectExtension {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * Whether the extension is on for the project.
   */
  #[ORM\Column(name: 'is_on')]
  public bool $on = FALSE;

  /**
   * When that was last changed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $changedAt;

  public function __construct(
    /**
     * The extension's name, as its ForProjectsInterface class gives it.
     */
    #[ORM\Column(length: 64)]
    public string $name,
    /**
     * The project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * Who last changed it, by name: an admin, or the operator.
     */
    #[ORM\Column(length: 190)]
    public string $changedBy,
  ) {
    $this->changedAt = Time::now();
  }

}
