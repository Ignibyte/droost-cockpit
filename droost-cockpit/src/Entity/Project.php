<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;
use Droost\Cockpit\Support\Time;

/**
 * A project the cockpit runs tickets for.
 */
#[ORM\Entity]
#[ORM\Table(name: 'projects')]
class Project {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * What its ticket ids start with.
   */
  #[ORM\Column(length: 32)]
  public string $ticketPrefix = 'TICKET';

  /**
   * The number its next ticket gets.
   */
  #[ORM\Column]
  public int $nextNumber = 1;

  /**
   * What it is.
   */
  #[ORM\Column(type: Types::TEXT)]
  public string $description = '';

  /**
   * Where its code is: a path or a URL.
   */
  #[ORM\Column(length: 255)]
  public string $repo = '';

  /**
   * Short structured facts: versions, conventions.
   *
   * @var array<string, mixed>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $facts = [];

  /**
   * When it was added.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When it last changed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $updatedAt;

  public function __construct(
    /**
     * Its short name: lower case letters, digits and dashes.
     */
    #[ORM\Column(length: 64, unique: TRUE)]
    public string $slug,
    /**
     * Its name as a person reads it.
     */
    #[ORM\Column(length: 190)]
    public string $name,
  ) {
    $this->createdAt = Time::now();
    $this->updatedAt = $this->createdAt;
  }

}
