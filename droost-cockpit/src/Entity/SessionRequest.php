<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;
use Droost\Cockpit\Support\Time;

/**
 * Something a session waits on a person for.
 *
 * A question the agent asked its human, or a step that needs approval. The
 * answer goes back into the agent's session as the human's, which is why
 * the cockpit keeps who gave it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'session_requests')]
#[ORM\Index(name: 'session_requests_open', columns: ['status', 'id'])]
class SessionRequest {

  public const QUESTION = 'question';
  public const APPROVAL = 'approval';

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * One of open, answered, withdrawn.
   */
  #[ORM\Column(length: 16)]
  public string $status = 'open';

  /**
   * A question's questions, as the agent asked them.
   *
   * Each: question, header, options (label, description), multiSelect.
   *
   * @var list<array<string, mixed>>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $questions = [];

  /**
   * An approval's step: the tool.
   */
  #[ORM\Column(length: 100)]
  public string $tool = '';

  /**
   * An approval's step, in a few words.
   */
  #[ORM\Column(length: 255)]
  public string $title = '';

  /**
   * Why the step needs a person.
   */
  #[ORM\Column(type: Types::TEXT)]
  public string $reason = '';

  /**
   * The step in one line: a command, a file's path.
   */
  #[ORM\Column(type: Types::TEXT)]
  public string $summary = '';

  /**
   * A question's answers, one for each of its questions, in their order.
   *
   * @var list<string>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $answers = [];

  /**
   * An approval's answer: allow or deny.
   */
  #[ORM\Column(length: 8)]
  public string $decision = '';

  /**
   * What the person said with a denial, or with an approval.
   */
  #[ORM\Column(type: Types::TEXT)]
  public string $message = '';

  /**
   * Who answered, by name.
   */
  #[ORM\Column(length: 190)]
  public string $answeredBy = '';

  /**
   * Whether a person signed in answered, and not a program in a seat.
   */
  #[ORM\Column]
  public bool $answeredByPerson = FALSE;

  /**
   * When it was raised.
   */
  #[ORM\Column]
  public \DateTimeImmutable $askedAt;

  /**
   * When it was answered.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $answeredAt = NULL;

  /**
   * When the supervisor took the answer.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $takenAt = NULL;

  /**
   * The answers on record it was answered from, by their ids.
   *
   * Empty when a person answered it.
   *
   * @var list<int>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $fromRecord = [];

  /**
   * The answers on record a person was offered and gave, by their ids.
   *
   * Keyed by the index of the question each was offered for. Such an answer
   * is the person's own, not the record's.
   *
   * @var array<int, int>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $offerTaken = [];

  /**
   * When a person said the answer from the record, or offered, was wrong.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $overruledAt = NULL;

  public function __construct(
    /**
     * The session that waits.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public AgentSession $session,
    /**
     * Either question or approval.
     */
    #[ORM\Column(length: 16)]
    public string $kind,
  ) {
    $this->askedAt = Time::now();
  }

}
