<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Tests\Support\Demo;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;

/**
 * What a person reaches of a project they are not in: nothing.
 *
 * Every route a person can ask for is asked, with its parameters filled in
 * for a second project, by a person who is in the first only. A route this
 * test has nothing to ask of fails it by name, so a page added later cannot
 * go unlooked at.
 */
final class ReachTest extends CockpitTestCase {

  /**
   * Where the routes begin that a program calls, or that sign a person in.
   */
  private const NOT_A_PERSONS = [
    '/work-items/v1',
    '/mcp',
    '/health',
    '/oauth/token',
    '/.well-known/',
    '/login',
    '/logout',
    '/_',
  ];

  /**
   * The demo, a second project, and a person in each who is no admin.
   *
   * Rae is in the first project (harbour) and Kit in the second (quayside).
   *
   * @return array{demo: array{project: int, person: \Droost\Cockpit\Entity\User, desk: \Droost\Cockpit\Entity\Seat, agent: \Droost\Cockpit\Entity\Seat, token: string}, second: array{project: int, slug: string, seat: \Droost\Cockpit\Entity\Seat, token: string, ticket: string, run: string, spec: string, entry: int, note: int, research: int, page: int, todo: int, document: string, question: int, session: int, request: int, answered: int, answer: int}, rae: \Droost\Cockpit\Entity\User, kit: \Droost\Cockpit\Entity\User}
   *   The demo, the second project's things, and the two people.
   */
  private function scene(): array {
    $demo = Demo::fill($this->cockpit);
    $second = Demo::second($this->cockpit, $demo['person']);
    return [
      'demo' => $demo,
      'second' => $second,
      'rae' => $this->member('rae', 'Rae', 'harbour'),
      'kit' => $this->member('kit', 'Kit', 'quayside'),
    ];
  }

  /**
   * What is asked of each route, for the second project.
   *
   * @param array{project: int, slug: string, seat: \Droost\Cockpit\Entity\Seat, token: string, ticket: string, run: string, spec: string, entry: int, note: int, research: int, page: int, todo: int, document: string, question: int, session: int, request: int, answered: int, answer: int} $second
   *   The second project's things.
   *
   * @return list<array{route: string, method: string, parameters: array<array-key, mixed>, fields: array<array-key, mixed>, expect: int, admin: int}>
   *   Each request: its route, method, parameters (those the route does
   *   not take go in the query), posted fields, what a person who is not
   *   in the second project is answered, and what an admin is.
   */
  private static function asks(array $second): array {
    $in = ['project' => $second['slug']];
    $ticket = $in + ['key' => $second['ticket']];
    $spec = $in + ['spec' => $second['spec']];
    $asks = [];
    $ask = static function (string $route, string $method, array $parameters = [], array $fields = [], int $expect = 404, ?int $admin = NULL) use (&$asks): void {
      // An admin opens a page, and a form sent with no token is refused
      // them as expired: either way the route found its thing.
      $asks[] = [
        'route' => $route,
        'method' => $method,
        'parameters' => $parameters,
        'fields' => $fields,
        'expect' => $expect,
        'admin' => $admin ?? ($method === 'GET' ? 200 : 403),
      ];
    };

    // The second project's own pages and forms, under its slug.
    // The project's own address leads an admin on to its Skills page.
    $ask('cockpit_project', 'GET', $in, [], 404, 301);
    $ask('cockpit_skills', 'GET', $in);
    $ask('cockpit_skills_edit', 'POST', $in, ['path' => 'AGENTS.md', 'body' => 'Slipped in.', 'seen' => '0']);
    $ask('cockpit_skills_withdraw', 'POST', $in, ['path' => 'AGENTS.md']);
    // No edit waits in the second project, so an admin is told so.
    $ask('cockpit_skills_edited', 'GET', $in + ['path' => 'AGENTS.md'], [], 404, 404);
    $ask('cockpit_settings_about', 'POST', $in, ['name' => 'Renamed', 'repo' => '', 'description' => '']);
    $ask('cockpit_settings_first_prompt', 'POST', $in, ['first_prompt' => 'Do {ticket} now.']);
    $ask('cockpit_settings_jira', 'POST', $in, ['account' => 'main', 'jira_project' => 'SLIPPED']);
    $ask('cockpit_settings_member_add', 'POST', $in, ['person' => 'rae']);
    $ask('cockpit_settings_member_remove', 'POST', $in, ['person' => 'kit']);
    $ask('cockpit_tickets', 'GET', $in);
    $ask('cockpit_tickets', 'GET', $in + ['view' => 'list']);
    // No project here reads Jira, so an admin is told there is no such page.
    $ask('cockpit_tickets_jira_read', 'POST', $in, [], 404, 404);
    $ask('cockpit_ticket_new', 'GET', $in);
    $ask('cockpit_ticket_new', 'POST', $in, ['title' => 'Slipped in', 'type' => 'bug', 'body' => '', 'priority' => '0']);
    $ask('cockpit_ticket', 'GET', $ticket);
    $ask('cockpit_ticket', 'GET', $ticket + ['tab' => 'diff']);
    $ask('cockpit_ticket', 'GET', $ticket + ['tab' => 'history']);
    $ask('cockpit_ticket_edit', 'GET', $ticket);
    $edited = ['title' => 'Retitled', 'type' => 'bug', 'body' => '', 'priority' => '1'];
    $ask('cockpit_ticket_edit', 'POST', $ticket, $edited);
    $ask('cockpit_ticket_move', 'POST', $ticket, ['to' => 'review']);
    $ask('cockpit_ticket_assign', 'POST', $ticket, ['seat' => '']);
    $ask('cockpit_ticket_comment', 'POST', $ticket, ['text' => 'A word from outside.']);
    $ask('cockpit_ticket_diff_read', 'POST', $ticket, ['base' => 'HEAD']);
    $ask('cockpit_ticket_remove', 'GET', $ticket);
    $ask('cockpit_ticket_remove', 'POST', $ticket, ['reason' => 'From outside.']);
    $ask('cockpit_queue', 'GET', $in);
    $ask('cockpit_queue_place', 'POST', $in, ['ticket' => 'MOOR-2', 'where' => 'top']);
    $ask('cockpit_queue_hold', 'POST', $in, ['hold' => '1']);
    $ask('cockpit_settings', 'GET', $in);
    $ask('cockpit_settings_limits', 'POST', $in, ['at_once' => '7', 'day_budget_usd' => '9']);
    $ask('cockpit_runs', 'GET', $in);
    $ask('cockpit_run', 'GET', $in + ['run' => $second['run']]);
    $ask('cockpit_specs', 'GET', $in);
    $ask('cockpit_spec_new', 'GET', $in);
    $ask('cockpit_spec_new', 'POST', $in, ['title' => 'Slipped in', 'body' => 'Words.', 'note' => '']);
    $ask('cockpit_spec', 'GET', $spec);
    $ask('cockpit_spec_edit', 'GET', $spec);
    $ask('cockpit_spec_edit', 'POST', $spec, ['title' => 'Retitled', 'body' => 'Other words.', 'note' => '']);
    $ask('cockpit_spec_mark', 'POST', $spec, ['status' => 'approved']);
    $ask('cockpit_spec_diff', 'GET', $spec);
    $ask('cockpit_spec_remove', 'GET', $spec);
    $ask('cockpit_spec_remove', 'POST', $spec, ['reason' => 'From outside.']);
    $ask('cockpit_knowledge', 'GET', $in);
    $ask('cockpit_knowledge', 'GET', $in + ['q' => 'passes']);
    $ask('cockpit_knowledge_new', 'GET', $in);
    $entry = ['kind' => 'note', 'title' => 'Slipped in', 'body' => 'Words.', 'tags' => '', 'scope' => 'project'];
    $ask('cockpit_knowledge_new', 'POST', $in, $entry);
    $ask('cockpit_knowledge_entry', 'GET', $in + ['id' => $second['entry']]);
    $ask('cockpit_project_document', 'GET', $in + ['path' => $second['document']]);
    $ask('release_calendar_project', 'GET', $in);
    // The pages' stream, kept to the project.
    $ask('cockpit_live', 'GET', $in + ['topics' => 'tickets,runs']);

    // Its things, reached from a project the person is in or by a number.
    // Another project's entry is not read on any project's page, an
    // admin's included.
    $ask('cockpit_knowledge_entry', 'GET', ['project' => 'harbour', 'id' => $second['entry']], [], 404, 404);
    $instead = ['project' => 'harbour', 'supersedes' => $second['entry']];
    $ask('cockpit_knowledge_new', 'GET', $instead, [], 404, 404);
    $ask('cockpit_knowledge_new', 'POST', $instead, $entry, 404, 404);
    // A page is under no project's address: the second project's note, its
    // piece of research and its report are not found by their numbers, as
    // they stand or as they stood, are not rewritten or removed, and none
    // is written into that project.
    $text = ['title' => 'Retitled', 'kind' => 'note', 'summary' => '', 'source' => '', 'content' => 'Other words.'];
    foreach ([$second['note'], $second['research']] as $id) {
      $ask('cockpit_page_show', 'GET', ['id' => $id]);
      $ask('cockpit_page_edit', 'GET', ['id' => $id]);
      $ask('cockpit_page_edit', 'POST', ['id' => $id], $text + ['revision' => '1']);
      $ask('cockpit_page_remove', 'GET', ['id' => $id]);
      $ask('cockpit_page_remove', 'POST', ['id' => $id], ['reason' => 'From outside.']);
    }
    $ask('cockpit_page_new', 'POST', [], $text + ['project' => $second['slug']]);
    // Nor is a page a seat wrote: the second project's is not found by its
    // number, as it stands or as it stood, and is not removed.
    $page = ['id' => $second['page']];
    $ask('cockpit_page_show', 'GET', $page);
    $ask('cockpit_page_version', 'GET', $page + ['revision' => 1]);
    $ask('cockpit_page_edit', 'GET', $page);
    $ask('cockpit_page_remove', 'GET', $page);
    $ask('cockpit_page_remove', 'POST', $page, ['reason' => 'From outside.']);
    // Nor is a to-do: the second project's is not found by its number, to
    // edit, cross off, put back or remove, and none is added to it.
    $todo = ['id' => $second['todo']];
    $words = ['title' => 'Retitled', 'description' => 'Other words.', 'due' => '', 'tags' => ''];
    $ask('cockpit_todo_edit', 'GET', $todo);
    $ask('cockpit_todo_edit', 'POST', $todo, $words);
    $ask('cockpit_todo_done', 'POST', $todo);
    $ask('cockpit_todo_reopen', 'POST', $todo);
    $ask('cockpit_todo_remove', 'GET', $todo);
    $ask('cockpit_todo_remove', 'POST', $todo, ['reason' => 'From outside.']);
    $ask('cockpit_todo_new', 'POST', [], $words + ['project' => $second['slug']]);
    // The Vault is under no project and is each person's own. Its page
    // answers anyone signed in, with their own; each of its forms, sent as
    // here with no token, is refused before anything is looked for.
    // VaultTest asks them with their tokens, of another person's item.
    $ask('cockpit_vault_setup', 'POST', [], ['password' => 'x', 'again' => 'x'], 403);
    $ask('cockpit_vault_add', 'POST', [], ['name' => 'Slipped in', 'value' => 'x'], 403);
    $ask('cockpit_vault_password', 'POST', [], ['password' => 'x', 'new' => 'y', 'again' => 'y'], 403);
    $ask('cockpit_vault_show', 'POST', ['id' => 1], ['password' => 'x'], 403);
    $ask('cockpit_vault_remove', 'POST', ['id' => 1], ['password' => 'x'], 403);
    $ask('cockpit_switch', 'POST', [], ['project' => $second['slug']]);
    $ask('cockpit_session', 'GET', ['id' => $second['session']]);
    $ask('cockpit_session_command', 'POST', ['id' => $second['session']], ['type' => 'stop']);
    $ask('cockpit_request_answer', 'POST', ['id' => $second['request']], ['answers' => ['Restock it']]);
    $ask('cockpit_request_overrule', 'POST', ['id' => $second['answered']], ['right' => 'The other one']);
    $ask('cockpit_question_answer', 'POST', ['id' => $second['question']], ['option' => 'Berth shown']);
    $recorded = ['project' => $second['slug'], 'question' => 'Is it open on Sundays?', 'answer' => 'Yes'];
    $ask('cockpit_question_record_add', 'POST', [], $recorded);
    $ask('cockpit_question_record_retire', 'POST', ['id' => $second['answer']]);
    $ask('cockpit_agent', 'GET', ['name' => $second['seat']->name]);
    // A seat bound to no project is an admin's to see.
    $ask('cockpit_agent', 'GET', ['name' => 'desk']);

    // What only an admin does says nothing of a project: it is forbidden.
    $ask('cockpit_agent_new', 'GET', [], [], 403);
    $seat = ['name' => 'slipped-in', 'role' => 'agent', 'project' => $second['slug'], 'host' => ''];
    $ask('cockpit_agent_new', 'POST', [], $seat, 403);
    $ask('cockpit_agent_token', 'POST', ['name' => $second['seat']->name], [], 403);
    $ask('cockpit_agent_agent', 'POST', ['name' => $second['seat']->name], ['agent' => 'codex'], 403);
    $ask('cockpit_agent_limit', 'POST', ['name' => $second['seat']->name], ['session_budget_usd' => '5'], 403);
    $ask('cockpit_agent_remove', 'GET', ['name' => $second['seat']->name], [], 403);
    $ask('cockpit_agent_remove', 'POST', ['name' => $second['seat']->name], [], 403);
    $ask('cockpit_project_remove', 'GET', ['project' => $second['slug']], [], 403);
    $ask('cockpit_project_remove', 'POST', ['project' => $second['slug']], [], 403);
    $ask('cockpit_people', 'GET', [], [], 403);
    $ask('cockpit_person_password', 'POST', ['username' => 'kit'], [], 403);
    $ask('cockpit_project_add', 'POST', [], ['slug' => 'slipped-in'], 403);
    $ask('cockpit_limits', 'POST', [], ['at_once' => '1', 'day_budget_usd' => ''], 403);
    $turned = ['name' => 'regional', 'project' => $second['slug']];
    $ask('cockpit_extension_on', 'POST', [], $turned, 403);
    $ask('cockpit_extension_off', 'POST', [], $turned, 403);

    // The pages of no project, and those of the person's own: they answer,
    // and hold nothing of the second project.
    $ask('cockpit_dashboard', 'GET', [], [], 200);
    $ask('cockpit_questions', 'GET', [], [], 200);
    $ask('cockpit_question_record', 'GET', [], [], 200);
    $ask('cockpit_question_record', 'GET', ['retired' => '1'], [], 200);
    $ask('cockpit_pages', 'GET', [], [], 200);
    foreach (['note', 'research', 'report'] as $kind) {
      $ask('cockpit_pages', 'GET', ['kind' => $kind], [], 200);
    }
    $ask('cockpit_page_new', 'GET', [], [], 200);
    // The styles of a page's components are no project's: anyone's to read.
    $ask('cockpit_page_components_css', 'GET', [], [], 200);
    // The addresses scratchpads and research had lead to the Pages list,
    // for anyone; and nothing in the demo was carried from either, so the
    // address of one answers that there is none, an admin too.
    $ask('cockpit_scratchpad', 'GET', [], [], 301, 301);
    $ask('cockpit_scratchpads', 'GET', [], [], 301, 301);
    $ask('cockpit_research', 'GET', [], [], 301, 301);
    $ask('cockpit_carried', 'GET', ['from' => 'scratchpad', 'id' => 1], [], 404, 404);
    $ask('cockpit_carried', 'GET', ['from' => 'research', 'id' => 1], [], 404, 404);
    $ask('cockpit_todos', 'GET', [], [], 200);
    $ask('cockpit_todos', 'GET', ['all' => '1'], [], 200);
    $ask('cockpit_todo_new', 'GET', [], [], 200);
    $ask('cockpit_vault', 'GET', [], [], 200);
    // The address Activity had shows nobody a log: it only leads on.
    $ask('cockpit_activity', 'GET', [], [], 301, 301);
    $ask('cockpit_activity', 'GET', ['project' => $second['slug'], 'log' => 'runs'], [], 301, 301);
    // The logs are on the Agents page, which answers whatever project the
    // address names: one that is not theirs is read as none named.
    $ask('cockpit_agents', 'GET', [], [], 200);
    $ask('cockpit_agents', 'GET', ['log' => 'runs'], [], 200);
    $ask('cockpit_agents', 'GET', ['log' => 'people'], [], 200);
    $ask('cockpit_agents', 'GET', ['log' => 'removed'], [], 200);
    $ask('cockpit_agents', 'GET', ['project' => $second['slug']], [], 200);
    $ask('cockpit_agents', 'GET', ['project' => $second['slug'], 'log' => 'runs'], [], 200);
    $ask('cockpit_agents', 'GET', ['project' => $second['slug'], 'log' => 'removed'], [], 200);
    $ask('cockpit_agent', 'GET', ['name' => 'site-agent'], [], 200);
    $ask('cockpit_projects', 'GET', [], [], 200);
    $ask('cockpit_extensions', 'GET', [], [], 200);
    $ask('cockpit_account', 'GET', [], [], 200);
    // The page that asks whether to let an app in, asked for no app: it
    // says so to anyone. Ending a connection, with no token, is refused.
    $ask('cockpit_oauth_authorize', 'GET', [], [], 400, 400);
    $ask('cockpit_account_connection_end', 'POST', ['id' => 1], [], 403);
    $ask('cockpit_live', 'GET', ['topics' => 'tickets,runs,questions,agents,sessions'], [], 200);
    $ask('release_calendar', 'GET', [], [], 200);
    $ask('release_calendar_project', 'GET', ['project' => 'harbour'], [], 200);
    // The pages of the stand-in extension that is for projects: it is on
    // for no project, so they are not there for anyone, an admin too.
    $ask('regional_offices_project', 'GET', $in, [], 404, 404);
    $ask('regional_offices', 'GET', [], [], 404, 404);
    $own = ['project' => 'harbour'];
    $ask('cockpit_skills', 'GET', $own, [], 200);
    $ask('cockpit_tickets', 'GET', $own + ['view' => 'list'], [], 200);
    $ask('cockpit_tickets', 'GET', $own + ['q' => 'passes'], [], 200);
    $ask('cockpit_ticket', 'GET', $own + ['key' => 'TICKET-1'], [], 200);
    $ask('cockpit_queue', 'GET', $own, [], 200);
    $ask('cockpit_settings', 'GET', $own, [], 200);
    $ask('cockpit_runs', 'GET', $own, [], 200);
    $ask('cockpit_specs', 'GET', $own, [], 200);
    $ask('cockpit_knowledge', 'GET', $own, [], 200);
    $ask('cockpit_knowledge', 'GET', $own + ['q' => 'passes'], [], 200);
    $ask('cockpit_knowledge', 'GET', $own + ['q' => 'passes', 'kind' => 'document'], [], 200);
    $ask('cockpit_knowledge', 'GET', $own + ['q' => 'passes', 'kind' => 'spec'], [], 200);
    $ask('cockpit_knowledge_new', 'GET', $own, [], 200);
    return $asks;
  }

  /**
   * Sends one of the asks, and answers its status and its body.
   *
   * @param array{route: string, method: string, parameters: array<array-key, mixed>, fields: array<array-key, mixed>, expect: int, admin: int} $ask
   *   The request.
   *
   * @return array{0: int, 1: string, 2: string}
   *   The status, the body in lower case, and what to call the request.
   */
  private function send(array $ask): array {
    $path = self::service(RouterInterface::class)->generate($ask['route'], $ask['parameters']);
    $this->browser->request($ask['method'], $path, $ask['fields']);
    $response = $this->browser->getResponse();
    return [$response->getStatusCode(), (string) $response->getContent(), $ask['method'] . ' ' . $path];
  }

  /**
   * Every route a person can ask for is among the asks.
   */
  public function testEveryRoutePersonReachesIsAsked(): void {
    $scene = $this->scene();
    $asks = self::asks($scene['second']);
    $asked = array_column($asks, 'route');
    // Each page and form of a project, as "route METHOD", that is asked of
    // the second project and expected not to be found.
    $closed = [];
    foreach ($asks as $ask) {
      if ($ask['expect'] === 404 && ($ask['parameters']['project'] ?? NULL) === $scene['second']['slug']) {
        $closed[] = $ask['route'] . ' ' . $ask['method'];
      }
    }
    $pages = 0;
    foreach (self::service(RouterInterface::class)->getRouteCollection() as $name => $route) {
      foreach (self::NOT_A_PERSONS as $prefix) {
        if (str_starts_with($route->getPath(), $prefix)) {
          continue 2;
        }
      }
      self::assertContains($name, $asked, sprintf('the route %s (%s) is a page a person reaches, and ReachTest::asks() does not ask it for a project the person is not in: add it there', $name, $route->getPath()));
      if (str_starts_with($route->getPath(), '/p/{project}')) {
        foreach ($route->getMethods() as $method) {
          self::assertContains($name . ' ' . $method, $closed, sprintf('%s %s is under a project, and ReachTest::asks() does not ask it of the second project expecting 404: add it there', $method, $route->getPath()));
          $pages++;
        }
      }
    }
    self::assertGreaterThan(30, $pages);
  }

  /**
   * The asks find the second project's things: an admin is given them.
   *
   * Without this a 404 could be a mistyped parameter and not the rule.
   */
  public function testAnAdminOfNoProjectOpensEveryPage(): void {
    $scene = $this->scene();
    self::assertSame(0, $this->rows('project_members', $scene['demo']['project']) - 1, 'the first project has one member, and it is not the admin');
    $this->browser->loginUser($scene['demo']['person']);

    $seen = '';
    foreach (self::asks($scene['second']) as $ask) {
      $before = $ask['method'] === 'GET' ? '' : $this->everything();
      [$status, $body, $called] = $this->send($ask);
      self::assertSame($ask['admin'], $status, $called . ' as an admin');
      if ($status === 200) {
        $seen .= strtolower($body);
      }
      if ($ask['method'] !== 'GET') {
        self::assertSame($before, $this->everything(), $called . ' with no token changed nothing');
      }
    }
    // Each word looked for below is one a page does show to whoever may
    // see the second project.
    foreach (Demo::SECOND_WORDS as $word) {
      self::assertStringContainsString($word, $seen, sprintf('"%s" is on a page of the second project', $word));
    }
  }

  /**
   * A person who is not in a project is answered as if it were not there.
   */
  public function testPagesAndFormsOfAnotherProjectAreNotFound(): void {
    $scene = $this->scene();
    $this->browser->loginUser($scene['rae']);
    $missing = $this->missing();
    // Read here and not written out: this suite's error page prints the
    // lines of the test that asked, and would hold a name written in them.
    $name = $this->cockpit->projects->entity($scene['second']['project'])->name;

    $closed = 0;
    foreach (self::asks($scene['second']) as $ask) {
      if ($ask['expect'] !== 404) {
        continue;
      }
      $before = $this->everything();
      [$status, $body, $called] = $this->send($ask);
      self::assertSame(404, $status, $called . ' as someone who is not in the project');
      self::assertStringNotContainsString($name, $body, $called . ' does not name the project');
      self::assertSame($before, $this->everything(), $called . ' changed nothing');
      $closed++;
    }
    self::assertGreaterThan(40, $closed);

    // It reads as a project that is not there does: the same status, and
    // the same words but for the slug that was asked for.
    $this->browser->request('GET', '/p/quayside/tickets');
    $theirs = (string) $this->browser->getResponse()->getContent();
    self::assertStringContainsString('No project quayside.', $theirs);
    self::assertStringContainsString('No project nowhere.', $missing);
    self::assertSame(self::title($missing), str_replace('quayside', 'nowhere', self::title($theirs)));

    // What only an admin does is forbidden, whichever project it names.
    foreach (self::asks($scene['second']) as $ask) {
      if ($ask['expect'] === 403) {
        $before = $this->everything();
        [$status, , $called] = $this->send($ask);
        self::assertSame(403, $status, $called);
        self::assertSame($before, $this->everything(), $called . ' changed nothing');
      }
    }

    // The same forms do their work for someone who is in the project: the
    // refusals above are the rule's, and not a form that never works.
    $this->browser->loginUser($scene['kit']);
    $this->browser->request('GET', '/p/quayside/tickets/MOOR-2');
    $this->browser->submitForm('Comment', ['text' => 'From inside.']);
    self::assertResponseRedirects('/p/quayside/tickets/MOOR-2');
    $history = $this->cockpit->tickets->history($scene['second']['project'], 'MOOR-2');
    self::assertSame(['Kit', 'comment', 'From inside.'], self::pick(end($history), 'actor', 'kind', 'text'));
  }

  /**
   * Nothing of a project is listed or found for a person who is not in it.
   */
  public function testNothingOfAnotherProjectIsListedOrFound(): void {
    $scene = $this->scene();
    $this->browser->loginUser($scene['rae']);

    $open = 0;
    foreach (self::asks($scene['second']) as $ask) {
      if ($ask['expect'] !== 200) {
        continue;
      }
      [$status, $body, $called] = $this->send($ask);
      self::assertSame(200, $status, $called);
      foreach (Demo::SECOND_WORDS as $word) {
        self::assertStringNotContainsString($word, strtolower($body), sprintf('%s shows "%s", which is the second project\'s', $called, $word));
      }
      $open++;
    }
    self::assertGreaterThan(25, $open);

    // The count beside Questions is of their own project's one question;
    // the second project's question and request are not in it.
    $crawler = $this->browser->request('GET', '/');
    self::assertSame('1', trim($crawler->filter('.topbar .nav__count')->text()));
    self::assertCount(1, $crawler->filter('#panel-projects .card[id^="project-"]'));
    self::assertSelectorTextContains('#panel-projects', 'Harbour Lights');
    // With one project theirs, its bar has a name and no switch.
    self::assertSelectorNotExists('.project-switch');
    self::assertSelectorTextContains('.projectbar__name', 'Harbour Lights');

    $crawler = $this->browser->request('GET', '/questions');
    self::assertCount(1, $crawler->filter('#questions form.question'));
    $crawler = $this->browser->request('GET', '/questions/record');
    self::assertSame(['Harbour Lights'], $crawler->filter('#record-project option')->each(static fn ($option): string => $option->text()));
    self::assertCount(0, $crawler->filter('#record tbody tr'));
    $crawler = $this->browser->request('GET', '/agents');
    self::assertSame(['Every project', 'Harbour Lights'], $crawler->filter('#project option')->each(static fn ($option): string => $option->text()));
    // Named in the address, it is read as no project named: theirs.
    $own = $crawler->filter('#activity .timeline__item')->each(static fn (Crawler $item): string => $item->text());
    $crawler = $this->browser->request('GET', '/agents?project=quayside');
    self::assertResponseIsSuccessful();
    self::assertSame('Every project', trim($crawler->filter('#activity-of')->text()));
    self::assertGreaterThan(5, $crawler->filter('#activity .timeline__item')->count());
    self::assertSame($own, $crawler->filter('#activity .timeline__item')->each(static fn (Crawler $item): string => $item->text()), 'the log is of their own projects');
    self::assertCount(0, $crawler->filter('#project option[selected]'));
    // The table of agents is theirs whatever log and project are named.
    $seats = static fn (Crawler $page): array => $page->filter('#agents tbody tr td:first-child a')->each(static fn (Crawler $seat): string => $seat->text());
    $addresses = [
      '/agents',
      '/agents?project=quayside',
      '/agents?log=runs&project=quayside',
      '/agents?log=people',
      '/agents?log=removed&project=harbour',
      '/agents?log=none',
    ];
    foreach ($addresses as $path) {
      $crawler = $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful($path);
      self::assertSame(['laptop-runner', 'site-agent'], $seats($crawler), $path . ' shows their seats');
      $html = strtolower((string) $this->browser->getResponse()->getContent());
      foreach (Demo::SECOND_WORDS as $word) {
        self::assertStringNotContainsString($word, $html, $path . ' holds nothing of the other project');
      }
    }
    $crawler = $this->browser->request('GET', '/projects');
    self::assertCount(1, $crawler->filter('.page-body tbody tr'));

    // A search in their own project finds its own, and none of the other's.
    $crawler = $this->browser->request('GET', '/p/harbour/knowledge?q=news');
    self::assertGreaterThan(0, $crawler->filter('.page-body a[href^="/p/harbour/"]')->count());
    self::assertCount(0, $crawler->filter('a[href^="/p/quayside"]'));

    // Kit, who is in the second project and not the first, sees the reverse.
    $this->browser->loginUser($scene['kit']);
    $crawler = $this->browser->request('GET', '/');
    self::assertSelectorTextContains('#panel-projects', 'Quayside Kiosk');
    self::assertStringNotContainsString('Harbour Lights', (string) $this->browser->getResponse()->getContent());
    self::assertSame('2', trim($crawler->filter('.topbar .nav__count')->text()), 'its question and its session\'s request');
    $this->browser->request('GET', '/p/quayside/knowledge?q=passes');
    $found = strtolower((string) $this->browser->getResponse()->getContent());
    foreach (['passes are waterproof', 'kiosk.md', 'mooring pass layout'] as $word) {
      self::assertStringContainsString($word, $found, 'the search finds the second project\'s own for someone in it');
    }
    $this->browser->request('GET', '/p/harbour/tickets');
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * The body of the page a project that is not there answers with.
   */
  private function missing(): string {
    $this->browser->request('GET', '/p/nowhere/tickets');
    self::assertResponseStatusCodeSame(404);
    return (string) $this->browser->getResponse()->getContent();
  }

  /**
   * A page's title.
   */
  private static function title(string $html): string {
    return preg_match('#<title>(.*?)</title>#s', $html, $found) === 1 ? trim($found[1]) : '';
  }

}
