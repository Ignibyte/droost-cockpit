<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\TicketDiff;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/**
 * A git checkout of a project's code, read for the change it holds.
 *
 * The cockpit that runs beside a project (the ddev add-on) has the project's
 * directory to read. A cockpit that stands alone has none, and is sent diffs
 * instead.
 */
final class Checkout {

  public function __construct(private readonly string $projectDir) {}

  /**
   * Whether the cockpit has a project's checkout to read.
   */
  public function there(): bool {
    return $this->projectDir !== '' && self::isCheckout($this->projectDir);
  }

  /**
   * Whether a directory is a git checkout.
   */
  public static function isCheckout(string $dir): bool {
    return is_dir($dir) && trim((string) self::git($dir, 'rev-parse', '--is-inside-work-tree')) === 'true';
  }

  /**
   * What `git diff <base>` says in a directory.
   *
   * The working tree against a base, so with HEAD it is the change not yet
   * committed, and with a branch it is everything since that branch.
   *
   * @param string $base
   *   A branch, a tag or a commit.
   * @param string|null $dir
   *   The directory; NULL for the project's checkout.
   *
   * @return array{diff: string, head: string}
   *   The unified diff, cut to what the cockpit keeps, and the short name
   *   of the commit the checkout is at.
   */
  public function diff(string $base = 'HEAD', ?string $dir = NULL): array {
    $dir ??= $this->projectDir;
    // A base is a name git knows. It is never an option: nothing that
    // starts with a dash reaches git.
    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/@~^-]{0,189}$/', $base) !== 1) {
      throw CockpitError::invalid('a base is a branch, a tag or a commit: main, v1.2, HEAD~3.');
    }
    if ($dir === '' || !self::isCheckout($dir)) {
      throw CockpitError::invalid($dir === '' ? 'this cockpit has no checkout of the project to read.' : sprintf('%s is not a git checkout.', $dir));
    }
    $diff = self::git($dir, 'diff', '--no-color', '--no-ext-diff', $base, '--');
    if ($diff === NULL) {
      throw CockpitError::invalid(sprintf('git could not measure the checkout against %s.', $base));
    }
    return [
      'diff' => strlen($diff) > TicketDiff::MAX_BYTES + 1 ? mb_strcut($diff, 0, TicketDiff::MAX_BYTES + 1) : $diff,
      'head' => trim((string) self::git($dir, 'rev-parse', '--short', 'HEAD')),
    ];
  }

  /**
   * What a git command prints in a directory, or NULL when it failed.
   *
   * The checkout is another user's files as the cockpit's container sees
   * them, which git refuses unless told the directory is safe.
   */
  private static function git(string $dir, string ...$arguments): ?string {
    try {
      $process = new Process(array_merge(['git', '-c', 'safe.directory=*', '-c', 'core.quotepath=false'], array_values($arguments)), $dir);
      $process->setTimeout(30);
      $process->run();
    }
    catch (ExceptionInterface) {
      return NULL;
    }
    return $process->isSuccessful() ? $process->getOutput() : NULL;
  }

}
