<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Gives the cockpit's MCP server tools.
 *
 * The cockpit's own tools come from one of these (CoreTools), and an
 * extension adds its own by having a class that implements this: Symfony
 * finds it. A tool with the name of an earlier one replaces it, and the
 * cockpit's own are first.
 */
#[AutoconfigureTag('cockpit.tool_provider')]
interface ToolProviderInterface {

  /**
   * The tools.
   *
   * @return iterable<\Droost\Cockpit\Mcp\Tool>
   *   Each tool.
   */
  public function tools(): iterable;

}
