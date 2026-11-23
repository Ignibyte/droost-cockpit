<?php

/**
 * @file
 * Fills the DEVELOPMENT database with the demo, to look at the pages.
 *
 * Run: php tests/Support/seed-dev.php (it empties the dev database first).
 * Sign in as chad / cockpit.
 */

declare(strict_types=1);

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Schema;
use Droost\Cockpit\Kernel;
use Droost\Cockpit\Tests\Support\Demo;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__, 2) . '/.env');

$kernel = new Kernel('dev', TRUE);
$kernel->boot();
$container = $kernel->getContainer();
$doctrine = $container->get('doctrine');
$connection = $doctrine->getConnection();
$connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
foreach ($connection->fetchFirstColumn('SHOW TABLES') as $table) {
  if ($table !== 'doctrine_migration_versions') {
    $connection->executeStatement('TRUNCATE TABLE `' . $table . '`');
  }
}
$connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
$container->get(Schema::class)->migrate();
$hash = password_hash('cockpit', PASSWORD_BCRYPT);
Demo::fill($container->get(Cockpit::class), $hash);
echo "Demo data is in. Sign in as chad / cockpit.\n";
