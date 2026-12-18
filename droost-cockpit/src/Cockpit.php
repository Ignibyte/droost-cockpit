<?php

declare(strict_types=1);

namespace Droost\Cockpit;

use Droost\Cockpit\Domain\Answers;
use Droost\Cockpit\Domain\Connectors;
use Droost\Cockpit\Domain\Jira;
use Droost\Cockpit\Domain\Knowledge;
use Droost\Cockpit\Domain\Lookout;
use Droost\Cockpit\Domain\Members;
use Droost\Cockpit\Domain\Pages;
use Droost\Cockpit\Domain\People;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Domain\Removals;
use Droost\Cockpit\Domain\Research;
use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Domain\Scratchpads;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Domain\Specs;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Domain\Todos;
use Droost\Cockpit\Domain\Unit;
use Droost\Cockpit\Entity\Project;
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
    public readonly Connectors $connectors,
    public readonly Scratchpads $scratchpads,
    public readonly Todos $todos,
    public readonly Research $research,
    public readonly Pages $pages,
    public readonly Jira $jira,
  ) {}

  /**
   * The project a seat means: the one it names, or the one it is bound to.
   *
   * A manager bound to no project names one, unless it may use only one.
   * A person's seat is told of a project its person is not in as of one the
   * cockpit does not have, as a page tells the person.
   *
   * @return int
   *   The project's id.
   */
  public function projectFor(Seat $seat, ?string $slug): int {
    if ($slug !== NULL && trim($slug) !== '') {
      $id = $this->projects->id($slug);
      if (!$seat->mayUse($id)) {
        throw $seat->owner !== NULL
          ? CockpitError::notFound(sprintf('no project %s.', $slug))
          : CockpitError::forbidden(sprintf('the seat %s is not in the project %s.', $seat->name, $slug));
      }
      return $id;
    }
    if ($seat->project !== NULL) {
      return $seat->project->id;
    }
    $projects = $this->members->projects($seat);
    if (count($projects) === 1) {
      return $projects[0]->id;
    }
    if ($projects === []) {
      throw $seat->owner !== NULL && $this->projects->all() !== []
        ? CockpitError::notFound(sprintf('%s is in no project yet: an admin lets them into one.', $seat->owner->username))
        : CockpitError::notFound('the cockpit has no project yet: add one (project_create, or `cockpit project:add <slug>`).');
    }
    throw CockpitError::invalid(sprintf('name the project: %s.', implode(', ', array_map(static fn (Project $p): string => $p->slug, $projects))));
  }

  /**
   * The projects a list across projects is kept to, for a seat.
   *
   * The one it names, or the one it is bound to; a person's seat bound to
   * none, the projects its person may use; any other manager bound to none,
   * NULL for every project.
   *
   * @return int|list<int>|null
   *   One project's id, some projects' ids, or NULL for all.
   */
  public function scope(Seat $seat, ?string $slug): int|array|null {
    if (($slug !== NULL && trim($slug) !== '') || $seat->project !== NULL) {
      return $this->projectFor($seat, $slug);
    }
    return $seat->owner !== NULL ? $this->members->ids($seat) : NULL;
  }

  /**
   * The seats a seat is shown, within a scope().
   *
   * A person's seat is shown what its person is: the managers bound to no
   * project only when the person is an admin.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who asks.
   * @param int|list<int>|null $scope
   *   What scope() answered.
   *
   * @return list<array<string, mixed>>
   *   The seats, as Seats::list() gives them.
   */
  public function seatsFor(Seat $seat, int|array|null $scope): array {
    return $this->seats->list($scope, $seat->owner === NULL || $seat->owner->isAdmin());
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
      'seats' => $this->seatsFor($seat, $this->scope($seat, NULL)),
    ];
  }

}
