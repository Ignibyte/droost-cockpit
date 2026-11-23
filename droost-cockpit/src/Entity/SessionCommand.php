<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;
use Droost\Cockpit\Support\Time;

/**
 * Something a person asked of a session, waiting for its supervisor.
 *
 * A message, a pause, a resume, a stop, another permission mode or model.
 */
#[ORM\Entity]
#[ORM\Table(name: 'session_commands')]
class SessionCommand {

  public const TYPES = ['message', 'pause', 'resume', 'stop', 'mode', 'model'];

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When it was asked.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When the supervisor said it took it.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $takenAt = NULL;

  /**
   * Constructs the command.
   *
   * @param \Droost\Cockpit\Entity\AgentSession $session
   *   The session.
   * @param string $type
   *   One of TYPES.
   * @param array<string, string> $payload
   *   What goes with it: text, reason, mode or model.
   * @param string $askedBy
   *   Who asked, by name.
   */
  public function __construct(
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public AgentSession $session,
    #[ORM\Column(length: 16)]
    public string $type,
    #[ORM\Column(type: JsonTextType::NAME)]
    public array $payload,
    #[ORM\Column(length: 190)]
    public string $askedBy,
  ) {
    $this->createdAt = Time::now();
  }

}
