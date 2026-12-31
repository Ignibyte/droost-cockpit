<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Pages;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\ToolProviderInterface;

/**
 * The page tools: list, read, write and rewrite a page, and its components.
 *
 * Every seat has them. No tool removes a page: that is a person's, on the
 * page. With Pages turned off (COCKPIT_PAGES=0) there are none of these,
 * for any seat.
 */
final class PageTools implements ToolProviderInterface {

  /**
   * What a page's content may be, said to the seat that writes one.
   */
  private const CONTENT = 'The page, whole, as Markdown: headings, text, lists, links and tables (a table of figures is a Markdown table). A chart is a fenced block marked `chart` that holds its figures as JSON, and the cockpit draws it with the figures as a table under it: {"type": "bar" or "line", "title": "…", "labels": ["Mon", "Tue"], "series": [{"name": "Bugs", "values": [3, 5]}], "unit": "tickets"} (1 to 60 labels, 1 to 6 series, one number for each label). In place of "labels" and "series" a chart may name a "source", whose figures are read each time the page is. Any other component is a fenced block whose first line is `component` and the component\'s name, with its attributes as a JSON object inside: it is drawn when the page is read, for whoever reads it. page_components lists the components and the sources there are and what each takes. A page has at most 20 components, charts among them. A page is drawn, and nothing in it runs: HTML of any kind, an image, and a link to anything but an http, https or mailto address are refused, and so are a component there is none of and one that cannot be drawn; what stands inside any other code is text. At most 500,000 characters.';

  /**
   * What a page's kind may be, said to the seat that writes one.
   */
  private const KIND = 'What kind of writing it is: `note` (a working document: where a piece of work stands, a comparison, a plan to read, instructions, a handoff), `research` (what you found when asked to look into something: say the question asked, the sources checked, what is verified, what is only inferred and the decisions left open, each under a heading) or `report` (figures to come back to: a summary, a table, a chart). It is a label the list is narrowed by.';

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
      'The pages you reach, the newest written first, without their content: the cockpit\'s long writing in Markdown, which a seat or a person wrote and either can edit. Each has its `kind` (note, research or report), its title, its summary and source, its address in the cockpit (`path`), who wrote it and its revision. Read one with page_get. Look here before writing a page that may be there already.',
      [
        'project' => array_merge($project, [
          'description' => 'One project\'s pages and those of every project. Leave it out for all you reach.',
        ]),
        'kind' => [
          'type' => 'string',
          'enum' => array_keys(Pages::KINDS),
          'description' => 'Only the pages of this kind. Leave it out for every kind.',
        ],
        'limit' => ['type' => 'integer', 'description' => 'Default 20.'],
      ],
      [],
      TRUE,
      FALSE,
      static function (Args $a, Seat $s) use ($c): array {
        $slug = $a->optionalString('project');
        $kind = $a->optionalString('kind');
        return ['pages' => $c->pages->latest($s, $slug === NULL || trim($slug) === '' ? NULL : $c->projectFor($s, $slug), $a->optionalInt('limit') ?? 20, $kind === NULL || trim($kind) === '' ? NULL : $kind)];
      },
    );

    yield new Tool(
      'page_get',
      'Read a page',
      'One page, whole: its kind, its title, its summary and source, its content, its address (`path`), and its `revision`, which page_rewrite must be given. `versions` lists every version it had, the newest first: give `revision` to read an earlier one as it stood (`current_revision` is then the one a rewrite names). A person or another seat may have rewritten it since you read it, so read it again before rewriting it.',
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
      'page_components',
      'List the components of a page',
      'The components a page\'s content may name, and the sources a chart may. A component is drawn in a page where a fenced block names it: the block\'s first line is `component` and the component\'s name, and its attributes are a JSON object inside the block (`example` is such a block, whole). Each component has its `name`, what it `draws`, the attributes it `takes` and whether it is the cockpit\'s `own` or an extension\'s. A chart may name one of `sources` as its "source" in place of its figures: each has its `name`, what it `gives` and what it `takes`. A component is drawn when the page is read, for whoever reads it: page_get answers the block as you wrote it.',
      [],
      [],
      TRUE,
      FALSE,
      static fn (Args $a, Seat $s): array => $c->pages->components->catalog(),
    );

    yield new Tool(
      'page_write',
      'Write a new page',
      'Writes a new page in the cockpit, for the people to read and edit at an address of its own (`path` in the answer). A page is the cockpit\'s long writing: say its `kind`. It shows on the next request; nothing is rebuilt. Use it for something long that will be read as a whole and come back to. A short fact or decision goes in knowledge_add, and something a person must do in todo_add. To change a page that is there, use page_rewrite. A page that needs markup, script or behaviour of its own is not this: it is an extension of the cockpit (docs/extending.md). Never put a secret or a token in one.',
      [
        'kind' => ['type' => 'string', 'enum' => array_keys(Pages::KINDS), 'description' => self::KIND],
        'title' => ['type' => 'string', 'description' => 'One line, at most 120 characters.'],
        'summary' => [
          'type' => 'string',
          'description' => 'What it holds, in a sentence or two, at most 400 characters. The list shows it.',
        ],
        'source' => [
          'type' => 'string',
          'description' => 'Where its content came from and how old that is, on one line of at most 255 characters.',
        ],
        'content' => ['type' => 'string', 'description' => self::CONTENT],
        'project' => array_merge($project, ['description' => 'The project it is about. A manager bound to no project leaves it out for a page about every project.']),
      ],
      ['kind', 'title', 'content'],
      FALSE,
      FALSE,
      static function (Args $a, Seat $s) use ($c): array {
        $slug = $a->optionalString('project');
        $id = ($slug === NULL || trim($slug) === '') && $s->project === NULL ? NULL : $c->projectFor($s, $slug);
        return $c->pages->write($id, $a->string('kind'), $a->string('title'), $a->optionalString('summary') ?? '', $a->optionalString('source') ?? '', $a->string('content'), $s);
      },
    );

    yield new Tool(
      'page_rewrite',
      'Rewrite a page',
      'Revises a page. Give the `revision` page_get answered when you read it: if a person or another seat rewrote the page since, this is refused and nothing is saved, so read it again and make your change to what it says now. Give any of the `title`, the `kind`, the `summary`, the `source` and the `content`, each whole; what is left out stays as it was. The page as it was is kept as an earlier version, which page_get reads by its revision. Never put a secret or a token in one.',
      [
        'id' => ['type' => 'integer', 'description' => 'The page\'s id.'],
        'revision' => ['type' => 'integer', 'description' => 'The revision you read, from page_get.'],
        'title' => ['type' => 'string', 'description' => 'One line, at most 120 characters.'],
        'kind' => ['type' => 'string', 'enum' => array_keys(Pages::KINDS), 'description' => self::KIND],
        'summary' => [
          'type' => 'string',
          'description' => 'What it holds, in a sentence or two, at most 400 characters.',
        ],
        'source' => [
          'type' => 'string',
          'description' => 'Where its content came from and how old that is, on one line.',
        ],
        'content' => ['type' => 'string', 'description' => self::CONTENT],
      ],
      ['id', 'revision'],
      FALSE,
      FALSE,
      static function (Args $a, Seat $s) use ($c): array {
        $changes = [];
        foreach (['title', 'kind', 'summary', 'source', 'content'] as $part) {
          if ($a->has($part)) {
            $changes[$part] = $a->optionalString($part) ?? '';
          }
        }
        return $c->pages->rewrite($a->int('id'), $a->int('revision'), $changes, $s);
      },
    );
  }

}
