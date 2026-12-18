<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Research;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\ToolProviderInterface;

/**
 * The research tools: list, read, write and rewrite a piece of research.
 *
 * Modelled on the scratchpad's four, and every seat has them. No tool
 * removes a piece: that is a person's, on its page. With Research turned
 * off (COCKPIT_RESEARCH=0) there are none of these, for any seat.
 */
final class ResearchTools implements ToolProviderInterface {

  /**
   * The parts a seat may give beside a title, and what each is.
   */
  private const PARTS = [
    'question' => 'The question that was asked, in the asker\'s words where you have them. At most 2,000 characters.',
    'sources' => 'The sources you checked, Markdown: each page, file, command or person, and when you read it. At most 100,000 characters.',
    'verified' => 'What is verified, Markdown: what a source says outright or you checked against the thing itself, each with its source. At most 100,000 characters.',
    'inferred' => 'What is only inferred, Markdown: what follows from the sources and no source says. At most 100,000 characters.',
    'age' => 'How old the data is, one line: when the sources were read and how old what they say is. At most 255 characters.',
    'decisions' => 'The decisions left open, Markdown: what a person has yet to decide, and what each choice would mean. At most 100,000 characters.',
    'body' => 'The findings, Markdown: the write-up itself. At most 500,000 characters.',
  ];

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
    if (!$c->research->on()) {
      return;
    }
    $project = [
      'type' => 'string',
      'description' => 'The project\'s slug. Leave it out when your seat is bound to one project, or the cockpit has only one.',
    ];
    $parts = ['title' => ['type' => 'string', 'description' => 'One line, at most 120 characters.']];
    foreach (self::PARTS as $name => $description) {
      $parts[$name] = ['type' => 'string', 'description' => $description];
    }
    // The parts a call gave, each as it was given: one left out is not in
    // the answer, and one given empty is.
    $given = static function (Args $a): array {
      $words = [];
      foreach (['title', ...array_keys(Research::PARTS)] as $name) {
        if ($a->has($name)) {
          $words[$name] = $a->optionalString($name) ?? '';
        }
      }
      return $words;
    };

    yield new Tool(
      'research_list',
      'List research',
      'The pieces of research you reach, the newest written first, without their longer parts: what a seat found when it was asked to look into something. Each has its title, the question that was asked, how old its data is, who wrote it and its revision. Read one with research_get. Look here before researching a question again.',
      [
        'project' => array_merge($project, ['description' => 'One project\'s research and that of every project. Leave it out for all you reach.']),
        'limit' => ['type' => 'integer', 'description' => 'Default 20.'],
      ],
      [],
      TRUE,
      FALSE,
      static function (Args $a, Seat $s) use ($c): array {
        $slug = $a->optionalString('project');
        return ['research' => $c->research->latest($s, $slug === NULL || trim($slug) === '' ? NULL : $c->projectFor($s, $slug), $a->optionalInt('limit') ?? 20)];
      },
    );

    yield new Tool(
      'research_get',
      'Read a piece of research',
      'One piece of research, whole: the question asked, the sources checked, what is verified, what is only inferred, how old the data is, the decisions left open and the findings; `missing` names the parts nobody wrote; and its `revision`, which research_rewrite must be given. A person may have edited it since a seat wrote it, so read it again before rewriting it.',
      ['id' => ['type' => 'integer', 'description' => 'The piece\'s id (research_list).']],
      ['id'],
      TRUE,
      FALSE,
      static fn (Args $a, Seat $s): array => $c->research->get($a->int('id'), $s),
    );

    yield new Tool(
      'research_write',
      'Write a new piece of research',
      'Writes a new piece of research, for the people to read and edit on the Research page. Use it when you were asked to look into something and are reporting what you found: say the question, the sources you checked, what is verified and what is only inferred, how old the data is and the decisions left open, each in its own part, so a reader who decides on it can tell a finding from a guess. A part you leave out is shown on the page as missing. Working notes and a status write-up go in scratchpad_write, a short fact or decision in knowledge_add. To change a piece that is there, use research_rewrite. Never put a secret or a token in one.',
      $parts + [
        'project' => array_merge($project, ['description' => 'The project it is about. A manager bound to no project leaves it out for research about every project.']),
      ],
      ['title', 'question'],
      FALSE,
      FALSE,
      static function (Args $a, Seat $s) use ($c, $given): array {
        $slug = $a->optionalString('project');
        $id = ($slug === NULL || trim($slug) === '') && $s->project === NULL ? NULL : $c->projectFor($s, $slug);
        return $c->research->write($id, ['title' => $a->string('title'), 'question' => $a->string('question')] + $given($a), $s);
      },
    );

    yield new Tool(
      'research_rewrite',
      'Rewrite a piece of research',
      'Changes a piece of research in place. Give the `revision` research_get answered when you read it: if a person or another seat rewrote the piece since, this is refused and nothing is saved, so read it again and make your change to what it says now. Give each part that changes, whole; a part left out stays as it was. What a part said before is not kept.',
      [
        'id' => ['type' => 'integer', 'description' => 'The piece\'s id.'],
        'revision' => ['type' => 'integer', 'description' => 'The revision you read, from research_get.'],
      ] + $parts,
      ['id', 'revision'],
      FALSE,
      FALSE,
      static fn (Args $a, Seat $s): array => $c->research->rewrite($a->int('id'), $a->int('revision'), $given($a), $s),
    );
  }

}
