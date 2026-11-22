<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Db\Database;
use Droost\Cockpit\Support\Json;

/**
 * The projects the cockpit runs tickets for.
 */
final class Projects {

  public function __construct(private readonly Database $db) {}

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
    if ($this->db->value('SELECT id FROM projects WHERE slug = ?', [$slug]) !== NULL) {
      throw CockpitError::conflict(sprintf('there is already a project %s.', $slug));
    }
    $now = Database::now();
    $this->db->insert('projects', [
      'slug' => $slug,
      'name' => trim($name) !== '' ? trim($name) : $slug,
      'description' => trim($description),
      'repo' => trim($repo),
      'ticket_prefix' => $prefix,
      'next_number' => 1,
      'facts' => '{}',
      'created_at' => $now,
      'updated_at' => $now,
    ]);
    return $this->get($slug);
  }

  /**
   * A project by its slug.
   *
   * @return array<string, mixed>
   *   The project, with its ticket counts.
   */
  public function get(string $slug): array {
    $row = $this->db->one('SELECT * FROM projects WHERE slug = ?', [strtolower(trim($slug))]);
    if ($row === NULL) {
      throw CockpitError::notFound(sprintf('no project %s.', $slug));
    }
    return $this->shape($row);
  }

  /**
   * A project's id by its slug.
   */
  public function id(string $slug): int {
    $id = $this->db->value('SELECT id FROM projects WHERE slug = ?', [strtolower(trim($slug))]);
    if ($id === NULL) {
      throw CockpitError::notFound(sprintf('no project %s.', $slug));
    }
    return (int) $id;
  }

  /**
   * A project's slug by its id.
   */
  public function slug(int $id): string {
    $slug = $this->db->value('SELECT slug FROM projects WHERE id = ?', [$id]);
    if ($slug === NULL) {
      throw CockpitError::notFound('no such project.');
    }
    return (string) $slug;
  }

  /**
   * Every project.
   *
   * @return list<array<string, mixed>>
   *   The projects, with their ticket counts.
   */
  public function list(): array {
    return array_map($this->shape(...), $this->db->all('SELECT * FROM projects ORDER BY slug'));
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
    $row = $this->db->one('SELECT * FROM projects WHERE slug = ?', [strtolower(trim($slug))]);
    if ($row === NULL) {
      throw CockpitError::notFound(sprintf('no project %s.', $slug));
    }
    $set = [];
    foreach (['name', 'description', 'repo'] as $key) {
      if (is_string($changes[$key] ?? NULL)) {
        $set[$key] = trim($changes[$key]);
      }
    }
    if (is_array($changes['facts'] ?? NULL)) {
      $facts = Json::object((string) $row['facts']);
      foreach ($changes['facts'] as $key => $value) {
        if ($value === NULL) {
          unset($facts[(string) $key]);
        }
        else {
          $facts[(string) $key] = $value;
        }
      }
      ksort($facts);
      $set['facts'] = Json::encode($facts === [] ? new \stdClass() : $facts);
    }
    if ($set !== []) {
      $set['updated_at'] = Database::now();
      $assign = implode(', ', array_map(static fn (string $c): string => $c . ' = :' . $c, array_keys($set)));
      $this->db->run('UPDATE projects SET ' . $assign . ' WHERE id = :id', $set + ['id' => (int) $row['id']]);
    }
    return $this->get($slug);
  }

  /**
   * A project as the cockpit answers it.
   *
   * @param array<string, scalar|null> $row
   *   Its row.
   *
   * @return array<string, mixed>
   *   The project.
   */
  private function shape(array $row): array {
    $counts = array_fill_keys(Tickets::STATES, 0);
    foreach ($this->db->all('SELECT status, COUNT(*) AS n FROM tickets WHERE project_id = ? GROUP BY status', [(int) $row['id']]) as $count) {
      $counts[(string) $count['status']] = (int) $count['n'];
    }
    $facts = Json::object((string) $row['facts']);
    return [
      'slug' => (string) $row['slug'],
      'name' => (string) $row['name'],
      'description' => (string) $row['description'],
      'repo' => (string) $row['repo'],
      'ticket_prefix' => (string) $row['ticket_prefix'],
      'facts' => $facts === [] ? new \stdClass() : $facts,
      'tickets' => $counts,
      'updated_at' => (string) $row['updated_at'],
    ];
  }

}
