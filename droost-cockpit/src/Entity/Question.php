<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;

/**
 * What an agent asked its human, and the answer.
 *
 * The answer goes back to the project through GET /answers, and
 * deliveredAt says it arrived.
 */
#[ORM\Entity]
#[ORM\Table(name: 'questions')]
#[ORM\UniqueConstraint(name: 'questions_ref', columns: ['project_id', 'run_id', 'question_ref'])]
#[ORM\Index(name: 'questions_status', columns: ['project_id', 'status'])]
class Question {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * What it offers.
   *
   * @var list<string>
   */
  #[ORM\Column(type: JsonTextType::NAME)]
  public array $options = [];

  /**
   * The index of the option the agent recommends.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?int $recommended = NULL;

  /**
   * One of open, answered, withdrawn.
   */
  #[ORM\Column(length: 16)]
  public string $status = 'open';

  /**
   * The answer.
   */
  #[ORM\Column(type: Types::TEXT, nullable: TRUE)]
  public ?string $answer = NULL;

  /**
   * Who answered, by name.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $answeredBy = NULL;

  /**
   * Where it was answered: cockpit, or project (its own terminal).
   */
  #[ORM\Column(length: 16, nullable: TRUE)]
  public ?string $answeredVia = NULL;

  /**
   * Whether a person signed in gave the answer, and not a program.
   */
  #[ORM\Column]
  public bool $answeredByPerson = FALSE;

  /**
   * When it was answered.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $answeredAt = NULL;

  /**
   * When the project took the answer.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $deliveredAt = NULL;

  public function __construct(
    /**
     * Its project.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Project $project,
    /**
     * The run or intake that asks.
     */
    #[ORM\Column(length: 100)]
    public string $runId,
    /**
     * Either run or intake.
     */
    #[ORM\Column(length: 16)]
    public string $kind,
    /**
     * The question's id in its run.
     */
    #[ORM\Column(name: 'question_ref', length: 190)]
    public string $ref,
    /**
     * Its words.
     */
    #[ORM\Column(type: Types::TEXT)]
    public string $question,
    /**
     * When it was asked, as the project wrote it.
     */
    #[ORM\Column(length: 40)]
    public string $askedAt,
  ) {}

}
