<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Doctrine\JsonTextType;
use Droost\Cockpit\Support\Time;

/**
 * Something a person must do or decide, or a reminder with a time.
 *
 * A seat writes it down for the people, for one project or, with no
 * project, for all of them. A person crosses it off: until then it is open.
 */
#[ORM\Entity]
#[ORM\Table(name: 'todos')]
#[ORM\Index(name: 'todos_done', columns: ['done_at'])]
class Todo {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When it was written.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When its words, its time due or its tags were last changed.
   */
  #[ORM\Column]
  public \DateTimeImmutable $updatedAt;

  /**
   * When it was crossed off; none while it is open.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $doneAt = NULL;

  /**
   * Who crossed it off, by name; none while it is open.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $doneBy = NULL;

  /**
   * When a person removed it: from then on it is on no page and in no answer.
   *
   * The row is kept.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $removedAt = NULL;

  /**
   * Who removed it, by name.
   */
  #[ORM\Column(length: 190, nullable: TRUE)]
  public ?string $removedBy = NULL;

  /**
   * Constructs a to-do.
   *
   * @param \Droost\Cockpit\Entity\Project|null $project
   *   The project it is about, or none for every project.
   * @param string $title
   *   One line.
   * @param string $description
   *   More about it, Markdown; may be empty.
   * @param \DateTimeImmutable|null $dueAt
   *   When it is due, UTC; none for no time.
   * @param list<string> $tags
   *   Its tags.
   * @param string $author
   *   Who wrote it, by name.
   * @param bool $byPerson
   *   Whether a person wrote it, and not a seat.
   */
  public function __construct(
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Project $project,
    #[ORM\Column(length: 200)]
    public string $title,
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $description,
    #[ORM\Column(nullable: TRUE)]
    public ?\DateTimeImmutable $dueAt,
    #[ORM\Column(type: JsonTextType::NAME)]
    public array $tags,
    #[ORM\Column(length: 190)]
    public string $author,
    #[ORM\Column]
    public bool $byPerson,
  ) {
    $this->createdAt = Time::now();
    $this->updatedAt = $this->createdAt;
  }

}
