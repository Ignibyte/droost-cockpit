<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Controller\VaultController;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Mcp\Tools;
use Droost\Cockpit\Tests\Extension\CalendarController;
use Droost\Cockpit\Tests\Support\ActionPages;
use Droost\Cockpit\Web\Actions;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/**
 * Every action a page offers has a tool or a command (TICKET-76).
 *
 * The check itself, over the cockpit's own routes and over stand-ins; the
 * two tools and the command that filled what the check found; and what the
 * documents say of it.
 */
final class ActionsTest extends CockpitTestCase {

  use Checkout;

  /**
   * What each of the cockpit's own actions declares, by its route.
   *
   * The tools, then the commands, then the exception, then the ticket. The
   * Vault's and the API's routes are not here: each is its controller's
   * exception as a whole.
   */
  private const INVENTORY = [
    'cockpit_account' => '||credentials|',
    'cockpit_account_connection_end' => '||credentials|',
    'cockpit_agent_agent' => '|seat:agent||',
    'cockpit_agent_limit' => '|seat:limit||',
    'cockpit_agent_new' => '|seat:add||',
    'cockpit_agent_remove' => '|seat:revoke||',
    'cockpit_agent_token' => '|seat:token||',
    'cockpit_extension_off' => '|extension:off||',
    'cockpit_extension_on' => '|extension:on||',
    'cockpit_knowledge_new' => 'knowledge_add|||',
    'cockpit_limits' => '|||TICKET-80',
    'cockpit_login' => '||credentials|',
    'cockpit_login_once' => '||credentials|',
    'cockpit_logout' => '||credentials|',
    'cockpit_oauth_authorize' => '||credentials|',
    'cockpit_page_edit' => 'page_rewrite|||',
    'cockpit_page_new' => 'page_write|||',
    'cockpit_page_remove' => '||removing|',
    'cockpit_person_password' => '|user:password||',
    'cockpit_project_add' => 'project_create|project:add||',
    'cockpit_project_remove' => '||removing|',
    'cockpit_question_answer' => 'question_answer||answering|',
    'cockpit_question_record_add' => 'record_save|||',
    'cockpit_question_record_retire' => 'record_save|||',
    'cockpit_queue_hold' => 'queue_limits|||',
    'cockpit_queue_place' => 'queue_place|||',
    'cockpit_request_answer' => 'request_answer||answering|',
    'cockpit_request_overrule' => 'request_overrule|||',
    'cockpit_session_command' => 'session_command|||',
    'cockpit_settings_about' => 'project_update|||',
    'cockpit_settings_first_prompt' => 'queue_limits|||',
    'cockpit_settings_jira' => '|project:jira||',
    'cockpit_settings_limits' => 'queue_limits|||',
    'cockpit_settings_member_add' => '|member:add||',
    'cockpit_settings_member_remove' => '|member:remove||',
    'cockpit_skills_edit' => '||told|',
    'cockpit_skills_withdraw' => '||told|',
    'cockpit_spec_edit' => 'spec_save|||',
    'cockpit_spec_mark' => 'spec_mark||deciding|',
    'cockpit_spec_new' => 'spec_save|||',
    'cockpit_spec_remove' => '||removing|',
    'cockpit_switch' => '||browser|',
    'cockpit_ticket_assign' => 'ticket_assign|||',
    'cockpit_ticket_comment' => 'ticket_comment|||',
    'cockpit_ticket_diff_read' => 'ticket_diff_read|ticket:diff||',
    'cockpit_ticket_edit' => 'ticket_update|||',
    'cockpit_ticket_move' => 'ticket_move||deciding|',
    'cockpit_ticket_new' => 'ticket_create|||',
    'cockpit_ticket_remove' => '||removing|',
    'cockpit_tickets_jira_read' => 'jira_read|jira:read||',
    'cockpit_todo_done' => 'todo_done|||',
    'cockpit_todo_edit' => 'todo_edit|||',
    'cockpit_todo_new' => 'todo_add|||',
    'cockpit_todo_remove' => '||removing|',
    'cockpit_todo_reopen' => 'todo_reopen|||',
  ];

  /**
   * The question an agent asks in these tests.
   */
  private const ASKED = 'Which theme do the new pages use?';

  /**
   * The check over the cockpit's routes and some stand-ins beside them.
   *
   * @param array<string, array{string, list<string>, string}> $more
   *   For each route to add, by its name: its path, its methods and the
   *   controller method that answers it.
   * @param array<string, string>|null $exceptions
   *   The exceptions; NULL for the check's own.
   *
   * @return array{actions: array<string, array<string, mixed>>, problems: list<string>}
   *   The actions by their route, and what fails.
   */
  private function check(array $more = [], ?array $exceptions = NULL): array {
    $routes = new RouteCollection();
    $routes->addCollection(clone self::service(RouterInterface::class)->getRouteCollection());
    foreach ($more as $name => [$path, $methods, $controller]) {
      $routes->add($name, new Route($path, ['_controller' => $controller], methods: $methods));
    }
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $commands = array_keys(new Application($kernel)->all('cockpit'));
    $tools = array_keys(self::service(Tools::class)->catalog());
    // No test's environment names a Jira account, so the one tool that
    // needs one is not there: it is said to be off, as the cockpit says it.
    $look = $exceptions === NULL
      ? Actions::check($routes, $tools, $commands, Actions::NEEDS_JIRA)
      : Actions::check($routes, $tools, $commands, Actions::NEEDS_JIRA, $exceptions);
    return ['actions' => array_column($look['actions'], NULL, 'route'), 'problems' => $look['problems']];
  }

  /**
   * One action's declaration as INVENTORY writes it.
   *
   * @param array<string, mixed> $action
   *   The action.
   */
  private static function declared(array $action): string {
    $list = static fn (mixed $names): string => implode(',', array_filter(is_array($names) ? $names : [], is_string(...)));
    return implode('|', [
      $list($action['tools']),
      $list($action['commands']),
      self::words($action['except']),
      self::words($action['ticket']),
    ]);
  }

  /**
   * Calls a tool as a seat.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who calls.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array{error: bool, text: string, data: array<array-key, mixed>}
   *   Whether it was refused, what it said, and that decoded when it is
   *   JSON.
   */
  private function tool(Seat $seat, string $tool, array $arguments = []): array {
    $answer = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => $tool, 'arguments' => $arguments],
    ], $seat);
    $text = self::words(self::dig($answer, 'result', 'content', 0, 'text'));
    $data = json_decode($text, TRUE);
    return [
      'error' => self::dig($answer, 'result', 'isError') === TRUE,
      'text' => $text,
      'data' => is_array($data) ? $data : [],
    ];
  }

  /**
   * A session that asked a question the record answered by itself.
   *
   * @return array{project: int, agent: \Droost\Cockpit\Entity\Seat, session: int, request: int}
   *   The project, the agent's seat, the session and the request the
   *   record answered.
   */
  private function answeredFromRecord(): array {
    $project = $this->project();
    $agent = $this->agent($project);
    $person = $this->member();
    $this->cockpit->tickets->create($project, 'Add the news page', 'feature', 'A page that lists the news.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $person);
    $given = $this->cockpit->queue->next($agent, ['session' => ['cwd' => '/work/site']]);
    $session = self::whole(self::dig($given, 'session', 'id'));
    $this->cockpit->answers->save($this->cockpit->projects->entity($project), self::ASKED, 'Olivero', $person);
    return ['project' => $project, 'agent' => $agent, 'session' => $session, 'request' => $this->ask($agent, $session)];
  }

  /**
   * Raises the question in a session, and answers the request's id.
   */
  private function ask(Seat $agent, int $session, string $question = self::ASKED): int {
    return self::whole($this->cockpit->sessions->request($agent, $session, [
      'kind' => 'question',
      'questions' => [
        [
          'question' => $question,
          'options' => [['label' => 'Olivero'], ['label' => 'The site\'s own']],
          'multiSelect' => FALSE,
        ],
      ],
    ])['id']);
  }

  /**
   * Starts the cockpit again with a line of its environment set.
   *
   * @param string $name
   *   The variable.
   * @param string $value
   *   What it is set to.
   * @param \Closure(): void $then
   *   What to do in the cockpit that has it.
   */
  private function with(string $name, string $value, \Closure $then): void {
    $was = [$_SERVER[$name] ?? NULL, $_ENV[$name] ?? NULL];
    try {
      self::ensureKernelShutdown();
      $_SERVER[$name] = $_ENV[$name] = $value;
      static::createClient();
      $this->cockpit = self::service(Cockpit::class);
      $then();
    }
    finally {
      unset($_SERVER[$name], $_ENV[$name]);
      if ($was[0] !== NULL) {
        $_SERVER[$name] = $was[0];
      }
      if ($was[1] !== NULL) {
        $_ENV[$name] = $was[1];
      }
      self::ensureKernelShutdown();
    }
  }

  /**
   * Runs `cockpit <words>` and answers its exit code and its two streams.
   *
   * @param list<string> $argv
   *   The words after `cockpit`, arguments in the command's own order.
   *
   * @return array{exit: int, out: string, err: string}
   *   What it answered.
   */
  private function cockpit(array $argv): array {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $application = new Application($kernel);
    $application->setAutoExit(FALSE);
    $name = 'cockpit:' . array_shift($argv);
    $names = array_keys($application->find($name)->getNativeDefinition()->getArguments());
    $input = ['command' => $name];
    foreach ($argv as $word) {
      $input[(string) array_shift($names)] = $word;
    }
    $tester = new ApplicationTester($application);
    $exit = $tester->run($input, ['capture_stderr_separately' => TRUE, 'interactive' => FALSE]);
    return ['exit' => $exit, 'out' => $tester->getDisplay(), 'err' => $tester->getErrorOutput()];
  }

  /**
   * The check lists each route that changes something, and only those.
   */
  public function testCheckListsEveryRouteThatChangesSomething(): void {
    $look = self::service(Actions::class)->look();
    $listed = array_column($look['actions'], NULL, 'route');

    $expected = [];
    foreach (self::service(RouterInterface::class)->getRouteCollection() as $name => $route) {
      $methods = $route->getMethods();
      if (!str_starts_with($name, '_') && ($methods === [] || array_diff($methods, ['GET', 'HEAD']) !== [])) {
        $expected[$name] = [$route->getPath(), $methods, $route->getDefault('_controller')];
      }
    }
    // The one GET that acts says so, and is listed with the rest.
    $expected['cockpit_login_once'] = [
      '/login/once/{token}',
      ['GET'],
      'Droost\Cockpit\Controller\SecurityController::once',
    ];
    ksort($expected);
    $found = array_map(static fn (array $action): array => [$action['path'], $action['methods'], $action['page']], $listed);
    ksort($found);

    self::assertGreaterThan(60, count($expected));
    self::assertSame($expected, $found);
    foreach ($listed as $name => $action) {
      self::assertMatchesRegularExpression('/^Droost\\\\Cockpit\\\\Controller\\\\[A-Za-z\\\\]+(::[A-Za-z_]+)?$/', $action['page'], $name . ' names the controller method that answers it');
      self::assertStringStartsNotWith('_', $name, 'the framework\'s own routes are left out');
    }
    // A page that only shows is no action.
    foreach (['cockpit_dashboard', 'cockpit_tickets', 'cockpit_vault', 'cockpit_health', 'release_calendar'] as $shows) {
      self::assertArrayNotHasKey($shows, $listed);
    }
  }

  /**
   * An action that says nothing fails, and the failure says what to do.
   */
  public function testActionThatSaysNothingFails(): void {
    $fine = $this->check(['stand_in_covered' => ['/stand-in/covered', ['POST'], ActionPages::class . '::covered']]);
    self::assertSame([], $fine['problems']);
    self::assertSame('ticket_move|seat:add||', self::declared($fine['actions']['stand_in_covered']));

    $silent = ['/p/{project}/stand-in', ['GET', 'POST'], ActionPages::class . '::silent'];
    $look = $this->check(['stand_in_silent' => $silent]);

    self::assertCount(1, $look['problems']);
    self::assertSame(
      'GET|POST /p/{project}/stand-in (route stand_in_silent, Droost\Cockpit\Tests\Support\ActionPages::silent) changes something and does not say what else does the same.'
      . ' Write a tool or a command that does it and name it beside the route: #[Does(tool: \'…\')] or #[Does(command: \'…\')].'
      . ' If it stays a person\'s, name the exception: #[Does(except: \'…\')], one of vault, answering, deciding, credentials, removing, told, browser, program.'
      . ' If it waits on a decision, name its ticket: #[Does(ticket: \'…\')].'
      . ' docs/extending.md says more under "Say what else does what a page does".',
      $look['problems'][0],
    );
    self::assertSame('|||', self::declared($look['actions']['stand_in_silent']), 'it is listed, with nothing beside it');

    // Any method but GET and HEAD is one that changes something; a route
    // that names no method takes them all.
    foreach ([['PUT'], ['DELETE'], ['PATCH'], []] as $methods) {
      self::assertCount(1, $this->check(['stand_in_silent' => ['/stand-in', $methods, ActionPages::class . '::silent']])['problems'], implode('|', $methods));
    }
    // A page that only shows says nothing and is not asked to; one that
    // acts on a GET says so, and is listed.
    $shows = $this->check([
      'stand_in_shows' => ['/stand-in', ['GET', 'HEAD'], ActionPages::class . '::silent'],
      'stand_in_acts' => ['/stand-in/act', ['GET'], ActionPages::class . '::acts'],
    ]);
    self::assertSame([], $shows['problems']);
    self::assertArrayNotHasKey('stand_in_shows', $shows['actions']);
    self::assertSame('||browser|', self::declared($shows['actions']['stand_in_acts']));
  }

  /**
   * A tool, a command or an exception that is not there fails, by name.
   */
  public function testDeclarationThatNamesWhatIsNotThereFails(): void {
    $at = static fn (string $method): string => sprintf('POST /stand-in (route stand_in, %s::%s)', ActionPages::class, $method);
    $problems = function (string $method): array {
      $route = ['/stand-in', ['POST'], ActionPages::class . '::' . $method];
      return $this->check(['stand_in' => $route])['problems'];
    };

    self::assertSame([$at('noSuchTool') . ' names the tool ticket_teleport, and the cockpit has no such tool.'], $problems('noSuchTool'));
    self::assertSame([$at('noSuchCommand') . ' names the command ticket:teleport, and there is no `cockpit ticket:teleport`.'], $problems('noSuchCommand'));
    self::assertSame([$at('noSuchException') . ' names the exception whim, which is not in the list (Actions::EXCEPTIONS): vault, answering, deciding, credentials, removing, told, browser, program.'], $problems('noSuchException'));
    self::assertSame([$at('noSuchTicket') . ' names the ticket later, which is not a ticket\'s id (TICKET-80).'], $problems('noSuchTicket'));
    self::assertSame([$at('hollow') . ' has a #[Does] that names nothing: give it a tool, a command, an exception or a ticket.'], $problems('hollow'));
  }

  /**
   * The exceptions are one list, each with its reason, and none is unused.
   */
  public function testExceptionsAreOneListAndNoneIsUnused(): void {
    // Read as the check's source has it, and not as the analyser knows it.
    $list = new \ReflectionClassConstant(Actions::class, 'EXCEPTIONS')->getValue();
    self::assertIsArray($list);
    self::assertSame(['vault', 'answering', 'deciding', 'credentials', 'removing', 'told', 'browser', 'program'], array_keys($list));
    foreach ($list as $name => $reason) {
      self::assertGreaterThan(60, strlen(self::words($reason)), $name . ' says why');
    }
    $used = array_unique(array_filter(array_map(static fn (array $action): string => self::words($action['except']), $this->check()['actions'])));
    sort($used);
    $all = array_keys(Actions::EXCEPTIONS);
    sort($all);
    self::assertSame($all, $used, 'each is some action\'s');

    $stale = $this->check([], Actions::EXCEPTIONS + ['whim' => 'A reason nobody needs.']);

    self::assertSame(['The exception whim is in the list (Actions::EXCEPTIONS) and no action is it: take it out of the list, or name it beside the action it was written for.'], $stale['problems']);
  }

  /**
   * The cockpit's own routes pass, and each says what the inventory has.
   */
  public function testCockpitsOwnActionsAreAsInventoried(): void {
    $look = $this->check();

    self::assertSame([], $look['problems']);
    $declared = [];
    $vault = 0;
    $api = 0;
    foreach ($look['actions'] as $name => $action) {
      $page = self::words($action['page']);
      if (str_starts_with($page, VaultController::class)) {
        self::assertSame('||vault|', self::declared($action), $name);
        $vault++;
        continue;
      }
      if (str_starts_with($page, 'Droost\Cockpit\Controller\Api\\')) {
        self::assertSame('||program|', self::declared($action), $name);
        $api++;
        continue;
      }
      self::assertStringNotContainsString('vault', self::declared($action), $name);
      self::assertStringNotContainsString('program', self::declared($action), $name);
      $declared[$name] = self::declared($action);
    }
    ksort($declared);
    self::assertSame(self::INVENTORY, $declared);
    self::assertSame([5, 15], [$vault, $api]);
    // No tool and no command is named vault, or anything like it.
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $tools = array_keys(self::service(Tools::class)->catalog());
    $commands = array_keys(new Application($kernel)->all('cockpit'));
    foreach (array_merge($tools, $commands) as $name) {
      self::assertStringNotContainsStringIgnoringCase('vault', $name);
    }
  }

  /**
   * Where a tool records a person's word, the action names both.
   */
  public function testActionsThatRecordPersonsWordNameToolAndException(): void {
    $actions = $this->check()['actions'];

    self::assertSame('request_answer||answering|', self::declared($actions['cockpit_request_answer']));
    self::assertSame('question_answer||answering|', self::declared($actions['cockpit_question_answer']));
    self::assertSame('spec_mark||deciding|', self::declared($actions['cockpit_spec_mark']));
    self::assertSame('ticket_move||deciding|', self::declared($actions['cockpit_ticket_move']));
    $persons = ['answering', 'deciding'];
    $both = array_keys(array_filter($actions, static fn (array $action): bool => in_array($action['except'], $persons, TRUE)));
    sort($both);
    self::assertSame(['cockpit_question_answer', 'cockpit_request_answer', 'cockpit_spec_mark', 'cockpit_ticket_move'], $both, 'and no other action is either');
    // Each of the four is a manager's, and says whose word it is.
    $desk = $this->manager();
    $agent = $this->agent($this->project());
    $tools = self::service(Tools::class);
    $said = [
      'request_answer' => 'only what THEY said',
      'question_answer' => 'never answer for them',
      'spec_mark' => 'never approve one for them',
      'ticket_move' => 'Ask the person before accepting a ticket as done',
    ];
    foreach ($said as $name => $says) {
      self::assertSame([TRUE, FALSE], [$tools->has($name, $desk), $tools->has($name, $agent)], $name);
      self::assertStringContainsString($says, $tools->catalog()[$name]->description);
    }
  }

  /**
   * A manager's seat overrules an answer from the record, as the page does.
   */
  public function testRequestOverruleDoesWhatTheSessionsPageDoes(): void {
    ['project' => $project, 'agent' => $agent, 'session' => $session, 'request' => $request] = $this->answeredFromRecord();
    $desk = $this->manager();
    $in = $this->cockpit->projects->entity($project);
    $recorded = $this->cockpit->answers->standing($in, self::ASKED);
    self::assertNotNull($recorded);
    self::assertSame('answered', $this->cockpit->sessions->requestEntity($request)->status, 'the record answered it');
    self::assertTrue(self::service(Tools::class)->has('request_overrule', $desk));
    self::assertFalse(self::service(Tools::class)->has('request_overrule', $agent));

    // An agent's seat, and a manager's seat of another project.
    $this->project('harbour');
    $elsewhere = $this->manager('harbour-desk', $this->cockpit->projects->id('harbour'));
    $byAgent = $this->tool($agent, 'request_overrule', ['request' => $request, 'right' => 'The site\'s own']);
    $byOther = $this->tool($elsewhere, 'request_overrule', ['request' => $request, 'right' => 'The site\'s own']);
    self::assertTrue($byAgent['error']);
    self::assertStringContainsString('request_overrule is a manager\'s tool, and yours is an agent\'s seat.', $byAgent['text']);
    self::assertTrue($byOther['error']);
    self::assertStringContainsString('an answer is a person\'s: an agent\'s seat does not answer a request.', $byOther['text']);
    self::assertNull($this->cockpit->sessions->requestEntity($request)->overruledAt, 'neither overruled it');
    self::assertNull($recorded->retiredAt);

    $overruled = $this->tool($desk, 'request_overrule', [
      'request' => $request,
      'right' => 'The site\'s own',
      'record' => TRUE,
    ]);

    self::assertFalse($overruled['error'], $overruled['text']);
    self::assertSame([$request, TRUE], [$overruled['data']['id'] ?? NULL, $overruled['data']['overruled'] ?? NULL]);
    self::assertNotNull($recorded->retiredAt, 'the wrong answer is off the record');
    self::assertSame(['desk', 1], [$recorded->retiredBy, $recorded->overruled]);
    self::assertSame('The site\'s own', $this->cockpit->answers->standing($in, self::ASKED)?->answer, 'and the right one is on it');
    $told = $this->cockpit->sessions->sync($agent, $session, ['status' => 'running']);
    self::assertStringContainsString('The right answer is: The site\'s own.', self::words(self::dig($told, 'commands', 0, 'text')));

    // Once; and only an answer the record gave.
    $again = $this->tool($desk, 'request_overrule', ['request' => $request]);
    self::assertTrue($again['error']);
    self::assertStringContainsString('that answer was overruled already.', $again['text']);
    $asked = $this->ask($agent, $session, 'Which menu do the new pages go in?');
    $this->cockpit->sessions->answer($asked, ['answers' => ['Olivero']], $desk);
    $own = $this->tool($desk, 'request_overrule', ['request' => $asked, 'right' => 'The site\'s own']);
    self::assertTrue($own['error']);
    self::assertStringContainsString('that request was not answered from the record', $own['text']);
    $none = $this->tool($desk, 'request_overrule', ['request' => 999]);
    self::assertTrue($none['error']);
    self::assertStringContainsString('no request 999.', $none['text']);
    $extra = $this->tool($desk, 'request_overrule', ['request' => $request, 'answer' => 'x']);
    self::assertStringContainsString('request_overrule takes request, right, record, not "answer".', $extra['text']);
  }

  /**
   * Where only a person signed in answers, the tool overrules nothing.
   */
  public function testRequestOverruleIsRefusedWhereOnlyPersonAnswers(): void {
    ['request' => $request] = $this->answeredFromRecord();
    $this->manager();

    $this->with('COCKPIT_PERSON_ONLY_ANSWERS', '1', function () use ($request): void {
      $desk = $this->cockpit->seats->byName('desk');
      self::assertNotNull($desk);

      $refused = $this->tool($desk, 'request_overrule', ['request' => $request, 'right' => 'The site\'s own']);

      self::assertTrue($refused['error']);
      self::assertStringContainsString('here only a person signed in answers a session\'s request', $refused['text']);
      self::assertNull($this->cockpit->sessions->requestEntity($request)->overruledAt);
    });
  }

  /**
   * A manager's seat reads the checkout as a ticket's Diff tab does.
   */
  public function testTicketDiffReadKeepsCheckoutsChange(): void {
    $project = $this->project();
    $this->project('harbour');
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $this->manager();
    $this->agent($project);
    $this->manager('harbour-desk', $this->cockpit->projects->id('harbour'));
    $dir = $this->checkout();
    $first = self::git($dir, 'rev-parse', '--short', 'HEAD');
    file_put_contents($dir . '/notes.txt', "one\n2\nthree\n");

    $this->with('COCKPIT_PROJECT_DIR', $dir, function () use ($project, $dir, $first): void {
      $seat = fn (string $name): Seat => $this->cockpit->seats->byName($name) ?? self::fail('no seat ' . $name);
      self::assertTrue(self::service(Tools::class)->has('ticket_diff_read', $seat('desk')));
      self::assertFalse(self::service(Tools::class)->has('ticket_diff_read', $seat('agent')));

      $byAgent = $this->tool($seat('agent'), 'ticket_diff_read', ['ticket' => 'TICKET-1']);
      $byOther = $this->tool($seat('harbour-desk'), 'ticket_diff_read', ['project' => 'demo', 'ticket' => 'TICKET-1']);
      $noTicket = $this->tool($seat('desk'), 'ticket_diff_read', ['project' => 'demo', 'ticket' => 'TICKET-9']);
      $written = $dir . '/written';
      $one = ['project' => 'demo', 'ticket' => 'TICKET-1'];
      $option = $this->tool($seat('desk'), 'ticket_diff_read', $one + ['base' => '--output=' . $written]);
      $noBase = $this->tool($seat('desk'), 'ticket_diff_read', $one + ['base' => 'no-such-branch']);

      self::assertTrue($byAgent['error']);
      self::assertStringContainsString('ticket_diff_read is a manager\'s tool, and yours is an agent\'s seat.', $byAgent['text']);
      self::assertTrue($byOther['error'], 'a seat of another project');
      self::assertTrue($noTicket['error']);
      self::assertTrue($option['error']);
      self::assertStringContainsString('a base is a branch, a tag or a commit: main, v1.2, HEAD~3.', $option['text']);
      self::assertFileDoesNotExist($written, 'a base is never read as one of git\'s options');
      self::assertTrue($noBase['error']);
      self::assertStringContainsString('git could not measure the checkout against no-such-branch.', $noBase['text']);
      self::assertSame(0, $this->rows('ticket_diffs'), 'none of them kept a diff');

      $kept = $this->tool($seat('desk'), 'ticket_diff_read', ['project' => 'demo', 'ticket' => 'TICKET-1']);

      self::assertFalse($kept['error'], $kept['text']);
      self::assertSame(['TICKET-1', 'HEAD', $first, 1, 2, 1], self::pick($kept['data'], 'ticket', 'base', 'head', 'files', 'additions', 'deletions'));
      $diff = $this->cockpit->tickets->diff($this->cockpit->tickets->entity($project, 'TICKET-1'));
      self::assertNotNull($diff);
      self::assertStringContainsString("-two\n+2\n+three\n", $diff->body);
      self::assertSame(['HEAD', $first, 'desk'], [$diff->base, $diff->head, $diff->sentBy]);

      // Against another base, the diff is that one's.
      self::git($dir, '-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '--quiet', '-am', 'Second');
      $since = $this->tool($seat('desk'), 'ticket_diff_read', $one + ['base' => $first]);
      self::assertSame([$first, 1], self::pick($since['data'], 'base', 'files'));
      self::assertSame(1, $this->rows('ticket_diffs'), 'the newer diff took the older one\'s place');
    });
  }

  /**
   * A cockpit that has no checkout to read says so, and keeps nothing.
   */
  public function testTicketDiffReadNeedsCheckout(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $desk = $this->manager();

    $this->with('COCKPIT_PROJECT_DIR', '', function () use ($desk): void {
      $seat = $this->cockpit->seats->byName($desk->name);
      self::assertNotNull($seat);

      $refused = $this->tool($seat, 'ticket_diff_read', ['project' => 'demo', 'ticket' => 'TICKET-1']);

      self::assertTrue($refused['error']);
      self::assertStringContainsString('this cockpit has no checkout of the project to read.', $refused['text']);
      self::assertSame(0, $this->rows('ticket_diffs'));
    });
  }

  /**
   * The operator chooses a seat's agent by a command, by the page's rule.
   */
  public function testSeatAgentCommandIsHeldToThePagesRule(): void {
    $project = $this->project();
    $agent = $this->agent($project, 'site-agent');
    $this->manager();
    self::assertSame('claude-code', $agent->agent);

    $set = $this->cockpit(['seat:agent', 'site-agent', 'codex']);

    self::assertSame([0, ''], [$set['exit'], $set['err']]);
    self::assertSame("The seat site-agent's supervisor starts Codex from its next ticket.\n", $set['out']);
    self::assertSame('codex', $this->cockpit->seats->byName('site-agent')?->agent);

    $gone = $this->cockpit(['seat:agent', 'nobody', 'codex']);
    $managers = $this->cockpit(['seat:agent', 'desk', 'codex']);
    $unknown = $this->cockpit(['seat:agent', 'site-agent', 'aider']);
    self::assertSame([1, "no seat named nobody.\n", ''], [$gone['exit'], $gone['err'], $gone['out']]);
    self::assertSame(1, $managers['exit']);
    self::assertSame("the seat desk is a manager's: it is a person's desktop app and hosts no agent.\n", $managers['err']);
    self::assertSame(1, $unknown['exit']);
    self::assertSame('a seat\'s agent is claude-code or codex, not "aider".' . "\n", $unknown['err']);

    // At work: it hosts an open session.
    $person = $this->member();
    $this->cockpit->tickets->create($project, 'One', 'feature', 'A page that lists the news.');
    $this->cockpit->tickets->move($project, 'TICKET-1', 'ready', $person);
    $given = $this->cockpit->queue->next($agent, ['session' => ['cwd' => '/work/site']]);
    $atWork = $this->cockpit(['seat:agent', 'site-agent', 'claude-code']);
    self::assertSame(1, $atWork['exit']);
    self::assertSame(sprintf("the seat site-agent hosts session %d, which is open: stop it on its page first.\n", self::whole(self::dig($given, 'session', 'id'))), $atWork['err']);
    self::assertSame('codex', $this->cockpit->seats->byName('site-agent')?->agent, 'it is as it was');
  }

  /**
   * The limits over all projects wait on a ticket, which is open.
   */
  public function testLimitsOverAllProjectsWaitOnOpenTicket(): void {
    $actions = $this->check(['stand_in_unfiled' => ['/stand-in', ['POST'], ActionPages::class . '::unfiled']])['actions'];
    $limits = $actions['cockpit_limits'];
    $open = dirname(__DIR__, 2) . '/workflow/tickets/open';

    self::assertSame('|||TICKET-80', self::declared($limits));
    self::assertSame(['cockpit_limits'], array_keys(array_filter($actions, static fn (array $action): bool => $action['ticket'] !== '' && $action['route'] !== 'stand_in_unfiled')), 'it is the one action that waits');
    self::assertDirectoryExists($open);
    unset($actions['stand_in_unfiled']);
    self::assertSame([], Actions::unfiled(array_values($actions), $open));
    self::assertStringContainsString('status: backlog', (string) file_get_contents((glob($open . '/TICKET-80-*.md') ?: [''])[0]));

    // One that names a ticket nobody filed, or one that is closed, fails.
    $unfiled = $this->check(['stand_in_unfiled' => ['/stand-in', ['POST'], ActionPages::class . '::unfiled']])['actions'];
    self::assertSame(
      [sprintf('The route stand_in_unfiled waits on TICKET-999999, and no open ticket in %s has that id: give the action a tool, a command or an exception, or file the ticket.', $open)],
      Actions::unfiled(array_values($unfiled), $open),
    );
    self::assertCount(1, Actions::unfiled([$limits], dirname($open) . '/closed'), 'a closed ticket is not one it waits on');
    // And the rule it waits on is as it was: no seat sets them.
    $desk = $this->manager();
    $refused = '';
    try {
      $this->cockpit->queue->setOverAll(['at_once' => 2], $desk);
    }
    catch (CockpitError $error) {
      $refused = $error->getMessage();
    }
    self::assertSame('the limits over all projects are an admin\'s: an admin sets them on the Projects page, and no seat sets them.', $refused);
  }

  /**
   * The command prints each action, and exits 1 when the check fails.
   */
  public function testActionsCommandPrintsAndFails(): void {
    $printed = $this->cockpit(['actions']);

    self::assertSame([0, ''], [$printed['exit'], $printed['err']]);
    self::assertMatchesRegularExpression('#^POST +/p/\{project\}/tickets/\{key\}/move +tool ticket_move; excepted: deciding$#m', $printed['out']);
    self::assertMatchesRegularExpression('#^POST +/agents/\{name\}/agent +cockpit seat:agent$#m', $printed['out']);
    self::assertMatchesRegularExpression('#^POST +/limits +waits on TICKET-80$#m', $printed['out']);
    // A project's limits are set on its Settings page and its queue is held
    // on its Queue page: each is the tool queue_limits, and the address the
    // two shared is gone.
    self::assertMatchesRegularExpression('#^POST +/p/\{project\}/settings/limits +tool queue_limits$#m', $printed['out']);
    self::assertMatchesRegularExpression('#^POST +/p/\{project\}/queue/hold +tool queue_limits$#m', $printed['out']);
    self::assertStringNotContainsString('/p/{project}/queue/limits', $printed['out']);
    self::assertMatchesRegularExpression('#^POST +/vault/add +excepted: vault$#m', $printed['out']);
    // What an agent is told is a person's to change: the two actions of
    // a project's Skills page are that exception, and no tool does either.
    self::assertMatchesRegularExpression('#^POST +/p/\{project\}/skills/edit +excepted: told$#m', $printed['out']);
    self::assertMatchesRegularExpression('#^POST +/p/\{project\}/skills/withdraw +excepted: told$#m', $printed['out']);
    self::assertStringContainsString("told: What an agent is told is a person's to change.", $printed['out']);
    foreach (Actions::EXCEPTIONS as $name => $reason) {
      self::assertStringContainsString($name . ': ' . $reason . "\n", $printed['out']);
    }
    $count = count(self::service(Actions::class)->look()['actions']);
    self::assertStringEndsWith(sprintf("\n%d actions, and each says what else does the same.\n", $count), $printed['out']);
    self::assertSame($count, preg_match_all('#^(ANY|[A-Z|]+) +/#m', $printed['out']));

    // In a cockpit of its own, so the route is gone with it: an action
    // that says nothing is said on stderr, and the command exits 1.
    $this->with('COCKPIT_PAGES', '1', function (): void {
      $router = self::service(RouterInterface::class);
      $router->getRouteCollection()->add('stand_in_silent', new Route('/stand-in', ['_controller' => ActionPages::class . '::silent'], methods: ['POST']));

      $failed = $this->cockpit(['actions']);

      self::assertSame(1, $failed['exit']);
      self::assertStringStartsWith('POST /stand-in (route stand_in_silent, Droost\Cockpit\Tests\Support\ActionPages::silent) changes something and does not say what else does the same.', $failed['err']);
      self::assertSame(1, substr_count($failed['err'], "\n"), 'one line for the one failure');
      self::assertMatchesRegularExpression('#^POST +/stand-in +NOTHING$#m', $failed['out']);
      self::assertStringNotContainsString('and each says what else does the same', $failed['out']);
    });
  }

  /**
   * Turning an extension on or off for a project has a command, and no tool.
   */
  public function testTurningExtensionOnOrOffNamesItsCommand(): void {
    $printed = $this->cockpit(['actions']);

    self::assertSame([0, ''], [$printed['exit'], $printed['err']]);
    self::assertMatchesRegularExpression('#^POST +/extensions/on +cockpit extension:on$#m', $printed['out']);
    self::assertMatchesRegularExpression('#^POST +/extensions/off +cockpit extension:off$#m', $printed['out']);
    $look = $this->check();
    self::assertSame('|extension:on||', self::declared($look['actions']['cockpit_extension_on']));
    self::assertSame('|extension:off||', self::declared($look['actions']['cockpit_extension_off']));

    // It is an admin's or the operator's, as letting a person into a
    // project is: no tool does it, and the cockpit has the tools it had.
    $tools = self::service(Tools::class);
    foreach (array_keys($tools->catalog()) as $name) {
      self::assertStringNotContainsString('extension', $name);
    }
    $desk = $this->manager();
    $names = array_column($tools->definitions($desk), 'name');
    self::assertCount(53, $names, 'the cockpit\'s own and the one the stand-in extension for every project adds');
    self::assertNotContains('office_hours', $names, 'the stand-in for some projects is off for every project');
  }

  /**
   * An extension's route is held to the check as the cockpit's own are.
   */
  public function testExtensionsRouteIsHeldToTheCheck(): void {
    // An extension's routes are in the router the check reads.
    $routes = self::service(RouterInterface::class)->getRouteCollection();
    self::assertSame(CalendarController::class . '::all', $routes->get('release_calendar')?->getDefault('_controller'));
    self::assertFalse(str_starts_with(CalendarController::class, 'Droost\Cockpit\Controller\\'));

    $clear = ['/release-calendar/clear', ['POST'], CalendarController::class . '::clear'];
    $plan = ['/release-calendar/plan', ['POST'], CalendarController::class . '::plan'];
    $silent = $this->check(['release_calendar_clear' => $clear]);
    $says = $this->check(['release_calendar_plan' => $plan]);

    self::assertCount(1, $silent['problems']);
    self::assertStringStartsWith('POST /release-calendar/clear (route release_calendar_clear, Droost\Cockpit\Tests\Extension\CalendarController::clear) changes something and does not say what else does the same.', $silent['problems'][0]);
    self::assertSame([], $says['problems']);
    self::assertSame('release_calendar|||', self::declared($says['actions']['release_calendar_plan']), 'the tool is one the extension added');
  }

  /**
   * With Pages off, their two actions are said to be off and do not fail.
   */
  public function testPagesTurnedOffIsNotFailure(): void {
    $this->with('COCKPIT_PAGES', '0', function (): void {
      self::assertFalse(self::service(Tools::class)->exists('page_write'));

      $look = self::service(Actions::class)->look();

      self::assertSame([], $look['problems']);
      $actions = array_column($look['actions'], NULL, 'route');
      self::assertSame(['page_write' => 'COCKPIT_PAGES=0'], $actions['cockpit_page_new']['off']);
      self::assertSame(['page_rewrite' => 'COCKPIT_PAGES=0'], $actions['cockpit_page_edit']['off']);
      self::assertSame([], $actions['cockpit_todo_new']['off'] ?? [], 'and no other action is');
      $printed = $this->cockpit(['actions']);
      self::assertSame(0, $printed['exit']);
      self::assertMatchesRegularExpression('#^GET\|POST +/pages/new +tool page_write \(turned off: COCKPIT_PAGES=0\)$#m', $printed['out']);
    });
    // A tool that is gone for no such reason is a failure.
    $routes = self::service(RouterInterface::class)->getRouteCollection();
    $tools = array_values(array_diff(array_keys(self::service(Tools::class)->catalog()), ['page_write']));
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $gone = Actions::check($routes, $tools, array_keys(new Application($kernel)->all('cockpit')), Actions::NEEDS_JIRA);
    self::assertCount(1, $gone['problems']);
    self::assertStringEndsWith('names the tool page_write, and the cockpit has no such tool.', $gone['problems'][0]);
  }

  /**
   * The documents say every action has a tool, the exceptions and the check.
   */
  public function testDocumentsNameTheExceptionsAndTheCheck(): void {
    $root = dirname(__DIR__, 2);
    $readme = (string) file_get_contents($root . '/README.md');
    $extending = (string) file_get_contents($root . '/docs/extending.md');

    self::assertStringContainsString('## Every action has a tool or a command', $readme);
    foreach (array_keys(Actions::EXCEPTIONS) as $exception) {
      self::assertMatchesRegularExpression('/^\| `' . $exception . '` \|/m', $readme, 'the README names the exception ' . $exception);
    }
    foreach (['cockpit actions', 'ActionsTest', '`request_overrule`', '`ticket_diff_read`', '`seat:agent`', 'TICKET-80'] as $named) {
      self::assertStringContainsString($named, $readme);
    }
    self::assertStringContainsString('## Say what else does what a page does', $extending);
    foreach (['#[Does(tool:', '#[Does(command:', '#[Does(except:', 'cockpit actions', 'Droost\Cockpit\Extension\Does'] as $named) {
      self::assertStringContainsString($named, $extending);
    }
    foreach (array_keys(Actions::EXCEPTIONS) as $exception) {
      self::assertStringContainsString('`' . $exception . '`', $extending, 'extending.md names the exception ' . $exception);
    }
  }

}
