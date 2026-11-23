<?php

/**
 * @file
 * Gives PHPStan the entity manager, so it knows the entities' mapping.
 */

declare(strict_types=1);

use Droost\Cockpit\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__) . '/.env');

$kernel = new Kernel('dev', TRUE);
$kernel->boot();
return $kernel->getContainer()->get('doctrine')->getManager();
