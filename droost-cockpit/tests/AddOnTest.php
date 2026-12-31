<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * The add-on brings what a published version of it will hold.
 *
 * A version installed from where it is published holds only what git
 * tracks, so every entry `install.yaml` copies is tracked; and the image
 * is built from what the add-on brings, so the cockpit's `Dockerfile` copies
 * nothing `install.yaml` leaves behind.
 */
final class AddOnTest extends TestCase {

  use Checkout;

  /**
   * The folder the image is built from, as the add-on's compose file says.
   */
  private const IMAGE = 'droost-cockpit';

  /**
   * Every file and folder `install.yaml` copies is tracked by git.
   */
  public function testEveryEntryTheAddOnCopiesIsTrackedByGit(): void {
    $root = dirname(__DIR__, 2);
    $entries = self::projectFiles($root . '/install.yaml');

    self::assertContains('droost-cockpit/Dockerfile', $entries);
    self::assertContains('droost-cockpit/src', $entries);
    self::assertSame([], self::untracked($root, $entries), 'install.yaml copies what git does not track');
  }

  /**
   * Everything the cockpit's Dockerfile copies is brought by the add-on.
   */
  public function testTheImageCopiesOnlyWhatTheAddOnBrings(): void {
    $root = dirname(__DIR__, 2);
    $copied = self::copied((string) file_get_contents($root . '/' . self::IMAGE . '/Dockerfile'));

    self::assertContains('composer.lock', $copied);
    self::assertContains('skills', $copied);
    self::assertNotContains('/usr/bin/composer', $copied, 'a COPY --from is from another image, not the project');
    self::assertSame([], self::notBrought($copied, self::projectFiles($root . '/install.yaml')), 'the Dockerfile copies what install.yaml does not bring');
  }

  /**
   * An entry git does not track is caught, whether it is there or not.
   */
  public function testAnEntryGitDoesNotTrackIsCaught(): void {
    $root = $this->checkout();
    mkdir($root . '/kept');
    file_put_contents($root . '/kept/one.txt', "one\n");
    self::git($root, 'add', 'kept');
    self::git($root, '-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '--quiet', '-m', 'Kept');
    file_put_contents($root . '/loose.txt', "not added\n");
    mkdir($root . '/empty');
    file_put_contents($root . '/install.yaml', implode("\n", [
      'name: example',
      'project_files:',
      '  - notes.txt',
      '  - kept',
      '  - loose.txt',
      '  - empty',
      '  - missing',
      '',
    ]));

    self::assertSame(['loose.txt', 'empty', 'missing'], self::untracked($root, self::projectFiles($root . '/install.yaml')));
  }

  /**
   * A COPY of something the add-on does not bring is caught.
   */
  public function testCopyingWhatTheAddOnDoesNotBringIsCaught(): void {
    $dockerfile = implode("\n", [
      'FROM dunglas/frankenphp:1-php8.4',
      'COPY --from=composer:2 /usr/bin/composer /usr/bin/composer',
      'COPY composer.json composer.lock ./',
      'COPY --chown=app:app src/ src',
      'copy ./vendor vendor',
      'COPY templates \\',
      '  templates',
      'RUN echo COPY not a copy',
      '',
    ]);
    $brought = ['droost-cockpit/composer.json', 'droost-cockpit/src', 'droost-cockpit/templates'];

    $copied = self::copied($dockerfile);
    self::assertSame(['composer.json', 'composer.lock', 'src', 'vendor', 'templates'], $copied);
    self::assertSame(['composer.lock', 'vendor'], self::notBrought($copied, $brought));
  }

  /**
   * The add-on's `ddev cockpit spec:read` reads the project's own folder.
   */
  public function testHostCommandReadsTheProjectsOwnSpecs(): void {
    $script = dirname(__DIR__, 2) . '/commands/host/cockpit';
    self::assertFileExists($script);
    $bin = $this->folder();
    // Docker's stand-in: the container is running, and what it is asked to
    // run is written down.
    file_put_contents($bin . '/docker', "#!/bin/sh\nif [ \"\$1\" = inspect ]; then echo true; exit 0; fi\n"
      . "printf '%s\\n' \"\$*\" >> " . escapeshellarg($bin . '/asked') . "\n");
    chmod($bin . '/docker', 0700);
    $process = new Process(['bash', $script, 'spec:read'], NULL, [
      'PATH' => $bin . ':' . getenv('PATH'),
      'DDEV_SITENAME' => 'harbour',
      'DDEV_PRIMARY_URL' => 'https://harbour.ddev.site',
      'DDEV_APPROOT' => $bin,
    ]);
    $process->run();
    self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    self::assertSame(
      "exec -i ddev-harbour-droost-cockpit php /app/bin/cockpit spec:read harbour /project\n",
      (string) file_get_contents($bin . '/asked'),
    );
    self::assertStringContainsString('|spec:read|', (string) file_get_contents($script), 'the usage line names it');
  }

  /**
   * The entries under `project_files` in an install.yaml.
   *
   * @return list<string>
   *   Paths from the add-on's root, in their order.
   */
  private static function projectFiles(string $file): array {
    $install = Yaml::parseFile($file);
    self::assertIsArray($install);
    $entries = $install['project_files'] ?? NULL;
    self::assertIsArray($entries, $file . ' has project_files');
    $names = array_values(array_filter($entries, 'is_string'));
    self::assertCount(count($entries), $names, 'every entry of project_files is a path');
    return $names;
  }

  /**
   * The entries of which git tracks nothing, in their order.
   *
   * @param string $root
   *   The checkout.
   * @param list<string> $entries
   *   Paths from the checkout's root.
   *
   * @return list<string>
   *   Those git tracks no file at or under.
   */
  private static function untracked(string $root, array $entries): array {
    return array_values(array_filter(
      $entries,
      static fn (string $entry): bool => self::git($root, 'ls-files', '--', $entry) === '',
    ));
  }

  /**
   * What a Dockerfile copies from the project, in its order.
   *
   * Only COPY lines without --from count: one with --from copies from
   * another image. A source is a path from the folder the image is built
   * from.
   *
   * @return list<string>
   *   The sources, without a leading ./ or a trailing slash.
   */
  private static function copied(string $dockerfile): array {
    $sources = [];
    $joined = (string) preg_replace('/\\\\\r?\n/', ' ', $dockerfile);
    foreach (preg_split('/\r?\n/', $joined) ?: [] as $line) {
      $words = preg_split('/\s+/', trim($line)) ?: [];
      if (strtoupper($words[0] ?? '') !== 'COPY') {
        continue;
      }
      $flags = array_filter($words, static fn (string $word): bool => str_starts_with($word, '--'));
      if (array_filter($flags, static fn (string $flag): bool => str_starts_with($flag, '--from')) !== []) {
        continue;
      }
      $paths = array_values(array_diff(array_slice($words, 1), $flags));
      foreach (array_slice($paths, 0, -1) as $source) {
        $sources[] = rtrim((string) preg_replace('#^\./#', '', $source), '/');
      }
    }
    return $sources;
  }

  /**
   * The sources the add-on's entries do not bring, in their order.
   *
   * @param list<string> $copied
   *   Paths from the folder the image is built from.
   * @param list<string> $entries
   *   The add-on's entries, paths from the checkout's root.
   *
   * @return list<string>
   *   The sources no entry is, or is a folder above.
   */
  private static function notBrought(array $copied, array $entries): array {
    return array_values(array_filter($copied, static function (string $source) use ($entries): bool {
      $path = self::IMAGE . '/' . $source;
      foreach ($entries as $entry) {
        if ($path === $entry || str_starts_with($path, rtrim($entry, '/') . '/')) {
          return FALSE;
        }
      }
      return TRUE;
    }));
  }

}
