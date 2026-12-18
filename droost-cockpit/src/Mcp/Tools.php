<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Entity\Seat;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Every tool the cockpit's MCP server has, from every provider.
 */
final class Tools {

  /**
   * Arguments a tool took once, each with what a caller that gives it is told.
   */
  private const GONE = [
    'queue_limits' => ['run_budget_usd' => Queue::NO_RUN_BUDGET],
  ];

  /**
   * The tools, by name; NULL until first asked for.
   *
   * @var array<string, \Droost\Cockpit\Mcp\Tool>|null
   */
  private ?array $catalog = NULL;

  /**
   * Constructs the registry.
   *
   * @param iterable<\Droost\Cockpit\Extension\ToolProviderInterface> $providers
   *   The providers, the cockpit's own first.
   */
  public function __construct(
    #[AutowireIterator('cockpit.tool_provider', defaultPriorityMethod: 'priority')]
    private readonly iterable $providers,
  ) {}

  /**
   * Whether there is a tool by a name, for any seat.
   */
  public function exists(string $name): bool {
    return isset($this->catalog()[$name]);
  }

  /**
   * Whether a seat has a tool.
   */
  public function has(string $name, Seat $seat): bool {
    $tool = $this->catalog()[$name] ?? NULL;
    return $tool !== NULL && ($seat->isManager() || !$tool->manager);
  }

  /**
   * Every tool, by name.
   *
   * @return array<string, \Droost\Cockpit\Mcp\Tool>
   *   The tools.
   */
  public function catalog(): array {
    if ($this->catalog === NULL) {
      $this->catalog = [];
      foreach ($this->providers as $provider) {
        foreach ($provider->tools() as $tool) {
          $this->catalog[$tool->name] = $tool;
        }
      }
    }
    return $this->catalog;
  }

  /**
   * The tools a seat has, as tools/list answers them.
   *
   * @return list<array<string, mixed>>
   *   Each tool's name, title, description, input schema and annotations.
   */
  public function definitions(Seat $seat): array {
    $definitions = [];
    foreach ($this->catalog() as $name => $tool) {
      if (!$this->has($name, $seat)) {
        continue;
      }
      $definitions[] = [
        'name' => $name,
        'title' => $tool->title,
        'description' => $tool->description,
        'inputSchema' => [
          'type' => 'object',
          'properties' => $tool->properties === [] ? new \stdClass() : $tool->properties,
          'required' => $tool->required,
          'additionalProperties' => FALSE,
        ],
        'annotations' => [
          'title' => $tool->title,
          'readOnlyHint' => $tool->reads,
          'destructiveHint' => FALSE,
          'idempotentHint' => $tool->reads,
          'openWorldHint' => FALSE,
        ],
      ];
    }
    return $definitions;
  }

  /**
   * Runs a tool for a seat.
   *
   * @param string $name
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who calls it.
   *
   * @return array<array-key, mixed>
   *   What it answers.
   */
  public function call(string $name, array $arguments, Seat $seat): array {
    if (!$this->has($name, $seat)) {
      $refusal = isset($this->catalog()[$name]) ? $this->catalog()[$name]->refusal : '';
      throw CockpitError::forbidden($refusal !== '' ? $refusal : sprintf('%s is a manager\'s tool, and yours is an agent\'s seat. A ticket moves on its run\'s events (droost run --ticket=<id>), and a person does the rest from their own seat: say what you need in a comment on the ticket.', $name));
    }
    $tool = $this->catalog()[$name];
    foreach (array_keys($arguments) as $given) {
      if (!isset($tool->properties[$given])) {
        // An argument the tool took once is refused with where what it set
        // went, not only with the list of what the tool takes now.
        if (isset(self::GONE[$name][$given])) {
          throw CockpitError::invalid(self::GONE[$name][$given]);
        }
        throw CockpitError::invalid(sprintf('%s takes %s, not "%s".', $name, $tool->properties === [] ? 'no arguments' : implode(', ', array_keys($tool->properties)), $given));
      }
    }
    return $tool->call(new Args($arguments), $seat);
  }

}
