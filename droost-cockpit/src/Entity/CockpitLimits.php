<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * The limits over all projects: one row for the whole cockpit.
 *
 * How many tickets agents may work at once over all projects, and what a
 * day's sessions over all projects may cost. An admin sets them on the
 * Projects page. The row is also what a request for work locks, so the cockpit
 * decides one request at a time over all projects.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cockpit_limits')]
class CockpitLimits {

  /**
   * The one row there is.
   */
  public const ID = 1;

  /**
   * The row's id: always 1.
   */
  #[ORM\Id]
  #[ORM\Column]
  public int $id = self::ID;

  /**
   * How many tickets may be worked at once over all projects; 0 for no limit.
   */
  #[ORM\Column]
  public int $atOnce = 0;

  /**
   * What a day's sessions over all projects may cost in US dollars.
   *
   * NULL for no limit.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?float $dayBudgetUsd = NULL;

  /**
   * Who last changed them.
   */
  #[ORM\Column(length: 190)]
  public string $changedBy = '';

  /**
   * When they did.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $changedAt = NULL;

}
