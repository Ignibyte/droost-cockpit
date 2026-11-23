<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Support;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;

/**
 * A cockpit with something in every corner, for tests and for looking at.
 */
final class Demo {

  /**
   * Fills a cockpit with something in every corner.
   *
   * A project, seats, tickets in every state, runs, a question, a spec with
   * two revisions, entries, documents and a diff.
   *
   * @return array{project: int, person: \Droost\Cockpit\Entity\User, desk: \Droost\Cockpit\Entity\Seat, agent: \Droost\Cockpit\Entity\Seat, token: string}
   *   What a test needs to go on from here.
   */
  public static function fill(Cockpit $cockpit, string $passwordHash = ''): array {
    $em = $cockpit->unit->em;
    $person = new User('chad', 'Chad', $passwordHash);
    $person->roles = ['ROLE_ADMIN'];
    $em->persist($person);
    $em->flush();

    $cockpit->projects->create('harbour', 'Harbour Lights', 'The festival\'s site: programme, news, tickets.', 'git@example.test:harbour/site.git');
    $project = $cockpit->projects->id('harbour');
    $cockpit->projects->update('harbour', [
      'facts' => [
        'drupal' => '11.4.13',
        'php' => '8.4.18',
        'docroot' => 'web',
        'custom' => ['modules' => ['harbour_programme'], 'themes' => ['harbour_theme']],
        'house_rules' => ['HR1: New markup lives in an SDC component', 'HR2: Config goes through recipes'],
      ],
    ]);
    $desk = $cockpit->seats->create('desk', Seat::MANAGER, NULL, 'claude-desktop')['seat'];
    $made = $cockpit->seats->create('site-agent', Seat::AGENT, $project, 'claude-code');
    $agent = $made['seat'];
    $runner = $cockpit->seats->create('laptop-runner', Seat::AGENT, $project, 'runner')['seat'];

    $cockpit->specs->save($project, '', 'News listing', "## What\n\nA page of news, newest first, ten to a page.\n\n## Done when\n\n- `/news` lists published articles\n- Each shows its title, date and summary\n\n## Out of scope\n\nSearch.", $agent, 'First draft');
    $cockpit->specs->save($project, 'news-listing', 'News listing', "## What\n\nA page of news, newest first, **twelve** to a page.\n\n## Done when\n\n- `/news` lists published articles\n- Each shows its title, date, summary and image\n- The pager is keyboard-usable\n\n## Out of scope\n\nSearch.", $person, 'Twelve to a page, images, the pager');
    $cockpit->specs->mark($project, 'news-listing', 'approved', $person);

    $titles = [
      [
        'Add a news listing',
        'feature',
        "Build the news page as the spec says.\n\n## Done when\n\n- [ ] `/news` exists\n- [ ] The pager works",
      ],
      [
        'Footer overlaps content on mobile',
        'bug',
        "At 375px the footer covers the last paragraph.\n\n```\n.site-footer { position: fixed; }\n```",
      ],
      ['Programme: filter by day', 'feature', 'A day filter above the programme list.'],
      ['Upgrade to Drupal 11.5', 'chore', 'When it is out.'],
      ['Opening hours block', 'feature', 'Show today\'s hours in the header.'],
      ['Document the deploy steps', 'docs', 'Write the runbook.'],
      ['Spike: ticket shop embed', 'spike', 'Can the shop be embedded without an iframe?'],
    ];
    foreach ($titles as $i => [$title, $type, $body]) {
      $cockpit->tickets->create($project, $title, $type, $body, $i % 2 === 0 ? $person : $desk, $i === 1 ? 5 : 0);
    }
    $cockpit->tickets->linkSpec($project, 'TICKET-1', $cockpit->specs->entity($project, 'news-listing'), $person);
    foreach (['TICKET-1', 'TICKET-2', 'TICKET-3', 'TICKET-5', 'TICKET-6'] as $key) {
      $cockpit->tickets->move($project, $key, 'ready', $person, 'Build it.');
    }
    $cockpit->tickets->assign($project, 'TICKET-1', $agent, $person);
    $cockpit->tickets->assign($project, 'TICKET-2', $agent, $desk);
    $cockpit->tickets->assign($project, 'TICKET-5', $runner, $person);
    $cockpit->tickets->comment($project, 'TICKET-1', 'Use the `harbour_theme` card component for each item.', $person);

    $at = static fn (int $minutesAgo): string => gmdate('Y-m-d\TH:i:s+00:00', time() - $minutesAgo * 60);
    $event = static function (string $run, int $seq, string $type, array $payload, ?string $ticket, int $minutesAgo) use ($at): array {
      return [
        'schema' => 'droost.run-event/1',
        'event_id' => substr(hash('sha256', $run . ':' . $seq), 0, 32),
        'seq' => $seq,
        'run_id' => $run,
        'work_item_id' => $ticket,
        'at' => $at($minutesAgo),
        'type' => $type,
        'payload' => $payload,
      ];
    };
    $failing = [
      'gates' => [
        ['gate' => 'phpcs', 'status' => 'passed', 'summary' => ''],
        [
          'gate' => 'phpunit',
          'status' => 'failed',
          'summary' => 'NewsListingTest::testPagerShowsTwelve: 10 items, expected 12.',
        ],
      ],
    ];
    $cockpit->runs->ingest($project, $agent, [
      $event('run-7f3a9c21d4e8', 1, 'run.started', ['preset' => 'feature', 'mode' => 'agentic', 'effort' => 'max'], 'TICKET-1', 42),
      $event('run-7f3a9c21d4e8', 2, 'phase.began', ['phase' => 'plan'], 'TICKET-1', 41),
      $event('run-7f3a9c21d4e8', 3, 'phase.attempted', [
        'phase' => 'plan',
        'attempt' => 1,
        'report' => ['gates' => [['gate' => 'plan-shape', 'status' => 'passed']]],
      ], 'TICKET-1', 36),
      $event('run-7f3a9c21d4e8', 4, 'phase.ended', ['phase' => 'plan'], 'TICKET-1', 36),
      $event('run-7f3a9c21d4e8', 5, 'phase.began', ['phase' => 'build'], 'TICKET-1', 35),
      $event('run-7f3a9c21d4e8', 6, 'phase.attempted', ['phase' => 'build', 'attempt' => 1, 'report' => $failing], 'TICKET-1', 20),
      $event('run-7f3a9c21d4e8', 7, 'phase.attempted', ['phase' => 'build', 'attempt' => 2, 'report' => $failing], 'TICKET-1', 3),
    ]);
    $cockpit->runs->ingest($project, $agent, [
      $event('run-2b6e0d95a1c3', 1, 'run.started', ['preset' => 'bug', 'mode' => 'interactive'], 'TICKET-2', 90),
      $event('run-2b6e0d95a1c3', 2, 'phase.began', ['phase' => 'plan'], 'TICKET-2', 89),
      $event('run-2b6e0d95a1c3', 3, 'question.asked', [
        'question_id' => 'q-footer',
        'question' => [
          'headline' => 'The footer is fixed on purpose in the theme.',
          'question' => 'Should the footer stop being fixed on mobile only, or everywhere?',
          'options' => ['Mobile only', 'Everywhere', 'Keep it fixed and pad the content'],
        ],
      ], 'TICKET-2', 80),
    ]);
    $cockpit->runs->ingest($project, $runner, [
      $event('run-91c4f7e2b800', 1, 'run.started', ['preset' => 'docs', 'mode' => 'agentic'], 'TICKET-6', 300),
      $event('run-91c4f7e2b800', 2, 'phase.began', ['phase' => 'build'], 'TICKET-6', 299),
      $event('run-91c4f7e2b800', 3, 'phase.attempted', [
        'phase' => 'build',
        'attempt' => 1,
        'report' => ['gates' => [['gate' => 'markdownlint', 'status' => 'passed']]],
      ], 'TICKET-6', 280),
      $event('run-91c4f7e2b800', 4, 'run.completed', ['outcome' => ['result' => 'passed', 'phases' => 2]], 'TICKET-6', 279),
    ]);
    $cockpit->seats->report($agent, 'working', 'TICKET-1, build, attempt 2', [
      'host' => 'studio.local',
      'client' => 'claude-code 2.4',
    ]);

    $cockpit->knowledge->add($project, 'decision', 'News images are 16:9', "Decided with the client: every news image is cropped to 16:9.\n\nWhy: the cards in the listing stay even.", 'news, images', 'Chad');
    $cockpit->knowledge->add($project, 'runbook', 'Rebuild the theme', "```\nddev exec npm run build --prefix web/themes/custom/harbour_theme\n```\nRun after any template or component change.", 'theme, build', 'site-agent');
    $cockpit->knowledge->add(NULL, 'fact', 'Tickets move on run events', 'An agent never moves a ticket: droost\'s run does, or a person.', 'cockpit', 'desk');
    $cockpit->knowledge->putDocument($project, 'AGENTS.md', "# Harbour Lights\n\nA Drupal 11 site. Custom code is in `web/modules/custom`.\n\n## Rules\n\n- New markup lives in an SDC component.\n");
    $cockpit->knowledge->putDocument($project, 'droost/droost.yml', "preset: feature\nwork_item:\n  provider: droost_cockpit\n");
    $cockpit->tickets->putDiff($project, 'TICKET-1', implode("\n", [
      'diff --git a/web/modules/custom/harbour_news/src/Controller/NewsController.php b/web/modules/custom/harbour_news/src/Controller/NewsController.php',
      'index 3f1a2b4..9c8d7e6 100644',
      '--- a/web/modules/custom/harbour_news/src/Controller/NewsController.php',
      '+++ b/web/modules/custom/harbour_news/src/Controller/NewsController.php',
      '@@ -14,9 +14,12 @@ final class NewsController extends ControllerBase {',
      '   public function list(): array {',
      '     $ids = $this->entityTypeManager()->getStorage(\'node\')->getQuery()',
      '       ->condition(\'type\', \'article\')',
      '-      ->range(0, 10)',
      '+      ->condition(\'status\', 1)',
      '+      ->sort(\'created\', \'DESC\')',
      '+      ->pager(12)',
      '       ->accessCheck(TRUE)',
      '       ->execute();',
      '-    return [\'#theme\' => \'item_list\', \'#items\' => $ids];',
      '+    return [\'#theme\' => \'harbour_news_list\', \'#nodes\' => $ids, \'pager\' => [\'#type\' => \'pager\']];',
      '   }',
      ' ',
      ' }',
      'diff --git a/web/modules/custom/harbour_news/harbour_news.routing.yml b/web/modules/custom/harbour_news/harbour_news.routing.yml',
      'new file mode 100644',
      'index 0000000..b2c3d4e',
      '--- /dev/null',
      '+++ b/web/modules/custom/harbour_news/harbour_news.routing.yml',
      '@@ -0,0 +1,6 @@',
      '+harbour_news.list:',
      '+  path: \'/news\'',
      '+  defaults:',
      '+    _controller: \'\\Drupal\\harbour_news\\Controller\\NewsController::list\'',
      '+  requirements:',
      '+    _permission: \'access content\'',
      '',
    ]), 'main', 'a1b2c3d', $agent);

    return ['project' => $project, 'person' => $person, 'desk' => $desk, 'agent' => $agent, 'token' => $made['token']];
  }

}
