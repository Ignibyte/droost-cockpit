<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Temporary folders and git checkouts, for the tests that read a diff.
 *
 * Every folder made here is removed when the test ends.
 */
trait Checkout {

  /**
   * The folders this test made.
   *
   * @var list<string>
   */
  private array $folders = [];

  /**
   * Removes the folders the test made.
   */
  protected function tearDown(): void {
    new Filesystem()->remove($this->folders);
    $this->folders = [];
    parent::tearDown();
  }

  /**
   * A new, empty folder.
   */
  private function folder(): string {
    $dir = sys_get_temp_dir() . '/cockpit-test-' . bin2hex(random_bytes(6));
    new Filesystem()->mkdir($dir);
    return $this->folders[] = $dir;
  }

  /**
   * A git checkout with one commit: notes.txt, holding two lines.
   */
  private function checkout(): string {
    $dir = $this->folder();
    file_put_contents($dir . '/notes.txt', "one\ntwo\n");
    self::git($dir, 'init', '--quiet');
    self::git($dir, 'add', 'notes.txt');
    self::git($dir, '-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '--quiet', '-m', 'First');
    return $dir;
  }

  /**
   * Runs git in a folder and answers what it printed, trimmed.
   */
  private static function git(string $dir, string ...$arguments): string {
    return trim(new Process(array_merge(['git'], array_values($arguments)), $dir)->mustRun()->getOutput());
  }

}
