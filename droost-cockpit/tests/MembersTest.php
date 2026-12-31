<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use Droost\Cockpit\Cli\Users;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Schema;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Tests\Support\Demo;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/**
 * Who is in a project: a person sees the projects they are let into.
 */
final class MembersTest extends CockpitTestCase {

  /**
   * What a form that is not the cockpit's own is told.
   *
   * Kept up here: this suite's error page prints the lines of the test
   * around the request, and would hold words written beside it.
   */
  private const EXPIRED = 'That form has expired';

  /**
   * The migration before the one that made members.
   */
  private const BEFORE_MEMBERS = 'DoctrineMigrations\Version20261215012719';

  /**
   * The cookies of each person's browser, by the name they sign in with.
   *
   * @var array<string, list<\Symfony\Component\BrowserKit\Cookie>>
   */
  private array $browsers = [];

  /**
   * Whose browser the test is in; none before the first.
   */
  private string $browsing = '';

  /**
   * The services refuse a person who is not in the project.
   */
  public function testServicesRefusePersonWhoIsNotInTheProject(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $rae = $this->person('rae', 'Rae');
    $tickets = $this->cockpit->tickets;
    $specs = $this->cockpit->specs;
    $spec = $specs->entity($project, 'news-listing');
    $asked = [
      'file a ticket' => static fn () => $tickets->create($project, 'Slipped in', 'bug', 'Words.', $rae),
      'edit a ticket' => static fn () => $tickets->update($project, 'TICKET-1', ['title' => 'Retitled'], $rae),
      'move a ticket' => static fn () => $tickets->move($project, 'TICKET-4', 'ready', $rae),
      'place a ticket' => static fn () => $tickets->place($project, 'TICKET-2', 'top', $rae),
      'hand over a ticket' => static fn () => $tickets->assign($project, 'TICKET-3', $demo['agent'], $rae),
      'take a ticket back' => static fn () => $tickets->release($project, 'TICKET-1', $rae),
      'comment on a ticket' => static fn () => $tickets->comment($project, 'TICKET-1', 'A word from outside.', $rae),
      'link a spec to a ticket' => static fn () => $tickets->linkSpec($project, 'TICKET-3', $spec, $rae),
      'keep a ticket\'s diff' => static fn () => $tickets->putDiff($project, 'TICKET-1', "diff --git a/x b/x\n", 'main', 'abc1234', $rae),
      'write a spec' => static fn () => $specs->save($project, '', 'Slipped in', 'Words.', $rae),
      'change a spec' => static fn () => $specs->save($project, 'news-listing', 'News listing', 'Other words.', $rae),
      'mark a spec' => static fn () => $specs->mark($project, 'news-listing', 'retired', $rae),
    ];
    // What the cockpit says of a project it does not have.
    $missing = self::refusal(static fn () => $tickets->comment(987654, 'TICKET-1', 'To nowhere.', $rae));
    self::assertSame([404, 'no such project.'], $missing);

    foreach ($asked as $what => $ask) {
      $before = $this->everything();
      self::assertSame($missing, self::refusal($ask), 'to ' . $what . ' in a project they are not in');
      self::assertSame($before, $this->everything(), 'to ' . $what . ' changed nothing');
    }

    // Let in, the same person is not refused; and an admin never is.
    $this->cockpit->members->add($this->cockpit->projects->entity($project), $rae, new Operator());
    $asked['comment on a ticket']();
    $asked['file a ticket']();
    $asked['change a spec']();
    $tickets->comment($project, 'TICKET-1', 'An admin is in every project.', $demo['person']);
    $history = $tickets->history($project, 'TICKET-1');
    self::assertSame(['Rae', 'Chad'], array_slice(array_column($history, 'actor'), -2));
    self::assertSame('Rae', $tickets->entity($project, 'TICKET-8')->createdBy);
    self::assertSame('Rae', $specs->entity($project, 'news-listing')->updatedBy);

    // Taken out, they are refused again.
    $this->cockpit->members->remove($this->cockpit->projects->entity($project), $rae, new Operator());
    self::assertSame($missing, self::refusal($asked['comment on a ticket']));
  }

  /**
   * An admin lets a person in and takes one out on the Settings page.
   */
  public function testAdminLetsInAndTakesOutOnTheSettingsPage(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $this->member('kit', 'Kit', 'harbour');
    $this->person('rae', 'Rae');
    $this->browser->loginUser($demo['person']);

    // Who is in it, who let each in and when; and the admins, who are in
    // every project without having been let in.
    $crawler = $this->browser->request('GET', '/p/harbour/settings');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('#members .card__title', 'Who is in it');
    self::assertSame(['Kit signs in as kit let in by operator'], self::members($crawler));
    self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d UTC$/', (string) $crawler->filter('#members .member span[title]')->attr('title'));
    self::assertSame('An admin is in every project: Chad.', trim($crawler->filter('#members-admins')->text()));
    // Whom the form offers: whoever is neither in it nor an admin.
    self::assertSame(['rae'], $crawler->filter('#member-person option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));

    $this->browser->submitForm('Let in', ['person' => 'rae']);
    self::assertResponseRedirects('/p/harbour/settings#members');
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'rae is in Harbour Lights now');
    self::assertSame(['Kit signs in as kit let in by operator', 'Rae signs in as rae let in by Chad'], self::members($crawler));
    self::assertSame(2, $this->rows('project_members', $project));
    self::assertSelectorNotExists('#member-person');
    self::assertSelectorTextContains('#members', 'Everyone who can sign in is in it');

    $this->browser->submit(self::takeOut($crawler, 'kit'));
    self::assertResponseRedirects('/p/harbour/settings#members');
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'kit is taken out of Harbour Lights');
    self::assertSame(['Rae signs in as rae let in by Chad'], self::members($crawler));
    self::assertSame(['kit'], $crawler->filter('#member-person option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));

    // What is refused says why, and changes nothing.
    $token = (string) $crawler->filter('#members input[name=_token]')->first()->attr('value');
    $refused = [
      ['add', 'rae', 'rae is already in the project harbour.'],
      ['remove', 'kit', 'kit is not in the project harbour.'],
      ['add', 'nobody', 'no user named nobody.'],
      ['remove', 'nobody', 'no user named nobody.'],
    ];
    foreach ($refused as [$form, $person, $why]) {
      $before = $this->everything();
      $this->browser->request('POST', '/p/harbour/settings/members/' . $form, ['person' => $person, '_token' => $token]);
      self::assertResponseRedirects('/p/harbour/settings#members');
      $this->browser->followRedirect();
      self::assertSelectorTextContains('.flash--error', ucfirst($why));
      self::assertSame($before, $this->everything(), $form . ' ' . $person . ' changed nothing');
    }
    $this->browser->request('POST', '/p/harbour/settings/members/add', ['person' => 'kit', '_token' => 'forged']);
    self::assertResponseStatusCodeSame(403);
    self::assertSame(1, $this->rows('project_members', $project));

    // On the People page an admin reads which projects each person is in.
    $crawler = $this->browser->request('GET', '/people');
    $people = [];
    foreach ($crawler->filter('#people tbody tr') as $row) {
      $cells = new Crawler($row)->filter('td');
      $people[$cells->eq(0)->filter('.mono')->text()] = trim($cells->eq(1)->text());
    }
    self::assertSame(['chad' => 'every project', 'kit' => 'none yet', 'rae' => 'harbour'], $people);
    self::assertSame('/p/harbour/settings#members', $crawler->filter('#people tbody tr')->eq(2)->filter('td')->eq(1)->filter('a')->attr('href'));
  }

  /**
   * A member who is no admin reads who is in the project, and changes none.
   */
  public function testMemberSeesTheListWithoutTheForms(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $rae = $this->member('rae', 'Rae', 'harbour');
    $this->person('kit', 'Kit');
    // A token an admin's page was given: it is not what refuses a member.
    $this->browser->loginUser($demo['person']);
    $token = (string) $this->browser->request('GET', '/p/harbour/settings')->filter('#members input[name=_token]')->first()->attr('value');
    self::assertNotSame('', $token);

    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/p/harbour/settings');
    self::assertResponseIsSuccessful();
    self::assertSame(['Rae signs in as rae let in by operator'], self::members($crawler));
    self::assertSame('An admin is in every project: Chad.', trim($crawler->filter('#members-admins')->text()));
    self::assertCount(0, $crawler->filter('#members form'));
    self::assertCount(0, $crawler->filter('#members button'));
    self::assertSelectorNotExists('#member-person');

    foreach ([['add', 'kit'], ['remove', 'rae']] as [$form, $person]) {
      foreach ([$token, ''] as $sent) {
        $before = $this->everything();
        $this->browser->request('POST', '/p/harbour/settings/members/' . $form, ['person' => $person, '_token' => $sent]);
        self::assertResponseStatusCodeSame(403, $form . ' ' . $person);
        self::assertStringNotContainsString(self::EXPIRED, (string) $this->browser->getResponse()->getContent(), 'it is their not being an admin that refuses them');
        self::assertSame($before, $this->everything(), $form . ' ' . $person . ' changed nothing');
      }
    }
    self::assertSame(1, $this->rows('project_members', $project));
    $this->browser->request('GET', '/people');
    self::assertResponseStatusCodeSame(403);

    // Asked directly, the service says who may.
    $kit = $this->cockpit->people->entity('kit');
    $in = $this->cockpit->projects->entity($project);
    self::assertSame([403, 'only an admin says who is in a project.'], self::refusal(fn () => $this->cockpit->members->add($in, $kit, $rae)));
    self::assertSame([403, 'only an admin says who is in a project.'], self::refusal(fn () => $this->cockpit->members->remove($in, $rae, $rae)));
    self::assertSame([403, 'only an admin says who is in a project.'], self::refusal(fn () => $this->cockpit->members->add($in, $kit, $demo['agent'])));
    self::assertSame(1, $this->rows('project_members', $project));
  }

  /**
   * Let in or taken out, a person's next request has it: no signing in.
   */
  public function testLettingInAndTakingOutHoldFromTheNextRequest(): void {
    $demo = Demo::fill($this->cockpit);
    Demo::second($this->cockpit, $demo['person']);
    $this->person('rae', 'Rae');

    $this->browse('rae');
    $this->browser->request('GET', '/');
    self::assertSelectorTextContains('.empty__title', 'You are in no project yet.');
    self::assertSelectorNotExists('.projectbar');
    $this->browser->request('GET', '/p/harbour/tickets');
    self::assertResponseStatusCodeSame(404);

    $this->browse('chad');
    $this->browser->request('GET', '/p/harbour/settings');
    $this->browser->submitForm('Let in', ['person' => 'rae']);
    self::assertResponseRedirects('/p/harbour/settings#members');

    // The browser Rae signed in with, and no signing in again.
    $this->browse('rae');
    $this->browser->request('GET', '/p/harbour/tickets');
    self::assertResponseIsSuccessful();
    $crawler = $this->browser->request('GET', '/');
    self::assertSelectorTextContains('#panel-projects', 'Harbour Lights');
    self::assertSelectorTextContains('.projectbar__name', 'Harbour Lights');
    self::assertCount(1, $crawler->filter('#panel-questions a[href^="/questions#"]'));
    self::assertCount(1, $this->browser->request('GET', '/projects')->filter('.page-body tbody tr'));
    $this->browser->request('GET', '/p/quayside/queue');
    self::assertResponseStatusCodeSame(404);

    $this->browse('chad');
    $this->browser->request('GET', '/p/quayside/settings');
    $this->browser->submitForm('Let in', ['person' => 'rae']);
    self::assertResponseRedirects('/p/quayside/settings#members');

    // The second project is the one Rae looked at last.
    $this->browse('rae');
    $this->browser->request('GET', '/p/quayside/queue');
    self::assertResponseIsSuccessful();
    $crawler = $this->browser->request('GET', '/');
    self::assertSame(['Harbour Lights', 'Quayside Kiosk'], $crawler->filter('#project-switch option')->each(static fn (Crawler $option): string => $option->text()));
    self::assertSame('quayside', $crawler->filter('#project-switch option[selected]')->attr('value'));
    self::assertCount(2, $crawler->filter('#panel-projects .card[id^="project-"]'));
    self::assertSame('3', trim($crawler->filter('.topbar .nav__count')->text()));

    $this->browse('chad');
    $this->browser->submit(self::takeOut($this->browser->request('GET', '/p/quayside/settings'), 'rae'));
    self::assertResponseRedirects('/p/quayside/settings#members');

    // Taken out, it is gone: from the bar it was in, from every list, and
    // its pages are not there.
    $this->browse('rae');
    $crawler = $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.projectbar__name', 'Harbour Lights');
    self::assertSelectorNotExists('.project-switch');
    $page = strtolower((string) $this->browser->getResponse()->getContent());
    foreach (Demo::SECOND_WORDS as $word) {
      self::assertStringNotContainsString($word, $page);
    }
    self::assertCount(1, $crawler->filter('#panel-projects .card[id^="project-"]'));
    self::assertSame('1', trim($crawler->filter('.topbar .nav__count')->text()));
    self::assertCount(1, $this->browser->request('GET', '/projects')->filter('.page-body tbody tr'));
    $this->browser->request('GET', '/p/quayside/queue');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/p/harbour/queue');
    self::assertResponseIsSuccessful();

    $this->browse('chad');
    $this->browser->submit(self::takeOut($this->browser->request('GET', '/p/harbour/settings'), 'rae'));
    self::assertResponseRedirects('/p/harbour/settings#members');

    $this->browse('rae');
    $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.empty__title', 'You are in no project yet.');
    self::assertSelectorNotExists('.projectbar');
    self::assertStringNotContainsString('harbour lights', strtolower((string) $this->browser->getResponse()->getContent()));
    $this->browser->request('GET', '/p/harbour/queue');
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * A member who is no admin does a person's work in their project.
   */
  public function testMemberDoesPersonsWorkInTheirProject(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $rae = $this->member('rae', 'Rae', 'harbour');
    self::assertFalse($rae->isAdmin());
    // Read again each time: a request leaves the test's entities behind.
    $in = fn (): Project => $this->cockpit->projects->entity($project);
    $agent = fn (): Seat => $this->cockpit->seats->byName('site-agent') ?? self::fail('the demo has a seat named site-agent');
    $this->browser->loginUser($rae);
    $tickets = $this->cockpit->tickets;
    $last = static fn (string $key): mixed => self::dig(array_slice($tickets->history($project, $key), -1), 0, 'actor');
    $database = $this->cockpit->unit->em->getConnection();

    // A ticket: filed, edited, moved, placed, handed over, commented on.
    $this->browser->request('GET', '/p/harbour/tickets/new');
    $filed = ['title' => 'Reefer plugs trip', 'type' => 'bug', 'body' => 'The third socket.', 'priority' => '2'];
    $this->browser->submitForm('File it', $filed);
    self::assertResponseRedirects('/p/harbour/tickets/TICKET-8');
    self::assertSame('Rae', $tickets->entity($project, 'TICKET-8')->createdBy);
    $this->browser->request('GET', '/p/harbour/tickets/TICKET-8/edit');
    $this->browser->submitForm('Save', ['title' => 'Reefer plugs trip the breaker']);
    self::assertResponseRedirects('/p/harbour/tickets/TICKET-8');
    self::assertSame('Reefer plugs trip the breaker', $tickets->get($project, 'TICKET-8')['title']);
    self::assertSame('Rae', $last('TICKET-8'));
    $this->browser->followRedirect();
    $this->browser->submitForm('Approve to build', ['reason' => 'Before the season.']);
    self::assertResponseRedirects('/p/harbour/tickets/TICKET-8');
    self::assertSame('ready', $tickets->get($project, 'TICKET-8')['status']);
    self::assertSame('Rae', $last('TICKET-8'));

    $crawler = $this->browser->request('GET', '/p/harbour/queue');
    $this->browser->submit($crawler->filter('#queue-TICKET-8 button[value="top"]')->form());
    self::assertResponseRedirects('/p/harbour/queue');
    self::assertSame('TICKET-8', self::dig($tickets->list($project, 'ready'), 0, 'id'));
    $this->browser->followRedirect();
    $this->browser->submitForm('Hold the queue');
    $limits = $this->cockpit->queue->limits($in());
    self::assertSame([TRUE, 'Rae'], [$limits['held'], $limits['changed_by']]);
    $this->browser->followRedirect();
    $this->browser->submitForm('Release the queue');
    $this->browser->followRedirect();
    $this->browser->request('GET', '/p/harbour/settings');
    $this->browser->submitForm('Save limits', ['at_once' => '2', 'day_budget_usd' => '40']);
    $limits = $this->cockpit->queue->limits($in());
    self::assertSame([FALSE, 2, 40.0, 'Rae'], self::pick($limits, 'held', 'at_once', 'day_budget_usd', 'changed_by'));

    $this->browser->request('GET', '/p/harbour/tickets/TICKET-8');
    $this->browser->submitForm('Hand over', ['seat' => 'site-agent']);
    self::assertSame('site-agent', $tickets->get($project, 'TICKET-8')['assignee']);
    self::assertSame('Rae', $last('TICKET-8'));
    $this->browser->followRedirect();
    $this->browser->submitForm('Comment', ['text' => 'Mind the tide.']);
    $history = $tickets->history($project, 'TICKET-8');
    self::assertSame(['Rae', 'comment', 'Mind the tide.'], self::pick(end($history), 'actor', 'kind', 'text'));

    // A spec, written and approved; an entry; what an agent is first told.
    $this->browser->request('GET', '/p/harbour/specs/new');
    $written = ['title' => 'Crane rota', 'body' => "## What\n\nWho drives the crane, by the week.", 'note' => ''];
    $this->browser->submitForm('Write it', $written);
    self::assertResponseRedirects('/p/harbour/specs/crane-rota');
    $this->browser->followRedirect();
    $this->browser->submitForm('Approve revision 1');
    $spec = $this->cockpit->specs->get($project, 'crane-rota');
    self::assertSame(['approved', 1, 'Rae'], [$spec['status'], $spec['approved_revision'], $spec['approved_by']]);
    self::assertSame('Rae', $this->cockpit->specs->entity($project, 'crane-rota')->updatedBy);

    $this->browser->request('GET', '/p/harbour/knowledge/new');
    $entry = ['kind' => 'note', 'title' => 'The crane is electric', 'body' => 'Since the spring.', 'tags' => 'crane'];
    $this->browser->submitForm('Write it down', $entry);
    self::assertResponseRedirects();
    $author = 'SELECT author FROM knowledge WHERE title = ? AND project_id = ?';
    self::assertSame('Rae', $database->fetchOne($author, [$entry['title'], $project]));

    $crawler = $this->browser->request('GET', '/p/harbour/settings');
    $this->browser->submit($crawler->filter('#first-prompt form')->form(['first_prompt' => 'Build {ticket} the harbour way. {body}']));
    self::assertResponseRedirects('/p/harbour/settings#first-prompt');
    self::assertSame(['Build {ticket} the harbour way. {body}', 'Rae'], [$in()->firstPrompt, $in()->firstPromptBy]);

    // A run's question, a session's request, and the session itself.
    $this->browser->request('GET', '/questions');
    $this->browser->submitForm('Answer', ['option' => 'Everywhere']);
    self::assertResponseRedirects('/questions');
    $pending = $this->cockpit->runs->pendingAnswers($project);
    self::assertSame(['Everywhere', 'Rae', TRUE], self::pick($pending[0] ?? NULL, 'answer', 'answered_by', 'by_person'));

    $opened = $this->cockpit->sessions->open($agent(), [
      'ticket' => 'TICKET-1',
      'title' => 'TICKET-1 News listing',
      'cwd' => '/work/site',
      'host' => 'studio.local',
    ]);
    $session = self::whole($opened['id']);
    $this->cockpit->sessions->request($agent(), $session, [
      'kind' => 'question',
      'questions' => [
        [
          'question' => 'Approve this plan?',
          'options' => [['label' => 'Approve'], ['label' => 'Not yet']],
        ],
      ],
    ]);
    $this->browser->request('GET', '/sessions/' . $session);
    self::assertSelectorTextContains('.question', 'Approve this plan?');
    $this->browser->submitForm('Answer', ['answers[0]' => 'Approve']);
    self::assertResponseRedirects('/sessions/' . $session);
    $synced = $this->cockpit->sessions->sync($agent(), $session, ['status' => 'waiting']);
    self::assertSame([['Approve'], 'Rae', TRUE], self::pick(self::dig($synced, 'answers', 0), 'answers', 'by', 'by_person'));
    $this->browser->followRedirect();
    $this->browser->submitForm('Pause');
    self::assertResponseRedirects('/sessions/' . $session);
    self::assertSame(['pause', 'Rae'], array_values((array) $database->fetchAssociative('SELECT type, asked_by FROM session_commands WHERE session_id = ?', [$session])));

    // What only an admin does is still not theirs.
    $before = $this->everything();
    $this->browser->request('GET', '/agents/new');
    self::assertResponseStatusCodeSame(403);
    $seat = ['name' => 'night-runner', 'role' => 'agent', 'project' => 'harbour', 'host' => ''];
    $this->browser->request('POST', '/agents/new', $seat);
    self::assertResponseStatusCodeSame(403);
    $this->browser->request('POST', '/projects/add', ['slug' => 'pier', 'name' => 'Pier Shop']);
    self::assertResponseStatusCodeSame(403);
    self::assertSame($before, $this->everything());
    self::assertSelectorNotExists('form[action="/projects/add"]');
    $crawler = $this->browser->request('GET', '/projects');
    self::assertCount(0, $crawler->filter('form[action="/projects/add"]'));
  }

  /**
   * An admin is in every project; a seat of no project is an admin's to see.
   */
  public function testAdminIsInEveryProjectAndOnlyAdminSeesSeatOfNoProject(): void {
    $demo = Demo::fill($this->cockpit);
    $second = Demo::second($this->cockpit, $demo['person']);
    // Rae is in every project there is, and is no admin.
    $rae = $this->member('rae', 'Rae', 'harbour');
    $this->cockpit->members->add($this->cockpit->projects->entity($second['project']), $rae, new Operator());
    self::assertSame(0, self::whole($this->cockpit->unit->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project_members WHERE user_id = ?', [$demo['person']->id])), 'the admin was let into none');
    $names = static fn (Crawler $crawler): array => $crawler->filter('#agents tbody tr td:first-child a')->each(static fn (Crawler $seat): string => $seat->text());

    $this->browser->loginUser($demo['person']);
    $crawler = $this->browser->request('GET', '/');
    self::assertCount(2, $crawler->filter('#panel-projects .card[id^="project-"]'));
    self::assertSame(['Harbour Lights', 'Quayside Kiosk'], $crawler->filter('#project-switch option')->each(static fn (Crawler $option): string => $option->text()));
    self::assertCount(1, $crawler->filter('#panel-agents a[href="/agents/desk"]'));
    self::assertSame('3', trim($crawler->filter('.topbar .nav__count')->text()));
    self::assertCount(2, $this->browser->request('GET', '/projects')->filter('.page-body tbody tr'));
    self::assertSame(['Every project', 'Harbour Lights', 'Quayside Kiosk'], $this->browser->request('GET', '/agents')->filter('#project option')->each(static fn (Crawler $option): string => $option->text()));
    self::assertSame(['desk', 'kiosk-agent', 'laptop-runner', 'site-agent'], $names($this->browser->request('GET', '/agents')));
    $session = '/sessions/' . $second['session'];
    foreach (['/agents/desk', '/p/harbour/queue', '/p/quayside/queue', $session, '/p/quayside/tickets/MOOR-1'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
    }
    self::assertSelectorTextContains('h1', 'MOOR-1');

    // Rae sees every seat of a project, and not the one of none.
    $this->browser->loginUser($rae);
    self::assertSame(['kiosk-agent', 'laptop-runner', 'site-agent'], $names($this->browser->request('GET', '/agents')));
    $crawler = $this->browser->request('GET', '/');
    self::assertGreaterThan(0, $crawler->filter('#panel-agents a[href="/agents/site-agent"]')->count());
    self::assertCount(0, $crawler->filter('a[href="/agents/desk"]'));
    $this->browser->request('GET', '/agents/desk');
    self::assertResponseStatusCodeSame(404);
    $theirs = (string) $this->browser->getResponse()->getContent();
    $this->browser->request('GET', '/agents/nobody');
    self::assertResponseStatusCodeSame(404);
    // It reads as a seat that is not there does.
    self::assertStringContainsString('No seat named desk.', $theirs);
    self::assertStringContainsString('No seat named nobody.', (string) $this->browser->getResponse()->getContent());
    // Where the desk did something, its name is words and not a link.
    foreach (['/p/harbour/tickets/TICKET-2', '/p/harbour/tickets/TICKET-2?tab=history', '/p/harbour/queue', '/agents'] as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertCount(0, $crawler->filter('a[href="/agents/desk"]'), $path);
    }
  }

  /**
   * Letting in and taking out are in the People log, for those in it.
   */
  public function testLettingInAndTakingOutAreInThePeopleLog(): void {
    $demo = Demo::fill($this->cockpit);
    Demo::second($this->cockpit, $demo['person']);
    $rae = $this->person('rae', 'Rae');
    $kit = $this->member('kit', 'Kit', 'quayside');
    $sam = $this->member('sam', 'Sam', 'quayside');
    $pat = $this->person('pat', 'Pat');

    $this->browser->loginUser($demo['person']);
    $this->browser->request('GET', '/p/harbour/settings');
    $this->browser->submitForm('Let in', ['person' => 'rae']);
    self::assertResponseRedirects('/p/harbour/settings#members');
    $this->browser->submit(self::takeOut($this->browser->request('GET', '/p/quayside/settings'), 'kit'));
    self::assertResponseRedirects('/p/quayside/settings#members');

    // Each is one entry: what, about whom, of which project, who did it
    // and whether that was a person signed in, and when.
    $database = $this->cockpit->unit->em->getConnection();
    $kept = $database->fetchAllNumeric('SELECT l.kind, l.about_name, p.slug, l.actor, l.user_id IS NOT NULL, l.at IS NOT NULL FROM person_log l JOIN projects p ON p.id = l.project_id ORDER BY l.id');
    self::assertEquals([
      ['let_in', 'kit', 'quayside', 'operator', 0, 1],
      ['let_in', 'sam', 'quayside', 'operator', 0, 1],
      ['let_in', 'rae', 'harbour', 'Chad', 1, 1],
      ['taken_out', 'kit', 'quayside', 'Chad', 1, 1],
    ], $kept);
    self::assertSame(4, $this->rows('person_log'));

    // An admin reads them all, the newest first.
    $crawler = $this->browser->request('GET', '/agents?log=people');
    self::assertSame([
      'Chad (person) took kit out of Quayside Kiosk',
      'Chad (person) let rae into Harbour Lights',
      'operator let sam into Quayside Kiosk',
      'operator let kit into Quayside Kiosk',
    ], self::log($crawler));
    self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d UTC$/', (string) $crawler->filter('#activity .timeline__time')->first()->attr('title'));

    // A member reads those of their project, and of no other.
    $this->browser->loginUser($rae);
    self::assertSame(['Chad (person) let rae into Harbour Lights'], self::log($this->browser->request('GET', '/agents?log=people')));
    $this->browser->loginUser($sam);
    self::assertSame([
      'Chad (person) took kit out of Quayside Kiosk',
      'operator let sam into Quayside Kiosk',
      'operator let kit into Quayside Kiosk',
    ], self::log($this->browser->request('GET', '/agents?log=people')));
    // Kit, taken out, reads none of them, their own included; nor does
    // someone who was never in a project.
    foreach ([$kit, $pat] as $outside) {
      $this->browser->loginUser($outside);
      $crawler = $this->browser->request('GET', '/agents?log=people');
      self::assertResponseIsSuccessful();
      self::assertSame([], self::log($crawler));
      // Shown no seat either, the page has two such notes: this is the log's.
      self::assertSelectorTextContains('#activity .empty', 'nobody was let into a project or taken out of one');
    }
    // A password changed is of no project: it is read as before.
    $this->cockpit->people->set('kit', bin2hex(random_bytes(8)), new Operator());
    $this->browser->loginUser($rae);
    self::assertSame([
      'operator set the password of kit at the command line',
      'Chad (person) let rae into Harbour Lights',
    ], self::log($this->browser->request('GET', '/agents?log=people')));

    // A change that is refused adds no entry.
    $harbour = $this->cockpit->projects->bySlug('harbour');
    $members = $this->cockpit->members;
    $only = 'only an admin says who is in a project.';
    $refused = [
      [409, 'rae is already in the project harbour.', static fn () => $members->add($harbour, $rae, $demo['person'])],
      [409, 'kit is not in the project harbour.', static fn () => $members->remove($harbour, $kit, new Operator())],
      [403, $only, static fn () => $members->add($harbour, $kit, $rae)],
      [403, $only, static fn () => $members->remove($harbour, $rae, $sam)],
    ];
    foreach ($refused as [$status, $why, $ask]) {
      self::assertSame([$status, $why], self::refusal($ask));
    }
    self::assertSame(5, $this->rows('person_log'));
  }

  /**
   * A person who is added is in no project; a project added has no member.
   */
  public function testNewPersonIsInNoProjectAndNewProjectHasNoMember(): void {
    $demo = Demo::fill($this->cockpit);
    Demo::second($this->cockpit, $demo['person']);
    $rae = $this->member('rae', 'Rae', 'harbour');
    // Added as `cockpit user:add` adds one.
    $pat = self::service(Users::class)->add('pat', bin2hex(random_bytes(8)), 'Pat Lee');
    self::assertSame([], $this->cockpit->members->projects($pat));
    self::assertSame(1, $this->rows('project_members'));

    $this->browser->loginUser($pat);
    $crawler = $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.empty__title', 'You are in no project yet.');
    self::assertSelectorTextContains('.empty__text', 'An admin lets you into one: on the project\'s Settings page, or on the host with cockpit member:add <project> pat.');
    self::assertSelectorNotExists('.projectbar');
    self::assertCount(0, $crawler->filter('main a[href^="/p/"]'));
    self::assertCount(0, $crawler->filter('main a[href^="/agents/"]'));
    self::assertCount(0, $crawler->filter('main a[href^="/sessions/"]'));
    self::assertSelectorNotExists('.nav__count');
    $page = strtolower((string) $this->browser->getResponse()->getContent());
    foreach ([...Demo::SECOND_WORDS, 'harbour', 'ticket-1', 'news listing', 'site-agent', 'footer'] as $word) {
      self::assertStringNotContainsString($word, $page, sprintf('the Dashboard of someone in no project shows "%s"', $word));
    }
    // The same Dashboard has those words for someone who is in the project.
    $this->browser->loginUser($rae);
    $this->browser->request('GET', '/');
    $page = strtolower((string) $this->browser->getResponse()->getContent());
    foreach (['harbour', 'ticket-1', 'site-agent', 'footer'] as $word) {
      self::assertStringContainsString($word, $page);
    }

    // A project that is added has nobody in it but the admins.
    $this->browser->loginUser($demo['person']);
    $this->browser->request('GET', '/projects');
    $this->browser->submitForm('Add it', ['slug' => 'pier', 'name' => 'Pier Shop']);
    self::assertResponseRedirects('/p/pier/settings');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('#members', 'Nobody was let in yet.');
    $this->cockpit->projects->create('wharf', 'Wharf Cafe');
    self::assertSame(0, $this->rows('project_members', $this->cockpit->projects->id('pier')));
    self::assertSame(0, $this->rows('project_members', $this->cockpit->projects->id('wharf')));
    self::assertSame(1, $this->rows('project_members'));
    foreach ([$rae, $pat] as $person) {
      $this->browser->loginUser($person);
      foreach (['/p/pier', '/p/wharf/tickets'] as $path) {
        $this->browser->request('GET', $path);
        self::assertResponseStatusCodeSame(404, $person->username . ' ' . $path);
      }
    }
  }

  /**
   * The migration lets the people there are into the projects there are.
   */
  public function testMigrationLetsEveryoneIntoEveryProject(): void {
    $database = $this->cockpit->unit->em->getConnection();
    $one = $this->project('one');
    $two = $this->project('two');
    $ann = $this->person('ann', 'Ann', TRUE);
    $bo = $this->person('bo', 'Bo');
    self::assertSame(0, $this->rows('project_members'));

    try {
      // Back to the cockpit as it was before members: its people and its
      // projects are kept, and the table is not there.
      $migrations = $this->migrations();
      $migrations->getMetadataStorage()->ensureInitialized();
      $back = $migrations->getMigrationPlanCalculator()->getPlanUntilVersion(new Version(self::BEFORE_MEMBERS));
      $migrations->getMigrator()->migrate($back, new MigratorConfiguration()->setAllOrNothing(FALSE));
      self::assertNotContains('project_members', $database->fetchFirstColumn('SHOW TABLES'));
      self::assertSame(2, $this->rows('users'));
      self::assertSame(2, $this->rows('projects'));

      self::assertContains('Version20261215021113', new Schema($this->migrations())->migrate());
    }
    finally {
      // Whatever went wrong, the next test has the whole schema.
      new Schema($this->migrations())->migrate();
    }

    $members = $database->fetchAllNumeric('SELECT project_id, user_id, added_by FROM project_members ORDER BY project_id, user_id');
    self::assertEquals([
      [$one, $ann->id, 'cockpit'],
      [$one, $bo->id, 'cockpit'],
      [$two, $ann->id, 'cockpit'],
      [$two, $bo->id, 'cockpit'],
    ], $members);
    self::assertSame(4, self::whole($database->fetchOne('SELECT COUNT(*) FROM project_members WHERE added_at IS NOT NULL')));
    self::assertSame(0, $this->rows('person_log'), 'nobody did it: the log has no entry');

    // Nobody lost a page they could open.
    $this->cockpit->unit->em->clear();
    $this->browser->loginUser($this->cockpit->people->entity('bo'));
    foreach (['/p/one/tickets', '/p/two/queue', '/projects'] as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
    }
    self::assertCount(2, $crawler->filter('.page-body tbody tr'));

    // From then on a person who is added is in none.
    $this->person('cy', 'Cy');
    $this->project('three');
    self::assertSame(4, $this->rows('project_members'));
  }

  /**
   * The cockpit's migrations, loaded anew.
   *
   * A migration is run once by whatever loaded it: to run one back and
   * then again takes loading them twice.
   */
  private function migrations(): DependencyFactory {
    return DependencyFactory::fromEntityManager(
      new ExistingConfiguration(self::service(DependencyFactory::class)->getConfiguration()),
      new ExistingEntityManager($this->cockpit->unit->em),
    );
  }

  /**
   * The status and the words of a refusal; fails if there was none.
   *
   * @param callable(): mixed $ask
   *   What is asked of a service.
   *
   * @return array{0: int, 1: string}
   *   The status and the one line.
   */
  private static function refusal(callable $ask): array {
    try {
      $ask();
    }
    catch (CockpitError $refusal) {
      return [$refusal->status, $refusal->getMessage()];
    }
    self::fail('it was not refused');
  }

  /**
   * Who the Settings page lists, each as one line without its "ago".
   *
   * @return list<string>
   *   "Name signs in as username [admin] let in by whom", in the page's order.
   */
  private static function members(Crawler $page): array {
    // The spaces between its words made one, and its ", <when>" taken off.
    $line = static fn (string $text): string => (string) preg_replace('/,[^,]*$/', '', (string) preg_replace('/\s+/', ' ', trim($text)));
    return $page->filter('#members .member')->each(static fn (Crawler $member): string => $line($member->children('div')->first()->text()));
  }

  /**
   * The Settings page's form that takes one person out.
   */
  private static function takeOut(Crawler $page, string $username): Form {
    $forms = $page->filter('#members form[action$="/members/remove"]')->reduce(static fn (Crawler $form): bool => $form->filter('input[name=person]')->attr('value') === $username);
    self::assertCount(1, $forms, 'the page has a form to take ' . $username . ' out');
    return $forms->form();
  }

  /**
   * The People log as the Agents page shows it, a line to an entry.
   *
   * @return list<string>
   *   Who did it and what, the newest first.
   */
  private static function log(Crawler $page): array {
    return $page->filter('#activity .timeline__item')->each(static fn (Crawler $item): string => (string) preg_replace('/\s+/', ' ', trim($item->filter('.timeline__actor')->text() . ' ' . $item->filter('.timeline__body')->text())));
  }

  /**
   * Goes to a person's own browser, signing them in the first time only.
   *
   * Each request then reads the database as a request of its own does, and
   * not what the test or the request before it holds.
   */
  private function browse(string $username): void {
    $jar = $this->browser->getCookieJar();
    if ($this->browsing !== '') {
      $this->browsers[$this->browsing] = array_values($jar->all());
    }
    $jar->clear();
    $this->cockpit->unit->em->clear();
    if (isset($this->browsers[$username])) {
      foreach ($this->browsers[$username] as $cookie) {
        $jar->set($cookie);
      }
    }
    else {
      $this->browser->loginUser($this->cockpit->people->entity($username));
    }
    $this->browsing = $username;
  }

}
