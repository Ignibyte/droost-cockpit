<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Support\Time;

/**
 * The projects the cockpit runs tickets for.
 */
final class Projects {

  public function __construct(private readonly Unit $unit) {}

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
   *
   * @return array<string, mixed>
   *   The project.
   */
  public function create(string $slug, string $name = '', string $description = '', string $repo = '', string $prefix = 'TICKET'): array {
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
   * A project by its id.
   */
  public function entity(int $id): Project {
    $project = $this->unit->em->find(Project::class, $id);
    if ($project === NULL) {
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
   * A project by its slug, or NULL.
   */
  public function find(string $slug): ?Project {
    return $this->unit->em->getRepository(Project::class)->findOneBy(['slug' => strtolower(trim($slug))]);
  }

  /**
   * Every project, by slug.
   *
   * @return list<\Droost\Cockpit\Entity\Project>
   *   The projects.
   */
  public function all(): array {
    return $this->unit->em->getRepository(Project::class)->findBy([], ['slug' => 'ASC']);
  }

  /**
   * How many tickets a project has in each state.
   *
   * @return array<string, int>
   *   State => count, every state present.
   */
  public function counts(Project $project): array {
    $counts = array_fill_keys(Tickets::STATES, 0);
    $rows = $this->unit->em->createQuery('SELECT t.status AS status, COUNT(t.id) AS n FROM ' . Ticket::class . ' t WHERE t.project = :project GROUP BY t.status')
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
    ];
  }

}
