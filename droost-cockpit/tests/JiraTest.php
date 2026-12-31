<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Adf;
use Droost\Cockpit\Domain\Jira;
use Droost\Cockpit\Domain\JiraAccounts;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Mcp\Tools;
use Droost\Cockpit\Tests\Support\JiraSite;
use Droost\Cockpit\Tests\Support\Lines;
use Droost\Cockpit\Web\Actions;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\Yaml\Yaml;

/**
 * Jira as a ticket source the cockpit reads itself (TICKET-74).
 *
 * A module a project turns on, off by default. Jira is a stand-in here
 * (Support\JiraSite): no test asks a Jira site, or any network. The
 * account's user and token are made-up words, set in the environment for a
 * test and taken away after it.
 */
final class JiraTest extends CockpitTestCase {

  /**
   * The account's user: made-up words, looked for wherever they must not be.
   */
  private const USER = 'reader-of-the-stand-in@example.test';

  /**
   * The account's token: made-up words, no token of anything.
   */
  private const TOKEN = 'made-up-words-that-are-no-token';

  /**
   * A description as Jira answers one: its document format.
   */
  private const DESCRIPTION = [
    'type' => 'doc',
    'version' => 1,
    'content' => [
      [
        'type' => 'heading',
        'attrs' => ['level' => 2],
        'content' => [['type' => 'text', 'text' => 'Steps']],
      ],
      [
        'type' => 'paragraph',
        'content' => [
          ['type' => 'text', 'text' => 'It '],
          ['type' => 'text', 'text' => 'must', 'marks' => [['type' => 'strong']]],
          ['type' => 'text', 'text' => ' hold on phones. Run '],
          ['type' => 'text', 'text' => 'drush cr', 'marks' => [['type' => 'code']]],
          ['type' => 'text', 'text' => ' and read '],
          [
            'type' => 'text',
            'text' => 'the docs',
            'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.com/docs']]],
          ],
          ['type' => 'text', 'text' => '. <script>alert(1)</script>'],
        ],
      ],
      [
        'type' => 'bulletList',
        'content' => [
          [
            'type' => 'listItem',
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'one']]]],
          ],
          [
            'type' => 'listItem',
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'two']]]],
          ],
        ],
      ],
    ],
  ];

  /**
   * That description as the Markdown a ticket's text is.
   */
  private const MARKDOWN = "## Steps\n\nIt **must** hold on phones. Run `drush cr` and read [the docs](https://example.com/docs). \\<script\\>alert(1)\\</script\\>\n\n- one\n- two";

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach ([&$_SERVER, &$_ENV] as &$lines) {
      foreach (array_keys($lines) as $line) {
        if (str_starts_with((string) $line, 'COCKPIT_JIRA_')) {
          unset($lines[$line]);
        }
      }
    }
    unset($lines);
    parent::tearDown();
  }

  /**
   * Names an account in the cockpit's environment, as an operator would.
   */
  private static function account(string $name = 'MAIN', ?string $site = JiraSite::SITE, ?string $user = self::USER, ?string $token = self::TOKEN): void {
    foreach (['SITE' => $site, 'USER' => $user, 'TOKEN' => $token] as $line => $value) {
      $key = 'COCKPIT_JIRA_' . $name . '_' . $line;
      unset($_SERVER[$key], $_ENV[$key]);
      if ($value !== NULL) {
        $_SERVER[$key] = $value;
      }
    }
  }

  /**
   * A project whose tickets are SHOP-<n>, set to read Jira or not.
   *
   * @return int
   *   The project's id.
   */
  private function shop(bool $reads = TRUE): int {
    self::account();
    $this->cockpit->projects->create('shop', 'Shop', '', '', 'SHOP');
    if ($reads) {
      $this->cockpit->jira->set('shop', 'main', 'SHOP', new Operator());
    }
    return $this->cockpit->projects->id('shop');
  }

  /**
   * The manager's seat, as the database has it now.
   *
   * A request leaves the entities a test holds behind, so the seat is
   * read again each time it acts.
   */
  private function desk(): Seat {
    return $this->cockpit->seats->byName('desk') ?? $this->manager();
  }

  /**
   * The project's agent's seat, as the database has it now.
   */
  private function shopAgent(): Seat {
    return $this->cockpit->seats->byName('shop-agent') ?? $this->agent($this->cockpit->projects->id('shop'), 'shop-agent');
  }

  /**
   * The stand-in for Jira.
   */
  private static function jira(): JiraSite {
    return self::service(JiraSite::class);
  }

  /**
   * Reads the project's tickets as the operator, and answers what was read.
   *
   * @param list<string> $keys
   *   The tickets to read; none for those that changed.
   * @param bool $all
   *   Whether every ticket is asked for.
   *
   * @return array<string, mixed>
   *   What the read answered.
   */
  private function read(array $keys = [], bool $all = FALSE): array {
    return $this->cockpit->jira->read($this->cockpit->projects->bySlug('shop'), $keys, $all, new Operator());
  }

  /**
   * One call of an MCP tool, answered as its decoded result.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat that calls.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array<string, mixed>
   *   The answer: its result's text decoded, `error` and `text`.
   */
  private function tool(Seat $seat, string $tool, array $arguments = []): array {
    $got = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => $tool, 'arguments' => $arguments],
    ], $seat);
    self::assertIsArray($got);
    $result = self::dig($got, 'result');
    self::assertIsArray($result);
    $text = self::words(self::dig($result, 'content', 0, 'text'));
    $decoded = json_decode($text, TRUE);
    $answer = [];
    foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
      $answer[(string) $key] = $value;
    }
    return ['error' => ($result['isError'] ?? FALSE) === TRUE, 'text' => $text] + $answer;
  }

  /**
   * Runs `cockpit <words>` and answers its exit code and its two streams.
   *
   * @param list<string> $argv
   *   The words after `cockpit`: the command, its arguments in its own
   *   order (the last takes the rest when it takes several), and options
   *   as `--name` or `--name=value`.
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
    $arguments = $application->find($name)->getNativeDefinition()->getArguments();
    $names = array_keys($arguments);
    $input = ['command' => $name];
    foreach ($argv as $word) {
      if (preg_match('/^(--[a-z][a-z0-9-]*)(?:=(.*))?$/s', $word, $m) === 1) {
        $input[$m[1]] = $m[2] ?? TRUE;
        continue;
      }
      $at = (string) ($names[0] ?? '');
      if ($arguments[$at]->isArray()) {
        $input[$at] = array_merge(is_array($input[$at] ?? NULL) ? $input[$at] : [], [$word]);
      }
      else {
        $input[$at] = $word;
        array_shift($names);
      }
    }
    $tester = new ApplicationTester($application);
    $exit = $tester->run($input, ['capture_stderr_separately' => TRUE, 'interactive' => FALSE]);
    return ['exit' => $exit, 'out' => $tester->getDisplay(), 'err' => $tester->getErrorOutput()];
  }

  /**
   * A page, as the person signed in gets it: its status and its content.
   *
   * @return array{status: int, html: string}
   *   The answer.
   */
  private function page(string $path): array {
    $this->browser->request('GET', $path);
    $response = $this->browser->getResponse();
    return ['status' => $response->getStatusCode(), 'html' => (string) $response->getContent()];
  }

  /**
   * The words a refusal says.
   */
  private static function refusal(callable $work): string {
    try {
      $work();
    }
    catch (CockpitError $refused) {
      return $refused->status . ' ' . $refused->getMessage();
    }
    self::fail('it was not refused');
  }

  /**
   * Every row of some tables, or of all, as text.
   *
   * @param list<string> $tables
   *   The tables; none for every table.
   */
  private function held(array $tables = []): string {
    $connection = $this->cockpit->unit->em->getConnection();
    $held = [];
    foreach ($tables === [] ? $connection->fetchFirstColumn('SHOW TABLES') : $tables as $table) {
      $name = self::words($table);
      $held[$name] = $connection->fetchAllAssociative('SELECT * FROM `' . $name . '` ORDER BY 1');
    }
    return (string) json_encode($held);
  }

  /**
   * A ticket as it now stands, read afresh.
   *
   * @return array<string, mixed>
   *   The ticket.
   */
  private function ticket(string $key): array {
    return $this->cockpit->tickets->get($this->cockpit->projects->id('shop'), $key);
  }

  /**
   * Asserts that neither the user nor the token is in some text.
   */
  private static function assertNoSecret(string $text, string $where): void {
    foreach ([self::TOKEN, self::USER, base64_encode(self::USER . ':' . self::TOKEN), rawurlencode(self::USER)] as $secret) {
      self::assertStringNotContainsString($secret, $text, $where);
    }
  }

  /**
   * With no account in the environment there is nothing of Jira (AC-1).
   */
  public function testNothingOfJiraWithoutAnAccount(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'Fix the footer', 'bug');
    $this->browser->loginUser($this->person('admin', 'Ada', TRUE));

    foreach (['/p/demo/settings', '/p/demo/tickets', '/p/demo/tickets/TICKET-1'] as $path) {
      $page = $this->page($path);
      self::assertSame(200, $page['status'], $path);
      self::assertStringNotContainsStringIgnoringCase('jira', $page['html'], $path);
    }
    self::assertFalse(self::service(Tools::class)->exists('jira_read'));
    // The cockpit's 59, and the one the stand-in extension adds.
    self::assertCount(53, self::service(Tools::class)->definitions($this->desk()));
    self::assertArrayNotHasKey('jira', $this->tool($this->desk(), 'project_get', ['project' => 'demo']));
    $args = [
      'project' => 'demo',
      'ticket' => 'TICKET-1',
    ];
    self::assertArrayNotHasKey('source', $this->tool($this->desk(), 'ticket_get', $args));
    $read = $this->cockpit(['jira:read']);
    self::assertSame([0, ''], [$read['exit'], $read['err']]);
    self::assertStringStartsWith('No project reads its tickets from Jira: nothing was asked.', $read['out']);
    $one = $this->cockpit(['jira:read', 'demo']);
    self::assertSame(1, $one['exit']);
    self::assertStringStartsWith('demo does not read its tickets from Jira.', $one['err']);
    $said = $this->cockpit(['project:jira', 'demo']);
    self::assertSame(0, $said['exit']);
    self::assertStringStartsWith('demo does not read its tickets from Jira. The cockpit\'s environment names no Jira account', $said['out']);
    $this->browser->request('POST', '/p/demo/tickets/jira-read');
    self::assertSame(404, $this->browser->getResponse()->getStatusCode());
    self::assertSame([], self::jira()->asked);
  }

  /**
   * An admin on the page, and the operator, set a project to read Jira (AC-2).
   */
  public function testAdminAndOperatorSetProjectToReadJira(): void {
    $this->shop(FALSE);
    $this->browser->loginUser($this->person('admin', 'Ada', TRUE));

    $this->browser->request('GET', '/p/shop/settings');
    self::assertSelectorExists('#jira select[name="account"] option[value="main"]');
    $this->browser->submitForm('Read its tickets from Jira', ['account' => 'main', 'jira_project' => 'SHOP']);
    $this->browser->followRedirect();

    self::assertSelectorTextContains('.flash--success', 'Shop reads its tickets from Jira.');
    self::assertSelectorTextContains('#jira', 'Its tickets are read from the Jira project SHOP at example.atlassian.net, with the account main, set by Ada. Not read yet.');
    self::assertSame(['account' => 'main', 'project' => 'SHOP', 'read_at' => NULL, 'failed_at' => NULL, 'error' => ''], self::dig($this->tool($this->desk(), 'project_get', ['project' => 'shop']), 'jira'));

    $this->cockpit->jira->off('shop', new Operator());
    $set = $this->cockpit(['project:jira', 'shop', '--account=main', '--project=SHOP']);

    self::assertSame([0, ''], [$set['exit'], $set['err']]);
    self::assertSame("shop reads its tickets from the Jira project SHOP at example.atlassian.net, with the account main. Not read yet: cockpit jira:read shop.\n", $set['out']);
    self::assertSame($set['out'], $this->cockpit(['project:jira', 'shop'])['out'], 'alone, it says what is set');
    self::assertTrue($this->cockpit->projects->bySlug('shop')->readsJira());
    self::assertSame('operator', $this->cockpit->projects->bySlug('shop')->jiraSetBy);
    self::assertSame([], self::jira()->asked, 'setting it asks Jira nothing');
  }

  /**
   * Setting it is refused for whoever and whatever may not (AC-3).
   */
  public function testSettingIsRefusedAndNothingTakesSecret(): void {
    $project = $this->shop(FALSE);
    $member = $this->member('mel', 'Mel', 'shop');
    $reads = fn (): bool => $this->cockpit->projects->bySlug('shop')->readsJira();

    // A person who is no admin: the page, and the rule under it.
    $this->browser->loginUser($member);
    $page = $this->page('/p/shop/settings');
    self::assertStringNotContainsStringIgnoringCase('jira', $page['html'], 'a member is shown no setting');
    $this->browser->request('POST', '/p/shop/settings/jira', ['account' => 'main', 'jira_project' => 'SHOP']);
    self::assertSame(403, $this->browser->getResponse()->getStatusCode());
    $only = '403 only an admin says where a project\'s tickets are read from.';
    self::assertSame($only, self::refusal(fn () => $this->cockpit->jira->set('shop', 'main', 'SHOP', $member)));
    self::assertSame($only, self::refusal(fn () => $this->cockpit->jira->set('shop', 'main', 'SHOP', $this->desk())));
    self::assertFalse($reads());

    // An account the environment does not name in full.
    $unknown = $this->cockpit(['project:jira', 'shop', '--account=other', '--project=SHOP']);
    $said = "the cockpit's environment does not name the Jira account other in full: COCKPIT_JIRA_OTHER_SITE, COCKPIT_JIRA_OTHER_USER, COCKPIT_JIRA_OTHER_TOKEN are not set.\n";
    self::assertSame([1, $said], [$unknown['exit'], $unknown['err']]);
    self::account('HALF', JiraSite::SITE, self::USER, NULL);
    $half = $this->cockpit(['project:jira', 'shop', '--account=half', '--project=SHOP']);
    $said = "the cockpit's environment does not name the Jira account half in full: COCKPIT_JIRA_HALF_TOKEN is not set.\n";
    self::assertSame([1, $said], [$half['exit'], $half['err']]);
    self::assertSame(['main'], $this->cockpit->jira->accounts(), 'an account that lacks a line is not one to choose');

    // A site that is not https and a host and nothing more.
    $sites = [
      'http://example.atlassian.net',
      'https://example.atlassian.net/jira',
      'https://example.atlassian.net?os_authType=basic',
      'https://someone:words-in-the-address@example.atlassian.net',
      'example.atlassian.net',
    ];
    foreach ($sites as $site) {
      self::account('BENT', $site);
      $bent = $this->cockpit(['project:jira', 'shop', '--account=bent', '--project=SHOP']);
      $said = "COCKPIT_JIRA_BENT_SITE is not an https address of a host and nothing more, as https://example.atlassian.net is: the cockpit asks no other.\n";
      self::assertSame([1, $said], [$bent['exit'], $bent['err']], $site);
    }
    self::account('BENT', NULL, NULL, NULL);

    // A Jira project that is not the project's ticket prefix.
    $other = $this->cockpit(['project:jira', 'shop', '--account=main', '--project=OTHER']);
    self::assertSame(1, $other['exit']);
    self::assertStringStartsWith('a ticket read from Jira keeps its own key, so the Jira project\'s key has to be the project\'s ticket prefix: shop has SHOP, not OTHER.', $other['err']);
    self::assertFalse($reads());
    self::assertSame(0, $this->rows('tickets', $project));

    // Nothing takes a site, a user or a token.
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $application = new Application($kernel);
    self::assertSame(['account', 'project', 'off'], array_keys($application->find('cockpit:project:jira')->getNativeDefinition()->getOptions()));
    self::assertSame(['slug'], array_keys($application->find('cockpit:project:jira')->getNativeDefinition()->getArguments()));
    self::assertSame(['all'], array_keys($application->find('cockpit:jira:read')->getNativeDefinition()->getOptions()));
    $catalog = self::service(Tools::class)->catalog();
    self::assertSame(['project', 'tickets', 'all'], array_keys($catalog['jira_read']->properties));
    foreach ($catalog as $name => $tool) {
      foreach (array_keys($tool->properties) as $argument) {
        self::assertDoesNotMatchRegularExpression('/jira|site|token|password|secret/i', $argument, $name . ' takes ' . $argument);
      }
    }
    $this->browser->loginUser($this->person('admin', 'Ada', TRUE));
    $fields = $this->browser->request('GET', '/p/shop/settings')->filter('#jira input, #jira select, #jira textarea')->each(static fn ($field): string => (string) $field->attr('name'));
    self::assertSame(['_token', 'account', 'jira_project'], $fields);
    self::assertSame([], self::jira()->asked);
  }

  /**
   * A read brings each ticket in under its own key (AC-4).
   */
  public function testReadBringsTicketsInUnderTheirOwnKeys(): void {
    $project = $this->shop();
    $jira = self::jira();
    $jira->put('SHOP-1', '  Fix the   footer ', 'new', 'To Do', 'Bug', self::DESCRIPTION);
    $jira->put('SHOP-2', 'Add a search page', 'indeterminate', 'In Review', 'Story');
    $jira->put('SHOP-7', 'Move the logo', 'done', 'Closed', 'Sub-task');
    $jira->put('OTHER-1', 'Another project\'s');

    $read = $this->cockpit(['jira:read', 'shop']);

    self::assertSame([0, ''], [$read['exit'], $read['err']]);
    self::assertSame("shop: 3 ticket(s) read from SHOP at example.atlassian.net (every ticket): 3 new, 0 changed, 0 unchanged.\n", $read['out']);
    $tickets = array_column($this->cockpit->tickets->list($project), NULL, 'id');
    ksort($tickets);
    self::assertSame(['SHOP-1', 'SHOP-2', 'SHOP-7'], array_keys($tickets));
    self::assertSame(['Fix the footer', 'Add a search page', 'Move the logo'], array_column($tickets, 'title'));
    self::assertSame(['bug', 'story', 'sub-task'], array_column($tickets, 'type'));
    self::assertSame(['backlog', 'in_progress', 'done'], array_column($tickets, 'status'));
    self::assertSame(self::MARKDOWN, self::dig($tickets, 'SHOP-1', 'body'));
    self::assertSame('', self::dig($tickets, 'SHOP-2', 'body'));
    self::assertSame(self::MARKDOWN, Adf::markdown(self::DESCRIPTION));
    self::assertSame(8, $this->cockpit->projects->bySlug('shop')->nextNumber, 'the next number is above every one read');

    // As the page draws it: a heading, a list, a link, code and strong
    // text, and the script tag as text.
    $this->browser->loginUser($this->member('mel', 'Mel', 'shop'));
    $crawler = $this->browser->request('GET', '/p/shop/tickets/SHOP-1');
    self::assertSame('Steps', $crawler->filter('.prose h2')->text());
    self::assertSame(['one', 'two'], $crawler->filter('.prose ul li')->each(static fn ($item): string => $item->text()));
    self::assertSame('the docs', $crawler->filter('.prose a[href="https://example.com/docs"]')->text());
    self::assertSame('drush cr', $crawler->filter('.prose code')->text());
    self::assertSame('must', $crawler->filter('.prose strong')->text());
    self::assertCount(0, $crawler->filter('.prose script'));
    $html = (string) $this->browser->getResponse()->getContent();
    self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    self::assertStringNotContainsString('<script>alert(1)</script>', $html);
  }

  /**
   * A later read asks for what changed, and changes only that (AC-5).
   */
  public function testLaterReadChangesOnlyWhatJiraChanged(): void {
    $project = $this->shop();
    $jira = self::jira();
    $summaries = [
      1 => 'Fix the footer',
      2 => 'Add a search page',
      3 => 'Move the logo',
      4 => 'Tidy the menu',
      5 => 'Drop the banner',
      6 => 'An old one',
    ];
    foreach ($summaries as $n => $summary) {
      $jira->put('SHOP-' . $n, $summary, 'new', 'To Do', 'Story', NULL, 500);
    }
    $this->read();
    $jira->forget();
    // What the cockpit did since: a person's ready, a run's two moves, and
    // a ticket a person removed.
    $this->cockpit->tickets->move($project, 'SHOP-1', 'ready', $this->desk());
    $this->cockpit->tickets->moveByRun($project, 'SHOP-3', 'in_progress', NULL, 'run started');
    $this->cockpit->tickets->moveByRun($project, 'SHOP-4', 'in_progress', NULL, 'run started');
    $this->cockpit->tickets->moveByRun($project, 'SHOP-4', 'review', NULL, 'run completed');
    $this->cockpit->tickets->remove($project, 'SHOP-5', $this->person('admin', 'Ada', TRUE));
    // What Jira did since: new words for one, another closed, two touched
    // with their status as it was; the sixth was not touched.
    $jira->put('SHOP-1', 'Fix the footer on phones', 'new', 'To Do', 'Bug', self::DESCRIPTION);
    $jira->put('SHOP-2', 'Add a search page', 'done', 'Closed', 'Story');
    $jira->age('SHOP-3', 2);
    $jira->age('SHOP-4', 2);
    $jira->age('SHOP-5', 2);

    $read = $this->cockpit(['jira:read', 'shop']);

    self::assertSame("shop: 5 ticket(s) read from SHOP at example.atlassian.net (the tickets updated since the last read): 0 new, 2 changed, 2 unchanged. 1 passed over: removed here, or not a ticket of that Jira project.\n", $read['out']);
    self::assertCount(1, $jira->asked);
    parse_str((string) parse_url($jira->asked[0]['url'], PHP_URL_QUERY), $asked);
    self::assertMatchesRegularExpression('/\Aproject = "SHOP" AND updated >= -1[12]m ORDER BY key ASC\z/', self::words($asked['jql'] ?? NULL));
    $first = $this->ticket('SHOP-1');
    self::assertSame(['Fix the footer on phones', 'bug', self::MARKDOWN, 'ready'], self::pick($first, 'title', 'type', 'body', 'status'), 'Jira\'s words, and the person\'s ready');
    $history = $this->cockpit->tickets->history($project, 'SHOP-1');
    self::assertSame(['actor' => 'jira', 'kind' => 'edited', 'text' => 'title, type, body'], array_diff_key((array) end($history), ['at' => 0]));
    self::assertSame('done', $this->ticket('SHOP-2')['status']);
    $closed = $this->cockpit->tickets->history($project, 'SHOP-2');
    $moved = [
      'actor' => 'jira',
      'kind' => 'moved',
      'from' => 'backlog',
      'to' => 'done',
      'text' => 'as Jira says: Closed',
    ];
    self::assertSame($moved, array_diff_key((array) end($closed), ['at' => 0]));
    self::assertSame('in_progress', $this->ticket('SHOP-3')['status'], 'a run\'s in progress stands while Jira\'s kind of status is as it was');
    self::assertSame('review', $this->ticket('SHOP-4')['status'], 'and its review');
    self::assertNull($this->cockpit->tickets->find($project, 'SHOP-5'), 'a removed ticket is not brought back');
    self::assertSame('An old one', $this->ticket('SHOP-6')['title']);

    // Jira moves the one in review on: its kind of status changes to the
    // one review is of, and review stands; then to done, and it is done.
    $jira->put('SHOP-4', 'Tidy the menu', 'indeterminate', 'In Review', 'Story');
    $this->read();
    self::assertSame('review', $this->ticket('SHOP-4')['status']);
    $jira->put('SHOP-4', 'Tidy the menu', 'done', 'Closed', 'Story');
    $this->read();
    self::assertSame('done', $this->ticket('SHOP-4')['status']);
    // And reopened in Jira, it is in the backlog again.
    $jira->put('SHOP-4', 'Tidy the menu', 'new', 'Reopened', 'Story');
    $this->read();
    self::assertSame('backlog', $this->ticket('SHOP-4')['status']);

    // --all asks for every ticket.
    $jira->forget();
    $all = $this->cockpit(['jira:read', 'shop', '--all']);
    self::assertStringContainsString('(every ticket)', $all['out']);
    parse_str((string) parse_url($jira->asked[0]['url'], PHP_URL_QUERY), $whole);
    self::assertSame('project = "SHOP" ORDER BY key ASC', $whole['jql'] ?? NULL);
  }

  /**
   * A ticket the cockpit had before is taken over, not put back (AC-5).
   */
  public function testTicketTheCockpitHadIsTakenOver(): void {
    self::account();
    $this->cockpit->projects->create('shop', 'Shop', '', '', 'SHOP');
    $project = $this->cockpit->projects->id('shop');
    // As an outside tool brought them in: one a run has in progress, one
    // still in the backlog.
    $this->cockpit->tickets->import($project, 1, 'Fix the footer', 'bug', 'in_progress', 'As mirrored.', []);
    $this->cockpit->tickets->import($project, 2, 'Add a search page', 'story', 'backlog', '', []);
    $this->cockpit->jira->set('shop', 'main', 'SHOP', new Operator());
    self::jira()->put('SHOP-1', 'Fix the footer', 'new', 'To Do', 'Bug');
    self::jira()->put('SHOP-2', 'Add a search page', 'done', 'Closed', 'Story');

    $read = $this->read();

    self::assertSame([2, 0, 2, 0], self::pick($read, 'read', 'new', 'changed', 'unchanged'));
    self::assertSame(['in_progress', ''], self::pick($this->ticket('SHOP-1'), 'status', 'body'), 'Jira\'s words; the run\'s state stands, Jira being behind it');
    self::assertSame('done', $this->ticket('SHOP-2')['status'], 'Jira is further on, and is followed');
    self::assertSame('jira', self::dig($this->ticket('SHOP-1'), 'source', 'from'));
  }

  /**
   * The command, the manager's tool and the button each read (AC-6).
   */
  public function testCommandToolAndButtonRead(): void {
    $project = $this->shop();
    $jira = self::jira();
    $jira->put('SHOP-1', 'Fix the footer');
    $jira->put('SHOP-2', 'Add a search page');

    $named = $this->cockpit(['jira:read', 'shop', 'SHOP-2']);

    $said = "shop: 1 ticket(s) read from SHOP at example.atlassian.net (the tickets named): 1 new, 0 changed, 0 unchanged.\n";
    self::assertSame([0, $said], [$named['exit'], $named['out']]);
    self::assertSame(JiraSite::SITE . '/rest/api/3/issue/SHOP-2?fields=summary%2Cdescription%2Cstatus%2Cissuetype', $jira->asked[0]['url']);
    self::assertNull($this->cockpit->tickets->find($project, 'SHOP-1'));

    $tool = $this->tool($this->desk(), 'jira_read', ['project' => 'shop']);

    self::assertFalse($tool['error'], self::words($tool['text']));
    self::assertSame(['shop', 'SHOP', 'example.atlassian.net', 'every ticket', 2, 1, 0, 1, 0], self::pick($tool, 'project', 'jira_project', 'site', 'asked', 'read', 'new', 'changed', 'unchanged', 'passed_over'));
    self::assertNotNull($tool['read_at'] ?? NULL);
    $jira->put('SHOP-3', 'Move the logo');
    $one = $this->tool($this->desk(), 'jira_read', ['project' => 'shop', 'tickets' => ['SHOP-3']]);
    self::assertSame(['the tickets named', 1, 1], self::pick($one, 'asked', 'read', 'new'));

    $jira->put('SHOP-4', 'Tidy the menu');
    $this->browser->loginUser($this->member('mel', 'Mel', 'shop'));
    $this->browser->request('GET', '/p/shop/tickets');
    $this->browser->submitForm('Read from Jira now');
    $this->browser->followRedirect();

    self::assertSelectorTextContains('.flash--success', 'shop: 4 ticket(s) read from SHOP at example.atlassian.net (the tickets updated since the last read): 1 new, 0 changed, 3 unchanged.');
    self::assertSame('Tidy the menu', $this->ticket('SHOP-4')['title']);

    // An agent's seat has no such tool.
    self::assertFalse(self::service(Tools::class)->has('jira_read', $this->shopAgent()));
    $refused = $this->tool($this->shopAgent(), 'jira_read', []);
    self::assertTrue($refused['error']);
    self::assertStringContainsString('jira_read is a manager\'s tool, and yours is an agent\'s seat', self::words($refused['text']));
    self::assertSame('403 reading Jira is a manager\'s: an agent\'s seat reads the ticket it was given.', self::refusal(fn () => $this->cockpit->jira->read($this->cockpit->projects->bySlug('shop'), [], FALSE, $this->shopAgent())));

    // A key that is not the project's is refused before Jira is asked.
    $asked = count($jira->asked);
    foreach (['OTHER-1', 'SHOP-0', 'SHOP-1/../../myself', 'shop-1'] as $key) {
      $bad = $this->cockpit(['jira:read', 'shop', $key]);
      self::assertSame(1, $bad['exit'], $key);
      self::assertStringContainsString('is not a ticket of the Jira project SHOP: its tickets are SHOP-<n>.', $bad['err'], $key);
    }
    self::assertCount($asked, $jira->asked);
    // One Jira does not have is said, and is no failed read.
    $missing = $this->cockpit(['jira:read', 'shop', 'SHOP-99']);
    self::assertSame([1, "Jira has no SHOP-99, or the account may not see it.\n"], [$missing['exit'], $missing['err']]);
    self::assertSame('', $this->cockpit->projects->bySlug('shop')->jiraError);
  }

  /**
   * A run's events attach to a ticket read from Jira (AC-7).
   */
  public function testRunEventsAttachToTicketReadFromJira(): void {
    $project = $this->shop();
    $token = $this->token('shop-agent', Seat::AGENT, $project);
    self::jira()->put('SHOP-12', 'Fix the footer');
    $this->read();
    $run = 'run-0a1b2c3d4e5f';

    $started = $this->request('POST', '/work-items/v1/events', $token, ['events' => [self::event(1, 'run.started', ['preset' => 'default'], $run, 'SHOP-12')]]);

    self::assertSame([200, ['accepted' => 1, 'duplicates' => 0]], [$started->status, self::body($started)]);
    self::assertSame(['in_progress', 'shop-agent'], self::pick($this->ticket('SHOP-12'), 'status', 'assignee'));

    $completed = $this->request('POST', '/work-items/v1/events', $token, ['events' => [self::event(2, 'run.completed', ['outcome' => ['outcome' => 'completed']], $run, 'SHOP-12')]]);

    self::assertSame(200, $completed->status);
    self::assertSame('review', $this->ticket('SHOP-12')['status']);
    $runs = $this->cockpit->runs->list($project, NULL, 'SHOP-12');
    $listed = array_map(static fn (array $one): array => [$one['run_id'], $one['ticket'], $one['status']], $runs);
    self::assertSame([[$run, 'SHOP-12', 'completed']], $listed);
    // And the next read leaves the run's review alone.
    $this->read([], TRUE);
    self::assertSame('review', $this->ticket('SHOP-12')['status']);
  }

  /**
   * A ticket read from Jira, and its project's tickets page, say so (AC-8).
   */
  public function testTicketAndTicketsPageSayTheyAreReadFromJira(): void {
    $this->shop();
    self::jira()->put('SHOP-1', 'Fix the footer', 'indeterminate', 'In Review', 'Bug');
    $this->read();
    $this->browser->loginUser($this->member('mel', 'Mel', 'shop'));

    $crawler = $this->browser->request('GET', '/p/shop/tickets/SHOP-1');

    self::assertStringContainsString('Read from Jira, which is the truth: its words are edited there, not here. Its status in Jira is In Review. Last read', $crawler->filter('#ticket-source')->text());
    self::assertSame('Open in Jira', $crawler->filter('a[href="https://example.atlassian.net/browse/SHOP-1"]')->text());
    $got = $this->tool($this->desk(), 'ticket_get', ['project' => 'shop', 'ticket' => 'SHOP-1']);
    self::assertSame(['jira', 'In Review', 'https://example.atlassian.net/browse/SHOP-1'], self::pick($got['source'] ?? NULL, 'from', 'status', 'url'));
    self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d/', self::words(self::dig($got, 'source', 'read_at')));
    $listed = self::dig($this->tool($this->desk(), 'ticket_list', ['project' => 'shop']), 'tickets', 0, 'source', 'from');
    self::assertSame('jira', $listed);

    $source = $this->browser->request('GET', '/p/shop/tickets')->filter('#jira-source')->text();
    self::assertStringContainsString('These tickets are read from the Jira project SHOP at example.atlassian.net, and Jira is the truth: a ticket is filed and edited there. Last read', $source);
    self::assertSelectorNotExists('#jira-failed');
    self::assertCount(0, $this->browser->getCrawler()->selectLink('New ticket'));
  }

  /**
   * A ticket read from Jira is not edited here, nor one filed (AC-9).
   */
  public function testTicketReadFromJiraIsNotEditedHere(): void {
    $project = $this->shop();
    $token = $this->token('shop-agent', Seat::AGENT, $project);
    self::jira()->put('SHOP-1', 'Fix the footer');
    $this->read();
    $this->browser->loginUser($this->member('mel', 'Mel', 'shop'));
    $crawler = $this->browser->request('GET', '/p/shop/tickets/SHOP-1');
    $before = $this->held(['tickets', 'ticket_log', 'projects']);
    $line = 'SHOP-1 is read from Jira, and Jira is the truth: edit it there (https://example.atlassian.net/browse/SHOP-1), and the next read brings it here.';

    $edits = [
      ['title' => 'Mine'],
      ['type' => 'chore'],
      ['body' => 'Mine.'],
      ['priority' => 5],
      ['extra' => ['a' => 'b']],
      ['waits_on' => []],
    ];
    foreach ($edits as $change) {
      $refused = $this->tool($this->desk(), 'ticket_update', ['project' => 'shop', 'ticket' => 'SHOP-1'] + $change);
      self::assertTrue($refused['error'], (string) json_encode($change));
      self::assertStringContainsString($line, self::words($refused['text']));
    }
    self::assertCount(0, $crawler->selectLink('Edit'), 'the page has no Edit link');
    $this->browser->request('GET', '/p/shop/tickets/SHOP-1/edit');
    self::assertTrue($this->browser->getResponse()->isRedirect('/p/shop/tickets/SHOP-1'));
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', $line);
    $this->browser->request('POST', '/p/shop/tickets/SHOP-1/edit', ['title' => 'Mine']);
    self::assertTrue($this->browser->getResponse()->isRedirect('/p/shop/tickets/SHOP-1'));
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', $line);

    // Filing one: the tool, the page, the API and the import of files.
    $files = 'the tickets of shop are read from Jira, and Jira is the truth: file it there, in the Jira project SHOP, and the next read brings it here.';
    $filed = $this->tool($this->desk(), 'ticket_create', ['project' => 'shop', 'title' => 'Mine', 'type' => 'feature']);
    self::assertTrue($filed['error']);
    self::assertStringContainsString($files, self::words($filed['text']));
    $this->browser->request('GET', '/p/shop/tickets/new');
    self::assertTrue($this->browser->getResponse()->isRedirect('/p/shop/tickets'));
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', ucfirst($files));
    $this->browser->request('POST', '/p/shop/tickets/new', ['title' => 'Mine', 'type' => 'feature']);
    self::assertTrue($this->browser->getResponse()->isRedirect('/p/shop/tickets'));
    $args = [
      'title' => 'Mine',
      'type' => 'feature',
      'body' => '',
    ];
    $posted = $this->request('POST', '/work-items/v1/items', $token, $args);
    self::assertSame(403, $posted->status);
    self::assertStringContainsString('Jira is the truth', $posted->body);
    $import = $this->cockpit(['ticket:import', 'shop', __DIR__ . '/fixtures/tickets']);
    self::assertSame(1, $import['exit']);
    self::assertStringStartsWith('the tickets of shop are read from Jira (cockpit jira:read shop), and Jira is the truth: ticket:import is for a project whose tickets are files.', $import['err']);

    self::assertSame($before, $this->held(['tickets', 'ticket_log', 'projects']), 'nothing was changed');
  }

  /**
   * Done is Jira's to say; the other moves and the rest work (AC-10).
   */
  public function testDoneIsJirasAndTheOtherMovesAreMade(): void {
    $project = $this->shop();
    self::jira()->put('SHOP-1', 'Fix the footer');
    self::jira()->put('SHOP-2', 'Move the logo', 'done', 'Closed');
    $this->read();
    $move = fn (string $key, string $to): array => $this->tool($this->desk(), 'ticket_move', [
      'project' => 'shop',
      'ticket' => $key,
      'to' => $to,
    ]);
    $line = 'is read from Jira, and Jira is the truth: Jira says when a ticket is done and when it is open again.';

    foreach (['ready', 'backlog', 'in_progress', 'ready', 'in_progress', 'review', 'in_progress', 'review'] as $to) {
      $moved = $move('SHOP-1', $to);
      self::assertFalse($moved['error'], $to . ': ' . self::words($moved['text']));
      self::assertSame($to, $moved['status'] ?? NULL);
    }
    $done = $move('SHOP-1', 'done');
    self::assertTrue($done['error']);
    self::assertStringContainsString('SHOP-1 ' . $line, self::words($done['text']));
    $reopened = $move('SHOP-2', 'ready');
    self::assertTrue($reopened['error']);
    self::assertStringContainsString('SHOP-2 ' . $line, self::words($reopened['text']));
    self::assertSame(['review', 'done'], [$this->ticket('SHOP-1')['status'], $this->ticket('SHOP-2')['status']]);

    // On the page: no button into done, and a form sent for it is refused.
    $this->browser->loginUser($this->member('mel', 'Mel', 'shop'));
    $crawler = $this->browser->request('GET', '/p/shop/tickets/SHOP-1');
    self::assertSame(['Send back for rework'], $crawler->filter('button[name="to"]')->each(static fn ($button): string => trim($button->text())));
    self::assertStringContainsString('Jira says when it is done: close it there.', $crawler->filter('aside')->text());
    $form = $crawler->selectButton('Send back for rework')->form();
    $token = self::words($form->getPhpValues()['_token'] ?? '');
    $this->browser->request('POST', $form->getUri(), ['_token' => $token, 'to' => 'done']);
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', 'SHOP-1 ' . $line);
    self::assertSame('review', $this->ticket('SHOP-1')['status']);
    $closed = $this->browser->request('GET', '/p/shop/tickets/SHOP-2');
    self::assertCount(0, $closed->filter('button[name="to"]'));
    self::assertStringContainsString('Jira says when a ticket is done and when it is open again: reopen it there.', $closed->filter('aside')->text());

    // What is the cockpit's own works as before.
    $this->cockpit->specs->save($project, 'footer', 'The footer', 'What it is to do.', $this->desk());
    $this->shopAgent();
    $args = [
      'project' => 'shop',
      'ticket' => 'SHOP-1',
      'text' => 'Seen.',
    ];
    self::assertFalse($this->tool($this->desk(), 'ticket_comment', $args)['error']);
    $args = [
      'project' => 'shop',
      'ticket' => 'SHOP-1',
      'spec' => 'footer',
    ];
    self::assertSame('footer', $this->tool($this->desk(), 'ticket_update', $args)['spec'] ?? NULL);
    $args = [
      'project' => 'shop',
      'ticket' => 'SHOP-1',
      'seat' => 'shop-agent',
    ];
    self::assertSame('shop-agent', $this->tool($this->desk(), 'ticket_assign', $args)['assignee'] ?? NULL);
    self::assertNull($this->tool($this->shopAgent(), 'ticket_release', ['ticket' => 'SHOP-1'])['assignee'] ?? NULL);
    $move('SHOP-1', 'in_progress');
    $move('SHOP-1', 'ready');
    $args = [
      'project' => 'shop',
      'ticket' => 'SHOP-1',
      'where' => 'top',
    ];
    self::assertSame(['SHOP-1'], $this->tool($this->desk(), 'queue_place', $args)['queue'] ?? NULL);
    self::assertSame('shop-agent', $this->tool($this->shopAgent(), 'ticket_claim', ['ticket' => 'SHOP-1'])['assignee'] ?? NULL);
    $kinds = array_column($this->cockpit->tickets->history($project, 'SHOP-1'), 'kind');
    self::assertContains('comment', $kinds);
    self::assertContains('claimed', $kinds);
  }

  /**
   * The cockpit only reads Jira, with the account in a header (AC-11).
   */
  public function testCockpitOnlyReadsJira(): void {
    $this->shop();
    $jira = self::jira();
    $jira->page = 2;
    foreach ([1, 2, 3, 4, 5] as $n) {
      $jira->put('SHOP-' . $n, 'Ticket ' . $n);
    }

    $read = $this->read();
    $this->read(['SHOP-2', 'SHOP-4']);
    $this->read();

    self::assertSame([5, 5], self::pick($read, 'read', 'new'), 'every page was read');
    self::assertCount(8, $jira->asked, 'three pages, two tickets by key, and three pages of what changed');
    foreach ($jira->asked as $request) {
      self::assertSame('GET', $request['method']);
      self::assertSame('', $request['body']);
      self::assertMatchesRegularExpression('#\Ahttps://example\.atlassian\.net/rest/api/3/(search/jql\?jql=|issue/SHOP-\d+\?fields=)#', $request['url']);
      self::assertNoSecret($request['url'], 'the address');
      self::assertNoSecret(rawurldecode($request['url']), 'the address, read');
      self::assertContains('Authorization: Basic ' . base64_encode(self::USER . ':' . self::TOKEN), $request['headers']);
    }

    // A redirect is not followed: it is a failed read.
    $jira->forget();
    $jira->answers(302, '', ['location: https://elsewhere.example/rest/api/3/search/jql']);
    $line = self::refusal(fn () => $this->read());
    self::assertSame('409 Jira at example.atlassian.net answered 302, a redirect, which the cockpit does not follow. Nothing was changed.', $line);
    self::assertCount(1, $jira->asked);
    self::assertStringStartsWith(JiraSite::SITE . '/', $jira->asked[0]['url']);
  }

  /**
   * The user and the token are never shown (AC-12).
   */
  public function testUserAndTokenAreNeverShown(): void {
    $this->shop();
    $jira = self::jira();
    $jira->put('SHOP-1', 'Fix the footer');
    $this->browser->loginUser($this->person('admin', 'Ada', TRUE));
    $basic = base64_encode(self::USER . ':' . self::TOKEN);
    $ways = [
      'answers' => static fn () => $jira->works(),
      'refuses' => static fn () => $jira->answers(401, '{"errorMessages":["' . self::TOKEN . ' of ' . self::USER . ' is not accepted"]}'),
      'breaks' => static fn () => $jira->breaks('Could not resolve host for "https://' . rawurlencode(self::USER) . ':' . self::TOKEN . '@example.atlassian.net/" with header Authorization: Basic ' . $basic),
      'fails' => static fn () => $jira->answers(500, '<html>' . self::TOKEN . ' ' . self::USER . '</html>'),
      'answers junk' => static fn () => $jira->answers(200, '{"issues": "' . self::TOKEN . '"}'),
    ];

    foreach ($ways as $way => $set) {
      $set();
      $command = $this->cockpit(['jira:read', 'shop']);
      self::assertSame($way === 'answers' ? 0 : 1, $command['exit'], $way);
      self::assertNoSecret($command['out'] . $command['err'], $way . ': the command');
      self::assertNoSecret($this->cockpit(['jira:read', 'shop', 'SHOP-1'])['err'], $way . ': the command, by key');
      self::assertNoSecret($this->cockpit(['jira:read'])['err'], $way . ': the command, every project');
      $tool = $this->tool($this->desk(), 'jira_read', ['project' => 'shop', 'all' => TRUE]);
      self::assertSame($way !== 'answers', $tool['error'], $way);
      self::assertNoSecret(self::words($tool['text']), $way . ': jira_read');
      self::assertNoSecret(self::words($this->tool($this->desk(), 'project_get', ['project' => 'shop'])['text']), $way . ': project_get');
      $got = $this->tool($this->desk(), 'ticket_get', ['project' => 'shop', 'ticket' => 'SHOP-1']);
      self::assertNoSecret(self::words($got['text']), $way . ': ticket_get');
      $this->browser->request('GET', '/p/shop/tickets');
      $this->browser->submitForm('Read from Jira now');
      $this->browser->followRedirect();
      self::assertNoSecret((string) $this->browser->getResponse()->getContent(), $way . ': the tickets page after the button');
      foreach (['/p/shop/settings', '/p/shop/tickets', '/p/shop/tickets/SHOP-1', '/p/shop/tickets/SHOP-1?tab=history'] as $path) {
        self::assertNoSecret($this->page($path)['html'], $way . ': ' . $path);
      }
      $said = $this->cockpit(['project:jira', 'shop']);
      self::assertStringStartsWith('shop reads its tickets from the Jira project SHOP at example.atlassian.net, with the account main.', $said['out']);
      self::assertNoSecret($said['out'] . $said['err'], $way . ': project:jira');
      self::assertNoSecret($this->held(), $way . ': the database');
    }
    $lines = self::service(Lines::class)->lines;
    self::assertGreaterThanOrEqual(12, count($lines), 'each failed read was logged');
    foreach ($lines as $logged) {
      self::assertStringStartsWith('warning Jira could not be read for the project {project}: {why} {"project":"shop","why":"Jira at example.atlassian.net ', $logged);
    }
    self::assertStringStartsWith('warning Jira could not be read for the project {project}: {why} {"project":"shop","why":"Jira at example.atlassian.net refused the account (401)', $lines[0]);
    self::assertNoSecret(implode("\n", $lines), 'the log');
    self::assertStringNotContainsString($basic, implode("\n", $lines));
  }

  /**
   * When Jira fails, what was read is kept and the page says so (AC-13).
   */
  public function testFailureChangesNothingAndThePageSaysSo(): void {
    $this->shop();
    $jira = self::jira();
    $jira->put('SHOP-1', 'Fix the footer');
    $jira->put('SHOP-2', 'Add a search page');
    $this->read();
    $jira->put('SHOP-1', 'Changed in Jira', 'done', 'Closed');
    $jira->put('SHOP-3', 'New in Jira');
    $before = $this->held(['tickets', 'ticket_log']);
    $this->browser->loginUser($this->member('mel', 'Mel', 'shop'));
    $ways = [
      'answered 503, not 200' => static fn () => $jira->answers(503),
      'refused the account (401): its user or its token is not accepted' => static fn () => $jira->answers(401),
      'refused the account (403): it may not read there' => static fn () => $jira->answers(403),
      'refused the question (400): it may have no project SHOP, or the account may not see it' => static fn () => $jira->answers(400),
      'asked the cockpit to wait (429): read again later' => static fn () => $jira->answers(429),
      'did not answer, or its address is on a private network, which the cockpit does not ask' => static fn () => $jira->breaks('no route to host'),
      'answered what is not JSON as Jira writes it' => static fn () => $jira->answers(200, '<html>Sign in</html>'),
      'answered what is not its list of tickets' => static fn () => $jira->answers(200, '{"total": 3}'),
    ];

    foreach ($ways as $why => $set) {
      $set();
      $line = 'Jira at example.atlassian.net ' . $why . '. Nothing was changed.';

      $command = $this->cockpit(['jira:read', 'shop']);
      $tool = $this->tool($this->desk(), 'jira_read', ['project' => 'shop']);

      self::assertSame([1, '', $line . "\n"], [$command['exit'], $command['out'], $command['err']], $why);
      self::assertTrue($tool['error'], $why);
      self::assertStringContainsString($line, self::words($tool['text']));
      self::assertSame($before, $this->held(['tickets', 'ticket_log']), $why . ': no ticket was changed');
      $failed = $this->browser->request('GET', '/p/shop/tickets')->filter('#jira-failed')->text();
      self::assertStringStartsWith('Jira could not be read, ', $failed);
      self::assertStringContainsString(': ' . $line . ' What is here is what was last read, ', $failed);
      self::assertSame(['Fix the footer', 'Add a search page'], $this->browser->getCrawler()->filter('table.table tbody tr td:nth-child(2)')->each(static fn ($cell): string => $cell->text()));
      $every = $this->cockpit(['jira:read']);
      self::assertSame([1, 'shop: ' . $line . "\n"], [$every['exit'], $every['err']]);
    }
    $about = $this->tool($this->desk(), 'project_get', ['project' => 'shop'])['jira'] ?? NULL;
    self::assertNotNull(self::dig($about, 'failed_at'));
    self::assertNotNull(self::dig($about, 'read_at'), 'when it was last read is kept');

    // The next read that succeeds takes the line away.
    $jira->works();
    $read = $this->cockpit(['jira:read', 'shop']);
    self::assertSame(0, $read['exit']);
    $this->browser->request('GET', '/p/shop/tickets');
    self::assertSelectorNotExists('#jira-failed');
    self::assertSame('Changed in Jira', $this->ticket('SHOP-1')['title']);
    self::assertSame('New in Jira', $this->ticket('SHOP-3')['title']);
  }

  /**
   * A site on a private network is not asked (AC-14).
   */
  public function testAddressOnPrivateNetworkIsNotAsked(): void {
    $this->cockpit->projects->create('shop', 'Shop', '', '', 'SHOP');
    $jira = self::jira();
    $jira->put('SHOP-1', 'Fix the footer');
    // The cockpit's own guard over the stand-in: what stands between the
    // cockpit and Jira outside the tests.
    $guarded = new Jira(
      $this->cockpit->unit,
      $this->cockpit->projects,
      $this->cockpit->tickets,
      new JiraAccounts(),
      new NoPrivateNetworkHttpClient(new MockHttpClient($jira)),
      self::service(Lines::class),
    );

    foreach (['https://10.1.2.3', 'https://127.0.0.1', 'https://192.168.1.20:8443', 'https://169.254.169.254'] as $site) {
      self::account('INSIDE', $site);
      $guarded->set('shop', 'inside', 'SHOP', new Operator());
      $host = substr($site, strlen('https://'));

      $line = self::refusal(fn () => $guarded->read($this->cockpit->projects->bySlug('shop'), [], FALSE, new Operator()));

      self::assertSame('409 Jira at ' . $host . ' did not answer, or its address is on a private network, which the cockpit does not ask. Nothing was changed.', $line);
      self::assertSame([], $jira->asked, $site);
      self::assertSame(0, $this->rows('tickets'));
    }

    $services = Yaml::parseFile(dirname(__DIR__) . '/config/services.yaml');
    self::assertSame(NoPrivateNetworkHttpClient::class, self::dig($services, 'services', 'cockpit.jira_http', 'class'));
    self::assertSame(['@http_client'], self::dig($services, 'services', 'cockpit.jira_http', 'arguments'));
    self::assertSame(MockHttpClient::class, self::dig($services, 'when@test', 'services', 'cockpit.jira_http', 'class'), 'only the tests replace it');
    $source = (string) file_get_contents(dirname(__DIR__) . '/src/Domain/Jira.php');
    self::assertStringContainsString("#[Autowire(service: 'cockpit.jira_http')]", $source);
    self::assertSame(1, substr_count($source, '->request('), 'one place asks Jira');
    self::assertStringContainsString("\$this->http->request('GET',", $source);
  }

  /**
   * Turned off again, the tickets stay and are ordinary tickets (AC-15).
   */
  public function testTurnedOffAgainTheTicketsAreOrdinaryTickets(): void {
    $project = $this->shop();
    $jira = self::jira();
    $jira->put('SHOP-1', 'Fix the footer');
    $jira->put('SHOP-2', 'Move the logo', 'done', 'Closed');
    $this->read();
    $jira->forget();

    $off = $this->cockpit(['project:jira', 'shop', '--off']);

    $said = "shop does not read its tickets from Jira. The accounts the environment names: main.\n";
    self::assertSame([0, $said], [$off['exit'], $off['out']]);
    self::assertSame(2, $this->rows('tickets', $project), 'the tickets stay');
    $this->browser->loginUser($this->member('mel', 'Mel', 'shop'));
    foreach (['/p/shop/settings', '/p/shop/tickets'] as $path) {
      self::assertStringNotContainsStringIgnoringCase('jira', $this->page($path)['html'], $path);
    }
    $crawler = $this->browser->request('GET', '/p/shop/tickets/SHOP-1');
    self::assertCount(0, $crawler->filter('#ticket-source'));
    self::assertCount(0, $crawler->selectLink('Open in Jira'));
    self::assertCount(1, $crawler->selectLink('Edit'));
    self::assertArrayNotHasKey('jira', $this->tool($this->desk(), 'project_get', ['project' => 'shop']));
    $args = [
      'project' => 'shop',
      'ticket' => 'SHOP-1',
    ];
    self::assertArrayNotHasKey('source', $this->tool($this->desk(), 'ticket_get', $args));

    // Edited, moved to done and reopened, filed and imported as any other.
    $args = [
      'project' => 'shop',
      'ticket' => 'SHOP-1',
      'title' => 'Mine now',
    ];
    self::assertSame('Mine now', $this->tool($this->desk(), 'ticket_update', $args)['title'] ?? NULL);
    $this->browser->request('GET', '/p/shop/tickets/SHOP-1/edit');
    $this->browser->submitForm('Save', ['title' => 'Mine, on the page']);
    self::assertSame('Mine, on the page', $this->ticket('SHOP-1')['title']);
    foreach (['in_progress', 'review', 'done', 'ready'] as $to) {
      $args = [
        'project' => 'shop',
        'ticket' => 'SHOP-1',
        'to' => $to,
      ];
      self::assertSame($to, $this->tool($this->desk(), 'ticket_move', $args)['status'] ?? NULL);
    }
    $args = [
      'project' => 'shop',
      'ticket' => 'SHOP-2',
      'to' => 'ready',
    ];
    self::assertSame('ready', $this->tool($this->desk(), 'ticket_move', $args)['status'] ?? NULL);
    $args = [
      'project' => 'shop',
      'title' => 'Filed here',
      'type' => 'feature',
    ];
    self::assertSame('SHOP-3', $this->tool($this->desk(), 'ticket_create', $args)['id'] ?? NULL);
    $folder = sys_get_temp_dir() . '/cockpit-jira-test-' . bin2hex(random_bytes(4));
    mkdir($folder . '/open', 0700, TRUE);
    file_put_contents($folder . '/open/SHOP-9-from-a-file.md', "---\ntitle: From a file\nstatus: ready\ntype: chore\n---\n\nAs its file says.\n");
    try {
      $import = $this->cockpit(['ticket:import', 'shop', $folder]);
    }
    finally {
      unlink($folder . '/open/SHOP-9-from-a-file.md');
      rmdir($folder . '/open');
      rmdir($folder);
    }
    self::assertSame([0, "shop: 1 ticket(s) imported, 0 left alone.\n"], [$import['exit'], $import['out']]);

    $read = $this->cockpit(['jira:read', 'shop']);
    self::assertSame(1, $read['exit']);
    self::assertStringStartsWith('shop does not read its tickets from Jira.', $read['err']);
    self::assertStringStartsWith('No project reads its tickets from Jira: nothing was asked.', $this->cockpit(['jira:read'])['out']);
    $this->browser->request('POST', '/p/shop/tickets/jira-read');
    self::assertSame(404, $this->browser->getResponse()->getStatusCode());
    self::assertSame([], $jira->asked);

    // An admin turns it off on the page too.
    $this->cockpit->jira->set('shop', 'main', 'SHOP', new Operator());
    $this->browser->loginUser($this->person('admin', 'Ada', TRUE));
    $this->browser->request('GET', '/p/shop/settings');
    $this->browser->submitForm('Stop reading Jira');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Shop no longer reads its tickets from Jira. They stay, as ordinary tickets.');
    self::assertFalse($this->cockpit->projects->bySlug('shop')->readsJira());
  }

  /**
   * A project that does not read Jira is as it was (AC-16).
   */
  public function testProjectThatDoesNotReadJiraIsAsItWas(): void {
    self::account();
    $project = $this->project();
    $token = $this->token('agent', Seat::AGENT, $project);

    $import = $this->cockpit(['ticket:import', 'demo', __DIR__ . '/fixtures/tickets']);
    $started = $this->request('POST', '/work-items/v1/events', $token, ['events' => [self::event(1, 'run.started', [], 'run-8c2d4e6f1a3b', 'TICKET-3')]]);
    $args = [
      'title' => 'One more',
      'type' => 'feature',
      'body' => '',
    ];
    $filed = $this->request('POST', '/work-items/v1/items', $token, $args);

    self::assertSame([0, "demo: 3 ticket(s) imported, 1 left alone.\n"], [$import['exit'], $import['out']]);
    self::assertSame(['accepted' => 1, 'duplicates' => 0], self::body($started));
    $ticket = $this->cockpit->tickets->get($project, 'TICKET-3');
    self::assertSame('in_progress', $ticket['status']);
    self::assertArrayNotHasKey('source', $ticket);
    self::assertSame(201, $filed->status);
    $args = [
      'project' => 'demo',
      'ticket' => 'TICKET-7',
      'title' => 'Edited',
    ];
    self::assertSame('Edited', $this->tool($this->desk(), 'ticket_update', $args)['title'] ?? NULL);
    self::assertSame([], self::jira()->asked);
  }

  /**
   * The two new actions say what else does the same (AC-17).
   */
  public function testNewActionsDeclareWhatElseDoesTheSame(): void {
    $without = self::service(Actions::class)->look();
    $actions = array_column($without['actions'], NULL, 'route');

    self::assertSame([], $without['problems']);
    self::assertSame([[], ['project:jira'], '', ''], self::pick($actions['cockpit_settings_jira'] ?? NULL, 'tools', 'commands', 'except', 'ticket'));
    self::assertSame([['jira_read'], ['jira:read'], '', ''], self::pick($actions['cockpit_tickets_jira_read'] ?? NULL, 'tools', 'commands', 'except', 'ticket'));
    self::assertSame(['jira_read' => 'no COCKPIT_JIRA_<NAME>_SITE, _USER and _TOKEN'], self::dig($actions, 'cockpit_tickets_jira_read', 'off'));
    $printed = $this->cockpit(['actions']);
    self::assertSame(0, $printed['exit']);
    self::assertMatchesRegularExpression('#^POST +/p/\{project\}/settings/jira +cockpit project:jira$#m', $printed['out']);
    self::assertMatchesRegularExpression('#^POST +/p/\{project\}/tickets/jira-read +tool jira_read \(turned off: no COCKPIT_JIRA_<NAME>_SITE, _USER and _TOKEN\); cockpit jira:read$#m', $printed['out']);

    // With an account the tool is there, and nothing is said to be off.
    self::ensureKernelShutdown();
    self::account();
    static::createClient();
    $with = self::service(Actions::class)->look();
    self::assertSame([], $with['problems']);
    self::assertTrue(self::service(Tools::class)->exists('jira_read'));
    self::assertSame([], self::dig(array_column($with['actions'], NULL, 'route'), 'cockpit_tickets_jira_read', 'off'));
  }

  /**
   * The documents say how it is given, turned on, read and refused (AC-18).
   */
  public function testDocumentsSayHowJiraIsReadAndWhatIsNotBuilt(): void {
    $root = dirname(__DIR__, 2);
    $readme = (string) file_get_contents($root . '/README.md');
    $design = (string) file_get_contents($root . '/docs/design.md');
    $extending = (string) file_get_contents($root . '/docs/extending.md');
    $env = (string) file_get_contents(dirname(__DIR__) . '/.env');

    self::assertStringContainsString('## Tickets from Jira', $readme);
    $named = [
      // How an account is given, and that it is never stored or shown.
      '`COCKPIT_JIRA_<NAME>_SITE`',
      '`COCKPIT_JIRA_<NAME>_USER`',
      '`COCKPIT_JIRA_<NAME>_TOKEN`',
      '`.env.local`',
      'never stored',
      // How a project turns it on and off, and who may.
      'cockpit project:jira <slug> --account=<name> --project=<KEY>',
      'cockpit project:jira <slug> --off',
      'An admin',
      // What is read, how often, and by what.
      'cockpit jira:read',
      '`jira_read`',
      'Read from Jira now',
      'every ten minutes',
      '/rest/api/3/search/jql',
      // What a ticket read from Jira refuses.
      'Jira is the truth',
      '`ticket_update`',
      // What is not built.
      '**Writing to Jira.**',
    ];
    foreach ($named as $words) {
      self::assertStringContainsString($words, $readme, 'the README says ' . $words);
    }
    self::assertMatchesRegularExpression('/^\| Jira \| +\| `jira_read`\\\\\* \|$/m', $readme, 'the tools table has it');
    self::assertStringContainsString('Jira as a ticket source', $design);
    foreach (['COCKPIT_JIRA_<NAME>_SITE', 'NoPrivateNetworkHttpClient', 'no cockpit-wide'] as $words) {
      self::assertStringContainsString($words, $design, 'docs/design.md says ' . $words);
    }
    self::assertStringContainsString('| `Jira` |', $extending);
    self::assertStringContainsString('# COCKPIT_JIRA_MAIN_SITE=https://example.atlassian.net', $env);
    self::assertDoesNotMatchRegularExpression('/^COCKPIT_JIRA_/m', $env, 'the committed file sets no account');
    foreach ([$readme, $design, $extending, $env] as $document) {
      self::assertDoesNotMatchRegularExpression('#https://(?!example\.)[a-z0-9-]+\.atlassian\.net#', $document, 'no real site is named');
    }
  }

}
