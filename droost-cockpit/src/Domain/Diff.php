<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\StrictUnifiedDiffOutputBuilder;

/**
 * Unified diffs: counting them, reading them for a page, and making one.
 */
final class Diff {

  /**
   * The most lines of one diff a page lays out.
   */
  public const MAX_LINES = 6000;

  /**
   * How many files, added lines and removed lines a unified diff has.
   *
   * @return array{files: int, additions: int, deletions: int}
   *   The numbers.
   */
  public static function numbers(string $diff): array {
    $files = 0;
    $additions = 0;
    $deletions = 0;
    foreach (self::files($diff) as $file) {
      $files++;
      $additions += $file['additions'];
      $deletions += $file['deletions'];
    }
    return ['files' => $files, 'additions' => $additions, 'deletions' => $deletions];
  }

  /**
   * A unified diff, file by file and line by line, for a page to lay out.
   *
   * Reads what `git diff` writes and what between() makes. A diff longer
   * than MAX_LINES is laid out as far as that.
   *
   * @return list<array{path: string, change: string, additions: int, deletions: int, binary: bool, lines: list<array{kind: string, old: int|null, new: int|null, text: string}>}>
   *   Each file: its path, whether it was added, deleted, renamed or
   *   modified, and its lines. A line's kind is hunk, add, del, same or
   *   note.
   */
  public static function files(string $diff): array {
    $files = [];
    $file = NULL;
    $old = 0;
    $new = 0;
    $inHunk = FALSE;
    $count = 0;
    // The last line's own newline is not one more, empty, line.
    foreach (preg_split('/\r?\n/', rtrim($diff, "\r\n")) ?: [] as $line) {
      if (++$count > self::MAX_LINES) {
        break;
      }
      if (str_starts_with($line, 'diff --git ')) {
        if ($file !== NULL) {
          $files[] = $file;
        }
        $path = preg_match('#^diff --git a/(.+) b/(.+)$#', $line, $m) === 1 ? $m[2] : trim(substr($line, 11));
        $file = self::file($path);
        $inHunk = FALSE;
        continue;
      }
      if (!$inHunk && str_starts_with($line, '--- ')) {
        if ($file === NULL || $file['lines'] !== []) {
          if ($file !== NULL) {
            $files[] = $file;
          }
          $file = self::file(self::path(substr($line, 4)));
        }
        if (substr($line, 4) === '/dev/null') {
          $file['change'] = 'added';
        }
        continue;
      }
      if ($file === NULL) {
        continue;
      }
      if (!$inHunk && str_starts_with($line, '+++ ')) {
        if (substr($line, 4) === '/dev/null') {
          $file['change'] = 'deleted';
        }
        elseif ($file['path'] === '' || $file['path'] === '/dev/null') {
          $file['path'] = self::path(substr($line, 4));
        }
        continue;
      }
      if (preg_match('/^@@ -(\d+)(?:,\d+)? \+(\d+)(?:,\d+)? @@/', $line, $m) === 1) {
        $old = (int) $m[1];
        $new = (int) $m[2];
        $inHunk = TRUE;
        $file['lines'][] = ['kind' => 'hunk', 'old' => NULL, 'new' => NULL, 'text' => $line];
        continue;
      }
      if (!$inHunk) {
        if (str_starts_with($line, 'new file mode')) {
          $file['change'] = 'added';
        }
        elseif (str_starts_with($line, 'deleted file mode')) {
          $file['change'] = 'deleted';
        }
        elseif (str_starts_with($line, 'rename to ')) {
          $file['change'] = 'renamed';
          $file['path'] = substr($line, 10);
        }
        elseif (str_starts_with($line, 'Binary files ') || str_starts_with($line, 'GIT binary patch')) {
          $file['binary'] = TRUE;
        }
        continue;
      }
      $mark = $line === '' ? ' ' : $line[0];
      $text = $line === '' ? '' : substr($line, 1);
      if ($mark === '+') {
        $file['lines'][] = ['kind' => 'add', 'old' => NULL, 'new' => $new++, 'text' => $text];
        $file['additions']++;
      }
      elseif ($mark === '-') {
        $file['lines'][] = ['kind' => 'del', 'old' => $old++, 'new' => NULL, 'text' => $text];
        $file['deletions']++;
      }
      elseif ($mark === '\\') {
        $file['lines'][] = ['kind' => 'note', 'old' => NULL, 'new' => NULL, 'text' => $line];
      }
      else {
        $file['lines'][] = ['kind' => 'same', 'old' => $old++, 'new' => $new++, 'text' => $text];
      }
    }
    if ($file !== NULL) {
      $files[] = $file;
    }
    return $files;
  }

  /**
   * The unified diff between two texts, or '' when they are the same.
   *
   * @param string $old
   *   The text before.
   * @param string $new
   *   The text after.
   * @param string $name
   *   What to call the file in the diff's header.
   */
  public static function between(string $old, string $new, string $name): string {
    if ($old === $new) {
      return '';
    }
    $builder = new StrictUnifiedDiffOutputBuilder([
      'collapseRanges' => TRUE,
      'commonLineThreshold' => 6,
      'contextLines' => 3,
      'fromFile' => 'a/' . $name,
      'toFile' => 'b/' . $name,
    ]);
    $end = static fn (string $text): string => $text === '' || str_ends_with($text, "\n") ? $text : $text . "\n";
    return new Differ($builder)->diff($end($old), $end($new));
  }

  /**
   * A file with nothing read into it yet.
   *
   * @return array{path: string, change: string, additions: int, deletions: int, binary: bool, lines: list<array{kind: string, old: int|null, new: int|null, text: string}>}
   *   The file.
   */
  private static function file(string $path): array {
    return [
      'path' => $path,
      'change' => 'modified',
      'additions' => 0,
      'deletions' => 0,
      'binary' => FALSE,
      'lines' => [],
    ];
  }

  /**
   * The path a `---` or `+++` line names.
   */
  private static function path(string $named): string {
    $named = (string) preg_replace('/\t.*$/', '', trim($named));
    return (string) preg_replace('#^[ab]/#', '', $named);
  }

}
