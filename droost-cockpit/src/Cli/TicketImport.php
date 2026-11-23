<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Tickets;

/**
 * Brings a folder of droost's Markdown tickets into the cockpit.
 *
 * Each keeps its number, state, type and text, and its other frontmatter
 * as extra. A ticket whose id the project already has is left alone, so
 * the import can be run again.
 */
final class TicketImport {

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
   */
  public function folder(string $slug, string $dir, Streams $to): void {
    $project = $this->projects->bySlug($slug);
    $dir = rtrim($dir, '/');
    if ($dir === '' || !is_dir($dir)) {
      throw CockpitError::invalid('ticket:import needs the folder of tickets, e.g. droost/tickets.');
    }
    $files = array_merge(glob($dir . '/open/*.md') ?: [], glob($dir . '/closed/*.md') ?: [], glob($dir . '/*.md') ?: []);
    $imported = 0;
    $skipped = 0;
    foreach ($files as $file) {
      $ticket = MarkdownTicket::read($file, $project->ticketPrefix);
      if ($ticket === NULL) {
        $to->complain(sprintf('skipped %s: not a %s-<n> ticket with a title and a status.', basename($file), $project->ticketPrefix));
        $skipped++;
        continue;
      }
      if ($this->tickets->import($project->id, $ticket['number'], $ticket['title'], $ticket['type'], $ticket['status'], $ticket['body'], $ticket['extra'])) {
        $imported++;
      }
      else {
        $skipped++;
      }
    }
    $to->say(sprintf('%s: %d ticket(s) imported, %d left alone.', $slug, $imported, $skipped));
  }

}
