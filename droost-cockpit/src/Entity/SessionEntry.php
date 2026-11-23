<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * One line of a session's record: the journal, and the raw events under it.
 *
 * A journal entry is plain speech for a person, written by the supervisor's
 * narrator. An event is one short line of what the agent did. Never a tool
 * call's input beyond the line that names it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'session_entries')]
#[ORM\Index(name: 'session_entries_session', columns: ['session_id', 'stream', 'id'])]
class SessionEntry {

  public const JOURNAL = 'journal';
  public const EVENT = 'event';

  /**
   * The kinds of a journal entry.
   */
  public const JOURNAL_KINDS = ['progress', 'problem', 'workaround', 'decision', 'needs-you', 'done'];

  /**
   * The kinds of an event.
   */
  public const EVENT_KINDS = [
    'text',
    'tool',
    'tool_error',
    'result',
    'guard',
    'message_in',
    'mode',
    'model',
    'error',
    'person',
    'cockpit',
  ];

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When the cockpit got it.
   */
  #[ORM\Column]
  public \DateTimeImmutable $receivedAt;

  public function __construct(
    /**
     * The session.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public AgentSession $session,
    /**
     * Either journal or event.
     */
    #[ORM\Column(length: 8)]
    public string $stream,
    /**
     * Its kind, one of the stream's.
     */
    #[ORM\Column(length: 16)]
    public string $kind,
    /**
     * Its words.
     */
    #[ORM\Column(type: Types::TEXT)]
    public string $body,
    /**
     * When it happened, as the supervisor wrote it.
     */
    #[ORM\Column(length: 40)]
    public string $at,
  ) {
    $this->receivedAt = Time::now();
  }

}
