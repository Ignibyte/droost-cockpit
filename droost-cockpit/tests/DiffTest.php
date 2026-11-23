<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Domain\Diff;
use PHPUnit\Framework\TestCase;

/**
 * Unified diffs: read for a page, counted, and made.
 */
final class DiffTest extends TestCase {

  /**
   * What git writes is read file by file, with each line's two numbers.
   */
  public function testGitDiffIsReadFileByFile(): void {
    $diff = implode("\n", [
      'diff --git a/src/One.php b/src/One.php',
      'index 3f1a2b4..9c8d7e6 100644',
      '--- a/src/One.php',
      '+++ b/src/One.php',
      '@@ -10,4 +10,5 @@ final class One {',
      '   keep',
      '-  old',
      '+  new',
      '+  newer',
      '',
      '   last',
      '\ No newline at end of file',
      'diff --git a/notes.md b/notes.md',
      'new file mode 100644',
      '--- /dev/null',
      '+++ b/notes.md',
      '@@ -0,0 +1,2 @@',
      '+# Notes',
      '+Text.',
      'diff --git a/old.txt b/old.txt',
      'deleted file mode 100644',
      '--- a/old.txt',
      '+++ /dev/null',
      '@@ -1 +0,0 @@',
      '-gone',
      'diff --git a/a.png b/b.png',
      'similarity index 100%',
      'rename from a.png',
      'rename to b.png',
      'diff --git a/logo.png b/logo.png',
      'Binary files a/logo.png and b/logo.png differ',
      '',
    ]);

    $files = Diff::files($diff);

    self::assertSame(['src/One.php', 'notes.md', 'old.txt', 'b.png', 'logo.png'], array_column($files, 'path'));
    self::assertSame(['modified', 'added', 'deleted', 'renamed', 'modified'], array_column($files, 'change'));
    self::assertSame([2, 2, 0, 0, 0], array_column($files, 'additions'));
    self::assertSame([1, 0, 1, 0, 0], array_column($files, 'deletions'));
    self::assertSame([FALSE, FALSE, FALSE, FALSE, TRUE], array_column($files, 'binary'));
    $lines = $files[0]['lines'];
    self::assertSame(['hunk', 'same', 'del', 'add', 'add', 'same', 'same', 'note'], array_column($lines, 'kind'));
    self::assertSame([NULL, 10, 11, NULL, NULL, 12, 13, NULL], array_column($lines, 'old'));
    self::assertSame([NULL, 10, NULL, 11, 12, 13, 14, NULL], array_column($lines, 'new'));
    self::assertSame('  new', $lines[3]['text'], 'a line keeps its own indentation, without its mark');
    self::assertSame(['files' => 5, 'additions' => 4, 'deletions' => 2], Diff::numbers($diff));
    self::assertSame(['files' => 0, 'additions' => 0, 'deletions' => 0], Diff::numbers(''));
  }

  /**
   * The diff between two texts reads back as what changed between them.
   */
  public function testDiffBetweenTwoTextsReadsBack(): void {
    $old = "# Spec\n\nTen to a page.\n\nNo search.";
    $new = "# Spec\n\nTwelve to a page.\n\nNo search.\n\nWith images.";

    $files = Diff::files(Diff::between($old, $new, 'spec.md'));

    self::assertCount(1, $files);
    // Three lines are new: the changed one, a blank one and the last.
    self::assertSame(['spec.md', 3, 1], [$files[0]['path'], $files[0]['additions'], $files[0]['deletions']]);
    $added = array_column(array_filter($files[0]['lines'], static fn (array $line): bool => $line['kind'] === 'add'), 'text');
    self::assertSame(['Twelve to a page.', 'With images.'], array_values(array_filter($added, static fn (string $text): bool => $text !== '')));
    self::assertSame('', Diff::between($old, $old, 'spec.md'), 'the same text has no diff');
  }

  /**
   * A very long diff is laid out as far as the page's limit and no further.
   */
  public function testLongDiffIsCutForPage(): void {
    $diff = "--- a/big.txt\n+++ b/big.txt\n@@ -0,0 +1," . (Diff::MAX_LINES + 50) . " @@\n" . str_repeat("+line\n", Diff::MAX_LINES + 50);

    $files = Diff::files($diff);

    self::assertCount(1, $files);
    self::assertLessThanOrEqual(Diff::MAX_LINES, count($files[0]['lines']));
  }

}
