<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\DBAL\LockMode;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\AgentSession;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Support\Time;

/**
 * The projects the cockpit runs tickets for.
 *
 * An admin may remove a project. It is then hidden with everything in it,
 * and kept: no read here finds it, so no page, tool or list that reaches a
 * project through these does, and its slug is free for a new project.
 */
final class Projects {

  public function __construct(
    private readonly Unit $unit,
    private readonly Removals $removals,
  ) {}

  /**
   * Adds a project.
   *
   * @param string $slug
   *   Its short name: lower case letters, digits and dashes.
   * @param string $name
   *   Its name as a person reads it.
   * @param string $description
   *   What it is.
   * @param string $repo
   *   Where its code is: a path or a URL.
   * @param string $prefix
   *   What its ticket ids start with.
   * @param \Droost\Cockpit\Domain\ActorInterface|null $by
   *   Who adds it, when it is not the operator: an admin on the page, or a
   *   manager's seat as a tool. A person's seat adds one only for an admin.
   *
   * @return array<string, mixed>
   *   The project.
   */
  public function create(string $slug, string $name = '', string $description = '', string $repo = '', string $prefix = 'TICKET', ?ActorInterface $by = NULL): array {
    if ($by instanceof Seat && $by->owner !== NULL && !$by->owner->isAdmin()) {
      throw CockpitError::forbidden(sprintf('an admin adds a project, and %s, whose app this seat is, is no admin.', $by->owner->username));
    }
    $slug = strtolower(trim($slug));
    if (preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $slug) !== 1) {
      throw CockpitError::invalid('a project\'s slug is lower case letters, digits and dashes, at most 64.');
    }
    if (preg_match('/^[A-Z][A-Z0-9]{0,31}$/', $prefix) !== 1) {
      throw CockpitError::invalid('a ticket prefix is capitals and digits, starting with a capital, e.g. TICKET.');
    }
    if ($this->find($slug) !== NULL) {
      throw CockpitError::conflict(sprintf('there is already a project %s.', $slug));
    }
    $project = new Project($slug, trim($name) !== '' ? mb_substr(trim($name), 0, 190) : $slug);
    $project->description = trim($description);
    $project->repo = mb_substr(trim($repo), 0, 255);
    $project->ticketPrefix = $prefix;
    $this->unit->atomic(fn () => $this->unit->em->persist($project));
    return $this->shape($project);
  }

  /**
   * A project by its slug.
   *
   * @return array<string, mixed>
   *   The project, with its ticket counts.
   */
  public function get(string $slug): array {
    return $this->shape($this->bySlug($slug));
  }

  /**
   * A project's id by its slug.
   */
  public function id(string $slug): int {
    return $this->bySlug($slug)->id;
  }

  /**
   * A project's slug by its id.
   */
  public function slug(int $id): string {
    return $this->entity($id)->slug;
  }

  /**
   * Every project.
   *
   * @return list<array<string, mixed>>
   *   The projects, with their ticket counts.
   */
  public function list(): array {
    return array_map($this->shape(...), $this->all());
  }

  /**
   * Changes what a project says about itself.
   *
   * @param string $slug
   *   The project.
   * @param array<string, mixed> $changes
   *   Any of name, description, repo; and facts, an object whose keys are
   *   merged into the project's facts (a null value removes a key).
   *
   * @return array<string, mixed>
   *   The project as it now stands.
   */
  public function update(string $slug, array $changes): array {
    $project = $this->bySlug($slug);
    $changed = FALSE;
    if (is_string($changes['name'] ?? NULL)) {
      $project->name = mb_substr(trim($changes['name']), 0, 190);
      $changed = TRUE;
    }
    if (is_string($changes['description'] ?? NULL)) {
      $project->description = trim($changes['description']);
      $changed = TRUE;
    }
    if (is_string($changes['repo'] ?? NULL)) {
      $project->repo = mb_substr(trim($changes['repo']), 0, 255);
      $changed = TRUE;
    }
    if (is_array($changes['facts'] ?? NULL)) {
      $facts = $project->facts;
      foreach ($changes['facts'] as $key => $value) {
        if ($value === NULL) {
          unset($facts[(string) $key]);
        }
        else {
          $facts[(string) $key] = $value;
        }
      }
      ksort($facts);
      $project->facts = $facts;
      $changed = TRUE;
    }
    if ($changed) {
      $project->updatedAt = Time::now();
      $this->unit->atomic(static fn () => NULL);
    }
    return $this->shape($project);
  }

  /**
   * Removes a project, on an admin's word: it is hidden with all it holds.
   *
   * Refused while a ticket of it is in progress or an agent's session in it
   * is open: that is work under way. Its seats are ended, its rows are all
   * kept, and its slug is free for a new project.
   *
   * @param string $slug
   *   The project.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who removes it: an admin.
   * @param string $reason
   *   Why, for the removals log.
   */
  public function remove(string $slug, ActorInterface $by, string $reason = ''): Removal {
    Removals::byAdmin($by, 'a project');
    $id = $this->bySlug($slug)->id;
    return $this->unit->atomic(function () use ($id, $by, $reason): Removal {
      // Locked as the queue locks it before it hands a ticket over, so no
      // agent is given work while the project goes.
      $project = $this->unit->em->find(Project::class, $id, LockMode::PESSIMISTIC_WRITE);
      if ($project === NULL || $project->removedAt !== NULL) {
        throw CockpitError::notFound('no such project.');
      }
      $working = $this->unit->em->createQuery('SELECT t.key FROM ' . Ticket::class . " t WHERE t.project = :project AND t.status = 'in_progress' AND t.removedAt IS NULL ORDER BY t.number")
        ->setParameter('project', $project)
        ->getSingleColumnResult();
      $working = array_map(static fn (mixed $one): string => is_scalar($one) ? (string) $one : '', $working);
      $open = $this->unit->em->createQuery('SELECT s.id FROM ' . AgentSession::class . ' s WHERE s.project = :project AND s.status IN (:open) ORDER BY s.id')
        ->setParameter('project', $project)
        ->setParameter('open', AgentSession::OPEN)
        ->getSingleColumnResult();
      $open = array_map(static fn (mixed $one): string => is_scalar($one) ? (string) $one : '', $open);
      if ($working !== [] || $open !== []) {
        $under = [];
        if ($working !== []) {
          $under[] = sprintf('%s %s in progress', implode(', ', $working), count($working) === 1 ? 'is' : 'are');
        }
        if ($open !== []) {
          $under[] = sprintf(count($open) === 1 ? 'session %s is open' : 'sessions %s are open', implode(', ', $open));
        }
        throw CockpitError::conflict(sprintf('%s has work under way: %s. Move its tickets on or back to the queue, and stop its sessions, first.', $project->name, implode(', and ', $under)));
      }
      $now = Time::now();
      $ended = [];
      $seats = $this->unit->em->getRepository(Seat::class)->findBy(['project' => $project, 'live' => TRUE], ['name' => 'ASC']);
      foreach ($seats as $seat) {
        $seat->revokedAt = $now;
        $seat->revokedBy = mb_substr($by->actorName(), 0, 190);
        $seat->live = NULL;
        $ended[] = $seat->name;
      }
      $project->removedAt = $now;
      $project->removedBy = mb_substr($by->actorName(), 0, 190);
      $project->live = NULL;
      return $this->removals->record(Removal::PROJECT, $project->slug, $project->name, $project, $by, $reason, $ended === [] ? '' : 'ended ' . implode(', ', $ended));
    });
  }

  /**
   * A project by its id; a removed project is not found.
   */
  public function entity(int $id): Project {
    $project = $this->unit->em->find(Project::class, $id);
    if ($project === NULL || $project->removedAt !== NULL) {
      throw CockpitError::notFound('no such project.');
    }
    return $project;
  }

  /**
   * A project by its slug, or the cockpit's "no project".
   */
  public function bySlug(string $slug): Project {
    $project = $this->find($slug);
    if ($project === NULL) {
      throw CockpitError::notFound(sprintf('no project %s.', $slug));
    }
    return $project;
  }

  /**
   * A project by its slug, or NULL; a removed project is not found.
   */
  public function find(string $slug): ?Project {
    return $this->unit->em->getRepository(Project::class)->findOneBy([
      'slug' => strtolower(trim($slug)),
      'removedAt' => NULL,
    ]);
  }

  /**
   * Every project that is not removed, by slug.
   *
   * @return list<\Droost\Cockpit\Entity\Project>
   *   The projects.
   */
  public function all(): array {
    return $this->unit->em->getRepository(Project::class)->findBy(['removedAt' => NULL], ['slug' => 'ASC']);
  }

  /**
   * How many tickets a project has in each state.
   *
   * @return array<string, int>
   *   State => count, every state present.
   */
  public function counts(Project $project): array {
    $counts = array_fill_keys(Tickets::STATES, 0);
    $rows = $this->unit->em->createQuery('SELECT t.status AS status, COUNT(t.id) AS n FROM ' . Ticket::class . ' t WHERE t.project = :project AND t.removedAt IS NULL GROUP BY t.status')
      ->setParameter('project', $project)
      ->getArrayResult();
    foreach ($rows as $row) {
      if (is_array($row) && is_string($row['status'] ?? NULL) && is_numeric($row['n'] ?? NULL)) {
        $counts[$row['status']] = (int) $row['n'];
      }
    }
    return $counts;
  }

  /**
   * A project as the cockpit answers it.
   *
   * @return array<string, mixed>
   *   The project.
   */
  public function shape(Project $project): array {
    return [
      'slug' => $project->slug,
      'name' => $project->name,
      'description' => $project->description,
      'repo' => $project->repo,
      'ticket_prefix' => $project->ticketPrefix,
      'facts' => $project->facts === [] ? new \stdClass() : $project->facts,
      'tickets' => $this->counts($project),
      'updated_at' => Time::text($project->updatedAt),
    ] + ($project->readsJira() ? [
      // Where its tickets are read from. The account is a name: the site,
      // the user and the token are the cockpit's environment's.
      'jira' => [
        'account' => $project->jiraAccount,
        'project' => $project->jiraProject,
        'read_at' => Time::text($project->jiraReadAt),
        'failed_at' => Time::text($project->jiraFailedAt),
        'error' => $project->jiraError,
      ],
    ] : []);
  }

}
