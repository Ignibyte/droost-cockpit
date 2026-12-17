<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * One thing that happened to a person who signs in. Never rewritten.
 *
 * A password changed, reset or set; the person let into a project or
 * taken out of one; an app they let in, or a connection they ended; or a
 * one-time sign-in link made for them, or used. It holds who did it and to
 * whom, and never a password, a token, a code or a hash of one.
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
   * A person let into a project, by an admin or the operator.
   */
  public const LET_IN = 'let_in';

  /**
   * A person taken out of a project.
   */
  public const TAKEN_OUT = 'taken_out';

  /**
   * A person let an app in: it signs in to a seat of theirs.
   */
  public const CONNECTED = 'connected';

  /**
   * A person ended one of their connections.
   */
  public const DISCONNECTED = 'disconnected';

  /**
   * A one-time sign-in link made for a person, at the command line.
   */
  public const LINK_MADE = 'link_made';

  /**
   * A person signed in with a one-time sign-in link.
   */
  public const LINK_USED = 'link_used';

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
   * The project they were let into or taken out of; none for a password.
   *
   * An entry with a project is shown only to those who may use it: its line
   * names the project, read from here and never kept in the entry's words.
   */
  #[ORM\ManyToOne]
  #[ORM\JoinColumn(onDelete: 'CASCADE')]
  public ?Project $project = NULL;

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
     * What happened: one of this class's kinds, such as changed or link_made.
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
