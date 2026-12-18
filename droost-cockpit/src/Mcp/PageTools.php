<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\ToolProviderInterface;

/**
 * The page tools: list, read, write and rewrite a page.
 *
 * Modelled on the research tools, and every seat has them. No tool removes
 * a page: that is a person's, on the page. With Pages turned off
 * (COCKPIT_PAGES=0) there are none of these, for any seat.
 */
final class PageTools implements ToolProviderInterface {

  /**
   * What a page's content may be, said to the seat that writes one.
   */
  private const CONTENT = 'The page, whole, as Markdown: headings, text, lists, links and tables (a table of figures is a Markdown table). A chart is a fenced block marked `chart` that holds its figures as JSON, and the cockpit draws it with the figures as a table under it: {"type": "bar" or "line", "title": "…", "labels": ["Mon", "Tue"], "series": [{"name": "Bugs", "values": [3, 5]}], "unit": "tickets"} (1 to 60 labels, 1 to 6 series, one number for each label, at most 20 charts). A page is drawn, and nothing in it runs: HTML of any kind, an image, and a link to anything but an http, https or mailto address are refused, and so is a chart that cannot be drawn; what stands inside code is text. At most 500,000 characters.';

  public function __construct(private readonly Cockpit $cockpit) {}

  /**
   * Where these stand among the providers: with the cockpit's own.
   */
  public static function priority(): int {
    return 90;
  }

  /**
   * {@inheritdoc}
   */
  public function tools(): iterable {
    $c = $this->cockpit;
    if (!$c->pages->on()) {
      return;
    }
    $project = [
      'type' => 'string',
      'description' => 'The project\'s slug. Leave it out when your seat is bound to one project, or the cockpit has only one.',
    ];

    yield new Tool(
      'page_list',
      'List pages',
      'The pages you reach, the newest written first, without their content: reports, summaries and tables of figures a seat wrote for the people to read. Each has its title, its address in the cockpit (`path`), who wrote it and its revision. Read one with page_get. Look here before writing a page that may be there already.',
      [
        'project' => array_merge($project, [
          'description' => 'One project\'s pages and those of every project. Leave it out for all you reach.',
        ]),
        'limit' => ['type' => 'integer', 'description' => 'Default 20.'],
      ],
      [],
      TRUE,
      FALSE,
      static function (Args $a, Seat $s) use ($c): array {
        $slug = $a->optionalString('project');
        return ['pages' => $c->pages->latest($s, $slug === NULL || trim($slug) === '' ? NULL : $c->projectFor($s, $slug), $a->optionalInt('limit') ?? 20)];
      },
    );

    yield new Tool(
      'page_get',
      'Read a page',
      'One page, whole: its title, its content, its address (`path`), and its `revision`, which page_rewrite must be given. `versions` lists every version it had, the newest first: give `revision` to read an earlier one as it stood (`current_revision` is then the one a rewrite names). Another seat may have rewritten it since you read it, so read it again before rewriting it.',
      [
        'id' => ['type' => 'integer', 'description' => 'The page\'s id (page_list).'],
        'revision' => [
          'type' => 'integer',
          'description' => 'An earlier revision to read. Leave it out for the page as it stands.',
        ],
      ],
      ['id'],
      TRUE,
      FALSE,
      static fn (Args $a, Seat $s): array => $c->pages->get($a->int('id'), $s, $a->optionalInt('revision')),
    );

    yield new Tool(
      'page_write',
      'Write a new page',
      'Writes a new page in the cockpit, for the people to read at an address of its own (`path` in the answer): a report, a summary, a table of figures, a chart, whatever the person asked to see. It shows on the next request; nothing is rebuilt. Use it for something a person asked to see and will come back to. Working notes go in scratchpad_write, what you found when asked to look into something in research_write, a short fact or decision in knowledge_add. To change a page that is there, use page_rewrite. A page that needs markup, script or behaviour of its own is not this: it is an extension of the cockpit (docs/extending.md). Never put a secret or a token in one.',
      [
        'title' => ['type' => 'string', 'description' => 'One line, at most 120 characters.'],
        'content' => ['type' => 'string', 'description' => self::CONTENT],
        'project' => array_merge($project, ['description' => 'The project it is about. A manager bound to no project leaves it out for a page about every project.']),
      ],
      ['title', 'content'],
      FALSE,
      FALSE,
      static function (Args $a, Seat $s) use ($c): array {
        $slug = $a->optionalString('project');
        $id = ($slug === NULL || trim($slug) === '') && $s->project === NULL ? NULL : $c->projectFor($s, $slug);
        return $c->pages->write($id, $a->string('title'), $a->string('content'), $s);
      },
    );

    yield new Tool(
      'page_rewrite',
      'Rewrite a page',
      'Revises a page. Give the `revision` page_get answered when you read it: if another seat rewrote the page since, this is refused and nothing is saved, so read it again and make your change to what it says now. Give the `title`, the `content` or both, each whole; what is left out stays as it was. The page as it was is kept as an earlier version, which page_get reads by its revision. Never put a secret or a token in one.',
      [
        'id' => ['type' => 'integer', 'description' => 'The page\'s id.'],
        'revision' => ['type' => 'integer', 'description' => 'The revision you read, from page_get.'],
        'title' => ['type' => 'string', 'description' => 'One line, at most 120 characters.'],
        'content' => ['type' => 'string', 'description' => self::CONTENT],
      ],
      ['id', 'revision'],
      FALSE,
      FALSE,
      static fn (Args $a, Seat $s): array => $c->pages->rewrite(
        $a->int('id'),
        $a->int('revision'),
        $a->has('title') ? $a->optionalString('title') ?? '' : NULL,
        $a->has('content') ? $a->optionalString('content') ?? '' : NULL,
        $s,
      ),
    );
  }

}
