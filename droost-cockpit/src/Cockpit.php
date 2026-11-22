<?php

declare(strict_types=1);

namespace Droost\Cockpit;

use Droost\Cockpit\Db\Database;
use Droost\Cockpit\Db\Migrator;
use Droost\Cockpit\Domain\Knowledge;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Domain\Seat;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Support\Json;

/**
 * The cockpit's parts, made once each over one database.
 */
final class Cockpit {

  /**
   * The seats and their tokens.
   */
  public readonly Seats $seats;

  /**
   * The projects.
   */
  public readonly Projects $projects;

  /**
   * The tickets of every project.
   */
  public readonly Tickets $tickets;

  /**
   * The runs, read from the events the projects send.
   */
  public readonly Runs $runs;

  /**
   * The knowledge entries and the documents the projects send.
   */
  public readonly Knowledge $knowledge;

  public function __construct(
    public readonly Database $db,
    public readonly Config $config,
  ) {
    $this->seats = new Seats($db);
    $this->projects = new Projects($db);
    $this->tickets = new Tickets($db);
    $this->runs = new Runs($db, $this->tickets);
    $this->knowledge = new Knowledge($db);
  }

  /**
   * The cockpit the environment describes.
   */
  public static function boot(?Config $config = NULL): self {
    $config ??= Config::fromEnvironment();
    return new self(Database::connect($config->dsn, $config->user, $config->password), $config);
  }

  /**
   * The schema's migrator.
   */
  public function migrator(): Migrator {
    return new Migrator($this->db, $this->config->root . '/migrations');
  }

  /**
   * The project a seat means: the one it names, or the one it is bound to.
   *
   * A manager bound to no project names one, unless the cockpit has only
   * one.
   *
   * @return int
   *   The project's id.
   */
  public function projectFor(Seat $seat, ?string $slug): int {
    if ($slug !== NULL && trim($slug) !== '') {
      $id = $this->projects->id($slug);
      if (!$seat->mayUse($id)) {
        throw CockpitError::forbidden(sprintf('the seat %s is not in the project %s.', $seat->name, $slug));
      }
      return $id;
    }
    if ($seat->projectId !== NULL) {
      return $seat->projectId;
    }
    $projects = $this->projects->list();
    if (count($projects) === 1) {
      return $this->projects->id(Json::string($projects[0], 'slug'));
    }
    if ($projects === []) {
      throw CockpitError::notFound('the cockpit has no project yet: add one (project_create, or `cockpit project:add <slug>`).');
    }
    throw CockpitError::invalid(sprintf('name the project: %s.', implode(', ', array_map(static fn (array $p): string => Json::string($p, 'slug'), $projects))));
  }

  /**
   * The cockpit at a glance, as far as a seat may see.
   *
   * @return array<string, mixed>
   *   Each project with its ticket counts, its active runs and its open
   *   questions, and the seats.
   */
  public function overview(Seat $seat): array {
    $projects = [];
    foreach ($this->projects->list() as $project) {
      $id = $this->projects->id(Json::string($project, 'slug'));
      if (!$seat->mayUse($id)) {
        continue;
      }
      $active = [];
      foreach ($this->runs->list($id, 'active') as $run) {
        $active[] = array_intersect_key($run, array_flip([
          'run_id',
          'kind',
          'ticket',
          'seat',
          'status',
          'phase',
          'attempts',
          'failing',
          'last_event_at',
        ]));
      }
      $questions = [];
      foreach ($this->runs->questions($id) as $question) {
        $questions[] = array_intersect_key($question, array_flip([
          'id',
          'ticket',
          'kind',
          'question',
          'options',
          'recommended',
          'asked_at',
        ]));
      }
      $projects[] = [
        'slug' => $project['slug'],
        'name' => $project['name'],
        'tickets' => $project['tickets'],
        'active_runs' => $active,
        'open_questions' => $questions,
      ];
    }
    return [
      'cockpit' => 'Droost Cockpit ' . Config::VERSION,
      'you' => ['seat' => $seat->name, 'role' => $seat->role],
      'projects' => $projects,
      'seats' => $this->seats->list($seat->projectId),
    ];
  }

}
