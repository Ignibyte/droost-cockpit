<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * One thing that happened to a person who signs in. Never rewritten.
 *
 * It holds who did it and to whom, and never a password or its hash.
 */
#[ORM\Entity]
#[ORM\Table(name: 'person_log')]
#[ORM\Index(name: 'person_log_at', columns: ['at'])]
class PersonLog {

  /**
   * The person's own password, changed by them on their account page.
   */
  public const CHANGED = 'changed';

  /**
   * A password the cockpit made, at an admin's word on the People page.
   */
  public const RESET = 'reset';

  /**
   * A password set at the command line on the cockpit's host.
   */
  public const SET = 'set';

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The person who did it, when a person signed in did.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?User $user = NULL;

  /**
   * The person it happened to, while the cockpit has them.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'SET NULL')]
  public ?User $about = NULL;

  /**
   * When.
   */
  #[ORM\Column]
  public \DateTimeImmutable $at;

  public function __construct(
    /**
     * Who did it, by name: a person, or the operator at the command line.
     */
    #[ORM\Column(length: 190)]
    public string $actor,
    /**
     * What happened: one of changed, reset, set.
     */
    #[ORM\Column(length: 16)]
    public string $kind,
    /**
     * The name the person it happened to signs in with, kept as text.
     */
    #[ORM\Column(length: 100)]
    public string $aboutName,
    /**
     * Its words, when it has any.
     */
    #[ORM\Column(type: Types::TEXT)]
    public string $body = '',
  ) {
    $this->at = Time::now();
  }

}
