<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\ToolProviderInterface;
use Droost\Cockpit\Mcp\Args;
use Droost\Cockpit\Mcp\Tool;

/**
 * The extension's MCP tool, which names its project in `project`.
 */
final class OfficeTools implements ToolProviderInterface {

  /**
   * Each call that reached the tool, as "seat project"; '' for none named.
   *
   * @var list<string>
   */
  public array $called = [];

  /**
   * {@inheritdoc}
   */
  public function tools(): iterable {
    yield new Tool(
      name: 'office_hours',
      title: 'Office hours',
      description: 'When a project\'s office is open, which an extension for some projects knows.',
      properties: ['project' => ['type' => 'string', 'description' => 'The project\'s slug.']],
      required: [],
      reads: TRUE,
      manager: FALSE,
      run: function (Args $args, Seat $seat): array {
        $this->called[] = trim($seat->name . ' ' . ($args->optionalString('project') ?? ''));
        return ['opens' => '09:00'];
      },
    );
  }

}
