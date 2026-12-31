<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Removals;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Tests\Support\Demo;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;

/**
 * Removing a ticket, a spec, a seat or a project: hidden, kept, and logged.
 *
 * Pages are driven through the kernel's browser, which runs no JavaScript:
 * every removal here is also proof that none is needed.
 */
final class RemovingTest extends CockpitTestCase {

  /**
   * What the page that asks is titled by, for a ticket.
   */
  private const ASKS = 'Remove TICKET-5?';

  /**
   * A person in a project removes a ticket of it, and it is on no page.
   */
  public function testMemberRemovesTicketAndItIsNowhere(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $rae = $this->member('rae', 'Rae', 'harbour');
    $runner = $this->cockpit->seats->byName('laptop-runner');
    self::assertNotNull($runner);
    self::assertSame(['TICKET-5', 'TICKET-6'], self::keys($this->cockpit->seats->holding($runner)));
    $this->browser->loginUser($rae);

    // Pages that show it before: the words looked for after are there.
    $where = ['/p/harbour/tickets', '/p/harbour/tickets?view=list', '/p/harbour/queue', '/agents', '/'];
    foreach ($where as $path) {
      $this->browser->request('GET', $path);
      self::assertStringContainsString('TICKET-5', $this->page(), $path . ' shows the ticket before it is removed');
    }

    // A link on its page, then the page that asks, then its form.
    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-5');
    $this->browser->click($crawler->filter('.page-actions a.btn--danger')->link());
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.page-title', self::ASKS);
    self::assertSelectorTextContains('#remove', 'Opening hours block');
    self::assertSelectorTextContains('#remove', 'laptop-runner lets go of it.');
    $this->browser->submitForm('Remove it', ['reason' => 'Filed twice: TICKET-3 has it.']);
    self::assertResponseRedirects('/p/harbour/tickets');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'TICKET-5 is removed.');

    foreach ($where as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful();
      self::assertStringNotContainsString('TICKET-5', $this->page(), $path);
      self::assertStringNotContainsString('Opening hours block', $this->page(), $path);
    }
    $this->browser->request('GET', '/p/harbour/tickets/TICKET-5');
    self::assertResponseStatusCodeSame(404);
    $this->browser->request('GET', '/agents/laptop-runner');
    self::assertStringNotContainsString('TICKET-5', $this->page());

    // In no tool's answer and in no program's.
    $listed = $this->tool($demo['desk'], 'ticket_list', ['project' => 'harbour']);
    self::assertNotContains('TICKET-5', array_column(self::list(self::dig($listed['data'], 'tickets')), 'id'));
    self::assertCount(6, self::list(self::dig($listed['data'], 'tickets')));
    $got = $this->tool($demo['desk'], 'ticket_get', ['project' => 'harbour', 'ticket' => 'TICKET-5']);
    self::assertTrue($got['error']);
    self::assertStringContainsString('no ticket TICKET-5', $got['text']);
    $items = self::body($this->request('GET', '/work-items/v1/items', $demo['token']));
    self::assertNotContains('TICKET-5', array_column(self::list($items['items']), 'id'));
    self::assertSame(404, $this->request('GET', '/work-items/v1/items/TICKET-5', $demo['token'])->status);

    // The seat that held it holds it no longer.
    self::assertSame(['TICKET-6'], self::keys($this->cockpit->seats->holding($runner)));
    $row = $this->cockpit->unit->em->getConnection()->fetchAssociative("SELECT assignee_seat_id, removed_by, removed_at FROM tickets WHERE ticket_key = 'TICKET-5' AND project_id = " . $project);
    self::assertIsArray($row);
    self::assertSame([NULL, 'Rae'], [$row['assignee_seat_id'], $row['removed_by']]);
    self::assertNotNull($row['removed_at']);
  }

  /**
   * Nothing of a removed ticket is deleted, and its id is never used again.
   */
  public function testRemovedTicketIsKeptAndItsIdIsTakenForGood(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $admin = $demo['person'];
    $runner = $this->cockpit->seats->byName('laptop-runner');
    self::assertNotNull($runner);
    // TICKET-6 is in review with a run that completed; it gets a diff and a
    // session that was stopped.
    $this->cockpit->tickets->putDiff($project, 'TICKET-6', "diff --git a/RUNBOOK.md b/RUNBOOK.md\n", 'main', 'abc1234', $runner);
    $opened = $this->cockpit->sessions->open($runner, [
      'ticket' => 'TICKET-6',
      'title' => 'TICKET-6 Document the deploy steps',
    ]);
    $session = self::whole($opened['id']);
    $this->cockpit->sessions->command($session, 'stop', [], $admin);
    $tables = ['ticket_log', 'ticket_diffs', 'runs', 'events', 'agent_sessions', 'tickets'];
    $before = array_map(fn (string $table): int => $this->rows($table), array_combine($tables, $tables));

    $this->cockpit->tickets->remove($project, 'TICKET-6', $admin, 'Wrong project.');

    $after = array_map(fn (string $table): int => $this->rows($table), array_combine($tables, $tables));
    $expected = $before;
    $expected['ticket_log']++;
    self::assertSame($expected, $after, 'nothing is deleted; its own log gains the line that it was removed');
    $last = $this->cockpit->unit->em->getConnection()->fetchAssociative("SELECT l.kind, l.actor, l.body FROM ticket_log l JOIN tickets t ON t.id = l.ticket_id WHERE t.ticket_key = 'TICKET-6' ORDER BY l.id DESC LIMIT 1");
    self::assertSame(['kind' => 'removed', 'actor' => 'Chad', 'body' => 'Wrong project.'], $last);

    // Its run and its session still open on their own pages.
    $this->browser->loginUser($admin);
    $this->browser->request('GET', '/p/harbour/runs/run-91c4f7e2b800');
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('TICKET-6', $this->page());
    $this->browser->request('GET', '/sessions/' . $session);
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('Document the deploy steps', $this->page());

    // A run event that arrives for it later is kept and moves nothing. The
    // kernel let go of what it held at the end of each request: the seat
    // and the person are read again.
    [$admin] = $this->again('chad');
    $runner = $this->cockpit->seats->byName('laptop-runner');
    self::assertNotNull($runner);
    $this->cockpit->runs->ingest($project, $runner, [self::event(1, 'run.started', ['preset' => 'docs'], 'run-6e5d4c3b2a10', 'TICKET-6')]);
    self::assertSame($after['events'] + 1, $this->rows('events'));
    self::assertNull($this->cockpit->tickets->find($project, 'TICKET-6'));
    self::assertSame('review', $this->cockpit->unit->em->getConnection()->fetchOne("SELECT status FROM tickets WHERE ticket_key = 'TICKET-6'"));

    // No ticket filed afterwards gets its id: the next number only rises.
    $this->cockpit->tickets->remove($project, 'TICKET-7', $admin);
    $filed = $this->cockpit->tickets->create($project, 'Filed after', 'chore', '', $admin);
    self::assertSame('TICKET-8', $filed['id']);

    // An import of a folder that holds its number does not bring it back.
    $this->cockpit->projects->create('demo');
    $demoId = $this->cockpit->projects->id('demo');
    self::assertSame(0, $this->import('demo'));
    [$admin] = $this->again('chad');
    $this->cockpit->tickets->remove($demoId, 'TICKET-3', $admin);
    $tickets = $this->rows('tickets', $demoId);
    self::assertSame(0, $this->import('demo'));
    self::assertSame($tickets, $this->rows('tickets', $demoId));
    self::assertNull($this->cockpit->tickets->find($demoId, 'TICKET-3'));
  }

  /**
   * A ticket at work or waited on is not removed, and the person is told why.
   */
  public function testTicketIsNotRemovedWhileWaitedOnOrAtWork(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $admin = $demo['person'];
    $runner = $this->cockpit->seats->byName('laptop-runner');
    self::assertNotNull($runner);
    $this->cockpit->tickets->update($project, 'TICKET-3', ['waits_on' => ['TICKET-4']], $admin);
    $this->cockpit->tickets->update($project, 'TICKET-7', ['waits_on' => ['TICKET-4']], $admin);
    $opened = $this->cockpit->sessions->open($runner, ['ticket' => 'TICKET-5', 'title' => 'TICKET-5 Opening hours']);
    $this->browser->loginUser($admin);

    $refused = [
      'TICKET-4' => 'TICKET-3, TICKET-7 wait on TICKET-4: take TICKET-4 off what each waits on first.',
      'TICKET-1' => 'TICKET-1 is in progress: move it on, or back to the queue, first.',
      'TICKET-5' => sprintf('An agent\'s session is open on TICKET-5 (session %d): stop that session first.', self::whole($opened['id'])),
    ];
    foreach ($refused as $key => $why) {
      $before = $this->everything();
      $this->browser->request('GET', '/p/harbour/tickets/' . $key . '/remove');
      $this->browser->submitForm('Remove it', ['reason' => 'Not wanted.']);
      self::assertResponseRedirects('/p/harbour/tickets/' . $key);
      $this->browser->followRedirect();
      self::assertResponseIsSuccessful();
      self::assertSame($why, trim($this->browser->getCrawler()->filter('.flash--error')->text()), $key);
      self::assertSame($before, $this->everything(), $key . ' is not changed');
    }

    // Once the tickets that wait on it are removed, it can be.
    [$admin] = $this->again('chad');
    $this->cockpit->tickets->remove($project, 'TICKET-3', $admin);
    self::assertSame('TICKET-7 waits on TICKET-4: take TICKET-4 off what it waits on first.', self::refusal(fn () => $this->cockpit->tickets->remove($project, 'TICKET-4', $admin))[1]);
    $this->cockpit->tickets->remove($project, 'TICKET-7', $admin);
    $this->cockpit->tickets->remove($project, 'TICKET-4', $admin);
    self::assertNull($this->cockpit->tickets->find($project, 'TICKET-4'));
  }

  /**
   * A person in a project removes a spec; it is gone and its name is free.
   */
  public function testMemberRemovesSpecAndItsNameIsFree(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $rae = $this->member('rae', 'Rae', 'harbour');
    $specs = $this->cockpit->specs;
    $specs->save($project, '', 'Gallery carousel', 'A carousel of festival photographs.', $rae, 'First draft');
    $specs->save($project, 'gallery-carousel', 'Gallery carousel', 'A carousel of festival photographs, six at a time.', $rae);
    $this->cockpit->tickets->create($project, 'Build the carousel', 'feature', '', $rae);
    $this->cockpit->tickets->linkSpec($project, 'TICKET-8', $specs->entity($project, 'gallery-carousel'), $rae);
    $this->browser->loginUser($rae);

    // While a ticket builds it, the page refuses and changes nothing.
    $before = $this->everything();
    $crawler = $this->browser->request('GET', '/p/harbour/specs/gallery-carousel');
    $this->browser->click($crawler->filter('.page-actions a.btn--danger')->link());
    self::assertSelectorTextContains('#remove', 'Its 2 revisions, and who wrote each, are kept.');
    $this->browser->submitForm('Remove it', ['reason' => 'Made by mistake.']);
    self::assertResponseRedirects('/p/harbour/specs/gallery-carousel');
    $this->browser->followRedirect();
    self::assertSame('TICKET-8 builds the spec gallery-carousel: retire the spec instead, or change what it builds first.', trim($this->browser->getCrawler()->filter('.flash--error')->text()));
    self::assertSame($before, $this->everything());

    // A removed ticket builds nothing.
    [$rae] = $this->again('rae');
    $this->cockpit->tickets->remove($project, 'TICKET-8', $rae);
    $rows = [$this->rows('specs'), $this->rows('spec_revisions')];
    $this->browser->request('GET', '/p/harbour/specs/gallery-carousel/remove');
    $this->browser->submitForm('Remove it', ['reason' => 'Made by mistake.']);
    self::assertResponseRedirects('/p/harbour/specs');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'The spec gallery-carousel is removed.');
    self::assertSame($rows, [$this->rows('specs'), $this->rows('spec_revisions')], 'no row of it is deleted');

    $this->browser->request('GET', '/p/harbour/specs/gallery-carousel');
    self::assertResponseStatusCodeSame(404);
    $lists = [
      '/p/harbour/specs',
      '/p/harbour/specs?retired=1',
      '/p/harbour/knowledge?q=carousel',
      '/p/harbour/knowledge?q=carousel&kind=spec',
    ];
    foreach ($lists as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful();
      self::assertStringNotContainsString('gallery-carousel', $this->page(), $path);
      self::assertStringNotContainsString('Gallery carousel', $this->page(), $path);
    }
    $listed = $this->tool($demo['desk'], 'spec_list', ['project' => 'harbour', 'retired' => TRUE]);
    self::assertSame(['news-listing'], array_column(self::list(self::dig($listed['data'], 'specs')), 'spec'));
    self::assertTrue($this->tool($demo['desk'], 'spec_get', ['project' => 'harbour', 'spec' => 'gallery-carousel'])['error']);
    $found = $this->tool($demo['desk'], 'knowledge_search', ['query' => 'carousel']);
    self::assertSame([], self::dig($found['data'], 'found'));

    // A spec written afterwards under its short name is a new one.
    $again = $specs->save($project, '', 'Gallery carousel', 'Three at a time.', $rae);
    self::assertSame(['gallery-carousel', 1], [$again['spec'], $again['revision']]);
    self::assertSame(3, self::whole(self::number($this->cockpit->unit->em->getConnection()->fetchOne("SELECT COUNT(*) FROM spec_revisions r JOIN specs s ON s.id = r.spec_id WHERE s.slug = 'gallery-carousel'"))));
    self::assertSame($rows[0] + 1, $this->rows('specs'));
  }

  /**
   * An admin removes a seat: it is ended, lets go, and frees its name.
   */
  public function testAdminRemovesSeat(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $admin = $demo['person'];
    $runner = $this->cockpit->seats->byName('laptop-runner');
    self::assertNotNull($runner);
    $token = $this->cockpit->seats->rotate('laptop-runner');
    $opened = $this->cockpit->sessions->open($runner, ['ticket' => 'TICKET-5', 'title' => 'TICKET-5 Opening hours']);
    $this->browser->loginUser($admin);

    // An open session refuses it, and the page says so.
    $this->browser->request('GET', '/agents/laptop-runner/remove');
    $before = $this->everything();
    $this->browser->submitForm('Remove it', ['reason' => 'Replaced.']);
    self::assertResponseRedirects('/agents/laptop-runner');
    $this->browser->followRedirect();
    self::assertSame(sprintf('The seat laptop-runner hosts session %d, which is open: stop it on its page first.', self::whole($opened['id'])), trim($this->browser->getCrawler()->filter('.flash--error')->text()));
    self::assertSame($before, $this->everything());
    // So does a ticket it holds that is in progress.
    $this->browser->request('GET', '/agents/site-agent/remove');
    $before = $this->everything();
    $this->browser->submitForm('Remove it');
    $this->browser->followRedirect();
    self::assertSame('The seat site-agent holds TICKET-1, TICKET-2 in progress: move them on, or back to the queue, first.', trim($this->browser->getCrawler()->filter('.flash--error')->text()));
    self::assertSame($before, $this->everything());

    [$admin] = $this->again('chad');
    $this->cockpit->sessions->command(self::whole($opened['id']), 'stop', [], $admin);
    $sessions = $this->rows('agent_sessions');
    $crawler = $this->browser->request('GET', '/agents/laptop-runner');
    $this->browser->click($crawler->filter('.page-actions a.btn--danger')->link());
    self::assertSelectorTextContains('#remove', 'It lets go of TICKET-5, TICKET-6');
    $this->browser->submitForm('Remove it', ['reason' => 'Replaced by a new laptop.']);
    self::assertResponseRedirects('/agents');
    $crawler = $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'The seat laptop-runner is removed');
    self::assertNotContains('laptop-runner', $crawler->filter('#agents tbody tr td:first-child a')->each(static fn ($seat): string => $seat->text()));

    self::assertNull($this->cockpit->seats->authenticate($token));
    self::assertSame(401, $this->request('GET', '/work-items/v1/items', $token)->status);
    $this->browser->request('GET', '/agents/laptop-runner');
    self::assertResponseStatusCodeSame(404);
    $seats = $this->tool($demo['desk'], 'seat_list');
    self::assertNotContains('laptop-runner', array_column(self::list(self::dig($seats['data'], 'seats')), 'name'));
    foreach (['TICKET-5', 'TICKET-6'] as $key) {
      $ticket = $this->cockpit->tickets->entity($project, $key);
      self::assertNull($ticket->assignee, $key . ' is held by no one');
      $history = $this->cockpit->tickets->history($project, $key);
      self::assertSame(['Chad', 'released', 'the seat laptop-runner was removed'], self::pick(end($history), 'actor', 'kind', 'text'));
    }
    self::assertSame($sessions, $this->rows('agent_sessions'), 'its sessions are kept');
    self::assertSame(1, self::whole(self::number($this->cockpit->unit->em->getConnection()->fetchOne("SELECT COUNT(*) FROM seats WHERE name = 'laptop-runner' AND revoked_by = 'Chad'"))));

    // Its name is free.
    [$admin] = $this->again('chad');
    $made = $this->cockpit->seats->create('laptop-runner', Seat::AGENT, $project, 'runner');
    self::assertSame('laptop-runner', $this->cockpit->seats->authenticate($made['token'])?->name);
  }

  /**
   * An admin removes a project: nothing of it is anywhere, and it is kept.
   */
  public function testAdminRemovesProjectAndNothingOfItIsAnywhere(): void {
    $demo = Demo::fill($this->cockpit);
    $admin = $demo['person'];
    $second = Demo::second($this->cockpit, $admin);
    $id = $second['project'];
    $this->browser->loginUser($admin);

    // Work under way refuses it, and the project's seat still works.
    $crawler = $this->browser->request('GET', '/p/quayside/settings');
    $this->browser->click($crawler->filter('#remove a.btn--danger')->link());
    self::assertSelectorTextContains('#remove', 'kiosk-agent');
    $before = $this->everything();
    $this->browser->submitForm('Remove it', ['reason' => 'The kiosk closed.']);
    self::assertResponseRedirects('/p/quayside/settings#remove');
    $this->browser->followRedirect();
    self::assertSame(sprintf('Quayside Kiosk has work under way: MOOR-1 is in progress, and session %d is open. Move its tickets on or back to the queue, and stop its sessions, first.', $second['session']), trim($this->browser->getCrawler()->filter('.flash--error')->text()));
    self::assertSame($before, $this->everything());
    self::assertSame(200, $this->request('GET', '/work-items/v1/items', $second['token'])->status);

    [$admin] = $this->again('chad');
    $this->cockpit->tickets->move($id, 'MOOR-1', 'ready', $admin, 'The kiosk closed.');
    self::assertStringContainsString('session', self::refusal(fn () => $this->cockpit->projects->remove('quayside', $admin))[1]);
    $this->cockpit->sessions->command($second['session'], 'stop', [], $admin);

    $tables = $this->projectTables();
    $rows = array_map(fn (string $table): int => $this->rows($table, $id), array_combine($tables, $tables));
    $this->browser->request('GET', '/projects/quayside/remove');
    $this->browser->submitForm('Remove it', ['reason' => 'The kiosk closed.']);
    self::assertResponseRedirects('/projects');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'The project quayside is removed');
    $after = array_map(fn (string $table): int => $this->rows($table, $id), array_combine($tables, $tables));
    $expected = $rows;
    $expected['removals']++;
    self::assertSame($expected, $after, 'no row of it is deleted');
    self::assertGreaterThan(0, $after['tickets'] + $after['events'] + $after['agent_sessions']);

    // Its pages, its sessions' and its seats' pages are not there.
    $gone = [
      '/p/quayside',
      '/p/quayside/skills',
      '/p/quayside/settings',
      '/p/quayside/tickets',
      '/p/quayside/tickets/MOOR-1',
      '/p/quayside/specs/mooring-pass-layout',
      '/p/quayside/runs/' . $second['run'],
      '/sessions/' . $second['session'],
      '/agents/kiosk-agent',
      '/p/quayside/knowledge/' . $second['entry'],
    ];
    foreach ($gone as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseStatusCodeSame(404, $path);
    }
    self::assertSame(401, $this->request('GET', '/work-items/v1/items', $second['token'])->status);
    self::assertNull($this->cockpit->seats->authenticate($second['token']));

    // Nothing of it is on any other page an admin opens, but the Removed
    // log, whose line names it.
    $seen = '';
    $pages = [
      '/',
      '/projects',
      '/questions',
      '/questions/record',
      '/questions/record?retired=1',
      '/agents',
      '/agents/desk',
      '/agents',
      '/agents?log=runs',
      '/agents?log=people',
      '/p/harbour/knowledge?q=passes',
      '/p/harbour/tickets?q=passes',
      '/extensions',
    ];
    foreach ($pages as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful();
      $seen .= strtolower($this->page());
    }
    foreach (Demo::SECOND_WORDS as $word) {
      self::assertStringNotContainsString($word, $seen, sprintf('"%s" of the removed project is on a page', $word));
    }
    // Nor in any tool's answer, from a manager's seat bound to no project.
    $said = '';
    $tools = [
      'cockpit_overview' => [],
      'cockpit_check' => [],
      'question_list' => ['status' => 'all'],
      'session_list' => ['open' => FALSE],
      'request_list' => [],
      'record_list' => ['retired' => TRUE],
      'seat_list' => [],
      'knowledge_search' => ['query' => 'passes'],
    ];
    foreach ($tools as $tool => $arguments) {
      $answer = $this->tool($demo['desk'], $tool, $arguments);
      self::assertFalse($answer['error'], $tool . ': ' . $answer['text']);
      $said .= strtolower($answer['text']);
    }
    $refused = [
      'session_get' => ['session' => $second['session']],
      'knowledge_get' => ['id' => $second['entry']],
      'ticket_list' => ['project' => 'quayside'],
    ];
    foreach ($refused as $tool => $arguments) {
      self::assertTrue($this->tool($demo['desk'], $tool, $arguments)['error'], $tool);
    }
    foreach (Demo::SECOND_WORDS as $word) {
      self::assertStringNotContainsString($word, $said, sprintf('"%s" of the removed project is in a tool\'s answer', $word));
    }

    // A project added afterwards under its slug starts again at 1.
    [$admin] = $this->again('chad');
    $this->cockpit->projects->create('quayside', 'Quayside Again');
    $again = $this->cockpit->projects->id('quayside');
    self::assertNotSame($id, $again);
    self::assertSame(0, array_sum($this->cockpit->projects->counts($this->cockpit->projects->entity($again))));
    $filed = $this->cockpit->tickets->create($again, 'First of the new one', 'chore', '', $admin);
    self::assertSame(1, $filed['number']);
  }

  /**
   * Removing takes two requests, and only the asking page's own form.
   */
  public function testRemovingTakesTwoRequestsAndItsOwnForm(): void {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);
    $moveToken = (string) $this->browser->request('GET', '/p/harbour/tickets/TICKET-3')->filter('form[action$="/move"] input[name=_token]')->attr('value');
    self::assertNotSame('', $moveToken);
    $things = [
      '/p/harbour/tickets/TICKET-3' => '/p/harbour/tickets/TICKET-3/remove',
      '/p/harbour/specs/news-listing' => '/p/harbour/specs/news-listing/remove',
      '/pages/1' => '/pages/1/remove',
      '/pages/2' => '/pages/2/remove',
      '/pages/3' => '/pages/3/remove',
      '/todo' => '/todo/1/remove',
      '/agents/desk' => '/agents/desk/remove',
      '/p/harbour/settings' => '/projects/harbour/remove',
    ];
    foreach ($things as $page => $remove) {
      $crawler = $this->browser->request('GET', $page);
      self::assertCount(1, $crawler->filter(sprintf('a[href="%s"]', $remove)), $page . ' links to the page that asks');
      self::assertCount(0, $crawler->filter(sprintf('form[action="%s"]', $remove)), $page . ' holds no form that removes');
      $crawler = $this->browser->request('GET', $remove);
      self::assertResponseIsSuccessful();
      self::assertCount(1, $crawler->filter('form#remove:not([action]) button[type=submit]'), $remove . ' asks with a form of its own');
      foreach (['none' => NULL, 'forged' => bin2hex(random_bytes(8)), 'the move form\'s' => $moveToken] as $what => $token) {
        $before = $this->everything();
        $fields = $token === NULL ? ['reason' => 'x'] : ['reason' => 'x', '_token' => $token];
        $this->browser->request('POST', $remove, $fields);
        self::assertResponseStatusCodeSame(403, sprintf('%s with %s token', $remove, $what));
        self::assertSame($before, $this->everything(), sprintf('%s with %s token removes nothing', $remove, $what));
      }
    }

    // The seat's page no longer ends a seat in one request.
    self::assertNull(self::service(RouterInterface::class)->getRouteCollection()->get('cockpit_agent_revoke'));
    $before = $this->everything();
    $this->browser->request('POST', '/agents/desk/revoke', ['_token' => $moveToken]);
    self::assertResponseStatusCodeSame(404);
    self::assertSame($before, $this->everything());
    self::assertNotNull($this->cockpit->seats->byName('desk'));
  }

  /**
   * Removing is a person's: in the project, an admin for a seat or a project.
   */
  public function testRemovingIsPersonsAndSeatIsRefused(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $second = Demo::second($this->cockpit, $demo['person']);
    $kit = $this->member('kit', 'Kit', 'quayside');
    $rae = $this->member('rae', 'Rae', 'harbour');

    // Someone not in the project is answered as by its other pages.
    $this->browser->loginUser($kit);
    foreach (['/p/harbour/tickets/TICKET-3/remove', '/p/harbour/specs/news-listing/remove'] as $path) {
      foreach (['GET', 'POST'] as $method) {
        $before = $this->everything();
        $this->browser->request($method, $path, ['reason' => 'x']);
        self::assertResponseStatusCodeSame(404, $method . ' ' . $path);
        self::assertSame($before, $this->everything());
      }
    }
    // Someone in it who is no admin is forbidden a seat and a project.
    $this->browser->loginUser($rae);
    $admins = [
      '/agents/site-agent/remove',
      '/projects/harbour/remove',
      '/projects/quayside/remove',
      '/projects/nowhere/remove',
    ];
    foreach ($admins as $path) {
      foreach (['GET', 'POST'] as $method) {
        $before = $this->everything();
        $this->browser->request($method, $path, ['reason' => 'x']);
        self::assertResponseStatusCodeSame(403, $method . ' ' . $path);
        self::assertSame($before, $this->everything());
      }
    }
    self::assertSame([403, 'only an admin removes a seat.'], self::refusal(fn () => $this->cockpit->seats->revoke('site-agent', $rae)));
    self::assertSame([403, 'only an admin removes a project.'], self::refusal(fn () => $this->cockpit->projects->remove('harbour', $rae)));
    self::assertSame([404, 'no such project.'], self::refusal(fn () => $this->cockpit->tickets->remove($second['project'], 'MOOR-2', $rae)));

    // No seat removes anything, a manager's or an agent's, whatever tool
    // reaches the rule.
    foreach (['desk' => $demo['desk'], 'site-agent' => $demo['agent']] as $name => $seat) {
      $asks = [
        'a ticket' => fn () => $this->cockpit->tickets->remove($project, 'TICKET-3', $seat),
        'a spec' => fn () => $this->cockpit->specs->remove($project, 'news-listing', $seat),
        'a note' => fn () => $this->cockpit->pages->remove(1, $seat),
        'a piece of research' => fn () => $this->cockpit->pages->remove(2, $seat),
        'a report' => fn () => $this->cockpit->pages->remove(3, $seat),
        'a to-do' => fn () => $this->cockpit->todos->remove(1, $seat),
        'a seat' => fn () => $this->cockpit->seats->revoke('laptop-runner', $seat),
        'a project' => fn () => $this->cockpit->projects->remove('harbour', $seat),
      ];
      foreach ($asks as $what => $ask) {
        $before = $this->everything();
        self::assertSame([403, Removals::A_PERSONS], self::refusal($ask), $name . ' removing ' . $what);
        self::assertSame($before, $this->everything());
      }
    }
  }

  /**
   * Each removal is a line in the Removed log, read as the other logs are.
   */
  public function testEachRemovalIsLineInRemovedLog(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $admin = $demo['person'];
    $second = Demo::second($this->cockpit, $admin);
    $rae = $this->member('rae', 'Rae', 'harbour');
    $this->manager('spare-desk');
    $this->cockpit->specs->save($project, '', 'Gallery carousel', 'Six at a time.', $rae);

    // A refused removal adds no line.
    self::assertSame(409, self::refusal(fn () => $this->cockpit->tickets->remove($project, 'TICKET-1', $rae))[0]);
    self::assertSame(0, $this->rows('removals'));

    $this->cockpit->tickets->remove($project, 'TICKET-3', $rae, 'Filed twice.');
    $this->cockpit->specs->remove($project, 'gallery-carousel', $rae, 'Not this year.');
    $this->cockpit->seats->revoke('laptop-runner', $admin, 'Replaced.');
    $this->cockpit->seats->revoke('spare-desk', $admin, 'Never used.');
    $this->cockpit->tickets->move($second['project'], 'MOOR-1', 'ready', $admin);
    $this->cockpit->sessions->command($second['session'], 'stop', [], $admin);
    $this->cockpit->projects->remove('quayside', $admin, 'The kiosk closed.');
    self::assertSame(5, $this->rows('removals'));

    $this->browser->loginUser($admin);
    $crawler = $this->browser->request('GET', '/agents?log=removed');
    self::assertResponseIsSuccessful();
    self::assertSame([
      'Chad (person) removed the project quayside Quayside Kiosk · ended kiosk-agent “The kiosk closed.”',
      'Chad (person) removed the seat spare-desk · of no project “Never used.”',
      'Chad (person) removed the seat laptop-runner · in harbour · let go of TICKET-5, TICKET-6 “Replaced.”',
      'Rae (person) removed the spec gallery-carousel Gallery carousel · in harbour · with 1 revision “Not this year.”',
      'Rae (person) removed the ticket TICKET-3 Programme: filter by day · in harbour “Filed twice.”',
    ], self::lines($crawler->filter('#removed .timeline__item')->each(static fn ($item): string => $item->filter('.timeline__actor')->text() . ' ' . $item->filter('.timeline__body')->text())));
    $crawler = $this->browser->request('GET', '/agents?log=removed&project=harbour');
    self::assertCount(3, $crawler->filter('#removed .timeline__item'));

    // Someone in one project reads the lines of its tickets, specs and
    // seats; no project's own removal, and no seat of no project.
    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/agents?log=removed');
    self::assertCount(3, $crawler->filter('#removed .timeline__item'));
    $page = strtolower($this->page());
    foreach (['quayside', 'kiosk', 'spare-desk'] as $word) {
      self::assertStringNotContainsString($word, $page);
    }
    self::assertSame([], $this->cockpit->removals->latest($this->person('ann', 'Ann'), []));
  }

  /**
   * What is said of a removal names the Agents page, where the log is.
   *
   * Activity has no page: no message and no page says it has.
   */
  public function testRemovalSaysWhereTheRemovedLogIs(): void {
    $demo = Demo::fill($this->cockpit);
    $project = $demo['project'];
    $todo = self::whole($this->cockpit->todos->add($project, 'Written twice', '', '', [], $demo['agent'])['id']);
    $page = self::whole($this->cockpit->pages->write($project, 'note', 'News this month', '', '', 'The news.', $demo['agent'])['id']);
    $this->cockpit->specs->save($project, '', 'Gallery carousel', 'A carousel of festival photographs.', $demo['agent']);
    $this->browser->loginUser($demo['person']);

    // The page that asks says where the reason goes, and what it leaves.
    $crawler = $this->browser->request('GET', '/agents/laptop-runner/remove');
    self::assertStringContainsString('It goes on the Removed log on the Agents page, with your name.', $crawler->filter('form#remove')->text());
    self::assertStringContainsString('It leaves the list of agents and every tool\'s list of seats.', $crawler->filter('main')->text());
    $crawler = $this->browser->request('GET', '/p/harbour/tickets/TICKET-3/remove');
    self::assertStringContainsString('It leaves the board, the list, the queue, the activity on the Agents page and the Dashboard', $crawler->filter('main')->text());

    $removes = [
      '/p/harbour/tickets/TICKET-3/remove' => 'TICKET-3 is removed. The Removed log on the Agents page says so.',
      '/p/harbour/specs/gallery-carousel/remove' => 'The spec gallery-carousel is removed. The Removed log on the Agents page says so.',
      '/todo/' . $todo . '/remove' => 'The to-do “Written twice” is removed. The Removed log on the Agents page says so.',
      '/pages/' . $page . '/remove' => 'The page “News this month” is removed. The Removed log on the Agents page says so.',
    ];
    foreach ($removes as $path => $said) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertStringContainsString('It goes on the Removed log on the Agents page, with your name.', $crawler->filter('form#remove')->text(), $path);
      $this->browser->submit($crawler->filter('form#remove button[type=submit]')->form(['reason' => 'Not wanted.']));
      self::assertTrue($this->browser->getResponse()->isRedirection(), $path);
      $crawler = $this->browser->followRedirect();
      self::assertSame([$said], $crawler->filter('.flash')->each(static fn (Crawler $flash): string => trim($flash->text())), $path);
    }
    // And the log is where they say: four lines, on the Agents page.
    self::assertCount(4, $this->browser->request('GET', '/agents?log=removed')->filter('#activity #removed .timeline__item'));

    // No template and no controller sends a person to a page of Activity.
    $root = dirname(__DIR__);
    $read = 0;
    foreach (['src', 'templates'] as $under) {
      foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $under, \FilesystemIterator::SKIP_DOTS)) as $file) {
        self::assertInstanceOf(\SplFileInfo::class, $file);
        $text = (string) file_get_contents($file->getPathname());
        $read++;
        foreach (['the Activity page', 'under Activity', 'Activity page\'s'] as $words) {
          // The controller of the old address says what it had, and only it.
          if (str_ends_with($file->getPathname(), 'ActivityController.php')) {
            continue;
          }
          self::assertStringNotContainsString($words, $text, $file->getPathname() . ' says "' . $words . '"');
        }
        if (!str_ends_with($file->getPathname(), 'ActivityController.php')) {
          self::assertStringNotContainsString('cockpit_activity', $text, $file->getPathname() . ' links to the address Activity had');
        }
      }
    }
    self::assertGreaterThan(100, $read);
  }

  /**
   * People read again by the names they sign in with, after a request.
   *
   * The kernel lets go of the entities it held when a request ends, so one
   * a test holds from before is unknown to the next write.
   *
   * @return list<\Droost\Cockpit\Entity\User>
   *   Each person, in the order named.
   */
  private function again(string ...$usernames): array {
    return array_values(array_map(fn (string $username): User => $this->cockpit->people->entity($username), $usernames));
  }

  /**
   * Imports the tickets of the fixture folder into a project.
   *
   * @return int
   *   The command's exit code.
   */
  private function import(string $slug): int {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $application = new Application($kernel);
    $application->setAutoExit(FALSE);
    $tester = new ApplicationTester($application);
    return $tester->run(['command' => 'cockpit:ticket:import', 'slug' => $slug, 'dir' => __DIR__ . '/fixtures/tickets'], ['capture_stderr_separately' => TRUE]);
  }

  /**
   * The tables whose rows each belong to a project.
   *
   * @return list<string>
   *   Their names.
   */
  private function projectTables(): array {
    $tables = $this->cockpit->unit->em->getConnection()->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'project_id' ORDER BY TABLE_NAME");
    $names = array_map(self::words(...), $tables);
    self::assertContains('removals', $names);
    self::assertGreaterThan(10, count($names));
    return $names;
  }

  /**
   * Calls a tool as a seat, and answers what it said.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who calls.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array{error: bool, text: string, data: array<array-key, mixed>}
   *   Whether it was refused, its text, and the text decoded.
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
   * What a rule answered: its status and its words.
   *
   * @return array{0: int, 1: string}
   *   The status and the message; [0, ''] when it was not refused.
   */
  private static function refusal(callable $ask): array {
    try {
      $ask();
    }
    catch (CockpitError $refused) {
      return [$refused->status, $refused->getMessage()];
    }
    return [0, ''];
  }

  /**
   * The page the browser is on, as text with its entities read.
   */
  private function page(): string {
    return html_entity_decode((string) $this->browser->getResponse()->getContent());
  }

  /**
   * The ids of some tickets.
   *
   * @param list<\Droost\Cockpit\Entity\Ticket> $tickets
   *   The tickets.
   *
   * @return list<string>
   *   Their ids.
   */
  private static function keys(array $tickets): array {
    return array_map(static fn ($ticket): string => $ticket->key, $tickets);
  }

  /**
   * A value asserted to be a list of records.
   *
   * @return list<array<array-key, mixed>>
   *   The records.
   */
  private static function list(mixed $value): array {
    self::assertIsArray($value);
    $records = [];
    foreach ($value as $one) {
      self::assertIsArray($one);
      $records[] = $one;
    }
    return $records;
  }

  /**
   * A count read from the database, as a whole number.
   */
  private static function number(mixed $value): int {
    self::assertIsNumeric($value);
    return (int) $value;
  }

  /**
   * Lines of text with their runs of white space made one space.
   *
   * @param list<string> $lines
   *   The lines.
   *
   * @return list<string>
   *   The same, tidied.
   */
  private static function lines(array $lines): array {
    return array_map(static fn (string $line): string => trim((string) preg_replace('/\s+/', ' ', $line)), $lines);
  }

}
