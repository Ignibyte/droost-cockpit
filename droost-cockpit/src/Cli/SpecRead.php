<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Specs;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Support\Json;

/**
 * Brings the specs of a checkout's droost runs into the cockpit.
 *
 * A run's record and its spec are kept by droost in a folder of the checkout
 * that git ignores: `run.json` and the file it names while the run is open, and
 * `history/run-<id>.json` with `history/run-<id>.spec.md` once it is over.
 * This reads them all, the oldest run first, and keeps each spec under its
 * ticket's key (Specs::keep()). It only reads: nothing in the checkout is
 * written, moved or deleted.
 */
final class SpecRead {

  /**
   * Where droost keeps its runs, as it names the folder now and named it.
   */
  public const FOLDERS = ['droost/droost-workflow', '.droost-workflow'];

  /**
   * The most bytes of a spec: what Specs::save() takes.
   */
  private const MAX_BYTES = 1048576;

  public function __construct(
    private readonly Projects $projects,
    private readonly Tickets $tickets,
    private readonly Specs $specs,
  ) {}

  /**
   * Keeps every run's spec found under a project's directory.
   *
   * @param string $slug
   *   The project.
   * @param string $dir
   *   Its directory: the checkout that droost ran in.
   * @param \Droost\Cockpit\Cli\Streams $to
   *   Where to say what was kept.
   */
  public function read(string $slug, string $dir, Streams $to): void {
    $project = $this->projects->id($slug);
    $dir = rtrim($dir, '/');
    $root = $dir === '' ? FALSE : realpath($dir);
    $folders = $root === FALSE ? [] : array_values(array_filter(
      array_map(static fn (string $folder): string => $root . '/' . $folder, self::FOLDERS),
      static fn (string $folder): bool => is_dir($folder) && !is_link($folder),
    ));
    if ($root === FALSE || $folders === []) {
      throw CockpitError::notFound(sprintf('%s has no droost folder: looked for %s.', $dir === '' ? 'the directory' : $dir, implode(' and ', self::FOLDERS)));
    }
    $runs = [];
    foreach ($folders as $folder) {
      foreach (glob($folder . '/history/*.json') ?: [] as $record) {
        $runs[] = self::run($record, $root, $folder, substr($record, 0, -strlen('.json')) . '.spec.md');
      }
      if (is_file($folder . '/run.json')) {
        $runs[] = self::run($folder . '/run.json', $root, $folder, NULL);
      }
    }
    // The oldest run first, and the open one after the ones that are over,
    // so that a ticket run twice gets its specs as revisions in their order.
    usort($runs, static fn (array $a, array $b): int => self::order($a) <=> self::order($b));
    $kept = 0;
    $same = 0;
    $elsewhere = 0;
    $nothing = 0;
    $unreadable = 0;
    // The last run of each ticket that has a spec: its text is the one the
    // spec ends at. An earlier run's text that is already a revision is not
    // written again, so a second reading adds nothing.
    $last = [];
    foreach ($runs as $n => $run) {
      if ($run['file'] !== NULL) {
        $last[$run['ticket']] = $n;
      }
    }
    foreach ($runs as $n => $run) {
      if ($run['ticket'] === '' || $run['file'] === NULL) {
        $nothing++;
        continue;
      }
      $held = $this->tickets->find($project, $run['ticket']);
      if ($held === NULL) {
        $to->say(sprintf('%s: the project %s holds no ticket %s; skipped.', $run['run'], $slug, $run['ticket']));
        $elsewhere++;
        continue;
      }
      $body = (string) file_get_contents($run['file']);
      if (trim($body) === '' || strlen($body) > self::MAX_BYTES || !mb_check_encoding($body, 'UTF-8')) {
        $to->say(sprintf('%s: the spec of %s is empty, over 1 MiB, or not UTF-8 text; skipped.', $run['run'], $run['ticket']));
        $unreadable++;
        continue;
      }
      if ($last[$run['ticket']] !== $n && $this->specs->keeps($project, $run['ticket'], $body)) {
        $same++;
        continue;
      }
      $answer = $this->specs->keep($project, $run['ticket'], $body, '', $run['id'], new Operator());
      if ($answer['changed']) {
        $kept++;
        $to->say(sprintf('%s: kept as the spec %s, revision %d (%s).', $run['ticket'], $answer['spec'], $answer['revision'], $run['run']));
      }
      else {
        $same++;
      }
    }
    $total = $kept === 0
      ? sprintf('%s: %d run(s) with a spec, nothing changed', $slug, $same)
      : sprintf('%s: %d spec revision(s) kept, %d as they were', $slug, $kept, $same);
    foreach ([
      [$elsewhere, 'run(s) of a ticket the project does not hold'],
      [$nothing, 'run(s) that name no ticket or have no spec file'],
      [$unreadable, 'spec(s) that could not be kept'],
    ] as [$count, $words]) {
      $total .= $count > 0 ? sprintf('; %d %s', $count, $words) : '';
    }
    $to->say($total . '.');
  }

  /**
   * One run, from droost's record of it.
   *
   * @param string $record
   *   The record: `run.json`, or one in `history`.
   * @param string $root
   *   The project's directory, resolved.
   * @param string $folder
   *   The droost folder the record is in.
   * @param string|null $archived
   *   Where droost puts the spec of a run that is over; NULL for the open
   *   run.
   *
   * @return array{run: string, id: string, ticket: string, at: int, open: int, file: ?string}
   *   The run as it is said, its id, its ticket's key or '', when it began,
   *   whether it is open, and its spec's file when there is one to read.
   */
  private static function run(string $record, string $root, string $folder, ?string $archived): array {
    $read = is_link($record) ? [] : Json::object((string) file_get_contents($record));
    $id = Json::string($read, 'run_id');
    $began = strtotime(Json::string($read, 'started_at'));
    $file = $archived !== NULL && is_file($archived) && !is_link($archived) ? $archived : self::named($root, Json::string($read, 'spec_path'));
    // The spec of a run that is over was moved out of droost's folder: a
    // file there under the old name is another run's, the open one's.
    if ($archived !== NULL && $file !== NULL && $file !== $archived && dirname($file) === $folder) {
      $file = NULL;
    }
    return [
      'run' => $id !== '' ? $id : basename($record, '.json'),
      'id' => $id !== '' ? $id : ($archived === NULL ? '' : basename($record, '.json')),
      'ticket' => trim(Json::string(Json::record($read['work_item'] ?? NULL), 'id')),
      'at' => $began !== FALSE ? $began : (int) filemtime($record),
      'open' => $archived === NULL ? 1 : 0,
      'file' => $file,
    ];
  }

  /**
   * What runs are sorted by: when one began, the open one last, its name.
   *
   * @param array{run: string, id: string, ticket: string, at: int, open: int, file: ?string} $run
   *   A run.
   *
   * @return array{int, int, string}
   *   The key.
   */
  private static function order(array $run): array {
    return [$run['at'], $run['open'], $run['run']];
  }

  /**
   * The file a record names as its spec, when it is one within the project.
   *
   * The path is written from the project's directory, or whole. A path
   * that leads out of the directory, a link, and a file that is not there
   * are no spec file.
   */
  private static function named(string $root, string $path): ?string {
    if (trim($path) === '') {
      return NULL;
    }
    $file = str_starts_with($path, '/') ? $path : $root . '/' . $path;
    $real = realpath($file);
    if ($real === FALSE || is_link($file) || !is_file($real) || !str_starts_with($real, $root . '/')) {
      return NULL;
    }
    return $real;
  }

}
