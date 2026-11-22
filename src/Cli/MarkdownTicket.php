<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\Domain\Tickets;

/**
 * One of droost's Markdown tickets, read for import.
 *
 * droost/workflow's solo mode keeps a ticket as
 * `<dir>/open|closed/<PREFIX>-<n>-<slug>.md` with a frontmatter of
 * `key: value` lines. The file's name is the ticket's identity; `open` and
 * `closed` are older words for `ready` and `done`.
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
   * @return array{id: string, number: int, title: string, status: string, type: string, body: string, extra: array<string, string>, file: string}|null
   *   The ticket, or NULL when the file is not one.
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
    unset($front['title'], $front['status'], $front['type'], $front['ticket_number']);

    return [
      'id' => $prefix . '-' . (int) $name[1],
      'number' => (int) $name[1],
      'title' => $title,
      'status' => $status,
      'type' => preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $type) === 1 ? $type : 'feature',
      'body' => ltrim($m[2], "\n"),
      'extra' => $front,
      'file' => basename($file),
    ];
  }

}
