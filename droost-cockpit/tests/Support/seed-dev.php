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
$cockpit = $container->get(Cockpit::class);
$demo = Demo::fill($cockpit, $hash);

// The queue, an answer on record and a session going round in a circle, to
// look at on the pages. Kept out of Demo::fill, which the page tests read.
$project = $cockpit->projects->entity($demo['project']);
$cockpit->queue->setLimits($project, ['at_once' => 3, 'day_budget_usd' => 20, 'run_budget_usd' => 5], $demo['person']);
$cockpit->tickets->update($demo['project'], 'TICKET-5', ['waits_on' => ['TICKET-3']], $demo['person']);
$cockpit->answers->save($project, 'Which theme do the new pages use?', 'harbour_theme', $demo['person']);
$session = $cockpit->sessions->open($demo['agent'], [
  'ticket' => 'TICKET-1',
  'title' => 'TICKET-1 News listing',
  'cwd' => '/Users/chad/Projects/harbour',
  'host' => 'studio.local',
  'model' => 'claude-opus-5-5',
], 5.0);
$id = is_int($session['id']) ? $session['id'] : 0;
$cockpit->sessions->request($demo['agent'], $id, [
  'kind' => 'question',
  'questions' => [
    [
      'question' => 'Which theme do the new pages use?',
      'options' => [['label' => 'olivero'], ['label' => 'harbour_theme']],
    ],
  ],
]);
$step = static fn (string $type, string $summary): array => [
  'type' => $type,
  'at' => gmdate('Y-m-d\TH:i:s\Z'),
  'summary' => $summary,
];
$cockpit->sessions->sync($demo['agent'], $id, [
  'status' => 'running',
  'session_id' => '0f3c9a1e-7b2d-4c55-9e0a-2f6d1b8c4a70',
  'cost_usd' => 1.84,
  'narrator_cost_usd' => 0.012,
  'turns' => 41,
  'last_text' => 'Clearing the cache to see the new template.',
  'journal' => [
    [
      'kind' => 'progress',
      'at' => gmdate('Y-m-d\TH:i:s\Z'),
      'plain' => 'The listing renders through the new template. The pager is next.',
    ],
    [
      'kind' => 'problem',
      'at' => gmdate('Y-m-d\TH:i:s\Z'),
      'plain' => 'The new template is not picked up, and clearing the cache has not helped so far.',
    ],
  ],
  'events' => array_merge(
    [$step('tool', 'Edit web/modules/custom/harbour_news/templates/harbour-news-list.html.twig')],
    array_fill(0, 5, $step('tool', 'Bash ddev drush cr')),
  ),
]);
echo "Demo data is in. Sign in as chad / cockpit.\n";
