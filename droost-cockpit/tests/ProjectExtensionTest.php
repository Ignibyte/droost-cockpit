<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Domain\Extensions;
use Droost\Cockpit\Domain\Health;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\HealthFinding;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Tests\Extension\CalendarNav;
use Droost\Cockpit\Tests\Extension\Regional\DeskCheck;
use Droost\Cockpit\Tests\Extension\Regional\OfficeCheck;
use Droost\Cockpit\Tests\Extension\Regional\OfficeController;
use Droost\Cockpit\Tests\Extension\Regional\OfficeListener;
use Droost\Cockpit\Tests\Extension\Regional\OfficeTools;
use Droost\Cockpit\Tests\Extension\Regional\Regional;
use Droost\Cockpit\Tests\Extension\Regional\RegionalNav;
use Droost\Cockpit\Tests\Extension\Regional\RegionalPanel;
use Droost\Cockpit\Tests\Extension\Regional\RegionalTicketPanel;
use Droost\Cockpit\Tests\Extension\TwinA\Twin as TwinA;
use Droost\Cockpit\Tests\Extension\TwinB\Twin as TwinB;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * An extension that is for projects is there only where it is turned on.
 *
 * The stand-in is tests/Extension/Regional: a class that says it is for
 * projects, and beside it one class for each socket, each keeping whether
 * the cockpit asked it. Two projects, a member of one (rae, in demo), a
 * member of both (bo) and an admin (ann).
 */
final class ProjectExtensionTest extends CockpitTestCase {

  /**
   * The rule under test.
   */
  private Extensions $extensions;

  /**
   * The people, by the name they sign in with.
   *
   * @var array<string, \Droost\Cockpit\Entity\User>
   */
  private array $people = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->extensions = self::service(Extensions::class);
    $this->cockpit->projects->create('demo', 'Demo Site');
    $this->cockpit->projects->create('other', 'Other Site');
    $this->people = [
      'rae' => $this->member('rae', 'Rae'),
      'bo' => $this->member('bo', 'Bo'),
      'ann' => $this->person('ann', 'Ann', TRUE),
    ];
    $this->cockpit->members->add($this->in('other'), $this->people['bo'], new Operator());
  }

  /**
   * A project by its slug.
   */
  private function in(string $slug): Project {
    return $this->cockpit->projects->bySlug($slug);
  }

  /**
   * Turns the stand-in on for a project, as the operator.
   */
  private function on(string $slug): void {
    $this->extensions->turnOn('regional', $slug, new Operator());
  }

  /**
   * Signs a person in and opens a page; answers the page's whole text.
   */
  private function get(string $who, string $path): string {
    $this->browser->loginUser($this->people[$who]);
    $this->browser->request('GET', $path);
    return (string) $this->browser->getResponse()->getContent();
  }

  /**
   * The text of what a selector finds on the page last opened; '' for none.
   */
  private function said(string $selector): string {
    return trim($this->browser->getCrawler()->filter($selector)->text(''));
  }

  /**
   * Sends the Extensions page's form, as the page would.
   */
  private function post(string $who, string $path, string $name, string $project): void {
    $this->get($who, '/extensions');
    $token = (string) $this->browser->getCrawler()->filter('form[action^="/extensions/"] input[name="_token"]')->first()->attr('value');
    $this->browser->request('POST', $path, ['_token' => $token, 'name' => $name, 'project' => $project]);
  }

  /**
   * Runs `cockpit <words>` and answers its exit code and its two streams.
   *
   * @param list<string> $argv
   *   The words after `cockpit`.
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
    $exit = $tester->run($input, ['capture_stderr_separately' => TRUE]);
    return ['exit' => $exit, 'out' => $tester->getDisplay(), 'err' => $tester->getErrorOutput()];
  }

  /**
   * The names of the tools a seat is listed.
   *
   * @return list<string>
   *   The names.
   */
  private function listed(Seat $seat): array {
    $answer = self::service(Server::class)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $seat);
    return array_values(array_filter(array_column((array) self::dig($answer, 'result', 'tools'), 'name'), is_string(...)));
  }

  /**
   * Calls the stand-in's tool as a seat.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who calls.
   * @param array<string, mixed> $arguments
   *   The arguments.
   *
   * @return array{error: bool, text: string}
   *   Whether it was refused, and what it said.
   */
  private function call(Seat $seat, array $arguments = []): array {
    $answer = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => 'office_hours', 'arguments' => $arguments],
    ], $seat);
    $text = self::words(self::dig($answer, 'result', 'content', 0, 'text'));
    // What the tool answers is JSON, laid out; a refusal is its one line.
    $data = json_decode($text, TRUE);
    return [
      'error' => self::dig($answer, 'result', 'isError') === TRUE,
      'text' => is_array($data) ? (string) json_encode($data) : $text,
    ];
  }

  /**
   * A person's own seat, bound to no project: it reaches what they do.
   */
  private function seatOf(string $who): Seat {
    $seat = $this->manager($who . '-app');
    $seat->owner = $this->people[$who];
    $this->cockpit->unit->em->flush();
    return $seat;
  }

  /**
   * AC-1: it is listed under its title with its classes, and is off at first.
   */
  public function testExtensionForProjectsIsListedAndOffUntilTurnedOn(): void {
    $declared = $this->extensions->declared()['regional'];
    self::assertSame(['regional', 'Regional offices', Regional::class], self::pick($declared, 'name', 'title', 'class'));
    self::assertSame('Droost\Cockpit\Tests\Extension\Regional', $declared['namespace']);
    foreach (['demo', 'other'] as $slug) {
      self::assertFalse($this->extensions->on('regional', $this->in($slug)), 'off for ' . $slug . ' until it is turned on');
    }
    self::assertSame([], $this->extensions->projects('regional', new Operator()));

    $this->get('ann', '/extensions');
    self::assertResponseIsSuccessful();
    $card = $this->said('#extension-regional');
    self::assertStringStartsWith('Regional offices', $card);
    self::assertSame('for projects', $this->said('#extension-regional .badge--info'));
    $classes = [
      Regional::class,
      RegionalNav::class,
      RegionalPanel::class,
      RegionalTicketPanel::class,
      OfficeCheck::class,
      DeskCheck::class,
      OfficeTools::class,
      OfficeListener::class,
      OfficeController::class,
    ];
    foreach ($classes as $class) {
      self::assertStringContainsString($class, $card, 'each of its classes is listed under it');
    }
    self::assertSame(['off', 'off'], $this->browser->getCrawler()->filter('#extension-regional .extension-choice .badge')->each(static fn ($badge): string => $badge->text()));

    // An extension with no such class is of no extension for projects: it
    // is listed as before and asked for every project, with nothing turned
    // on anywhere.
    self::assertNull($this->extensions->of(CalendarNav::class));
    self::assertTrue($this->extensions->asked(CalendarNav::class, $this->in('other')));
    self::assertTrue($this->extensions->asked(CalendarNav::class, NULL));
    self::assertCount(0, $this->browser->getCrawler()->filter('.extension-for-projects:contains("CalendarNav")'));
    self::assertSelectorTextContains('.page-body', CalendarNav::class);
    $this->get('bo', '/p/other/tickets');
    self::assertSelectorTextContains('.topbar .nav', 'Release calendar');
    $this->get('bo', '/p/other/release-calendar');
    self::assertSame('Releases of Other Site.', $this->said('#releases'));
  }

  /**
   * AC-2: an admin turns it on and off on the page; the choice is kept.
   */
  public function testAdminTurnsItOnAndOffAndTheChoiceIsKept(): void {
    $this->post('ann', '/extensions/on', 'regional', 'demo');
    self::assertResponseRedirects('/extensions#for-projects');
    self::assertTrue($this->extensions->on('regional', $this->in('demo')));
    self::assertFalse($this->extensions->on('regional', $this->in('other')));
    $this->get('ann', '/extensions');
    self::assertStringContainsString('Regional offices is on for Demo Site.', $this->said('.flash--success'));
    self::assertMatchesRegularExpression('/^Demo Site\s+on\s+turned on by Ann, just now\s+Turn off$/', $this->said('#extension-regional-demo'));
    self::assertMatchesRegularExpression('/^Other Site\s+off\s+Turn on$/', $this->said('#extension-regional-other'));
    self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d UTC$/', (string) $this->browser->getCrawler()->filter('#extension-regional-demo span[title]')->attr('title'));

    $this->post('ann', '/extensions/off', 'regional', 'demo');
    self::assertFalse($this->extensions->on('regional', $this->in('demo')));
    $this->get('ann', '/extensions');
    self::assertMatchesRegularExpression('/^Demo Site\s+off\s+turned off by Ann, just now\s+Turn on$/', $this->said('#extension-regional-demo'));
    $rows = 'SELECT e.name, p.slug, e.is_on, e.changed_by FROM project_extensions e JOIN projects p ON p.id = e.project_id ORDER BY e.id';
    self::assertSame([['regional', 'demo', 0, 'Ann']], $this->cockpit->unit->em->getConnection()->fetchAllNumeric($rows));

    // The commands do the same, as the operator.
    $turned = $this->cockpit(['extension:on', 'regional', 'other']);
    self::assertSame("Regional offices is on for the project other.\n", $turned['out']);
    self::assertSame([0, ''], [$turned['exit'], $turned['err']]);
    $again = $this->cockpit(['extension:on', 'regional', 'other']);
    self::assertSame("Regional offices was on for the project other already.\n", $again['out']);
    $this->cockpit(['extension:on', 'regional', 'demo']);
    $list = $this->cockpit(['extension:list']);
    self::assertSame([0, ''], [$list['exit'], $list['err']]);
    self::assertMatchesRegularExpression('/^regional\s+Regional offices\s+on for demo, other$/m', $list['out']);
    $turned = $this->cockpit(['extension:off', 'regional', 'demo']);
    self::assertSame("Regional offices is off for the project demo.\n", $turned['out']);
    self::assertSame([0, ''], [$turned['exit'], $turned['err']]);
    self::assertMatchesRegularExpression('/^regional\s+Regional offices\s+on for other$/m', $this->cockpit(['extension:list'])['out']);
    self::assertSame([['regional', 'demo', 0, 'operator'], ['regional', 'other', 1, 'operator']], $this->cockpit->unit->em->getConnection()->fetchAllNumeric($rows));

    // A cockpit that is started again answers as before.
    self::ensureKernelShutdown();
    $this->browser = static::createClient();
    $again = self::service(Extensions::class);
    self::assertNotSame($this->extensions, $again, 'a cockpit of its own, over the same database');
    $projects = self::service(Cockpit::class)->projects;
    self::assertTrue($again->on('regional', $projects->bySlug('other')));
    self::assertFalse($again->on('regional', $projects->bySlug('demo')));
  }

  /**
   * AC-3: only an admin turns it; a wrong name and a wrong project are refused.
   */
  public function testOnlyAnAdminTurnsItAndWhatIsNotThereIsRefused(): void {
    $this->on('other');
    $page = $this->get('rae', '/extensions');
    self::assertResponseIsSuccessful();
    self::assertCount(0, $this->browser->getCrawler()->filter('form[action^="/extensions/"]'), 'no form for who is no admin');
    self::assertCount(1, $this->browser->getCrawler()->filter('#extension-regional .extension-choice'), 'only the project that is theirs');
    self::assertMatchesRegularExpression('/^Demo Site\s+off$/', $this->said('#extension-regional-demo'));
    self::assertStringNotContainsString('Other Site', $page);

    // A request of theirs is answered 403, with the page's own token or
    // with none, and changes nothing.
    $this->get('ann', '/extensions');
    $token = (string) $this->browser->getCrawler()->filter('form[action="/extensions/on"] input[name="_token"]')->first()->attr('value');
    $desk = $this->manager('desk');
    $before = $this->everything();
    $this->browser->loginUser($this->people['rae']);
    foreach (['/extensions/on' => 'demo', '/extensions/off' => 'other'] as $path => $slug) {
      $this->browser->request('POST', $path, ['_token' => $token, 'name' => 'regional', 'project' => $slug]);
      self::assertResponseStatusCodeSame(403);
    }
    self::assertSame($before, $this->everything());

    // The rule itself refuses whoever is no admin and not the operator.
    foreach ([$this->people['rae'], $desk] as $actor) {
      try {
        $this->extensions->turnOn('regional', 'demo', $actor);
        self::fail('only an admin or the operator turns an extension on');
      }
      catch (CockpitError $refused) {
        self::assertSame(403, $refused->status);
        self::assertSame('only an admin turns an extension on or off for a project.', $refused->getMessage());
      }
    }

    // A name no extension for projects has, and a project there is none
    // of: each is refused in its words, and nothing is changed.
    $names = 'No extension release is for projects. Those that are: regional.';
    $refusals = [
      ['release', 'demo', $names],
      ['regional', 'nowhere', 'No project nowhere.'],
    ];
    foreach ($refusals as [$name, $slug, $why]) {
      foreach (['turnOn', 'turnOff'] as $turn) {
        try {
          $this->extensions->$turn($name, $slug, $this->people['ann']);
          self::fail($why);
        }
        catch (CockpitError $refused) {
          self::assertSame([404, $why], [$refused->status, $refused->getMessage()]);
        }
      }
      foreach (['on', 'off'] as $which) {
        $answer = $this->cockpit(['extension:' . $which, $name, $slug]);
        self::assertSame([1, '', $why . "\n"], [$answer['exit'], $answer['out'], $answer['err']]);
        $this->post('ann', '/extensions/' . $which, $name, $slug);
        self::assertResponseRedirects('/extensions#for-projects');
        $this->get('ann', '/extensions');
        self::assertSame($why, $this->said('.flash--error'));
      }
    }
    self::assertSame($before, $this->everything());
  }

  /**
   * AC-4: its links are drawn where it is on, and it is not asked where off.
   */
  public function testLinksAreDrawnOnlyForProjectItIsOnFor(): void {
    $nav = self::service(RegionalNav::class);
    $this->on('demo');

    $this->get('bo', '/p/demo/tickets');
    self::assertSelectorTextContains('.projectbar .nav', 'Offices');
    self::assertSelectorTextContains('.topbar .nav', 'All offices');
    self::assertSame(['demo'], array_values(array_unique($nav->handed)));

    $nav->handed = [];
    $page = $this->get('bo', '/p/other/tickets');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.projectbar .nav', 'Tickets');
    self::assertStringNotContainsString('Offices', $this->said('.projectbar .nav'));
    self::assertStringNotContainsString('All offices', $this->said('.topbar .nav'));
    self::assertStringNotContainsString('offices', $page);
    // A page of no project keeps the project last looked at.
    $this->get('bo', '/questions');
    self::assertStringNotContainsString('All offices', $this->said('.topbar .nav'));
    self::assertSame([], $nav->handed, 'its provider is not asked');

    // Whoever is in no project it is on for is never shown them.
    $this->extensions->turnOff('regional', 'demo', new Operator());
    $this->on('other');
    $this->get('rae', '/questions');
    self::assertStringNotContainsString('All offices', $this->said('.topbar .nav'));
    self::assertSame([], $nav->handed);
  }

  /**
   * AC-5: its pages answer where it is on, and are not there where it is off.
   */
  public function testPagesAnswerOnlyWhereItIsOn(): void {
    $controller = self::service(OfficeController::class);
    $this->on('demo');

    $this->get('bo', '/p/demo/offices');
    self::assertResponseIsSuccessful();
    self::assertSame('Offices of Demo Site.', $this->said('#offices'));
    self::assertSame(['project demo'], $controller->ran);

    $controller->ran = [];
    $page = $this->get('bo', '/p/other/offices');
    self::assertResponseStatusCodeSame(404);
    self::assertStringContainsString('<!-- Regional offices is off for Other Site. (404 Not Found) -->', $page);
    self::assertSame([], $controller->ran, 'refused before its controller runs');

    // A project that is not the person's, or is not there, is answered as
    // not there, on or off, and never by its name.
    foreach ([FALSE, TRUE] as $on) {
      if ($on) {
        $this->on('other');
      }
      $page = $this->get('rae', '/p/other/offices');
      self::assertResponseStatusCodeSame(404);
      self::assertStringContainsString('<!-- No project other. (404 Not Found) -->', $page, 'said as of one that is not there, with neither its name nor the extension\'s');
      $page = $this->get('rae', '/p/nowhere/offices');
      self::assertResponseStatusCodeSame(404);
      self::assertStringContainsString('<!-- No project nowhere. (404 Not Found) -->', $page);
    }
    self::assertSame([], $controller->ran);

    // A page that names no project: there when it is on for one of the
    // person's projects.
    $this->get('rae', '/offices');
    self::assertResponseIsSuccessful();
    self::assertSame('Every office.', $this->said('#all-offices'));
    $this->extensions->turnOff('regional', 'demo', new Operator());
    $controller->ran = [];
    $page = $this->get('rae', '/offices');
    self::assertResponseStatusCodeSame(404);
    self::assertStringContainsString('<!-- Regional offices is on for none of your projects. (404 Not Found) -->', $page);
    self::assertSame([], $controller->ran);
    $this->get('bo', '/offices');
    self::assertResponseIsSuccessful();
    self::assertSame(['all'], $controller->ran, 'on for Other Site, which is one of Bo\'s');
  }

  /**
   * AC-6: its panels are drawn where it is on, and not asked where it is off.
   */
  public function testPanelsAreDrawnOnlyWhereItIsOn(): void {
    $beside = self::service(RegionalTicketPanel::class);
    $panel = self::service(RegionalPanel::class);
    $this->cockpit->tickets->create($this->in('demo')->id, 'A page for the north', 'feature');
    $this->cockpit->tickets->create($this->in('other')->id, 'A page for the south', 'feature');
    $this->on('demo');

    $this->get('bo', '/p/demo/tickets/TICKET-1');
    self::assertSelectorTextContains('.grid--side > aside', 'The north office has it.');
    $page = $this->get('bo', '/p/other/tickets/TICKET-1');
    self::assertResponseIsSuccessful();
    self::assertStringNotContainsString('The north office has it.', $page);
    self::assertSame(['demo TICKET-1'], $beside->asked);

    // The Dashboard's: drawn for whoever has a project it is on for.
    $this->get('rae', '/');
    self::assertSelectorTextContains('#panel-regional-offices', 'The offices are open.');
    self::assertSame(1, $panel->asked);
    $this->extensions->turnOff('regional', 'demo', new Operator());
    $this->on('other');
    $page = $this->get('rae', '/');
    self::assertResponseIsSuccessful();
    self::assertStringNotContainsString('panel-regional-offices', $page);
    self::assertSame(1, $panel->asked, 'not asked for a person none of whose projects it is on for');
    $this->get('bo', '/');
    self::assertSelectorTextContains('#panel-regional-offices', 'The offices are open.');
  }

  /**
   * AC-7: its checks are not asked for a project it is off for.
   */
  public function testChecksAreAskedOnlyWhereItIsOn(): void {
    $check = self::service(OfficeCheck::class);
    $desk = self::service(DeskCheck::class);
    $health = self::service(Health::class);
    $this->on('demo');
    $operator = new Operator();
    $agents = [];
    foreach (['demo', 'other'] as $slug) {
      $id = $this->in($slug)->id;
      $agents[$slug] = $this->agent($id, $slug . '-agent');
      $this->cockpit->tickets->create($id, 'Move the desks [office closed]', 'feature', 'Move every desk to the new floor.');
      $this->cockpit->tickets->move($id, 'TICKET-1', 'ready', $operator);
    }

    // The same ticket: held where the extension is on, started where off.
    self::assertNull($this->cockpit->queue->next($agents['demo'], [])['ticket']);
    self::assertSame('TICKET-1', self::dig($this->cockpit->queue->next($agents['other'], []), 'ticket', 'id'));
    $this->get('bo', '/p/demo/queue');
    self::assertSelectorTextContains('#queue-TICKET-1', 'Its office is closed.');
    self::assertStringNotContainsString('Its office is closed.', $this->get('bo', '/p/other/queue'));
    self::assertSame(['demo TICKET-1'], array_values(array_unique($check->asked)), 'never asked of the other project\'s ticket');

    // The health check: asked of a seat of a project it is on for.
    $line = 'Its office has no desk for it.';
    $texts = static fn (Seat $seat): array => array_map(static fn (HealthFinding $finding): string => $finding->text, $health->of($seat)['findings']);
    $unbound = $this->manager('desk');
    self::assertContains($line, $texts($agents['demo']));
    self::assertNotContains($line, $texts($agents['other']));
    self::assertContains($line, $texts($unbound), 'a seat bound to none, while it is on for a project');
    self::assertSame(['demo-agent', 'desk'], $desk->asked);

    // On for no project at all, a seat bound to none is not asked about.
    $this->extensions->turnOff('regional', 'demo', $operator);
    $desk->asked = [];
    self::assertNotContains($line, $texts($unbound));
    self::assertNotContains($line, $texts($agents['demo']));
    self::assertSame([], $desk->asked);
  }

  /**
   * AC-8: its tools are a seat's where it is on, and refused where it is off.
   */
  public function testToolsAreListedAndCalledOnlyWhereItIsOn(): void {
    $tools = self::service(OfficeTools::class);
    $this->on('demo');
    $inDemo = $this->agent($this->in('demo')->id, 'demo-agent');
    $inOther = $this->agent($this->in('other')->id, 'other-agent');
    $desk = $this->manager('desk');
    $rae = $this->seatOf('rae');
    $off = 'office_hours is a tool of Regional offices, which is off for the project other.';

    // A seat bound to a project.
    self::assertContains('office_hours', $this->listed($inDemo));
    self::assertSame(['error' => FALSE, 'text' => '{"opens":"09:00"}'], $this->call($inDemo));
    self::assertNotContains('office_hours', $this->listed($inOther));
    self::assertContains('ticket_list', $this->listed($inOther), 'the cockpit\'s own are still its');
    self::assertSame(['error' => TRUE, 'text' => $off], $this->call($inOther));
    self::assertSame(['error' => TRUE, 'text' => $off], $this->call($inOther, ['project' => 'demo']), 'the project a bound seat is in, whatever it names');

    // A seat bound to none: listed while it is on for a project it
    // reaches; refused for a project it is off for.
    self::assertContains('office_hours', $this->listed($desk));
    self::assertContains('office_hours', $this->listed($rae));
    self::assertSame(['error' => FALSE, 'text' => '{"opens":"09:00"}'], $this->call($desk, ['project' => 'demo']));
    self::assertSame(['error' => TRUE, 'text' => $off], $this->call($desk, ['project' => 'other']));
    self::assertSame(['demo-agent', 'desk demo'], $tools->called, 'no refused call reached the tool');

    // A project the seat may not use is answered as it is for any tool,
    // on there or off.
    $notTheirs = fn (): array => [
      $this->call($rae, ['project' => 'other']),
      self::dig(self::service(Server::class)->handle([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'ticket_list', 'arguments' => ['project' => 'other']],
      ], $rae), 'result', 'content', 0, 'text'),
    ];
    [$ours, $cockpits] = $notTheirs();
    self::assertSame(['error' => TRUE, 'text' => $cockpits], $ours);
    self::assertStringContainsString('no project other', $ours['text']);
    $this->on('other');
    self::assertSame([$ours, $cockpits], $notTheirs(), 'the same answer once it is on there');

    // On for no project the seat reaches, it is not listed.
    $this->extensions->turnOff('regional', 'demo', new Operator());
    self::assertNotContains('office_hours', $this->listed($rae));
    self::assertContains('office_hours', $this->listed($desk), 'the desk reaches the other project');
    $refused = $this->call($rae);
    self::assertTrue($refused['error']);
    self::assertSame('office_hours is a tool of Regional offices, which is on for none of the projects the seat rae-app reaches.', $refused['text']);
    self::assertSame(['demo-agent', 'desk demo'], $tools->called);
  }

  /**
   * AC-9: the cockpit answers an extension; its listener hears every project.
   */
  public function testCockpitAnswersWhereItIsOnAndListenerHearsAll(): void {
    $listener = self::service(OfficeListener::class);
    $slugs = fn (ActorInterface $actor): array => array_map(static fn (Project $project): string => $project->slug, $this->extensions->projects('regional', $actor));
    $this->on('other');

    self::assertTrue($this->extensions->on('regional', $this->in('other')));
    self::assertFalse($this->extensions->on('regional', $this->in('demo')));
    self::assertFalse($this->extensions->on('nothing', $this->in('other')), 'a name no extension has is on for none');
    self::assertSame(['other'], $slugs($this->people['bo']));
    self::assertSame(['other'], $slugs($this->people['ann']));
    self::assertSame([], $slugs($this->people['rae']), 'never a project the actor may not use');
    self::assertSame([], $slugs($this->agent($this->in('demo')->id)));
    $this->on('demo');
    self::assertSame(['demo', 'other'], $slugs($this->people['bo']));
    self::assertSame(['demo'], $slugs($this->people['rae']));

    // A listener is not filtered: it hears both projects, on and off.
    $this->extensions->turnOff('regional', 'other', new Operator());
    $this->cockpit->tickets->create($this->in('demo')->id, 'One', 'feature');
    $this->cockpit->tickets->create($this->in('other')->id, 'Two', 'feature');
    self::assertSame(['demo TICKET-1', 'other TICKET-1'], $listener->heard);
  }

  /**
   * AC-10: a choice kept for an extension that is gone harms nothing.
   */
  public function testChoiceForExtensionThatIsGoneHarmsNothing(): void {
    $this->cockpit->unit->em->getConnection()->insert('project_extensions', [
      'name' => 'gone',
      'project_id' => $this->in('demo')->id,
      'is_on' => 1,
      'changed_by' => 'operator',
      'changed_at' => '2026-12-01 10:00:00',
    ]);
    $this->cockpit->tickets->create($this->in('demo')->id, 'One', 'feature');

    self::assertFalse($this->extensions->on('gone', $this->in('demo')));
    self::assertSame([], $this->extensions->projects('gone', new Operator()));
    $page = $this->get('ann', '/extensions');
    self::assertResponseIsSuccessful();
    self::assertStringNotContainsString('gone', $this->said('#for-projects'));
    self::assertCount(0, $this->browser->getCrawler()->filter('#extension-gone'));
    self::assertStringContainsString('Regional offices', $page);
    $list = $this->cockpit(['extension:list']);
    self::assertSame([0, ''], [$list['exit'], $list['err']]);
    self::assertStringNotContainsString('gone', $list['out']);
    foreach (['/', '/p/demo/tickets', '/p/demo/tickets/TICKET-1', '/p/demo/queue', '/agents', '/projects'] as $path) {
      $this->get('ann', $path);
      self::assertResponseIsSuccessful($path);
    }
  }

  /**
   * AC-11: two extensions with one name are both off, and both are named.
   */
  public function testTwoExtensionsWithOneNameAreBothOff(): void {
    $says = TwinA::class . ' and ' . TwinB::class . ' give the name twin: each needs a name of its own, and until then neither is on for any project.';

    // The rule, built with the two alone.
    $rule = new Extensions($this->cockpit->unit, $this->cockpit->projects, [new TwinB(), new TwinA()]);
    self::assertSame([], $rule->declared());
    self::assertSame(['twin' => [TwinA::class, TwinB::class]], $rule->clashes());
    self::assertSame([$says], $rule->clashLines());
    self::assertSame('Twin A', $rule->of(TwinA::class)['title'] ?? NULL, 'its classes are still its own');
    self::assertFalse($rule->asked(TwinA::class, $this->in('demo')), 'and are asked about no project');
    $before = $this->everything();
    try {
      $rule->turnOn('twin', 'demo', new Operator());
      self::fail('neither can be turned on');
    }
    catch (CockpitError $refused) {
      self::assertSame([409, $says], [$refused->status, $refused->getMessage()]);
    }
    self::assertFalse($rule->on('twin', $this->in('demo')));
    self::assertSame($before, $this->everything());

    // The cockpit, which has both stand-ins: the page and the command name
    // the two classes, and neither is listed as an extension to turn on.
    self::assertFalse($this->extensions->on('twin', $this->in('demo')));
    $this->get('ann', '/extensions');
    self::assertSame($says, $this->said('.extension-clash'));
    self::assertCount(0, $this->browser->getCrawler()->filter('#extension-twin'));
    $list = $this->cockpit(['extension:list']);
    self::assertStringContainsString($says . "\n", $list['out']);
    self::assertDoesNotMatchRegularExpression('/^twin\s/m', $list['out']);
    $refused = $this->cockpit(['extension:on', 'twin', 'demo']);
    self::assertSame([1, '', $says . "\n"], [$refused['exit'], $refused['out'], $refused['err']]);
  }

}
