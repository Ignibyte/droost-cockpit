<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\ToolProviderInterface;
use Droost\Cockpit\Mcp\Args;
use Droost\Cockpit\Mcp\Tool;

/**
 * An extension's MCP tool.
 */
final class HelloTools implements ToolProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function tools(): iterable {
    yield new Tool(
      name: 'release_calendar',
      title: 'Release calendar',
      description: 'The dates of the next releases, which an extension of this cockpit knows.',
      properties: ['after' => ['type' => 'string', 'description' => 'Only releases after this date.']],
      required: [],
      reads: TRUE,
      manager: FALSE,
      run: static fn (Args $args, Seat $seat): array => [
        'next' => '2026-12-01',
        'asked_by' => $seat->name,
        'after' => $args->optionalString('after'),
      ],
    );
  }

}
