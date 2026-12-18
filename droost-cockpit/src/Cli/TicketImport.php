<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Tickets;

/**
 * Brings a folder of droost's Markdown tickets into the cockpit.
 *
 * Each keeps its number, state, type and text, its order and what it waits
 * on, and its other frontmatter as extra. A ticket whose id the project
 * already has is left alone, so the import can be run again; with
 * `--update` it is brought up to its file instead, for a project whose
 * files are the truth and the cockpit a mirror of them.
 */
final class TicketImport {

  /**
   * A file's priority when it names none: the workflow counts it as 100.
   */
  public const NO_PRIORITY = 100;

  public function __construct(
    private readonly Projects $projects,
    private readonly Tickets $tickets,
  ) {}

  /**
   * Imports the tickets in a folder: its own, and its open/ and closed/.
   *
   * @param string $slug
   *   The project.
   * @param string $dir
   *   The folder, e.g. droost/tickets.
   * @param \Droost\Cockpit\Cli\Streams $to
   *   Where to say what came in.
   * @param bool $update
   *   Whether a ticket the project has is brought up to its file.
   */
  public function folder(string $slug, string $dir, Streams $to, bool $update = FALSE): void {
    $project = $this->projects->bySlug($slug);
    if ($project->readsJira()) {
      throw CockpitError::forbidden(sprintf('the tickets of %1$s are read from Jira (cockpit jira:read %1$s), and Jira is the truth: ticket:import is for a project whose tickets are files. Turn Jira off for it first: cockpit project:jira %1$s --off.', $project->slug));
    }
    $dir = rtrim($dir, '/');
    if ($dir === '' || !is_dir($dir)) {
      throw CockpitError::invalid('ticket:import needs the folder of tickets, e.g. droost/tickets.');
    }
    $files = array_merge(glob($dir . '/open/*.md') ?: [], glob($dir . '/closed/*.md') ?: [], glob($dir . '/*.md') ?: []);
    $found = [];
    $skipped = 0;
    foreach ($files as $file) {
      $ticket = MarkdownTicket::read($file, $project->ticketPrefix);
      if ($ticket === NULL) {
        $to->complain(sprintf('skipped %s: not a %s-<n> ticket with a title and a status.', basename($file), $project->ticketPrefix));
        $skipped++;
        continue;
      }
      if (array_key_exists($ticket['id'], $found)) {
        $skipped++;
        continue;
      }
      $found[$ticket['id']] = $ticket;
    }
    ksort($found, SORT_NATURAL);
    $waits = $this->waits($found, $to);

    $imported = 0;
    $updated = 0;
    foreach ($found as $id => $ticket) {
      $priority = self::priority($ticket['priority']);
      if ($this->tickets->import($project->id, $ticket['number'], $ticket['title'], $ticket['type'], $ticket['status'], $ticket['body'], $ticket['extra'], $priority, $waits[$id])) {
        $imported++;
        continue;
      }
      $changed = $update ? $this->tickets->bringUpToDate($project->id, $ticket['number'], $ticket['title'], $ticket['type'], $ticket['status'], $ticket['body'], $priority, $waits[$id]) : NULL;
      if ($changed !== NULL && $changed !== []) {
        $updated++;
      }
      else {
        $skipped++;
      }
    }
    $to->say($update
      ? sprintf('%s: %d ticket(s) imported, %d brought up to date, %d left alone.', $slug, $imported, $updated, $skipped)
      : sprintf('%s: %d ticket(s) imported, %d left alone.', $slug, $imported, $skipped));
  }

  /**
   * The cockpit's priority for a file's.
   *
   * Higher is sooner in the cockpit and lower in the file, so it is 100 less
   * the file's, and 0 for a file that names none.
   */
  public static function priority(?int $file): int {
    return max(-999, min(999, self::NO_PRIORITY - ($file ?? self::NO_PRIORITY)));
  }

  /**
   * What each ticket waits on, made sense of over the whole folder.
   *
   * A ticket it names that the folder does not have, or one that would
   * make the two wait on each other, is said and left out; the rest stand.
   *
   * @param array<string, array{id: string, number: int, waits_on: list<string>}> $found
   *   The folder's tickets by id, in order of number.
   * @param \Droost\Cockpit\Cli\Streams $to
   *   Where to say what was left out.
   *
   * @return array<string, list<string>>
   *   The ids each ticket waits on, by its id.
   */
  private function waits(array $found, Streams $to): array {
    $waits = array_fill_keys(array_keys($found), []);
    foreach ($found as $id => $ticket) {
      foreach ($ticket['waits_on'] as $other) {
        if (!array_key_exists($other, $found)) {
          $to->complain(sprintf('%s waits on %s, which the folder does not have: left out.', $id, $other));
        }
        elseif ($other === $id || self::reaches($waits, $other, $id)) {
          $to->complain(sprintf('%s waits on %s, which waits on %s already: left out, so the two do not wait on each other.', $id, $other, $id));
        }
        elseif (!in_array($other, $waits[$id], TRUE)) {
          $waits[$id][] = $other;
        }
      }
    }
    return $waits;
  }

  /**
   * Whether one ticket waits on another, itself or through others.
   *
   * @param array<string, list<string>> $waits
   *   What each waits on so far.
   * @param string $from
   *   The ticket that would wait.
   * @param string $to
   *   The ticket it would wait on.
   */
  private static function reaches(array $waits, string $from, string $to): bool {
    $seen = [];
    $open = [$from];
    while ($open !== []) {
      $at = array_pop($open);
      if ($at === $to) {
        return TRUE;
      }
      if (isset($seen[$at])) {
        continue;
      }
      $seen[$at] = TRUE;
      array_push($open, ...($waits[$at] ?? []));
    }
    return FALSE;
  }

}
