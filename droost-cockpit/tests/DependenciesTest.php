<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the lock file holds: the releases that closed the advisories.
 *
 * `composer audit --locked` asks Packagist for today's advisories, so no
 * suite can hold it. What a file can say is held here: each package an
 * audit named on 2026-12-17 is locked at or above the first release its
 * advisories do not name, and the update that took them there changed
 * nothing that is required.
 */
final class DependenciesTest extends TestCase {

  /**
   * The keys of `composer.json` Composer hashes into the lock file.
   */
  private const HASHED = [
    'name', 'version', 'require', 'require-dev', 'conflict', 'replace', 'provide',
    'minimum-stability', 'prefer-stable', 'repositories', 'extra',
  ];

  /**
   * A file of the app's folder, decoded.
   *
   * @return array<string, mixed>
   *   What the file holds.
   */
  private static function json(string $file): array {
    $decoded = json_decode((string) file_get_contents(dirname(__DIR__) . '/' . $file), TRUE, 512, JSON_THROW_ON_ERROR);
    self::assertIsArray($decoded);
    $held = [];
    foreach ($decoded as $key => $value) {
      $held[(string) $key] = $value;
    }
    return $held;
  }

  /**
   * One section of such a file whose values are words: a name and a string.
   *
   * @param array<string, mixed> $json
   *   The file, decoded.
   * @param string $section
   *   The section's key.
   *
   * @return array<string, string>
   *   The section; empty when the file has none.
   */
  private static function words(array $json, string $section): array {
    $words = [];
    foreach (is_array($json[$section] ?? NULL) ? $json[$section] : [] as $key => $value) {
      if (is_string($value)) {
        $words[(string) $key] = $value;
      }
    }
    return $words;
  }

  /**
   * The version the lock file holds of each package, by name.
   *
   * @return array<string, string>
   *   Each version, without a leading v.
   */
  private static function locked(): array {
    $lock = self::json('composer.lock');
    $versions = [];
    foreach (['packages', 'packages-dev'] as $list) {
      self::assertIsArray($lock[$list]);
      foreach ($lock[$list] as $package) {
        self::assertIsArray($package);
        self::assertIsString($package['name']);
        self::assertIsString($package['version']);
        $versions[$package['name']] = ltrim($package['version'], 'v');
      }
    }
    return $versions;
  }

  /**
   * The sixteen packages and the first release no advisory of theirs names.
   *
   * @return iterable<string, array{string, string}>
   *   A package's name and its floor.
   */
  public static function floors(): iterable {
    $symfony = [
      'http-foundation', 'http-kernel', 'cache', 'security-bundle', 'security-http',
      'security-core', 'http-client', 'routing', 'framework-bundle', 'monolog-bridge',
      'error-handler', 'dom-crawler', 'browser-kit',
    ];
    foreach ($symfony as $component) {
      yield 'symfony/' . $component => ['symfony/' . $component, '7.4.27'];
    }
    yield 'symfony/doctrine-bridge' => ['symfony/doctrine-bridge', '7.4.24'];
    yield 'twig/twig' => ['twig/twig', '3.31.1'];
    yield 'league/commonmark' => ['league/commonmark', '2.10.9'];
  }

  /**
   * A package an audit named is locked where its advisories end, or above.
   */
  #[DataProvider('floors')]
  public function testPackageIsLockedAtOrAboveTheReleaseThatClosedItsAdvisories(string $package, string $floor): void {
    $locked = self::locked();

    self::assertArrayHasKey($package, $locked);
    self::assertTrue(
      version_compare($locked[$package], $floor, '>='),
      sprintf('%s is locked at %s, under %s: its advisories are open again', $package, $locked[$package], $floor),
    );
  }

  /**
   * The floors are sixteen packages, each once.
   */
  public function testFloorsAreTheSixteenPackagesTheAuditNamed(): void {
    self::assertCount(16, iterator_to_array(self::floors()));
  }

  /**
   * Symfony stays in 7.4, Twig in 3 and commonmark in 2.10.
   */
  public function testEachFamilyStaysInTheBranchThatIsRequired(): void {
    $json = self::json('composer.json');
    $required = self::words($json, 'require') + self::words($json, 'require-dev');
    $locked = self::locked();
    self::assertSame('7.4.*', $required['symfony/framework-bundle']);
    self::assertSame('^2.10', $required['league/commonmark']);

    foreach (array_keys(iterator_to_array(self::floors())) as $package) {
      if (str_starts_with($package, 'symfony/')) {
        self::assertStringStartsWith('7.4.', $locked[$package], $package);
      }
    }
    foreach ($required as $package => $constraint) {
      if ($constraint === '7.4.*') {
        self::assertStringStartsWith('7.4.', $locked[$package], $package);
      }
    }
    self::assertStringStartsWith('3.', $locked['twig/twig']);
    self::assertStringStartsWith('2.10.', $locked['league/commonmark']);
  }

  /**
   * The lock file is the lock of this `composer.json`, with sodium asked for.
   */
  public function testLockFileIsOfWhatIsRequiredAndStillAsksForSodium(): void {
    $lock = self::json('composer.lock');
    $json = self::json('composer.json');

    self::assertSame('*', self::words($lock, 'platform')['ext-sodium'] ?? NULL);

    // Composer's own hash: the keys that decide what is installed, sorted.
    $hashed = array_intersect_key($json, array_flip(self::HASHED));
    $config = $json['config'] ?? NULL;
    if (is_array($config) && isset($config['platform'])) {
      $hashed['config'] = ['platform' => $config['platform']];
    }
    ksort($hashed);
    self::assertSame(
      hash('md5', (string) json_encode($hashed)),
      $lock['content-hash'],
      'composer.json requires something the lock file was not written for',
    );
  }

  /**
   * The design document names each of the sixteen and where it went.
   */
  public function testDesignDocumentSaysWhichVersionsMoved(): void {
    $design = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/design.md');
    $start = strpos($design, '**The patch releases that close what a dependency audit named**');
    self::assertNotFalse($start, 'the entry is not in docs/design.md');
    $entry = substr($design, $start, (int) strpos($design, "\n**", $start + 2) - $start);

    foreach (array_keys(iterator_to_array(self::floors())) as $package) {
      self::assertMatchesRegularExpression(
        '/`' . preg_quote($package, '/') . '` \| [\d.]+ \| [\d.]+ \| \S/',
        $entry,
        $package . ' has no row with the version it left, the one it reached and what that closed',
      );
    }
  }

}
