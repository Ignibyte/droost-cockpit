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
#[ORM\UniqueConstraint(name: 'projects_slug', columns: ['slug', 'live'])]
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
   * Whether its queue is held: no agent is given a ticket to start.
   */
  #[ORM\Column]
  public bool $queueHeld = FALSE;

  /**
   * How many tickets agents may work at once; 0 for one each seat, no more.
   */
  #[ORM\Column]
  public int $atOnce = 0;

  /**
   * What a day's sessions may cost in US dollars, or NULL for no limit.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?float $dayBudgetUsd = NULL;

  /**
   * Who last held or released the queue, or changed its limits.
   */
  #[ORM\Column(length: 190)]
  public string $queueChangedBy = '';

  /**
   * When they did.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $queueChangedAt = NULL;

  /**
   * What an agent is first told when the queue gives it a ticket.
   *
   * NULL for the cockpit's own words (Queue::FIRST_PROMPT), so a project is
   * never without any.
   */
  #[ORM\Column(type: 'text', nullable: TRUE)]
  public ?string $firstPrompt = NULL;

  /**
   * Who last set those words.
   */
  #[ORM\Column(length: 190)]
  public string $firstPromptBy = '';

  /**
   * When they did.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $firstPromptAt = NULL;

  /**
   * The Jira account its tickets are read with, by its name; '' for none.
   *
   * The name of three lines of the cockpit's environment, and never the
   * site, the user or the token themselves.
   */
  #[ORM\Column(length: 32)]
  public string $jiraAccount = '';

  /**
   * The key of the Jira project its tickets are read from; '' for none.
   */
  #[ORM\Column(length: 32)]
  public string $jiraProject = '';

  /**
   * Who last set those two, by name.
   */
  #[ORM\Column(length: 190)]
  public string $jiraSetBy = '';

  /**
   * When Jira was last read for it and answered.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $jiraReadAt = NULL;

  /**
   * When a read of Jira last failed, while none has succeeded since.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $jiraFailedAt = NULL;

  /**
   * Why that read failed, in the cockpit's own words; '' for none.
   */
  #[ORM\Column(length: 255)]
  public string $jiraError = '';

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

  /**
   * When an admin removed it: from then on nothing of it is on any page.
   *
   * The row is kept, with everything in it.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $removedAt = NULL;

  /**
   * Who removed it, by name.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $removedBy = NULL;

  /**
   * TRUE while it is not removed, and NULL once it is.
   *
   * Its slug is unique among the projects that are not removed: the unique
   * index holds this beside the slug, and does not compare NULLs, so a
   * removed project keeps its slug and frees it.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?bool $live = TRUE;

  public function __construct(
    /**
     * Its short name: lower case letters, digits and dashes.
     */
    #[ORM\Column(length: 64)]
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

  /**
   * Whether its tickets are read from Jira.
   */
  public function readsJira(): bool {
    return $this->jiraAccount !== '' && $this->jiraProject !== '';
  }

}
