<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\ProjectExtension;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Support\Time;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Which extensions are for projects, and which projects each is on for.
 *
 * An extension says it is for projects with one class that implements
 * ForProjectsInterface; every class in that class's namespace, and below
 * it, is part of the extension. Such an extension is off for every project
 * until an admin, or the operator, turns it on for one. An extension that
 * does not say so is there for every project, and nothing here touches it.
 *
 * The cockpit keeps the rule, not the extension: each socket asks here
 * before it asks a class (asked(), askedFor(), askedOf()), so a class of an
 * extension that is off for a project is not asked about that project. An
 * extension asks on() and projects() for what the sockets do not cover: a
 * listener hears what happens in every project, and asks for itself.
 *
 * Two extensions that give one name are both off for every project until
 * each has a name of its own (clashes()).
 */
final class Extensions {

  /**
   * The extensions that are for projects, by name; NULL until first read.
   *
   * @var array<string, array{name: string, title: string, class: class-string, namespace: string}>|null
   */
  private ?array $declared = NULL;

  /**
   * The names two extensions or more give, each with their classes.
   *
   * @var array<string, list<class-string>>
   */
  private array $clashes = [];

  /**
   * Every declaration by its namespace, the clashing ones too.
   *
   * @var array<string, array{name: string, title: string, class: class-string, namespace: string}>
   */
  private array $namespaces = [];

  /**
   * Constructs the service.
   *
   * @param \Droost\Cockpit\Domain\Unit $unit
   *   The unit of work.
   * @param \Droost\Cockpit\Domain\Projects $projects
   *   The projects.
   * @param iterable<\Droost\Cockpit\Extension\ForProjectsInterface> $declarations
   *   Each class that says its extension is for projects.
   */
  public function __construct(
    private readonly Unit $unit,
    private readonly Projects $projects,
    #[AutowireIterator('cockpit.for_projects')]
    private readonly iterable $declarations,
  ) {}

  /**
   * The extensions that are for projects, by name.
   *
   * Not those whose name another extension gives as well: clashes() has
   * them.
   *
   * @return array<string, array{name: string, title: string, class: class-string, namespace: string}>
   *   Each extension's name, its title, the class that says so and the
   *   namespace its classes are in.
   */
  public function declared(): array {
    if ($this->declared === NULL) {
      $by = [];
      foreach ($this->declarations as $declaration) {
        $class = $declaration::class;
        $one = [
          'name' => $declaration->name(),
          'title' => $declaration->title(),
          'class' => $class,
          'namespace' => substr($class, 0, (int) strrpos($class, '\\')),
        ];
        $by[$one['name']][] = $one;
        $this->namespaces[$one['namespace']] = $one;
      }
      ksort($by);
      $this->declared = [];
      $this->clashes = [];
      foreach ($by as $name => $ones) {
        if (count($ones) === 1) {
          $this->declared[$name] = $ones[0];
        }
        else {
          $classes = array_column($ones, 'class');
          sort($classes);
          $this->clashes[$name] = $classes;
        }
      }
    }
    return $this->declared;
  }

  /**
   * The names more than one extension gives, each with the classes that do.
   *
   * None of those extensions is on for any project.
   *
   * @return array<string, list<class-string>>
   *   Name => the classes that give it.
   */
  public function clashes(): array {
    $this->declared();
    return $this->clashes;
  }

  /**
   * What clashes() found, as the lines a page and a command say.
   *
   * @return list<string>
   *   One line for each name.
   */
  public function clashLines(): array {
    $lines = [];
    foreach ($this->clashes() as $name => $classes) {
      $lines[] = self::clashLine($name, $classes);
    }
    return $lines;
  }

  /**
   * The extension for projects a class is part of, or NULL when it is of none.
   *
   * @param object|string $class
   *   The class, or one of it.
   *
   * @return array{name: string, title: string, class: class-string, namespace: string}|null
   *   The extension: the nearest one above the class.
   */
  public function of(object|string $class): ?array {
    $this->declared();
    $namespace = is_object($class) ? $class::class : ltrim($class, '\\');
    while (($cut = strrpos($namespace, '\\')) !== FALSE) {
      $namespace = substr($namespace, 0, $cut);
      if (isset($this->namespaces[$namespace])) {
        return $this->namespaces[$namespace];
      }
    }
    return NULL;
  }

  /**
   * Whether an extension is on for a project.
   *
   * A name no extension for projects has, and one that two have, is on for
   * none.
   */
  public function on(string $name, Project $project): bool {
    return in_array($project->id, $this->ids($name), TRUE);
  }

  /**
   * The projects an extension is on for, among those an actor may use.
   *
   * @return list<\Droost\Cockpit\Entity\Project>
   *   The projects, by slug: never one the actor may not use.
   */
  public function projects(string $name, ActorInterface $actor): array {
    $ids = $this->ids($name);
    if ($ids === []) {
      return [];
    }
    return array_values(array_filter(
      $this->projects->all(),
      static fn (Project $project): bool => in_array($project->id, $ids, TRUE) && $actor->mayUse($project->id),
    ));
  }

  /**
   * Whether a class is asked about a project.
   *
   * A class of no extension for projects always is. A class of one is asked
   * only about a project the extension is on for, and never about none.
   */
  public function asked(object|string $class, ?Project $project): bool {
    $extension = $this->of($class);
    return $extension === NULL || ($project !== NULL && $this->on($extension['name'], $project));
  }

  /**
   * Whether a class is asked about every project of an actor's at once.
   *
   * A class of an extension for projects is, when the extension is on for
   * at least one project the actor may use.
   */
  public function askedFor(object|string $class, ?ActorInterface $actor): bool {
    $extension = $this->of($class);
    return $extension === NULL || ($actor !== NULL && $this->projects($extension['name'], $actor) !== []);
  }

  /**
   * Whether a class is asked about a seat.
   *
   * About a seat bound to a project, as about that project; about one
   * bound to none, as about every project it reaches.
   */
  public function askedOf(object|string $class, Seat $seat): bool {
    return $seat->project !== NULL ? $this->asked($class, $seat->project) : $this->askedFor($class, $seat);
  }

  /**
   * Each project an actor may use, with whether an extension is on for it.
   *
   * @return list<array{project: \Droost\Cockpit\Entity\Project, on: bool, changed_by: string, changed_at: \DateTimeImmutable|null}>
   *   The projects by slug; who last changed the choice and when, '' and
   *   NULL where nobody has.
   */
  public function choices(string $name, ActorInterface $actor): array {
    $rows = [];
    if (isset($this->declared()[$name])) {
      foreach ($this->unit->em->getRepository(ProjectExtension::class)->findBy(['name' => $name]) as $row) {
        $rows[$row->project->id] = $row;
      }
    }
    $choices = [];
    foreach ($this->projects->all() as $project) {
      if (!$actor->mayUse($project->id)) {
        continue;
      }
      $row = $rows[$project->id] ?? NULL;
      $choices[] = [
        'project' => $project,
        'on' => $row !== NULL && $row->on,
        'changed_by' => $row === NULL ? '' : $row->changedBy,
        'changed_at' => $row?->changedAt,
      ];
    }
    return $choices;
  }

  /**
   * Turns an extension on for a project.
   *
   * @param string $name
   *   The extension's name.
   * @param string $project
   *   The project's slug.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who turns it on: an admin, or the operator.
   *
   * @return array{title: string, project: \Droost\Cockpit\Entity\Project, changed: bool}
   *   The extension's title, the project, and whether it was off before.
   */
  public function turnOn(string $name, string $project, ActorInterface $by): array {
    return $this->turn($name, $project, TRUE, $by);
  }

  /**
   * Turns an extension off for a project.
   *
   * @param string $name
   *   The extension's name.
   * @param string $project
   *   The project's slug.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who turns it off: an admin, or the operator.
   *
   * @return array{title: string, project: \Droost\Cockpit\Entity\Project, changed: bool}
   *   The extension's title, the project, and whether it was on before.
   */
  public function turnOff(string $name, string $project, ActorInterface $by): array {
    return $this->turn($name, $project, FALSE, $by);
  }

  /**
   * Keeps whether an extension is on for a project.
   *
   * @return array{title: string, project: \Droost\Cockpit\Entity\Project, changed: bool}
   *   The extension's title, the project, and whether anything changed.
   */
  private function turn(string $name, string $slug, bool $on, ActorInterface $by): array {
    if (!$by instanceof Operator && !($by instanceof User && $by->isAdmin())) {
      throw CockpitError::forbidden('only an admin turns an extension on or off for a project.');
    }
    $name = trim($name);
    $extension = $this->declared()[$name] ?? NULL;
    if ($extension === NULL) {
      if (isset($this->clashes()[$name])) {
        throw CockpitError::conflict(self::clashLine($name, $this->clashes()[$name]));
      }
      $names = array_keys($this->declared());
      throw CockpitError::notFound(sprintf('No extension %s is for projects. %s', $name, $names === [] ? 'None is.' : 'Those that are: ' . implode(', ', $names) . '.'));
    }
    $project = $this->projects->find($slug);
    if ($project === NULL) {
      throw CockpitError::notFound(sprintf('No project %s.', $slug));
    }
    $repository = $this->unit->em->getRepository(ProjectExtension::class);
    $row = $repository->findOneBy(['name' => $name, 'project' => $project]);
    if (($row !== NULL && $row->on) === $on) {
      return ['title' => $extension['title'], 'project' => $project, 'changed' => FALSE];
    }
    $this->unit->atomic(function () use ($row, $name, $project, $on, $by): void {
      $who = mb_substr($by->actorName(), 0, 190);
      $row ??= new ProjectExtension($name, $project, $who);
      $row->on = $on;
      $row->changedBy = $who;
      $row->changedAt = Time::now();
      $this->unit->em->persist($row);
    });
    return ['title' => $extension['title'], 'project' => $project, 'changed' => TRUE];
  }

  /**
   * What is said of a name more than one extension gives.
   *
   * @param string $name
   *   The name.
   * @param list<class-string> $classes
   *   The classes that give it.
   */
  private static function clashLine(string $name, array $classes): string {
    return sprintf('%s give the name %s: each needs a name of its own, and until then neither is on for any project.', implode(' and ', $classes), $name);
  }

  /**
   * The ids of the projects an extension is on for, removed ones left out.
   *
   * Read from the database each time: another process may have changed it.
   *
   * @return list<int>
   *   The ids; none for a name no one extension for projects has.
   */
  private function ids(string $name): array {
    if (!isset($this->declared()[$name])) {
      return [];
    }
    $ids = $this->unit->em->getConnection()->fetchFirstColumn(
      'SELECT e.project_id FROM project_extensions e JOIN projects p ON p.id = e.project_id WHERE e.name = ? AND e.is_on = 1 AND p.removed_at IS NULL',
      [$name],
    );
    return array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $ids);
  }

}
