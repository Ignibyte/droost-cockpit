<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * An answer on record: what a person said to a question, to be given again.
 *
 * When an agent's session asks the same question in the same project, the
 * cockpit answers it with this and says so. A question near to it is
 * offered it, and a person gives it or not. A person recorded it, a person
 * retires it, and a person who finds it wrong overrules it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'recorded_answers')]
#[ORM\Index(name: 'recorded_answers_key', columns: ['project_id', 'question_key'])]
class RecordedAnswer {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The answer.
   */
  #[ORM\Column(type: Types::TEXT)]
  public string $answer = '';

  /**
   * Who recorded it.
   */
  #[ORM\Column(length: 190)]
  public string $recordedBy = '';

  /**
   * Whether a person signed in recorded it, and not a person's desktop app.
   */
  #[ORM\Column]
  public bool $byPerson = FALSE;

  /**
   * When it was recorded, or last changed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $recordedAt;

  /**
   * How often the cockpit answered with it.
   */
  #[ORM\Column]
  public int $uses = 0;

  /**
   * How often a person said it was wrong.
   */
  #[ORM\Column]
  public int $overruled = 0;

  /**
   * How often a person was offered it for a near question, and gave it.
   */
  #[ORM\Column]
  public int $offerTaken = 0;

  /**
   * How often a person was offered it, and gave another answer.
   */
  #[ORM\Column]
  public int $offerTurnedDown = 0;

  /**
   * How often a person gave it when offered, and later said it was wrong.
   */
  #[ORM\Column]
  public int $offerTakenWrong = 0;

  /**
   * When the cockpit last answered with it.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $lastUsedAt = NULL;

  /**
   * When it was retired: it is kept, and no longer given.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $retiredAt = NULL;

  /**
   * Who retired it.
   */
  #[ORM\Column(length: 190)]
  public string $retiredBy = '';

  public function __construct(
    /**
     * The project it holds for.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * The question's words with their case and spacing evened out, hashed.
     */
    #[ORM\Column(length: 64)]
    public string $questionKey,
    /**
     * The question as it was asked.
     */
    #[ORM\Column(type: Types::TEXT)]
    public string $question,
  ) {
    $this->recordedAt = Time::now();
  }

}
