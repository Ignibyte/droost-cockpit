<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use PHPUnit\Framework\TestCase;

/**
 * The cockpit's version is one number, and this release's.
 *
 * `/health`, `cockpit status`, the MCP server and the runner all say
 * `Cockpit::VERSION` (KernelTest holds `/health` to it). What is held here
 * is the number itself, which a release changes in this file too, and that
 * the README and the supervisor say the same one. No database.
 */
final class VersionTest extends TestCase {

  /**
   * The version of this release.
   */
  private const RELEASE = '0.5.0';

  /**
   * The constant is this release's number.
   */
  public function testTheCockpitsVersionIsThisRelease(): void {
    // Read as a value: compared as two literals, an analyser calls the
    // assertion always true, and it is true only until a release.
    self::assertSame(self::RELEASE, new \ReflectionClassConstant(Cockpit::class, 'VERSION')->getValue());
  }

  /**
   * The README's sentence and the supervisor's package say the constant.
   */
  public function testTheReadmeAndTheSupervisorSayTheCockpitsVersion(): void {
    $app = dirname(__DIR__);

    $readme = (string) file_get_contents(dirname($app) . '/README.md');
    self::assertSame(1, preg_match('/This is version (\d+\.\d+\.\d+)/', $readme, $said), 'the README says a version');
    self::assertSame(Cockpit::VERSION, $said[1], 'the README says the cockpit\'s version');

    $package = json_decode((string) file_get_contents($app . '/supervisor/package.json'), TRUE);
    self::assertIsArray($package);
    self::assertSame(Cockpit::VERSION, $package['version'] ?? NULL, 'the supervisor\'s package.json says the cockpit\'s version');
  }

}
