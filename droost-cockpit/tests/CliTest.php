<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cli\CommandLine;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\DocumentEdits;
use Droost\Cockpit\Domain\OAuthError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Extension\ReadinessFinding;
use Droost\Cockpit\Tests\Support\ClaudeProject;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * The `cockpit` commands.
 */
final class CliTest extends CockpitTestCase {

  use Checkout;

  /**
   * Runs a command and answers what it printed.
   *
   * @param list<string> $argv
   *   The arguments as a person types them after `cockpit`.
   * @param list<string> $lines
   *   What it reads on stdin, line by line.
   * @param bool $interactive
   *   Whether there is a person at the terminal to ask.
   *
   * @return array{exit: int, out: string, err: string}
   *   Its exit code and its two streams.
   */
  private function cockpit(array $argv, array $lines = [], bool $interactive = FALSE): array {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $application = new Application($kernel);
    $application->setAutoExit(FALSE);
    $name = 'cockpit:' . array_shift($argv);
    // The tester takes arguments by their names, so each word a person
    // types is given the name the command has for it.
    $names = $application->has($name) ? array_keys($application->find($name)->getNativeDefinition()->getArguments()) : [];
    $input = ['command' => $name];
    foreach ($argv as $word) {
      if (preg_match('/^(--[a-z][a-z0-9-]*)(?:=(.*))?$/s', $word, $m) === 1) {
        $input[$m[1]] = $m[2] ?? TRUE;
      }
      else {
        $input[(string) array_shift($names)] = $word;
      }
    }
    $tester = new ApplicationTester($application);
    $tester->setInputs($lines);
    $exit = $tester->run($input, ['capture_stderr_separately' => TRUE, 'interactive' => $interactive]);
    return ['exit' => $exit, 'out' => $tester->getDisplay(), 'err' => $tester->getErrorOutput()];
  }

  /**
   * A person who signs in, by the name they sign in with.
   */
  private function user(string $username): ?User {
    return $this->cockpit->unit->em->getRepository(User::class)->findOneBy(['username' => $username]);
  }

  /**
   * Whether a password is the one a person signs in with.
   */
  private function opens(string $username, string $password): bool {
    $user = $this->user($username);
    self::assertNotNull($user, sprintf('there is a user named %s', $username));
    return self::service(UserPasswordHasherInterface::class)->isPasswordValid($user, $password);
  }

  /**
   * The last line of what a command printed.
   */
  private static function lastLine(string $out): string {
    return trim((string) strrchr("\n" . rtrim($out), "\n"));
  }

  /**
   * A seat's token is printed once, and is the one that works.
   */
  public function testSeatIsAddedAndItsTokenWorks(): void {
    self::assertSame(0, $this->cockpit(['project:add', 'demo', '--name=Demo site'])['exit']);

    $added = $this->cockpit(['seat:add', 'demo-agent', '--role=agent', '--project=demo', '--host=codex']);
    $again = $this->cockpit(['seat:add', 'demo-agent', '--role=agent', '--project=demo']);
    $noProject = $this->cockpit(['seat:add', 'stray', '--role=agent']);

    self::assertSame(0, $added['exit']);
    self::assertMatchesRegularExpression('/\n([0-9a-f]{64})\n$/', $added['out']);
    $token = self::lastLine($added['out']);
    self::assertSame('demo-agent', $this->cockpit->seats->authenticate($token)?->name);
    self::assertSame([1, 'there is already a seat named demo-agent.' . "\n"], [$again['exit'], $again['err']]);
    self::assertSame('', $again['out'], 'a refusal prints no token');
    self::assertSame(1, $noProject['exit']);
    self::assertStringContainsString('demo-agent', $this->cockpit(['seat:list'])['out']);

    $rotated = $this->cockpit(['seat:token', 'demo-agent']);
    self::assertNull($this->cockpit->seats->authenticate($token), 'the old token stops working');
    self::assertNotNull($this->cockpit->seats->authenticate(self::lastLine($rotated['out'])));
    self::assertSame(0, $this->cockpit(['seat:revoke', 'demo-agent'])['exit']);
    self::assertSame(1, $this->cockpit(['seat:revoke', 'demo-agent'])['exit']);
  }

  /**
   * A seat is made in Codex's seat with --agent, and Claude Code's without.
   */
  public function testSeatIsAddedWithTheAgentItsSupervisorStarts(): void {
    $this->cockpit(['project:add', 'demo', '--name=Demo site']);

    $codex = $this->cockpit(['seat:add', 'codex-agent', '--role=agent', '--project=demo', '--agent=codex']);
    $this->cockpit(['seat:add', 'plain-agent', '--role=agent', '--project=demo']);
    $wrong = $this->cockpit(['seat:add', 'aider-agent', '--role=agent', '--project=demo', '--agent=aider']);

    self::assertSame(0, $codex['exit']);
    self::assertStringStartsWith('Seat codex-agent (agent, demo, its supervisor starts codex) added.', $codex['out']);
    self::assertSame('codex', $this->cockpit->seats->byName('codex-agent')?->agent);
    self::assertSame('claude-code', $this->cockpit->seats->byName('plain-agent')?->agent);
    self::assertSame(1, $wrong['exit']);
    self::assertSame('a seat\'s agent is claude-code or codex, not "aider".' . "\n", $wrong['err']);
    self::assertNull($this->cockpit->seats->byName('aider-agent'));
    $listed = $this->cockpit(['seat:list'])['out'];
    self::assertMatchesRegularExpression('/codex-agent +agent +demo +codex /', $listed);
    self::assertMatchesRegularExpression('/plain-agent +agent +demo +claude-code /', $listed);
  }

  /**
   * The command that ends a seat removes it by its page's rules.
   *
   * It is `seat:revoke`, and the removals log has it as the operator's.
   */
  public function testSeatRevokeRemovesBySeatPagesRules(): void {
    $project = $this->project();
    $operator = new Operator();
    $seat = $this->agent($project, 'demo-agent');
    $this->cockpit->tickets->create($project, 'Held', 'chore', '', $operator);
    $this->cockpit->tickets->create($project, 'At work', 'chore', '', $operator);
    foreach (['TICKET-1', 'TICKET-2'] as $key) {
      $this->cockpit->tickets->move($project, $key, 'ready', $operator);
      $this->cockpit->tickets->assign($project, $key, $seat, $operator);
    }
    $opened = $this->cockpit->sessions->open($seat, ['ticket' => 'TICKET-1', 'title' => 'TICKET-1 Held']);
    $session = is_int($opened['id']) ? $opened['id'] : 0;

    // Refused with the words the page shows, and nothing changes.
    $open = $this->cockpit(['seat:revoke', 'demo-agent']);
    $hosts = sprintf("the seat demo-agent hosts session %d, which is open: stop it on its page first.\n", $session);
    self::assertSame([1, $hosts, ''], [$open['exit'], $open['err'], $open['out']]);
    $this->cockpit->sessions->command($session, 'stop', [], $operator);
    $this->cockpit->tickets->move($project, 'TICKET-2', 'in_progress', $operator);
    $working = $this->cockpit(['seat:revoke', 'demo-agent']);
    $holds = "the seat demo-agent holds TICKET-2 in progress: move it on, or back to the queue, first.\n";
    self::assertSame([1, $holds], [$working['exit'], $working['err']]);
    self::assertSame(0, $this->rows('removals'));
    self::assertNotNull($this->cockpit->seats->byName('demo-agent'));

    $this->cockpit->tickets->move($project, 'TICKET-2', 'ready', $operator);
    $removed = $this->cockpit(['seat:revoke', 'demo-agent']);
    $said = "Seat demo-agent removed: its token no longer works, and its name is free. It let go of TICKET-1, TICKET-2.\n";
    self::assertSame([0, $said], [$removed['exit'], $removed['out']]);
    foreach (['TICKET-1', 'TICKET-2'] as $key) {
      self::assertNull($this->cockpit->tickets->entity($project, $key)->assignee);
      $history = $this->cockpit->tickets->history($project, $key);
      self::assertSame(['operator', 'released'], self::pick(end($history), 'actor', 'kind'));
    }
    $line = $this->cockpit->removals->latest($operator, []);
    self::assertCount(1, $line);
    $kept = [$line[0]->kind, $line[0]->name, $line[0]->actor, $line[0]->projectSlug];
    self::assertSame(['seat', 'demo-agent', 'operator', 'demo'], $kept);
    self::assertSame(1, $this->cockpit(['seat:revoke', 'demo-agent'])['exit'], 'a seat is removed once');
    self::assertSame(0, $this->cockpit(['seat:add', 'demo-agent', '--role=agent', '--project=demo'])['exit'], 'its name is free');
  }

  /**
   * A person's seat, which an app signs in to, gets no token.
   *
   * Ending it ends the app's connections.
   */
  public function testConnectorsSeatHasNoTokenAndEndsWithItsSeat(): void {
    $person = $this->person('rae', 'Rae');
    $verifier = bin2hex(random_bytes(32));
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, TRUE)), '+/', '-_'), '=');
    $app = [
      'client_id' => 'https://claude.ai/oauth/test-connector-metadata',
      'client_name' => 'Claude',
      'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
      'host' => 'claude.ai',
    ];
    $code = $this->cockpit->connectors->allow($person, $app, $challenge);
    $tokens = $this->cockpit->connectors->redeem($code, $app['client_id'], $app['redirect_uri'], $verifier);
    self::assertNotNull($this->cockpit->connectors->seat($tokens['access_token']));

    $refused = $this->cockpit(['seat:token', 'rae-claude']);
    self::assertSame([
      1,
      "the seat rae-claude is signed in to by an app rae let in, and has no token of its own: the app signs in again instead.\n",
      '',
    ], [$refused['exit'], $refused['err'], $refused['out']]);

    self::assertSame(0, $this->cockpit(['seat:revoke', 'rae-claude'])['exit']);
    self::assertNull($this->cockpit->connectors->seat($tokens['access_token']));
    try {
      $this->cockpit->connectors->refresh($tokens['refresh_token'], $app['client_id']);
      self::fail('a refresh token of an ended seat is refused');
    }
    catch (OAuthError $error) {
      self::assertSame('invalid_grant', $error->error);
    }
  }

  /**
   * Setup makes one project ready, and running it again changes nothing.
   */
  public function testSetupCanBeRunAgain(): void {
    $env = $this->folder() . '/seat.env';
    $fixtures = __DIR__ . '/fixtures/project';

    $first = $this->cockpit(['setup', 'my-site', '--dir=' . $fixtures, '--env-file=' . $env]);
    $token = trim(substr((string) file_get_contents($env), strlen('DROOST_COCKPIT_TOKEN=')));
    $second = $this->cockpit(['setup', 'my-site', '--dir=' . $fixtures, '--env-file=' . $env]);

    self::assertSame(0, $first['exit'], $first['err']);
    self::assertStringContainsString('Project my-site added.', $first['out']);
    self::assertStringContainsString('my-site: 5 document(s), 5 changed, 0 removed.', $first['out']);
    self::assertSame('my-site-agent', $this->cockpit->seats->authenticate($token)?->name);
    self::assertSame('0600', substr(sprintf('%o', fileperms($env)), -4));
    self::assertSame("my-site: 5 document(s), 0 changed, 0 removed.\n", $second['out']);
    self::assertSame('DROOST_COCKPIT_TOKEN=' . $token . "\n", file_get_contents($env), 'the token is not rotated');
    self::assertNotNull($this->cockpit->seats->byName('desk'));

    // The env file is lost: the seat gets a new token, and the file holds it.
    unlink($env);
    $third = $this->cockpit(['setup', 'my-site', '--env-file=' . $env]);
    self::assertStringContainsString('has a new token', $third['out']);
    self::assertNull($this->cockpit->seats->authenticate($token));
    $kept = trim(substr((string) file_get_contents($env), strlen('DROOST_COCKPIT_TOKEN=')));
    self::assertSame('my-site-agent', $this->cockpit->seats->authenticate($kept)?->name);
  }

  /**
   * Setup gives a cockpit nobody can sign in to its first person, once.
   */
  public function testSetupAddsFirstPersonOnce(): void {
    $first = $this->cockpit(['setup', 'my-site']);
    $second = $this->cockpit(['setup', 'my-site']);

    $said = "Sign in to the cockpit's pages as admin with this password, shown this once:\n";
    self::assertStringContainsString($said, $first['out']);
    $password = self::lastLine($first['out']);
    self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $password);
    self::assertTrue($this->opens('admin', $password), 'the password printed is the one that signs in');
    self::assertContains('ROLE_ADMIN', $this->user('admin')?->getRoles() ?? []);
    self::assertSame([0, ''], [$second['exit'], $second['out']], 'the second run made nothing, and says nothing');
    self::assertTrue($this->opens('admin', $password), 'the password is not changed by running setup again');
    self::assertSame(1, $this->rows('users'));
  }

  /**
   * Setup adds nobody to a cockpit that already has a person.
   */
  public function testSetupLeavesPeopleAlone(): void {
    $this->person();

    $setup = $this->cockpit(['setup', 'my-site']);

    self::assertSame(0, $setup['exit'], $setup['err']);
    self::assertStringNotContainsString('Sign in', $setup['out']);
    self::assertNull($this->user('admin'));
  }

  /**
   * A person is added with a password that signs in, and can be an admin.
   */
  public function testPersonIsAddedWithPassword(): void {
    $added = $this->cockpit(['user:add', 'pat', '--name=Pat Lee', '--password=correct horse', '--admin']);
    $again = $this->cockpit(['user:add', 'pat', '--password=another one']);
    $short = $this->cockpit(['user:add', 'sam', '--password=short']);
    $unasked = $this->cockpit(['user:add', 'sam']);
    $this->cockpit(['user:add', 'lee', '--password=battery staple']);

    self::assertSame([0, "User pat added, an admin.\n"], [$added['exit'], $added['out']]);
    self::assertTrue($this->opens('pat', 'correct horse'));
    $pat = $this->user('pat');
    self::assertNotNull($pat);
    self::assertSame(['Pat Lee', ['ROLE_ADMIN', 'ROLE_USER']], [$pat->displayName, $pat->getRoles()]);
    self::assertSame(['ROLE_USER'], $this->user('lee')?->getRoles(), 'nobody is an admin unless asked');
    self::assertSame([1, "there is already a user named pat.\n"], [$again['exit'], $again['err']]);
    self::assertTrue($this->opens('pat', 'correct horse'), 'a refused add changes nothing');
    self::assertSame([1, "a password is at least 8 characters.\n"], [$short['exit'], $short['err']]);
    self::assertSame(1, $unasked['exit'], 'with nobody to ask and no password, nobody is added');
    self::assertStringContainsString('--password', $unasked['err']);
    self::assertNull($this->user('sam'));

    $list = $this->cockpit(['user:list'])['out'];
    self::assertMatchesRegularExpression('/^pat\s+Pat Lee\s+admin\s+last signed in never$/m', $list);
    self::assertMatchesRegularExpression('/^lee\s+lee\s+last signed in never$/m', $list);
    self::assertStringNotContainsString('correct horse', $list);
  }

  /**
   * At a terminal the password is asked for, and is not printed.
   */
  public function testPasswordIsAskedForAtTerminal(): void {
    $added = $this->cockpit(['user:add', 'pat'], ['typed at the prompt'], TRUE);

    self::assertSame(0, $added['exit'], $added['err']);
    self::assertTrue($this->opens('pat', 'typed at the prompt'));
    self::assertStringNotContainsString('typed at the prompt', $added['out'] . $added['err']);
    self::assertSame("User pat added.\nThey are in no project yet. To let them into one: cockpit member:add <project> pat\n", $added['out'], 'the question is not on stdout');

    $changed = $this->cockpit(['user:password', 'pat'], ['typed a second time'], TRUE);
    self::assertSame(0, $changed['exit'], $changed['err']);
    self::assertTrue($this->opens('pat', 'typed a second time'));
  }

  /**
   * A new password replaces the old one, for a person the cockpit has.
   */
  public function testPasswordIsChanged(): void {
    $this->cockpit(['user:add', 'pat', '--password=correct horse']);

    $changed = $this->cockpit(['user:password', 'pat', '--password=battery staple']);
    $short = $this->cockpit(['user:password', 'pat', '--password=short']);
    $nobody = $this->cockpit(['user:password', 'nobody', '--password=battery staple']);

    self::assertSame([0, "User pat has a new password.\n"], [$changed['exit'], $changed['out']]);
    self::assertFalse($this->opens('pat', 'correct horse'), 'the old password stops working');
    self::assertTrue($this->opens('pat', 'battery staple'), 'a refused change leaves the password as it was');
    self::assertSame([1, "a password is at least 8 characters.\n"], [$short['exit'], $short['err']]);
    self::assertSame([1, "no user named nobody.\n"], [$nobody['exit'], $nobody['err']]);

    // The one that was set is in the people's log as the operator's; the
    // two that were refused are not there, and nor is the password.
    $log = $this->cockpit->unit->em->getConnection()->fetchAllAssociative('SELECT actor, kind, about_name, user_id, body FROM person_log');
    self::assertSame([['actor' => 'operator', 'kind' => 'set', 'about_name' => 'pat', 'user_id' => NULL, 'body' => '']], $log);
  }

  /**
   * A person is let into a project, listed there, and taken out again.
   */
  public function testPersonIsLetIntoProjectAndTakenOut(): void {
    $site = $this->project('site');
    $this->project('shop');
    $this->person('pat', 'Pat Lee');
    $this->person('ann', 'Ann', TRUE);

    $added = $this->cockpit(['member:add', 'site', 'pat']);
    self::assertSame([0, "pat is in the project site.\n", ''], [$added['exit'], $added['out'], $added['err']]);
    $pat = $this->user('pat');
    self::assertNotNull($pat);
    self::assertTrue($pat->mayUse($site));
    $database = $this->cockpit->unit->em->getConnection();
    $rows = 'SELECT p.slug, u.username, m.added_by FROM project_members m JOIN projects p ON p.id = m.project_id JOIN users u ON u.id = m.user_id ORDER BY m.id';
    self::assertSame([['site', 'pat', 'operator']], $database->fetchAllNumeric($rows));

    // Who is in it and who let each in; and the admins, who were not.
    $list = $this->cockpit(['member:list', 'site']);
    self::assertSame([0, ''], [$list['exit'], $list['err']]);
    self::assertMatchesRegularExpression('/\Apat\s+Pat Lee\s+let in by operator, \d{4}-\d\d-\d\d \d\d:\d\d:\d\d\nAn admin is in every project: ann\.\n\z/', $list['out']);
    self::assertSame("An admin is in every project: ann.\n", $this->cockpit(['member:list', 'shop'])['out']);

    // Each refusal is one line that names what it could not find or do,
    // on stderr, with exit 1 and nothing changed.
    $refused = [
      'member:add nowhere pat' => 'no project nowhere.',
      'member:add site nobody' => 'no user named nobody.',
      'member:add site pat' => 'pat is already in the project site.',
      'member:remove shop pat' => 'pat is not in the project shop.',
      'member:remove nowhere pat' => 'no project nowhere.',
      'member:remove site nobody' => 'no user named nobody.',
      'member:list nowhere' => 'no project nowhere.',
    ];
    foreach ($refused as $typed => $why) {
      $before = $this->everything();
      $answer = $this->cockpit(explode(' ', $typed));
      self::assertSame([1, '', $why . "\n"], [$answer['exit'], $answer['out'], $answer['err']], 'cockpit ' . $typed);
      self::assertSame($before, $this->everything(), 'cockpit ' . $typed . ' changed nothing');
    }

    $removed = $this->cockpit(['member:remove', 'site', 'pat']);
    self::assertSame([0, "pat is out of the project site.\n", ''], [$removed['exit'], $removed['out'], $removed['err']]);
    self::assertSame([], $database->fetchAllNumeric($rows));
    $this->cockpit->unit->em->clear();
    self::assertFalse($this->user('pat')?->mayUse($site));
    // An admin can be let in as well; taken out, they still see it.
    $this->cockpit(['member:add', 'site', 'ann']);
    $removed = $this->cockpit(['member:remove', 'site', 'ann']);
    self::assertSame("ann is out of the project site; as an admin they still see it.\n", $removed['out']);

    // Each is in the people's log as the operator's, and of its project;
    // what was refused is not there.
    $log = $database->fetchAllNumeric('SELECT l.actor, l.kind, l.about_name, p.slug, l.user_id FROM person_log l LEFT JOIN projects p ON p.id = l.project_id ORDER BY l.id');
    self::assertSame([
      ['operator', 'let_in', 'pat', 'site', NULL],
      ['operator', 'taken_out', 'pat', 'site', NULL],
      ['operator', 'let_in', 'ann', 'site', NULL],
      ['operator', 'taken_out', 'ann', 'site', NULL],
    ], $log);
  }

  /**
   * An extension for projects is turned on and off for a project, and listed.
   */
  public function testExtensionIsTurnedOnAndOffForProject(): void {
    $this->project('site');
    $this->project('shop');
    $database = $this->cockpit->unit->em->getConnection();
    $rows = 'SELECT e.name, p.slug, e.is_on, e.changed_by FROM project_extensions e JOIN projects p ON p.id = e.project_id ORDER BY e.id';
    $twins = 'Droost\Cockpit\Tests\Extension\TwinA\Twin and Droost\Cockpit\Tests\Extension\TwinB\Twin give the name twin: each needs a name of its own, and until then neither is on for any project.';

    // Off for every project until it is turned on.
    $list = $this->cockpit(['extension:list']);
    self::assertSame([0, ''], [$list['exit'], $list['err']]);
    self::assertMatchesRegularExpression('/\Aregional\s+Regional offices\s+on for no project\n' . preg_quote($twins, '/') . '\n\z/', $list['out']);

    $on = $this->cockpit(['extension:on', 'regional', 'site']);
    self::assertSame([0, "Regional offices is on for the project site.\n", ''], [$on['exit'], $on['out'], $on['err']]);
    self::assertSame([['regional', 'site', 1, 'operator']], $database->fetchAllNumeric($rows));
    $again = $this->cockpit(['extension:on', 'regional', 'site']);
    self::assertSame([0, "Regional offices was on for the project site already.\n"], [$again['exit'], $again['out']]);
    $this->cockpit(['extension:on', 'regional', 'shop']);
    self::assertMatchesRegularExpression('/^regional\s+Regional offices\s+on for shop, site$/m', $this->cockpit(['extension:list'])['out']);

    // Each refusal is one line on stderr, with exit 1 and nothing changed.
    $refused = [
      'extension:on calendar site' => 'No extension calendar is for projects. Those that are: regional.',
      'extension:off calendar site' => 'No extension calendar is for projects. Those that are: regional.',
      'extension:on regional nowhere' => 'No project nowhere.',
      'extension:off regional nowhere' => 'No project nowhere.',
      'extension:on twin site' => $twins,
    ];
    foreach ($refused as $typed => $why) {
      $before = $this->everything();
      $answer = $this->cockpit(explode(' ', $typed));
      self::assertSame([1, '', $why . "\n"], [$answer['exit'], $answer['out'], $answer['err']], 'cockpit ' . $typed);
      self::assertSame($before, $this->everything(), 'cockpit ' . $typed . ' changed nothing');
    }

    $off = $this->cockpit(['extension:off', 'regional', 'site']);
    self::assertSame("Regional offices is off for the project site.\n", $off['out']);
    self::assertSame([0, ''], [$off['exit'], $off['err']]);
    $again = $this->cockpit(['extension:off', 'regional', 'site']);
    self::assertSame("Regional offices was off for the project site already.\n", $again['out']);
    self::assertSame([['regional', 'site', 0, 'operator'], ['regional', 'shop', 1, 'operator']], $database->fetchAllNumeric($rows));
    self::assertMatchesRegularExpression('/^regional\s+Regional offices\s+on for shop$/m', $this->cockpit(['extension:list'])['out']);
  }

  /**
   * A person who is added is told to be in no project, unless an admin.
   */
  public function testPersonAddedIsInNoProjectAndIsToldHowToBe(): void {
    $this->project('site');
    $made = bin2hex(random_bytes(8));

    $added = $this->cockpit(['user:add', 'pat', '--password=' . $made]);
    $told = "User pat added.\nThey are in no project yet. To let them into one: cockpit member:add <project> pat\n";
    self::assertSame([0, $told], [$added['exit'], $added['out']]);
    $admin = $this->cockpit(['user:add', 'ann', '--password=' . $made, '--admin']);
    self::assertSame([0, "User ann added, an admin.\n"], [$admin['exit'], $admin['out']], 'an admin is in every project');
    self::assertSame(0, $this->rows('project_members'));
    $site = $this->cockpit->projects->id('site');
    self::assertSame([FALSE, TRUE], [$this->user('pat')?->mayUse($site), $this->user('ann')?->mayUse($site)]);

    // What the line says to type is what lets them in.
    self::assertSame(0, $this->cockpit(['member:add', 'site', 'pat'])['exit']);
    self::assertTrue($this->user('pat')?->mayUse($site));
  }

  /**
   * A project's droost brief becomes its facts.
   */
  public function testDroostBriefBecomesFacts(): void {
    $this->project();
    $fixtures = __DIR__ . '/fixtures';

    $synced = $this->cockpit(['project:sync', 'demo', $fixtures . '/project', '--droost=' . $fixtures . '/droost-brief']);
    $silent = $this->cockpit(['project:sync', 'demo', $fixtures . '/project', '--droost=/bin/false']);
    $missing = $this->cockpit(['project:sync', 'demo', $fixtures . '/project', '--droost=' . $fixtures . '/no-droost']);

    self::assertSame(0, $synced['exit'], $synced['err']);
    self::assertStringContainsString('demo: facts from droost brief (Drupal 11.4.13, PHP 8.4.18).', $synced['out']);
    $facts = $this->cockpit->projects->get('demo')['facts'];
    self::assertSame('11.4.13', self::dig($facts, 'drupal'));
    self::assertSame(['HR1: New markup lives in an SDC component'], self::dig($facts, 'house_rules'));
    self::assertSame(158, self::dig($facts, 'contrib_count'));
    self::assertIsArray($facts);
    self::assertArrayNotHasKey('something_new', $facts, 'only the facts the cockpit knows are kept');
    self::assertSame([0, "/bin/false brief answered no facts.\n"], [$silent['exit'], $silent['err']]);
    self::assertSame([0, 'could not run ' . $fixtures . "/no-droost brief.\n"], [$missing['exit'], $missing['err']]);
    self::assertStringContainsString('demo: 5 document(s)', $missing['out'], 'the documents are kept either way');
  }

  /**
   * The command reads a project's wiki, and reading it again keeps it true.
   *
   * The folder holds a page in each of the two wiki folders, a file of the
   * wiki that is no Markdown, and AGENTS.md. It is read three times: as it
   * is, again with nothing changed, and with one page changed and one gone.
   */
  public function testProjectSyncReadsTheWikiAndReadsItAgain(): void {
    $project = $this->project();
    $this->browser->loginUser($this->member('rae', 'Rae'));
    $dir = $this->folder();
    new Filesystem()->mirror(__DIR__ . '/fixtures/project', $dir);
    $knowledge = $this->cockpit->knowledge;
    // What each card of the Knowledge page lists: its links' words.
    $cards = function (): array {
      $crawler = $this->browser->request('GET', '/p/demo/knowledge');
      self::assertResponseIsSuccessful();
      $cards = [];
      foreach ($crawler->filter('.page-body .card') as $card) {
        $card = new Crawler($card);
        $cards[trim($card->filter('.card__title')->text())] = [
          $card->filter('tbody a')->each(static fn (Crawler $link): string => trim($link->text())),
          $card->filter('tbody td.table__num')->each(static fn (Crawler $cell): string => trim($cell->text())),
        ];
      }
      return $cards;
    };
    // Every document is made to say it was read long ago.
    $age = function (): void {
      $this->cockpit->unit->em->getConnection()->executeStatement("UPDATE documents SET synced_at = '2026-01-05 08:00:00'");
      $this->cockpit->unit->em->clear();
    };

    $first = $this->cockpit(['project:sync', 'demo', $dir]);
    self::assertSame([0, "demo: 5 document(s), 5 changed, 0 removed.\n"], [$first['exit'], $first['out']], $first['err']);
    $listed = $cards();
    self::assertSame(['News listing', 'The site'], $listed['Wiki'][0], 'the page under docs/wiki by its block\'s title, the one under droost/wiki by its heading');
    self::assertSame(['read just now', 'read just now'], $listed['Wiki'][1]);
    self::assertSame(['AGENTS.md', 'droost/droost.yml', 'droost/wiki/map.yml'], $listed['The project\'s documents'][0], 'no wiki page is among the documents, and the wiki\'s file that is no Markdown is');

    // Read again with nothing changed: nothing counts as changed, and each
    // page says the time of this reading.
    $age();
    self::assertStringNotContainsString('just now', $cards()['Wiki'][1][0]);
    $second = $this->cockpit(['project:sync', 'demo', $dir]);
    self::assertSame("demo: 5 document(s), 0 changed, 0 removed.\n", $second['out']);
    self::assertSame(['read just now', 'read just now'], $cards()['Wiki'][1]);
    $this->browser->request('GET', '/p/demo/documents/docs/wiki/modules/news.md');
    self::assertSelectorTextContains('.page-subtitle', 'read just now');
    foreach ($knowledge->search('lighthouse', $project, 'wiki') as $hit) {
      self::assertGreaterThan('2026-12-01', $hit['synced_at']);
    }
    self::assertGreaterThan('2026-12-01', $knowledge->document($project, 'droost/wiki/site.md')['synced_at']);

    // One page's text changes and the other page is gone.
    $age();
    file_put_contents($dir . '/docs/wiki/modules/news.md', "---\ntitle: News listing\n---\nNews is a view, twenty to a page, newest first by its beacon date.\n");
    unlink($dir . '/droost/wiki/site.md');
    $third = $this->cockpit(['project:sync', 'demo', $dir]);
    self::assertSame("demo: 4 document(s), 1 changed, 1 removed.\n", $third['out']);
    $listed = $cards();
    self::assertSame([['News listing'], ['read just now']], $listed['Wiki']);
    $this->browser->request('GET', '/p/demo/documents/docs/wiki/modules/news.md');
    $page = (string) $this->browser->getResponse()->getContent();
    self::assertStringContainsString('twenty to a page', $page);
    self::assertStringNotContainsString('twelve to a page', $page);
    $body = $knowledge->document($project, 'docs/wiki/modules/news.md')['body'];
    self::assertStringContainsString('beacon date', $body);
    self::assertStringNotContainsString('lighthouse', $body);
    self::assertSame(['docs/wiki/modules/news.md'], array_column($knowledge->search('beacon', $project), 'path'));
    self::assertSame([], $knowledge->search('twelve', $project), 'the old text is not found');
    $crawler = $this->browser->request('GET', '/p/demo/knowledge?q=beacon');
    self::assertSame(['News listing'], $crawler->filter('.page-body tbody a')->each(static fn (Crawler $link): string => trim($link->text())));
    $crawler = $this->browser->request('GET', '/p/demo/knowledge?q=twelve');
    self::assertCount(0, $crawler->filter('.page-body tbody a'));

    // The page that is gone: not found by a word only it had, and not there.
    self::assertSame([], $knowledge->search('zebra', $project));
    $crawler = $this->browser->request('GET', '/p/demo/knowledge?q=zebra');
    self::assertCount(0, $crawler->filter('.page-body tbody a'));
    $this->browser->request('GET', '/p/demo/documents/droost/wiki/site.md');
    self::assertResponseStatusCodeSame(404);
    try {
      $knowledge->document($project, 'droost/wiki/site.md');
      self::fail('a page that is gone was read');
    }
    catch (CockpitError $e) {
      self::assertSame('the project has sent no document droost/wiki/site.md.', $e->getMessage());
    }
  }

  /**
   * A sync keeps the project's hooks, skills and commands, and no more (AC-3).
   */
  public function testSyncKeepsTheProjectsClaudeFiles(): void {
    $project = $this->project();
    $dir = $this->folder();
    ClaudeProject::make($dir, $this->folder());
    $paths = fn (): array => array_column($this->cockpit->knowledge->documents($project), 'path');

    $synced = $this->cockpit(['project:sync', 'demo', $dir]);

    self::assertSame(
      [0, "demo: 8 document(s), 8 changed, 0 removed.\n", ''],
      [$synced['exit'], $synced['out'], $synced['err']],
    );
    self::assertSame(ClaudeProject::KEPT, $paths());
    foreach (ClaudeProject::files() as $path => $text) {
      self::assertSame($text, $this->cockpit->knowledge->document($project, $path)['body'], $path);
    }
    // Not a person's own settings, not another file under .claude, and
    // nothing reached through a link.
    $kept = implode("\n", $paths());
    foreach (['settings.local.json', 'notes', 'loose', 'agents', 'linked', 'out/', 'far.md'] as $left) {
      self::assertStringNotContainsString($left, $kept, $left . ' is not kept');
    }
    self::assertSame([], $this->cockpit->knowledge->search('outside', $project, 'document'));
    self::assertSame([], $this->cockpit->knowledge->search('a-persons-own', $project, 'document'));

    // The settings, a skill or a folder of commands that is itself a link
    // is not kept either; what is gone from the project is gone here.
    $files = new Filesystem();
    $files->remove([$dir . '/.claude/settings.json', $dir . '/.claude/skills/plain', $dir . '/.claude/commands/git']);
    $files->symlink($dir . '/.claude/settings.local.json', $dir . '/.claude/settings.json');
    $again = $this->cockpit(['project:sync', 'demo', $dir]);
    self::assertSame("demo: 5 document(s), 0 changed, 3 removed.\n", $again['out']);
    self::assertSame([
      '.claude/commands/review.md',
      '.claude/skills/deploy/SKILL.md',
      '.claude/skills/empty/SKILL.md',
      'AGENTS.md',
      'CLAUDE.md',
    ], $paths());

    // A `.claude` that is a link is not gone into at all.
    $files->rename($dir . '/.claude', $dir . '/claude-elsewhere');
    $files->symlink($dir . '/claude-elsewhere', $dir . '/.claude');
    $linked = $this->cockpit(['project:sync', 'demo', $dir]);
    self::assertSame("demo: 2 document(s), 0 changed, 3 removed.\n", $linked['out']);
    self::assertSame(['AGENTS.md', 'CLAUDE.md'], $paths());
  }

  /**
   * The command `project:edited` prints the waiting edit's bytes (AC-8).
   */
  public function testEditedPrintsTheWaitingEditsBytes(): void {
    $project = $this->project();
    $this->cockpit->knowledge->putDocument($project, 'AGENTS.md', "# Demo\n");
    $this->cockpit->knowledge->putDocument($project, 'CLAUDE.md', "@AGENTS.md\n");
    $edits = self::service(DocumentEdits::class);
    // No line end at its end, a tab, and letters outside ASCII.
    $edited = "# Démo\n\n\tBuild with care — always.\n<info>not a tag</info>\nno line end";

    $none = $this->cockpit(['project:edited', 'demo', 'AGENTS.md']);
    self::assertSame([1, '', "no edit of AGENTS.md waits in demo.\n"], [$none['exit'], $none['out'], $none['err']]);

    $edits->save($this->cockpit->projects->bySlug('demo'), 'AGENTS.md', $edited, new Operator());
    $printed = $this->cockpit(['project:edited', 'demo', 'AGENTS.md']);
    $quiet = $this->cockpit(['project:edited', 'demo', 'AGENTS.md', '--quiet']);

    self::assertSame([0, $edited, ''], [$printed['exit'], $printed['out'], $printed['err']], 'byte for byte, and nothing else');
    self::assertSame($edited, $quiet['out'], '--quiet does not empty the file');
    // The page's link answers the same bytes.
    $this->browser->loginUser($this->member());
    $this->browser->request('GET', '/p/demo/skills/edited/AGENTS.md');
    self::assertSame($printed['out'], $this->browser->getResponse()->getContent());

    // As a person runs it: the script itself, and a shell that writes what
    // it prints into the file. The file is the edit, byte for byte; with no
    // edit waiting the shell is told so by the exit code.
    $root = dirname(__DIR__);
    $dir = $this->folder();
    $environment = [
      'APP_ENV' => 'test',
      'DATABASE_URL' => is_string($_SERVER['DATABASE_URL'] ?? NULL) ? $_SERVER['DATABASE_URL'] : FALSE,
      'SYMFONY_DOTENV_VARS' => FALSE,
      'PHP' => PHP_BINARY,
      'COCKPIT' => $root . '/bin/cockpit',
    ];
    $typed = '"$PHP" "$COCKPIT" project:edited demo %1$s > %1$s';
    $shell = Process::fromShellCommandline(sprintf($typed, 'AGENTS.md'), $dir, $environment, NULL, 60);
    $shell->run();
    self::assertSame([0, ''], [$shell->getExitCode(), $shell->getErrorOutput()]);
    self::assertSame($edited, file_get_contents($dir . '/AGENTS.md'));
    $shell = Process::fromShellCommandline(sprintf($typed, 'CLAUDE.md'), $dir, $environment, NULL, 60);
    $shell->run();
    self::assertSame([1, "no edit of CLAUDE.md waits in demo.\n"], [$shell->getExitCode(), $shell->getErrorOutput()]);
    self::assertSame('', file_get_contents($dir . '/CLAUDE.md'));

    // No edit of the other file; no other file; no such project.
    $other = $this->cockpit(['project:edited', 'demo', 'CLAUDE.md']);
    $readme = $this->cockpit(['project:edited', 'demo', 'README.md']);
    $nowhere = $this->cockpit(['project:edited', 'nowhere', 'AGENTS.md']);
    self::assertSame([1, '', "no edit of CLAUDE.md waits in demo.\n"], [$other['exit'], $other['out'], $other['err']]);
    $root = "an edit is of AGENTS.md or CLAUDE.md at the project's root, not of README.md.\n";
    self::assertSame([1, '', $root], [$readme['exit'], $readme['out'], $readme['err']]);
    self::assertSame([1, '', "no project nowhere.\n"], [$nowhere['exit'], $nowhere['out'], $nowhere['err']]);

    // Once it is withdrawn, or in the project, none waits.
    $edits->withdraw($this->cockpit->projects->bySlug('demo'), 'AGENTS.md', new Operator());
    self::assertSame([1, ''], self::pick($this->cockpit(['project:edited', 'demo', 'AGENTS.md']), 'exit', 'out'));
  }

  /**
   * A brief piped in becomes the same facts, and anything else is refused.
   */
  public function testBriefOnStdinBecomesFacts(): void {
    $this->project();
    $brief = new Process([__DIR__ . '/fixtures/droost-brief'])->mustRun()->getOutput();

    $kept = $this->cockpit(['project:facts', 'demo'], [$brief]);
    $facts = $this->cockpit->projects->get('demo')['facts'];
    $other = $this->cockpit(['project:facts', 'demo'], ['{"success": false, "message": "Drupal did not boot."}']);
    $nowhere = $this->cockpit(['project:facts', 'nowhere'], [$brief]);

    self::assertSame([0, "demo: facts from droost brief (Drupal 11.4.13, PHP 8.4.18).\n"], [$kept['exit'], $kept['out']]);
    self::assertSame('8.4.18', self::dig($facts, 'php'));
    self::assertSame('/var/www/html/web', self::dig($facts, 'docroot'));
    self::assertIsArray($facts);
    self::assertArrayNotHasKey('something_new', $facts, 'the same facts are kept as project:sync keeps');
    self::assertSame([1, ''], [$other['exit'], $other['out']]);
    self::assertStringContainsString('no facts', $other['err']);
    self::assertSame('11.4.13', self::dig($this->cockpit->projects->get('demo')['facts'], 'drupal'), 'a refusal changes nothing');
    self::assertSame([1, "no project nowhere.\n"], [$nowhere['exit'], $nowhere['err']]);
  }

  /**
   * Markdown tickets come in with their numbers, states and text.
   */
  public function testMarkdownTicketsAreImported(): void {
    $project = $this->project();

    $first = $this->cockpit(['ticket:import', 'demo', __DIR__ . '/fixtures/tickets']);
    $again = $this->cockpit(['ticket:import', 'demo', __DIR__ . '/fixtures/tickets']);

    self::assertSame("demo: 3 ticket(s) imported, 1 left alone.\n", $first['out']);
    self::assertStringContainsString('skipped NOTES.md', $first['err']);
    self::assertSame("demo: 0 ticket(s) imported, 4 left alone.\n", $again['out']);
    $tickets = array_column($this->cockpit->tickets->list($project), NULL, 'id');
    self::assertSame(['TICKET-1', 'TICKET-3', 'TICKET-7'], array_keys($tickets));
    self::assertSame(['done', 'ready', 'ready'], array_column($tickets, 'status'), 'closed is done and open is ready');
    self::assertSame(['feature', 'feature', 'bug'], array_column($tickets, 'type'));
    self::assertSame('Fix the footer', self::dig($tickets, 'TICKET-7', 'title'));
    self::assertSame("The footer overlaps the content.\n", self::dig($tickets, 'TICKET-7', 'body'));
    self::assertSame(['created' => '2026-09-28', 'topic' => 'news'], self::dig($tickets, 'TICKET-3', 'extra'));
    self::assertSame('TICKET-8', $this->cockpit->tickets->create($project, 'The next one', 'feature')['id']);
    self::assertStringContainsString('TICKET-7', $this->cockpit(['ticket:list', 'demo', '--status=ready'])['out']);
    self::assertStringNotContainsString('TICKET-1 ', $this->cockpit(['ticket:list', 'demo', '--status=ready'])['out']);
  }

  /**
   * The workflow's tickets come in with their number, title, type and state.
   */
  public function testWorkflowTicketsAreImported(): void {
    $project = $this->project();

    $imported = $this->cockpit(['ticket:import', 'demo', __DIR__ . '/fixtures/workflow-tickets']);

    self::assertSame(0, $imported['exit']);
    self::assertSame("demo: 9 ticket(s) imported, 0 left alone.\n", $imported['out']);
    $tickets = array_column($this->cockpit->tickets->list($project, NULL, NULL, NULL, 100), NULL, 'id');
    ksort($tickets, SORT_NATURAL);
    self::assertSame(range(1, 9), array_column($tickets, 'number'));
    self::assertSame(
      ['ready', 'ready', 'ready', 'ready', 'review', 'backlog', 'backlog', 'backlog', 'done'],
      array_column($tickets, 'status'),
      'each in its file\'s state, and the one under closed/ done',
    );
    self::assertSame('The board shows the files: states, order and waits', self::dig($tickets, 'TICKET-1', 'title'), 'a title with a colon in it is whole');
    self::assertSame(['chore', 'bug'], self::pick(array_column($tickets, 'type', 'id'), 'TICKET-4', 'TICKET-9'));
    self::assertSame("# TICKET-3: A run is relayed\n\n## Summary\n\nEvery run of the workflow reaches the cockpit.\n", self::dig($tickets, 'TICKET-3', 'body'));
    self::assertSame(['created' => '2026-12-14'], self::dig($tickets, 'TICKET-4', 'extra'), 'priority and waits_on are not extra fields');
    self::assertSame('TICKET-10', $this->cockpit->tickets->create($project, 'The next one', 'feature')['id']);
  }

  /**
   * A file's priority and waits_on are the cockpit's own, as the workflow's.
   *
   * The queue is in the order `workflow next` gives, and waits as it does.
   */
  public function testWorkflowTicketsAreQueuedInTheWorkflowsOrder(): void {
    $project = $this->project();

    $imported = $this->cockpit(['ticket:import', 'demo', __DIR__ . '/fixtures/workflow-tickets']);

    self::assertSame("demo: 9 ticket(s) imported, 0 left alone.\n", $imported['out'], 'the rest of the import goes on');
    self::assertStringContainsString('TICKET-6 waits on TICKET-99, which the folder does not have: left out.', $imported['err']);
    self::assertStringContainsString('TICKET-8 waits on TICKET-7, which waits on TICKET-8 already: left out, so the two do not wait on each other.', $imported['err']);
    $tickets = array_column($this->cockpit->tickets->list($project, NULL, NULL, NULL, 100), NULL, 'id');
    self::assertSame(
      [['TICKET-9'], [], ['TICKET-5'], [], ['TICKET-8'], []],
      self::pick(array_column($tickets, 'waits_on', 'id'), 'TICKET-2', 'TICKET-3', 'TICKET-4', 'TICKET-6', 'TICKET-7', 'TICKET-8'),
    );
    $priorities = array_column($tickets, 'priority', 'id');
    self::assertSame([50, 0, 90], self::pick($priorities, 'TICKET-1', 'TICKET-2', 'TICKET-4'), '100 less the file\'s, and 0 for none');

    // As `workflow next` orders them: the lower priority first (none is 100),
    // then the lower number; one that waits on a ticket not done is passed
    // over, and the next is the first that may start.
    $look = $this->cockpit->queue->look($this->cockpit->projects->entity($project));
    $said = [];
    foreach ($look['queue'] as $row) {
      $missing = array_filter($row['findings'], static fn (ReadinessFinding $f): bool => !$f->passes);
      $said[$row['ticket']->key] = ($row['passes'] ? 'may start' : 'not yet') . ': ' . implode(' ', array_map(static fn (ReadinessFinding $f): string => $f->text, $missing));
    }
    self::assertSame(['TICKET-4', 'TICKET-1', 'TICKET-3', 'TICKET-2'], array_keys($said));
    self::assertSame('not yet: It waits on TICKET-5 (review).', $said['TICKET-4']);
    self::assertSame(['may start: ', 'may start: ', 'may start: '], self::pick($said, 'TICKET-1', 'TICKET-3', 'TICKET-2'));
    self::assertSame('TICKET-1', $look['next']);
  }

  /**
   * With --update a ticket the cockpit has is brought up to its file.
   *
   * Without it, the ticket is left alone.
   */
  public function testWorkflowTicketsAreBroughtUpToDate(): void {
    $project = $this->project();
    $dir = sys_get_temp_dir() . '/workflow-tickets-' . bin2hex(random_bytes(4));
    $operator = new Operator();
    try {
      foreach (['open', 'closed'] as $part) {
        mkdir($dir . '/' . $part, 0700, TRUE);
        foreach (glob(__DIR__ . '/fixtures/workflow-tickets/' . $part . '/*.md') ?: [] as $file) {
          copy($file, $dir . '/' . $part . '/' . basename($file));
        }
      }
      $this->cockpit(['ticket:import', 'demo', $dir]);
      // What the cockpit has of its own on a ticket: a comment, a diff, a run.
      $this->cockpit->tickets->comment($project, 'TICKET-3', 'Read the relay first.', $operator);
      $this->cockpit->tickets->putDiff($project, 'TICKET-3', "--- a/x\n+++ b/x\n@@ -1 +1 @@\n-a\n+b\n", 'base', 'head', $operator);
      $this->cockpit->runs->ingest($project, $this->agent($project), [self::event(1, 'phase.began', ['phase' => 'plan'], 'run-000000000003', 'TICKET-3')]);
      $logOf = fn (string $key): array => $this->cockpit->tickets->history($project, $key);
      $before = [
        'TICKET-1' => $logOf('TICKET-1'),
        'TICKET-3' => $logOf('TICKET-3'),
        'TICKET-6' => $this->cockpit->tickets->get($project, 'TICKET-6'),
      ];

      // The files move on: TICKET-3 is reworded, reordered, waits on TICKET-9
      // and is in review (a move the cockpit's table has no step for from
      // ready); TICKET-5 is done; TICKET-6's file is gone; TICKET-10 is new.
      $three = $dir . '/open/TICKET-3-a-run-is-relayed.md';
      file_put_contents($three, str_replace(
        ['title: A run is relayed', 'status: ready', 'priority: 50', 'Every run of the workflow reaches the cockpit.'],
        [
          "title: A run is relayed: as it happens\nwaits_on: TICKET-9",
          'status: review',
          'priority: 5',
          'Every run reaches the cockpit as it happens.',
        ],
        (string) file_get_contents($three),
      ));
      $five = (string) file_get_contents($dir . '/open/TICKET-5-in-review.md');
      unlink($dir . '/open/TICKET-5-in-review.md');
      file_put_contents($dir . '/closed/TICKET-5-in-review.md', str_replace('status: review', 'status: done', $five));
      unlink($dir . '/open/TICKET-6-waits-on-one-not-here.md');
      file_put_contents($dir . '/open/TICKET-10-new.md', "---\ntitle: New\nstatus: backlog\nticket_number: 10\ntype: feature\n---\n\nA new ticket with words in it.\n");

      $plain = $this->cockpit(['ticket:import', 'demo', $dir]);
      self::assertSame("demo: 1 ticket(s) imported, 8 left alone.\n", $plain['out']);
      self::assertSame(['A run is relayed', 'ready'], self::pick($this->cockpit->tickets->get($project, 'TICKET-3'), 'title', 'status'), 'without --update, left as it is');
      self::assertSame($before['TICKET-3'], $logOf('TICKET-3'));

      $updated = $this->cockpit(['ticket:import', 'demo', $dir, '--update']);
      self::assertSame(0, $updated['exit']);
      self::assertSame("demo: 0 ticket(s) imported, 2 brought up to date, 7 left alone.\n", $updated['out']);

      $three = $this->cockpit->tickets->get($project, 'TICKET-3');
      self::assertSame(
        [
          'A run is relayed: as it happens',
          'review',
          95,
          ['TICKET-9'],
          "# TICKET-3: A run is relayed\n\n## Summary\n\nEvery run reaches the cockpit as it happens.\n",
        ],
        self::pick($three, 'title', 'status', 'priority', 'waits_on', 'body'),
      );
      $added = array_slice($logOf('TICKET-3'), count($before['TICKET-3']));
      self::assertSame([
        ['actor' => 'import', 'kind' => 'edited', 'text' => 'title, body, order, what it waits on'],
        ['actor' => 'import', 'kind' => 'moved', 'from' => 'ready', 'to' => 'review', 'text' => 'as its file says'],
      ], array_map(static fn (array $entry): array => array_diff_key($entry, ['at' => TRUE]), $added));
      self::assertSame($before['TICKET-3'], array_slice($logOf('TICKET-3'), 0, count($before['TICKET-3'])), 'its log is kept');
      self::assertContains('Read the relay first.', array_column($logOf('TICKET-3'), 'text'), 'its comment is kept');
      self::assertNotNull($this->cockpit->tickets->diff($this->cockpit->tickets->entity($project, 'TICKET-3')), 'its diff is kept');
      self::assertSame(['run-000000000003'], array_column($this->cockpit->runs->list($project, NULL, 'TICKET-3'), 'run_id'), 'its run is kept');

      self::assertSame('done', $this->cockpit->tickets->get($project, 'TICKET-5')['status']);
      self::assertSame($before['TICKET-1'], $logOf('TICKET-1'), 'a ticket whose file says what the cockpit has gains no line');
      self::assertSame($before['TICKET-6'], $this->cockpit->tickets->get($project, 'TICKET-6'), 'one the folder no longer has is left as it is');

      // A place a person gave in the queue gives way to the file's order.
      $this->cockpit->tickets->place($project, 'TICKET-2', 'top', $this->manager());
      self::assertSame('TICKET-2', $this->cockpit->queue->look($this->cockpit->projects->entity($project))['queue'][0]['ticket']->key);
      $again = $this->cockpit(['ticket:import', 'demo', $dir, '--update']);
      self::assertStringContainsString('brought up to date', $again['out']);
      self::assertSame(['TICKET-4', 'TICKET-1', 'TICKET-2'], array_map(static fn (array $row): string => $row['ticket']->key, $this->cockpit->queue->look($this->cockpit->projects->entity($project))['queue']));
      $two = $logOf('TICKET-2');
      self::assertSame('order', end($two)['text'] ?? NULL);
    }
    finally {
      foreach (glob($dir . '/*/*.md') ?: [] as $file) {
        unlink($file);
      }
      foreach (['open', 'closed', ''] as $part) {
        @rmdir($dir . '/' . $part);
      }
    }
  }

  /**
   * A checkout's change is kept as the ticket's diff, by the operator.
   */
  public function testCheckoutsChangeIsKeptAsDiff(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $dir = $this->checkout();
    $head = self::git($dir, 'rev-parse', '--short', 'HEAD');
    file_put_contents($dir . '/notes.txt', "one\n2\nthree\n");

    $kept = $this->cockpit(['ticket:diff', 'demo', 'TICKET-1', '--dir=' . $dir]);

    self::assertSame(0, $kept['exit'], $kept['err']);
    self::assertSame("TICKET-1: 1 file(s), 2 line(s) added, 1 removed, against HEAD.\n", $kept['out']);
    $diff = $this->cockpit->tickets->diff($this->cockpit->tickets->entity($project, 'TICKET-1'));
    self::assertNotNull($diff);
    self::assertStringContainsString("-two\n+2\n+three\n", $diff->body);
    self::assertSame(['HEAD', $head, 'operator', 1], [$diff->base, $diff->head, $diff->sentBy, $diff->files]);

    // Against another base the diff is that one's; a tree with no change
    // leaves the diff the cockpit has.
    self::git($dir, '-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '--quiet', '-am', 'Second');
    $clean = $this->cockpit(['ticket:diff', 'demo', 'TICKET-1', '--dir=' . $dir]);
    self::assertSame(0, $clean['exit'], $clean['err']);
    self::assertStringContainsString('nothing differs from HEAD', $clean['out']);
    self::assertSame($head, $this->cockpit->tickets->diff($this->cockpit->tickets->entity($project, 'TICKET-1'))?->head);
    $since = $this->cockpit(['ticket:diff', 'demo', 'TICKET-1', '--dir=' . $dir, '--base=' . $head]);
    self::assertStringContainsString('against ' . $head . '.', $since['out']);
    self::assertSame($head, $this->cockpit->tickets->diff($this->cockpit->tickets->entity($project, 'TICKET-1'))?->base);
  }

  /**
   * A folder shaped as droost's: its open run and the ones that are over.
   *
   * TICKET-1 was run twice and both runs are over, the older one under the
   * name that sorts last; TICKET-2's first run is over and left no spec, and
   * its second is open; one run is of a ticket the project lacks and one
   * names no ticket. The words are the test's own.
   *
   * @return string
   *   The project's directory.
   */
  private function droostFolder(): string {
    $dir = $this->folder();
    $state = $dir . '/droost/droost-workflow';
    mkdir($state . '/history', 0700, TRUE);
    $record = static fn (string $run, ?string $ticket, string $began, ?string $spec): string => (string) json_encode([
      'v' => 1,
      'run_id' => $run,
      'work_item' => [
        'id' => $ticket,
        'source' => 'declared',
        'number' => NULL,
        'title' => NULL,
        'status' => NULL,
        'type' => NULL,
        'path' => NULL,
      ],
      'spec_path' => $spec,
      'started_at' => $began,
      'current_phase' => 'plan',
    ]);
    $over = static function (string $run, ?string $ticket, string $began, ?string $text) use ($state, $record): void {
      file_put_contents($state . '/history/' . $run . '.json', $record($run, $ticket, $began, $ticket === NULL ? NULL : 'droost/droost-workflow/spec-' . $ticket . '.md'));
      file_put_contents($state . '/history/' . $run . '.tool-calls.jsonl', "{}\n");
      if ($text !== NULL) {
        file_put_contents($state . '/history/' . $run . '.spec.md', $text);
      }
    };
    $over('run-ffffffffffff', 'TICKET-1', '2026-12-01T09:00:00-06:00', "# The footer\n\nWho built the site.\n");
    $over('run-000000000000', 'TICKET-1', '2026-12-02T09:00:00-06:00', "# The footer\n\nWho built the site, and the year.\n");
    $over('run-cccccccccccc', 'XYZ-9', '2026-12-03T09:00:00-06:00', "# Another project's\n");
    $over('run-dddddddddddd', NULL, '2026-12-04T09:00:00-06:00', "# Of no ticket\n");
    $over('run-eeeeeeeeeeee', 'TICKET-2', '2026-12-05T09:00:00-06:00', NULL);
    file_put_contents($state . '/run.json', $record('run-111111111111', 'TICKET-2', '2026-12-06T09:00:00-06:00', 'droost/droost-workflow/spec-TICKET-2.md'));
    file_put_contents($state . '/spec-TICKET-2.md', "Words before a heading.\n\n## The header\n");
    return $dir;
  }

  /**
   * Every file under a folder, with its bytes and when it last changed.
   *
   * @return array<string, string>
   *   Each file's hash and time, by its path.
   */
  private static function listing(string $dir): array {
    $found = [];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
    foreach ($files as $file) {
      self::assertInstanceOf(\SplFileInfo::class, $file);
      $found[$file->getPathname()] = ($file->isFile() ? hash_file('sha256', $file->getPathname()) : 'folder') . ' ' . $file->getMTime();
    }
    ksort($found);
    return $found;
  }

  /**
   * The specs of a checkout's droost runs are kept, the oldest run first.
   */
  public function testSpecsOfDroostRunsAreRead(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'Footer', 'feature');
    $this->cockpit->tickets->create($project, 'Header', 'feature');
    $dir = $this->droostFolder();
    $before = self::listing($dir);
    $skipped = "run-cccccccccccc: the project demo holds no ticket XYZ-9; skipped.\n";
    $beside = '; 1 run(s) of a ticket the project does not hold; 2 run(s) that name no ticket or have no spec file.' . "\n";

    $read = $this->cockpit(['spec:read', 'demo', $dir]);

    self::assertSame(0, $read['exit'], $read['err']);
    self::assertSame(
      "TICKET-1: kept as the spec ticket-1, revision 1 (run-ffffffffffff).\n"
      . "TICKET-1: kept as the spec ticket-1, revision 2 (run-000000000000).\n"
      . $skipped
      . "TICKET-2: kept as the spec ticket-2, revision 1 (run-111111111111).\n"
      . 'demo: 3 spec revision(s) kept, 0 as they were' . $beside,
      $read['out'],
    );
    $one = $this->cockpit->specs->get($project, 'ticket-1');
    self::assertSame(['The footer', 'draft', 2], [$one['title'], $one['status'], $one['revision']]);
    self::assertSame("# The footer\n\nWho built the site, and the year.\n", $one['body']);
    self::assertSame("# The footer\n\nWho built the site.\n", $this->cockpit->specs->get($project, 'ticket-1', 1)['body'], 'the older run\'s spec is the first revision');
    self::assertSame(['operator', 'operator'], array_column((array) $one['revisions'], 'author'));
    self::assertSame(
      ['from the droost run run-000000000000', 'from the droost run run-ffffffffffff'],
      array_column((array) $one['revisions'], 'note'),
    );
    $two = $this->cockpit->specs->get($project, 'ticket-2');
    self::assertSame(['The header', 1], [$two['title'], $two['revision']]);
    self::assertSame("Words before a heading.\n\n## The header\n", $two['body'], 'the open run\'s spec, and not the run before it that left none');
    self::assertSame(['ticket-1', 'ticket-2'], array_column(array_reverse($this->cockpit->specs->list($project, TRUE)), 'spec'), 'nothing is kept for a ticket the project lacks, or for no ticket');

    // A second time over the same folder: no revision, and it says so.
    $again = $this->cockpit(['spec:read', 'demo', $dir]);
    self::assertSame(0, $again['exit'], $again['err']);
    self::assertSame($skipped . 'demo: 3 run(s) with a spec, nothing changed' . $beside, $again['out']);
    self::assertSame(3, $this->rows('spec_revisions'));

    self::assertSame($before, self::listing($dir), 'every file under the folder is as it was');

    // A spec a supervisor sent since is the latest; read again, the older
    // runs' specs stay where they are and the latest run's ends the spec.
    $this->cockpit->specs->keep($project, 'TICKET-1', "# The footer\n\nChanged in a session.\n", '', 'run-999999999999', $this->agent($project));
    $after = $this->cockpit(['spec:read', 'demo', $dir]);
    self::assertStringContainsString("TICKET-1: kept as the spec ticket-1, revision 4 (run-000000000000).\n", $after['out']);
    self::assertStringContainsString('demo: 1 spec revision(s) kept, 2 as they were', $after['out']);
  }

  /**
   * The command `spec:read` refuses what it cannot read, and a path out.
   */
  public function testSpecReadNeedsProjectAndDroostFolder(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'Footer', 'feature');
    $dir = $this->droostFolder();
    $plain = $this->folder();
    file_put_contents($plain . '/notes.txt', "one\n");

    $noProject = $this->cockpit(['spec:read', 'nowhere', $dir]);
    $noFolder = $this->cockpit(['spec:read', 'demo', $plain]);
    $noDir = $this->cockpit(['spec:read', 'demo', $plain . '/gone']);

    self::assertSame([1, ''], [$noProject['exit'], $noProject['out']]);
    self::assertStringContainsString('nowhere', $noProject['err']);
    $looked = " has no droost folder: looked for droost/droost-workflow and .droost-workflow.\n";
    self::assertSame([1, ''], [$noFolder['exit'], $noFolder['out']]);
    self::assertSame($plain . $looked, $noFolder['err']);
    self::assertSame(1, $noDir['exit']);
    self::assertSame($plain . '/gone' . $looked, $noDir['err']);
    self::assertSame(0, $this->rows('specs'));

    // The folder as droost named it before, whose run names a spec outside
    // the project, then a link to one, then a file of its own.
    $outside = $this->folder();
    file_put_contents($outside . '/secret.md', "# Not the project's\n");
    mkdir($plain . '/.droost-workflow');
    $run = static fn (string $spec): string => (string) json_encode([
      'run_id' => 'run-222222222222',
      'work_item' => ['id' => 'TICKET-1'],
      'spec_path' => $spec,
    ]);
    $none = "demo: 0 run(s) with a spec, nothing changed; 1 run(s) that name no ticket or have no spec file.\n";
    foreach (['../' . basename($outside) . '/secret.md', $outside . '/secret.md', '.droost-workflow/link.md'] as $path) {
      file_put_contents($plain . '/.droost-workflow/run.json', $run($path));
      @symlink($outside . '/secret.md', $plain . '/.droost-workflow/link.md');
      $read = $this->cockpit(['spec:read', 'demo', $plain]);
      self::assertSame([0, $none], [$read['exit'], $read['out']], $path);
    }
    self::assertSame(0, $this->rows('specs'));
    file_put_contents($plain . '/.droost-workflow/spec.md', "# Its own\n");
    file_put_contents($plain . '/.droost-workflow/run.json', $run($plain . '/.droost-workflow/spec.md'));
    $read = $this->cockpit(['spec:read', 'demo', $plain]);
    self::assertSame("TICKET-1: kept as the spec ticket-1, revision 1 (run-222222222222).\ndemo: 1 spec revision(s) kept, 0 as they were.\n", $read['out'], $read['err']);
  }

  /**
   * With no directory named, the cockpit's own project directory is read.
   */
  public function testDiffReadsCockpitsProjectDirectory(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $dir = $this->checkout();
    file_put_contents($dir . '/notes.txt', "one\n");
    $before = $_ENV['COCKPIT_PROJECT_DIR'] ?? NULL;
    $_ENV['COCKPIT_PROJECT_DIR'] = $dir;

    try {
      $kept = $this->cockpit(['ticket:diff', 'demo', 'TICKET-1']);
    }
    finally {
      unset($_ENV['COCKPIT_PROJECT_DIR']);
      if ($before !== NULL) {
        $_ENV['COCKPIT_PROJECT_DIR'] = $before;
      }
    }

    self::assertSame("TICKET-1: 1 file(s), 0 line(s) added, 1 removed, against HEAD.\n", $kept['out'], $kept['err']);
    self::assertNotNull($this->cockpit->tickets->diff($this->cockpit->tickets->entity($project, 'TICKET-1')));
  }

  /**
   * Where there is no git checkout the command says so, and keeps nothing.
   */
  public function testDiffNeedsGitCheckout(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'One', 'feature');
    $plain = $this->folder();
    file_put_contents($plain . '/notes.txt', "one\n");
    $dir = $this->checkout();
    file_put_contents($dir . '/notes.txt', "changed\n");

    $noGit = $this->cockpit(['ticket:diff', 'demo', 'TICKET-1', '--dir=' . $plain]);
    $noDir = $this->cockpit(['ticket:diff', 'demo', 'TICKET-1', '--dir=' . $plain . '/gone']);
    $noTicket = $this->cockpit(['ticket:diff', 'demo', 'TICKET-9', '--dir=' . $dir]);
    $written = $plain . '/written';
    $option = $this->cockpit(['ticket:diff', 'demo', 'TICKET-1', '--dir=' . $dir, '--base=--output=' . $written]);

    self::assertSame([1, $plain . " is not a git checkout.\n", ''], [$noGit['exit'], $noGit['err'], $noGit['out']]);
    self::assertSame([1, $plain . "/gone is not a git checkout.\n"], [$noDir['exit'], $noDir['err']]);
    self::assertSame(1, $noTicket['exit']);
    self::assertSame(1, $option['exit'], 'a base is never read as one of git\'s options');
    self::assertFileDoesNotExist($written);
    self::assertSame(0, $this->rows('ticket_diffs'));
  }

  /**
   * The MCP server over stdio answers a line with a line.
   *
   * A notification gets none, and a line that is not JSON gets an error.
   */
  public function testMcpIsServedOverStdio(): void {
    $this->project();
    $this->manager();
    $lines = [
      '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}',
      '{"jsonrpc":"2.0","method":"notifications/initialized"}',
      '',
      'not json',
      '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"cockpit_overview","arguments":{}}}',
    ];

    $served = $this->cockpit(['mcp', '--seat=desk'], $lines);
    $answers = array_map(static fn (string $line): mixed => json_decode($line, TRUE), explode("\n", trim($served['out'])));

    self::assertSame([0, ''], [$served['exit'], $served['err']]);
    self::assertCount(3, $answers, 'two requests and one line that is not JSON are answered');
    self::assertSame('2025-06-18', self::dig($answers, 0, 'result', 'protocolVersion'));
    self::assertSame(-32700, self::dig($answers, 1, 'error', 'code'));
    self::assertSame(2, self::dig($answers, 2, 'id'));
    self::assertFalse(self::dig($answers, 2, 'result', 'isError'));
    self::assertNotNull($this->cockpit->seats->byName('desk')?->lastSeenAt, 'the seat is noted as seen');

    $nobody = $this->cockpit(['mcp', '--seat=nobody']);
    self::assertSame([1, ''], [$nobody['exit'], $nobody['out']]);
    self::assertStringContainsString('no seat named nobody', $nobody['err']);
    self::assertSame(1, $this->cockpit(['mcp'])['exit']);
  }

  /**
   * The `cockpit` script is the server a desktop app leaves running.
   *
   * Started as `connect` says to start it, it answers each message from
   * the database as it then stands, and stops when its seat is ended.
   */
  public function testCockpitScriptServesWhatTheDatabaseHasNow(): void {
    $project = $this->project();
    $desk = $this->manager();
    $this->cockpit->tickets->create($project, 'As it was', 'feature');
    $root = dirname(__DIR__);
    $stdin = new InputStream();
    $server = new Process([PHP_BINARY, $root . '/bin/cockpit', 'mcp', '--seat=desk'], $root, [
      'APP_ENV' => 'test',
      'DATABASE_URL' => is_string($_SERVER['DATABASE_URL'] ?? NULL) ? $_SERVER['DATABASE_URL'] : FALSE,
      // The server reads its settings as this test run has them, and not
      // again from the env files.
      'SYMFONY_DOTENV_VARS' => FALSE,
      'COCKPIT_TOKEN' => FALSE,
    ], $stdin, 60);
    $server->start();
    $printed = '';
    $title = function (int $id) use ($server, $stdin, &$printed): ?string {
      $stdin->write(json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'method' => 'tools/call',
        'params' => ['name' => 'ticket_get', 'arguments' => ['project' => 'demo', 'ticket' => 'TICKET-1']],
      ]) . "\n");
      $said = '';
      $until = microtime(TRUE) + 30;
      while (!str_contains($said, "\n") && $server->isRunning() && microtime(TRUE) < $until) {
        usleep(20000);
        $said .= $server->getIncrementalOutput();
      }
      $printed .= $said;
      $text = self::dig(json_decode($said, TRUE), 'result', 'content', 0, 'text');
      self::assertIsString($text);
      $ticket = json_decode($text, TRUE);
      return is_array($ticket) && is_string($ticket['title'] ?? NULL) ? $ticket['title'] : NULL;
    };

    try {
      $before = $title(1);
      $this->cockpit->tickets->update($project, 'TICKET-1', ['title' => 'As it is now'], $desk);
      $after = $title(2);
      $this->cockpit->seats->revoke('desk', new Operator());
      $stdin->write('{"jsonrpc":"2.0","id":3,"method":"ping"}' . "\n");
      $until = microtime(TRUE) + 20;
      while ($server->isRunning() && microtime(TRUE) < $until) {
        usleep(20000);
      }
      $exit = $server->isRunning() ? NULL : $server->getExitCode();
      $printed .= $server->getIncrementalOutput();
    }
    finally {
      $stdin->close();
      $server->stop(0);
    }

    self::assertSame(['As it was', 'As it is now'], [$before, $after], 'a ticket changed elsewhere is read again');
    self::assertSame(1, $exit, 'a server whose seat was ended stops');
    self::assertStringContainsString('the seat was ended', $server->getErrorOutput());
    $lines = explode("\n", trim($printed));
    self::assertCount(2, $lines, 'stdout has the two answers and nothing else');
    foreach ($lines as $line) {
      self::assertSame('2.0', self::dig(json_decode($line, TRUE), 'jsonrpc'));
    }
  }

  /**
   * Connect prints what each host takes, and no token unless one is given.
   */
  public function testConnectPrintsEachHostsLines(): void {
    $this->manager();

    $local = $this->cockpit(['connect', 'desk', '--container=ddev-my-site-web', '--url=https://my-site.ddev.site:8787'])['out'];
    $bare = $this->cockpit(['connect', 'desk'])['out'];

    self::assertStringContainsString('"command": "docker"', $local);
    self::assertStringContainsString('[mcp_servers.droost-cockpit]', $local);
    self::assertStringContainsString('claude mcp add droost-cockpit -- docker exec -i ddev-my-site-web php', $local);
    self::assertStringContainsString('url = "https://my-site.ddev.site:8787/mcp"', $local);
    self::assertStringContainsString('<the seat\'s token>', $local);
    self::assertStringContainsString('docker exec -i ddev-my-site-web php ' . dirname(__DIR__) . '/bin/cockpit mcp', $local);
    $elsewhere = $this->cockpit(['connect', 'desk', '--container=ddev-my-site-cockpit', '--root=/app'])['out'];
    self::assertStringContainsString('docker exec -i ddev-my-site-cockpit php /app/bin/cockpit mcp --seat=desk', $elsewhere);
    self::assertStringContainsString('"command": "php"', $bare);
    self::assertStringNotContainsString('Over HTTP', $bare);
    self::assertSame(1, $this->cockpit(['connect', 'nobody'])['exit']);
    // The script the lines name is the one this package has.
    self::assertMatchesRegularExpression('#claude mcp add droost-cockpit -- php (\S+) mcp --seat=desk$#m', $bare);
    preg_match('#claude mcp add droost-cockpit -- php (\S+) mcp --seat=desk$#m', $bare, $m);
    self::assertSame(realpath(dirname(__DIR__) . '/bin/cockpit'), realpath($m[1] ?? ''));
  }

  /**
   * The skills are listed, printed one at a time, and written where asked.
   */
  public function testSkillsAreListedPrintedAndWritten(): void {
    $this->manager();

    $listed = $this->cockpit(['skills'])['out'];
    foreach (['droost-cockpit-standup', 'droost-cockpit-watch', 'droost-cockpit-triage', 'droost-cockpit-review'] as $skill) {
      self::assertStringContainsString('  ' . $skill . ': ', $listed);
    }
    self::assertStringContainsString(dirname(__DIR__) . '/skills', $listed);
    self::assertStringContainsString('skills', $this->cockpit(['connect', 'desk'])['out'], 'connect says there are skills');

    $one = $this->cockpit(['skills', 'droost-cockpit-watch'])['out'];
    self::assertStringStartsWith("---\nname: droost-cockpit-watch\n", $one);
    self::assertStringContainsString('cockpit_check', $one);
    self::assertSame(1, $this->cockpit(['skills', 'no-such-skill'])['exit']);

    $into = sys_get_temp_dir() . '/cockpit-skills-' . bin2hex(random_bytes(4));
    try {
      self::assertSame(0, $this->cockpit(['skills', '--write=' . $into])['exit']);
      self::assertFileEquals(dirname(__DIR__) . '/skills/droost-cockpit-watch/SKILL.md', $into . '/droost-cockpit-watch/SKILL.md');
      self::assertCount(4, glob($into . '/*/SKILL.md') ?: []);
    }
    finally {
      foreach (glob($into . '/*/SKILL.md') ?: [] as $file) {
        unlink($file);
        rmdir(dirname($file));
      }
      if (is_dir($into)) {
        rmdir($into);
      }
    }
  }

  /**
   * An unknown command is Symfony's to refuse; status and migrate answer.
   */
  public function testUnknownCommandIsRefused(): void {
    $unknown = $this->cockpit(['tickets']);

    self::assertSame([1, ''], [$unknown['exit'], $unknown['out']]);
    self::assertStringContainsString('Command "cockpit:tickets" is not defined.', $unknown['err']);
    $status = $this->cockpit(['status']);
    self::assertSame([0, ''], [$status['exit'], $status['err']]);
    self::assertStringContainsString('schema: current', $status['out']);
    self::assertSame("The schema is current.\n", $this->cockpit(['migrate'])['out']);
  }

  /**
   * What a person types after `cockpit` is the console's command line.
   */
  public function testShortNamesAreTheConsolesCommands(): void {
    $lines = [
      'setup my-site --dir=/var/www/html' => 'cockpit:setup my-site --dir=/var/www/html',
      'mcp --seat=desk' => 'cockpit:mcp --seat=desk',
      'seat:add help --role=manager' => 'cockpit:seat:add help --role=manager',
      '--env=prod status' => '--env=prod cockpit:status',
      '-e prod status' => '-e prod cockpit:status',
      'cockpit:status' => 'cockpit:status',
      '' => 'list cockpit',
      '--help' => 'list cockpit',
      'help' => 'list cockpit',
      'list' => 'list cockpit',
      'help setup' => 'help cockpit:setup',
      '--version' => '--version',
    ];
    foreach ($lines as $typed => $console) {
      $arguments = $typed === '' ? [] : explode(' ', $typed);
      self::assertSame($console, implode(' ', CommandLine::console($arguments)), sprintf('cockpit %s', $typed));
    }
  }

}
