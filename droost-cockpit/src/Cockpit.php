<?php

declare(strict_types=1);

namespace Droost\Cockpit;

use Droost\Cockpit\Domain\Answers;
use Droost\Cockpit\Domain\Knowledge;
use Droost\Cockpit\Domain\Lookout;
use Droost\Cockpit\Domain\Members;
use Droost\Cockpit\Domain\People;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Domain\Removals;
use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Domain\Specs;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Domain\Unit;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Support\Json;

/**
 * The cockpit's parts, in one place.
 *
 * Each part is a service of its own and can be asked for by its class. This
 * one is for code that uses several: the MCP tools, the API, the commands.
 */
final class Cockpit {

  public const VERSION = '0.4.0';

  public function __construct(
    public readonly Unit $unit,
    public readonly Seats $seats,
    public readonly Projects $projects,
    public readonly Tickets $tickets,
    public readonly Runs $runs,
    public readonly Knowledge $knowledge,
    public readonly Specs $specs,
    public readonly Sessions $sessions,
    public readonly Queue $queue,
    public readonly Answers $answers,
    public readonly Lookout $lookout,
    public readonly People $people,
    public readonly Members $members,
    public readonly Removals $removals,
  ) {}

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
    if ($seat->project !== NULL) {
      return $seat->project->id;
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
      'cockpit' => 'Droost Cockpit ' . self::VERSION,
      'you' => ['seat' => $seat->name, 'role' => $seat->role],
      'projects' => $projects,
      'seats' => $this->seats->list($seat->projectId()),
    ];
  }

}
