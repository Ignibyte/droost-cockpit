<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Schema;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Whether the cockpit is up and its schema is this code's. Needs no token.
 */
final class HealthController {

  /**
   * GET /health.
   */
  #[Route('/health', name: 'cockpit_health', methods: ['GET'])]
  public function __invoke(Schema $schema): JsonResponse {
    $pending = $schema->pending();
    return new JsonResponse([
      'ok' => $pending === [],
      'cockpit' => Cockpit::VERSION,
      'pending_migrations' => $pending,
    ], $pending === [] ? 200 : 503);
  }

}
