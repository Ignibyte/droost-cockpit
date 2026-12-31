<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web;

use Droost\Cockpit\Controller\VaultController;
use Droost\Cockpit\Domain\Jira;
use Droost\Cockpit\Domain\Pages;
use Droost\Cockpit\Extension\Does;
use Droost\Cockpit\Mcp\Tools;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/**
 * Every action the pages offer, and what else does the same.
 *
 * The cockpit is driven by an agent on a person's behalf more than it is
 * browsed, so whatever a person can do on a page, an agent is to be able to
 * do through an MCP tool or a command. This is the check that keeps it so.
 * It reads the router, an extension's routes with the cockpit's own, and
 * for each route that changes something the `#[Does]` beside it; it fails
 * for one that says nothing, for one that names a tool, a command or an
 * exception that is not there, and for an exception nobody uses.
 *
 * A route changes something when it takes a method other than GET and
 * HEAD. A GET that acts declares itself and is then listed too.
 *
 * It is run by a test (ActionsTest), by `cockpit actions`, and by whoever
 * asks this class.
 */
final class Actions {

  /**
   * What stays a person's, or is no page's: each exception and its reason.
   *
   * The first three are the ones the cockpit draws everywhere. Each is
   * used by an action, or the check fails: the list cannot go stale.
   */
  public const EXCEPTIONS = [
    'vault' => 'A person\'s vault is theirs alone: no tool, command or seat reads it, lists it, adds to it, opens an item or removes one, and what it holds never passes through a conversation.',
    'answering' => 'An answer goes to the agent as the person\'s own. The tool named beside it records what the person said; deciding the answer for them is no tool\'s.',
    'deciding' => 'Approving a spec or a plan and accepting a ticket as done are the person\'s decisions. The tool named beside it records their word; no seat decides for them.',
    'credentials' => 'Signing in and out, a person\'s own password, letting an app in and ending its connection prove who a person is: a seat that could do them could become a person.',
    'removing' => 'A person removes, from a page that asks once more. The rule refuses every actor that is not a person, so no tool removes.',
    'told' => 'What an agent is told is a person\'s to change. A person writes an edit of a project\'s AGENTS.md or CLAUDE.md on its Skills page, or withdraws one; the rule refuses every actor that is not a person, so no tool does either, and a person puts the edit into the checkout themselves.',
    'browser' => 'It changes only which project this person\'s browser has open, and keeps nothing: a tool names its project in each call.',
    'program' => 'It is not a page: a program calls it with a seat\'s token (the MCP endpoint, the work-items API, an app\'s sign-in).',
  ];

  /**
   * Controllers every route of which is one exception.
   *
   * A class, or a namespace that ends in a backslash. A route added to one
   * of these is the exception without saying so: nothing of the Vault ever
   * gets a tool, and nothing under the API is a page.
   */
  private const WHOLE = [
    VaultController::class => 'vault',
    'Droost\\Cockpit\\Controller\\Api\\' => 'program',
  ];

  /**
   * The tools a line of the cockpit's environment turns off, and the line.
   */
  private const SWITCHED = [
    'page_write' => 'COCKPIT_PAGES=0',
    'page_rewrite' => 'COCKPIT_PAGES=0',
  ];

  /**
   * The tools there are only when the environment names a Jira account.
   *
   * With none, no project reads Jira, and the action that names one of
   * these answers "not found" for every project.
   */
  public const NEEDS_JIRA = [
    'jira_read' => 'no COCKPIT_JIRA_<NAME>_SITE, _USER and _TOKEN',
  ];

  public function __construct(
    private readonly RouterInterface $router,
    private readonly Tools $tools,
    #[Autowire(service: 'console.command_loader')]
    private readonly CommandLoaderInterface $commands,
    private readonly Pages $pages,
    private readonly Jira $jira,
  ) {}

  /**
   * This cockpit's actions, and what is wrong with them.
   *
   * @return array{actions: list<array{route: string, path: string, methods: list<string>, page: string, tools: list<string>, commands: list<string>, except: string, ticket: string, off: array<string, string>}>, problems: list<string>}
   *   Each action, and one line for each thing that fails the check.
   */
  public function look(): array {
    return self::check(
      $this->router->getRouteCollection(),
      array_keys($this->tools->catalog()),
      array_values($this->commands->getNames()),
      ($this->pages->on() ? [] : self::SWITCHED) + ($this->jira->available() ? [] : self::NEEDS_JIRA),
    );
  }

  /**
   * The actions among some routes, and what is wrong with them.
   *
   * @param \Symfony\Component\Routing\RouteCollection $routes
   *   The routes.
   * @param list<string> $tools
   *   The names of the tools there are.
   * @param list<string> $commands
   *   The names of the console's commands, e.g. cockpit:seat:add.
   * @param array<string, string> $off
   *   Tools that are turned off, each with what turned it off: an action
   *   that names one is said to be turned off, and does not fail.
   * @param array<string, string> $exceptions
   *   The exceptions, each with its reason.
   *
   * @return array{actions: list<array{route: string, path: string, methods: list<string>, page: string, tools: list<string>, commands: list<string>, except: string, ticket: string, off: array<string, string>}>, problems: list<string>}
   *   Each action, and one line for each thing that fails the check.
   */
  public static function check(RouteCollection $routes, array $tools, array $commands, array $off = [], array $exceptions = self::EXCEPTIONS): array {
    $actions = [];
    $problems = [];
    $used = [];
    foreach ($routes as $name => $route) {
      // The framework's own: its profiler and its error pages.
      if (str_starts_with((string) $name, '_')) {
        continue;
      }
      $methods = array_values($route->getMethods());
      $acts = $methods === [] || array_diff($methods, ['GET', 'HEAD']) !== [];
      $controller = $route->getDefault('_controller');
      $page = is_string($controller) ? $controller : '';
      $does = self::declared($page);
      if ($does === NULL && !$acts) {
        continue;
      }
      $where = sprintf('%s %s (route %s, %s)', $methods === [] ? 'ANY' : implode('|', $methods), $route->getPath(), $name, $page === '' ? 'no controller method' : $page);
      $action = [
        'route' => (string) $name,
        'path' => $route->getPath(),
        'methods' => $methods,
        'page' => $page,
        'tools' => [],
        'commands' => [],
        'except' => '',
        'ticket' => '',
        'off' => [],
      ];
      if ($does === NULL) {
        $whole = self::whole($page);
        if ($whole === NULL) {
          $problems[] = sprintf(
            '%s changes something and does not say what else does the same. Write a tool or a command that does it and name it beside the route: #[Does(tool: \'…\')] or #[Does(command: \'…\')]. If it stays a person\'s, name the exception: #[Does(except: \'…\')], one of %s. If it waits on a decision, name its ticket: #[Does(ticket: \'…\')]. docs/extending.md says more under "Say what else does what a page does".',
            $where,
            implode(', ', array_keys($exceptions)),
          );
          $actions[] = $action;
          continue;
        }
        $does = new Does(except: $whole);
      }
      $action['tools'] = $does->tools;
      $action['commands'] = $does->commands;
      $action['except'] = $does->except;
      $action['ticket'] = $does->ticket;
      if ($does->tools === [] && $does->commands === [] && $does->except === '' && $does->ticket === '') {
        $problems[] = sprintf('%s has a #[Does] that names nothing: give it a tool, a command, an exception or a ticket.', $where);
      }
      foreach ($does->tools as $tool) {
        if (in_array($tool, $tools, TRUE)) {
          continue;
        }
        if (isset($off[$tool])) {
          $action['off'][$tool] = $off[$tool];
          continue;
        }
        $problems[] = sprintf('%s names the tool %s, and the cockpit has no such tool.', $where, $tool);
      }
      foreach ($does->commands as $command) {
        if (!in_array('cockpit:' . $command, $commands, TRUE)) {
          $problems[] = sprintf('%s names the command %s, and there is no `cockpit %s`.', $where, $command, $command);
        }
      }
      if ($does->except !== '') {
        if (isset($exceptions[$does->except])) {
          $used[$does->except] = TRUE;
        }
        else {
          $problems[] = sprintf('%s names the exception %s, which is not in the list (Actions::EXCEPTIONS): %s.', $where, $does->except, implode(', ', array_keys($exceptions)));
        }
      }
      if ($does->ticket !== '' && preg_match('/^[A-Z][A-Z0-9]*-\d+$/', $does->ticket) !== 1) {
        $problems[] = sprintf('%s names the ticket %s, which is not a ticket\'s id (TICKET-80).', $where, $does->ticket);
      }
      $actions[] = $action;
    }
    foreach (array_keys($exceptions) as $exception) {
      if (!isset($used[$exception])) {
        $problems[] = sprintf('The exception %s is in the list (Actions::EXCEPTIONS) and no action is it: take it out of the list, or name it beside the action it was written for.', $exception);
      }
    }
    return ['actions' => $actions, 'problems' => $problems];
  }

  /**
   * The tickets some actions wait on that are not open in a folder.
   *
   * For a checkout that keeps its tickets as files, as the cockpit's own
   * does: a ticket an action waits on that was closed, or never filed,
   * leaves the action with nothing that does the same and nobody deciding.
   *
   * @param list<array<string, mixed>> $actions
   *   The actions, as check() answers them.
   * @param string $folder
   *   The folder of open tickets, each a file `<id>-<words>.md`.
   *
   * @return list<string>
   *   One line for each ticket that is not there.
   */
  public static function unfiled(array $actions, string $folder): array {
    $missing = [];
    foreach ($actions as $action) {
      $ticket = is_string($action['ticket'] ?? NULL) ? $action['ticket'] : '';
      if ($ticket === '') {
        continue;
      }
      $found = glob(rtrim($folder, '/') . '/' . $ticket . '-*.md');
      if ($found === FALSE || $found === []) {
        $missing[] = sprintf('The route %s waits on %s, and no open ticket in %s has that id: give the action a tool, a command or an exception, or file the ticket.', is_string($action['route'] ?? NULL) ? $action['route'] : '', $ticket, $folder);
      }
    }
    return $missing;
  }

  /**
   * What a controller method declares, or NULL when it declares nothing.
   */
  private static function declared(string $page): ?Does {
    [$class, $method] = array_pad(explode('::', $page, 2), 2, '__invoke');
    if (!class_exists($class) || !method_exists($class, $method)) {
      return NULL;
    }
    $attributes = new \ReflectionMethod($class, $method)->getAttributes(Does::class);
    return $attributes === [] ? NULL : $attributes[0]->newInstance();
  }

  /**
   * The exception a controller is as a whole, or NULL.
   */
  private static function whole(string $page): ?string {
    $class = explode('::', $page, 2)[0];
    foreach (self::WHOLE as $holder => $exception) {
      if ($class === $holder || (str_ends_with($holder, '\\') && str_starts_with($class, $holder))) {
        return $exception;
      }
    }
    return NULL;
  }

}
