<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\Entity\Seat;

/**
 * One tool a desktop app or an agent can call through MCP.
 *
 * An extension adds tools by giving the cockpit a ToolProviderInterface.
 */
final class Tool {

  /**
   * Constructs a tool.
   *
   * @param string $name
   *   Its name: lower case words joined by underscores, e.g. ticket_list.
   * @param string $title
   *   A few words a person reads in the desktop app.
   * @param string $description
   *   What it does and when to use it, written for the model that calls it.
   * @param array<string, array<string, mixed>> $properties
   *   Its arguments, each a JSON Schema.
   * @param list<string> $required
   *   The arguments it cannot do without.
   * @param bool $reads
   *   Whether it only reads. A desktop app lets such a tool run without
   *   asking the person each time.
   * @param bool $manager
   *   Whether only a manager's seat has it.
   * @param \Closure(Args, Seat): array<array-key, mixed> $run
   *   What it does. It answers an array, which the cockpit writes as JSON;
   *   to refuse, it throws a CockpitError, whose line the caller is told.
   * @param string $refusal
   *   For a manager's tool: what an agent's seat is told when it calls it,
   *   one line. '' for the cockpit's own words, which speak of tickets.
   */
  public function __construct(
    public readonly string $name,
    public readonly string $title,
    public readonly string $description,
    public readonly array $properties,
    public readonly array $required,
    public readonly bool $reads,
    public readonly bool $manager,
    public readonly \Closure $run,
    public readonly string $refusal = '',
  ) {}

  /**
   * Runs the tool.
   *
   * @return array<array-key, mixed>
   *   What it answers.
   */
  public function call(Args $args, Seat $seat): array {
    return ($this->run)($args, $seat);
  }

}
