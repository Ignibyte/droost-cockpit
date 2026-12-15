<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\Domain\Tickets;

/**
 * One of droost's Markdown tickets, read for import.
 *
 * Droost/workflow's solo mode keeps a ticket as
 * `<dir>/open|closed/<PREFIX>-<n>-<slug>.md` with a frontmatter of
 * `key: value` lines. The file's name is the ticket's identity; `open` and
 * `closed` are older words for `ready` and `done`.
 *
 * The cockpit's own workflow keeps its tickets in the same shape, with a
 * `priority` (lower is sooner, 100 when the file names none) and a
 * `waits_on` (ids). Both are read as the workflow means them.
 */
final class MarkdownTicket {

  /**
   * Reads a ticket file.
   *
   * @param string $file
   *   Its path.
   * @param string $prefix
   *   The project's ticket prefix.
   *
   * @return array{id: string, number: int, title: string, status: string, type: string, body: string, priority: int|null, waits_on: list<string>, extra: array<string, string>, file: string}|null
   *   The ticket, or NULL when the file is not one. `priority` is the
   *   file's, lower sooner, or NULL when it names none; `waits_on` the ids
   *   it names, as written.
   */
  public static function read(string $file, string $prefix): ?array {
    if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)-/', basename($file), $name) !== 1 || is_link($file)) {
      return NULL;
    }
    $text = str_replace("\r\n", "\n", (string) file_get_contents($file));
    if (preg_match('/\A---\n(.*?)\n---\n?(.*)\z/s', $text, $m) !== 1) {
      return NULL;
    }
    $front = [];
    foreach (explode("\n", $m[1]) as $line) {
      if (preg_match('/^([A-Za-z_][A-Za-z0-9_-]*):\s*(.*)$/', $line, $pair) === 1) {
        $front[$pair[1]] = trim($pair[2], " \t\"'");
      }
    }
    $status = ['open' => 'ready', 'closed' => 'done'][$front['status'] ?? ''] ?? ($front['status'] ?? '');
    $title = $front['title'] ?? '';
    if ($title === '' || !in_array($status, Tickets::STATES, TRUE)) {
      return NULL;
    }
    $type = strtolower($front['type'] ?? '');
    $priority = preg_match('/^\s*(-?\d+)/', $front['priority'] ?? '', $number) === 1 ? (int) $number[1] : NULL;
    $waitsOn = preg_split('/[\s,]+/', str_replace(['[', ']'], '', $front['waits_on'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    unset($front['title'], $front['status'], $front['type'], $front['ticket_number'], $front['priority'], $front['waits_on']);

    return [
      'id' => $prefix . '-' . (int) $name[1],
      'number' => (int) $name[1],
      'title' => $title,
      'status' => $status,
      'type' => preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $type) === 1 ? $type : 'feature',
      'body' => ltrim($m[2], "\n"),
      'priority' => $priority,
      'waits_on' => $waitsOn === FALSE ? [] : array_values(array_unique($waitsOn)),
      'extra' => $front,
      'file' => basename($file),
    ];
  }

}
