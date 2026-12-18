<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

/**
 * What else does what a page's action does: a tool, a command, or nobody.
 *
 * It stands beside the `#[Route]` of a controller method whose route
 * changes something. Whatever a person can do on a page, an agent is to be
 * able to do through an MCP tool or a command, and
 * `Droost\Cockpit\Web\Actions` fails for a route that takes a method other
 * than GET and says none of these:
 *
 * - `tool`: the MCP tool or tools that do the same;
 * - `command`: the command or commands, by the name typed after `cockpit`;
 * - `except`: one of `Actions::EXCEPTIONS`, for what stays a person's. With
 *   a tool beside it, the tool records the person's word and nothing more;
 * - `ticket`: the ticket it waits on, where what does the same is still to
 *   be decided or built.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class Does {

  /**
   * The tools that do the same.
   *
   * @var list<string>
   */
  public readonly array $tools;

  /**
   * The commands that do the same, as typed after `cockpit`.
   *
   * @var list<string>
   */
  public readonly array $commands;

  /**
   * Constructs the declaration.
   *
   * @param string|list<string> $tool
   *   The MCP tool, or tools, that do what the action does.
   * @param string|list<string> $command
   *   The command, or commands: `seat:add` for `cockpit seat:add`.
   * @param string $except
   *   The exception it is, by its name in `Actions::EXCEPTIONS`; '' for
   *   none.
   * @param string $ticket
   *   The ticket it waits on, e.g. TICKET-80; '' for none.
   */
  public function __construct(
    string|array $tool = [],
    string|array $command = [],
    public readonly string $except = '',
    public readonly string $ticket = '',
  ) {
    $this->tools = is_string($tool) ? [$tool] : $tool;
    $this->commands = is_string($command) ? [$command] : $command;
  }

}
