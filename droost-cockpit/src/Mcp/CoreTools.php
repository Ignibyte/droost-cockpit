<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Checkout;
use Droost\Cockpit\Domain\Knowledge;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Domain\Todos;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Spec;
use Droost\Cockpit\Extension\ToolProviderInterface;
use Droost\Cockpit\Support\Time;

/**
 * The cockpit's own tools: what a desktop app or an agent can do through MCP.
 *
 * Every seat sees the tools that read. A manager's seat also sees the ones
 * that are a person's to use: moving a ticket, ordering the queue, handing
 * a ticket to a seat, answering a question, approving a spec, adding a
 * project, crossing a to-do off. An agent's seat is not shown those, and is
 * refused should it call one by name.
 *
 * Whatever a page lets a person do, a tool here or a command does too, but
 * for what stays a person's: Web\Actions is the check, and its list says
 * what those are and why.
 *
 * A tool that only reads says so (readOnlyHint), so a desktop app can let
 * it run without asking the person each time; the ones that write are the
 * ones it asks about.
 */
final class CoreTools implements ToolProviderInterface {

  public function __construct(
    private readonly Cockpit $cockpit,
    private readonly Checkout $checkout,
  ) {}

  /**
   * Where these stand among the providers: first, so another may replace one.
   */
  public static function priority(): int {
    return 100;
  }

  /**
   * {@inheritdoc}
   */
  public function tools(): iterable {
    foreach ($this->catalog() as $name => $tool) {
      yield new Tool($name, $tool['title'], $tool['description'], $tool['properties'], $tool['required'], $tool['reads'], $tool['manager'], $tool['run'], $tool['refusal'] ?? '');
    }
  }

  /**
   * Builds the catalog.
   *
   * @return array<string, array{title: string, description: string, properties: array<string, array<string, mixed>>, required: list<string>, reads: bool, manager: bool, run: \Closure(Args, Seat): array<array-key, mixed>, refusal?: string}>
   *   The tools.
   */
  private function catalog(): array {
    $c = $this->cockpit;
    $checkout = $this->checkout;
    $project = [
      'type' => 'string',
      'description' => 'The project\'s slug. Leave it out when your seat is bound to one project, or the cockpit has only one.',
    ];
    $ticket = ['type' => 'string', 'description' => 'The ticket\'s id, e.g. TICKET-12.'];
    $states = implode(', ', Tickets::STATES);
    $pid = static fn (Args $a, Seat $s): int => $c->projectFor($s, $a->optionalString('project'));

    $tools = [];

    $tools['cockpit_overview'] = [
      'title' => 'Cockpit overview',
      'description' => 'Start here. Every project you can see with its ticket counts by state, the runs under way (ticket, seat, phase, failing gates), the questions agents are waiting on a person to answer, and the seats and what each holds.',
      'properties' => [],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->overview($s),
    ];

    $tools['cockpit_check'] = [
      'title' => 'Check on the agents',
      'description' => 'One look for the person, and the tool to call when they ask for an update or how things are going. What waits on them, the oldest first (a question or an approval an agent\'s session asks, a session the cockpit paused or thinks is stuck, an agent whose checkout is not fit to start in, a ready ticket that may not start and what it is missing, a ticket in review), each with what to do about it; what every agent is doing now and what it has cost; each project\'s queue in one line; and `over_all`, the cockpit\'s limits over all projects (`at_once`, 0 for no limit; `day_budget_usd`, null for no limit), how many tickets are being worked and what today has cost over all projects, and `stopped`, why no queue starts a ticket because of those limits, or null. Only an admin sets those limits, on the Dashboard. It answers with `as_of`: give that back as `since` on the next look and each thing is marked new or not, the ticket moves since then are listed, and `nothing_new` says when there is nothing to tell. It only reads.',
      'properties' => [
        'since' => [
          'type' => 'string',
          'description' => 'The `as_of` of your last look. Leave it out for a first look.',
        ],
        'project' => array_merge($project, ['description' => 'One project only. Leave it out for every project you can see.']),
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->lookout->look($s, $a->optionalString('since'), $a->optionalString('project')),
    ];

    $tools['project_get'] = [
      'title' => 'Read a project',
      'description' => 'One project: what it is, where its code is, its facts (stack, versions, conventions), its ticket counts and the documents it has sent (AGENTS.md, its droost wiki, its lever file). Read a document with document_read.',
      'properties' => ['project' => $project],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $id = $pid($a, $s);
        return $c->projects->get($c->projects->slug($id)) + ['documents' => $c->knowledge->documents($id)];
      },
    ];

    $tools['project_create'] = [
      'title' => 'Add a project',
      'description' => 'Adds a project to the cockpit. Its agents then need a seat, which a person makes from a terminal (`cockpit seat:add`), since a seat\'s token is shown once and should not pass through a chat.',
      'properties' => [
        'slug' => ['type' => 'string', 'description' => 'Short name: lower case letters, digits, dashes.'],
        'name' => ['type' => 'string', 'description' => 'Its name as a person reads it.'],
        'description' => ['type' => 'string', 'description' => 'What the project is.'],
        'repo' => ['type' => 'string', 'description' => 'Where its code is: a path or a URL.'],
        'ticket_prefix' => ['type' => 'string', 'description' => 'What its ticket ids start with. Default TICKET.'],
      ],
      'required' => ['slug'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->projects->create(
        $a->string('slug'),
        $a->optionalString('name') ?? '',
        $a->optionalString('description') ?? '',
        $a->optionalString('repo') ?? '',
        $a->optionalString('ticket_prefix') ?? 'TICKET',
        $s,
      ),
    ];

    $tools['project_update'] = [
      'title' => 'Update a project',
      'description' => 'Changes a project\'s name, description or repo, or merges keys into its facts (a null value removes a key). Facts are short and structured, e.g. {"drupal": "11.4", "theme": "droost_theme"}; longer knowledge goes in knowledge_add.',
      'properties' => [
        'project' => $project,
        'name' => ['type' => 'string'],
        'description' => ['type' => 'string'],
        'repo' => ['type' => 'string'],
        'facts' => [
          'type' => 'object',
          'description' => 'Keys to set; null removes one.',
          'additionalProperties' => TRUE,
        ],
      ],
      'required' => [],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->projects->update($c->projects->slug($pid($a, $s)), array_filter([
        'name' => $a->optionalString('name'),
        'description' => $a->optionalString('description'),
        'repo' => $a->optionalString('repo'),
        'facts' => $a->optionalObject('facts'),
      ], static fn (mixed $v): bool => $v !== NULL)),
    ];

    $tools['ticket_list'] = [
      'title' => 'List tickets',
      'description' => 'A project\'s tickets in the queue\'s order (priority, then number), without their text. Filter by state (' . $states . '), by the seat that holds them (`none` for unheld), or by words.',
      'properties' => [
        'project' => $project,
        'status' => ['type' => 'string', 'enum' => Tickets::STATES],
        'assignee' => ['type' => 'string', 'description' => 'A seat\'s name, or `none`.'],
        'text' => ['type' => 'string', 'description' => 'Words the title or text holds.'],
        'limit' => ['type' => 'integer', 'description' => 'At most this many. Default 100.'],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $tickets = [];
        foreach ($c->tickets->list($pid($a, $s), $a->optionalString('status'), $a->optionalString('assignee'), $a->optionalString('text'), $a->optionalInt('limit') ?? 100) as $item) {
          unset($item['body'], $item['extra'], $item['created_at']);
          $tickets[] = $item;
        }
        return ['tickets' => $tickets];
      },
    ];

    $tools['ticket_get'] = [
      'title' => 'Read a ticket',
      'description' => 'One ticket, whole: its text, who holds it, what happened to it (moves, comments, claims) and its runs.',
      'properties' => ['project' => $project, 'ticket' => $ticket],
      'required' => ['ticket'],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $id = $pid($a, $s);
        $key = $a->string('ticket');
        $runs = [];
        foreach ($c->runs->list($id, NULL, $key, 10) as $run) {
          unset($run['levers'], $run['outcome']);
          $runs[] = $run;
        }
        return $c->tickets->get($id, $key) + ['history' => $c->tickets->history($id, $key), 'runs' => $runs];
      },
    ];

    $tools['ticket_create'] = [
      'title' => 'File a ticket',
      'description' => 'Files a ticket in backlog. Write the body as the agent that will build it needs it: what is wanted and why, what done looks like, and what is out of scope. A manager then moves it to ready.',
      'properties' => [
        'project' => $project,
        'title' => ['type' => 'string'],
        'type' => ['type' => 'string', 'description' => 'feature, bug, chore, spike or docs.'],
        'body' => ['type' => 'string', 'description' => 'The ticket\'s text, Markdown.'],
        'priority' => ['type' => 'integer', 'description' => 'Higher is sooner; default 0. A manager\'s to set.'],
        'spec' => [
          'type' => 'string',
          'description' => 'The short name of the spec it builds (spec_list), when it builds one.',
        ],
      ],
      'required' => ['title', 'type'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $id = $pid($a, $s);
        $spec = $a->optionalString('spec');
        $linked = $spec === NULL || trim($spec) === '' ? NULL : $c->specs->entity($id, $spec);
        $ticket = $c->tickets->create($id, $a->string('title'), $a->string('type'), $a->optionalString('body') ?? '', $s, $s->isManager() ? ($a->optionalInt('priority') ?? 0) : 0);
        return $linked === NULL ? $ticket : $c->tickets->linkSpec($id, self::key($ticket), $linked, $s);
      },
    ];

    $tools['ticket_update'] = [
      'title' => 'Edit a ticket',
      'description' => 'Changes a ticket\'s title, type, text or extra fields. A manager also sets its priority (higher is sooner) and what it waits on. An agent edits a ticket only while it is in backlog or ready; after that it comments.',
      'properties' => [
        'project' => $project,
        'ticket' => $ticket,
        'title' => ['type' => 'string'],
        'type' => ['type' => 'string'],
        'body' => ['type' => 'string', 'description' => 'The whole new text.'],
        'priority' => ['type' => 'integer'],
        'waits_on' => [
          'type' => 'array',
          'items' => ['type' => 'string'],
          'description' => 'The ids of the tickets that have to be done before an agent starts this one; an empty list for none. A manager\'s to set.',
        ],
        'extra' => [
          'type' => 'object',
          'description' => 'Keys to set; null removes one.',
          'additionalProperties' => TRUE,
        ],
        'spec' => [
          'type' => 'string',
          'description' => 'The short name of the spec it builds; an empty string for none.',
        ],
      ],
      'required' => ['ticket'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $id = $pid($a, $s);
        $key = $a->string('ticket');
        $changes = array_filter([
          'title' => $a->optionalString('title'),
          'type' => $a->optionalString('type'),
          'body' => $a->optionalString('body'),
          'priority' => $a->optionalInt('priority'),
          'waits_on' => $a->has('waits_on') ? $a->strings('waits_on') : NULL,
          'extra' => $a->optionalObject('extra'),
        ], static fn (mixed $v): bool => $v !== NULL);
        $spec = $a->optionalString('spec');
        if ($spec === NULL) {
          return $c->tickets->update($id, $key, $changes, $s);
        }
        if ($changes !== []) {
          $c->tickets->update($id, $key, $changes, $s);
        }
        return $c->tickets->linkSpec($id, $key, trim($spec) === '' ? NULL : $c->specs->entity($id, $spec), $s);
      },
    ];

    $tools['ticket_move'] = [
      'title' => 'Move a ticket',
      'description' => 'Moves a ticket to another state, on the person\'s word: backlog to ready (triage), review to done (accept), review to in_progress (rework), done to ready (reopen), ready to backlog, in_progress to ready (the run was given up). A run moves its own ticket to in_progress and to review, so those two are seldom yours to make. Ask the person before accepting a ticket as done.',
      'properties' => [
        'project' => $project,
        'ticket' => $ticket,
        'to' => ['type' => 'string', 'enum' => Tickets::STATES],
        'reason' => ['type' => 'string', 'description' => 'Why, for the ticket\'s log.'],
      ],
      'required' => ['ticket', 'to'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->tickets->move($pid($a, $s), $a->string('ticket'), $a->string('to'), $s, $a->optionalString('reason') ?? ''),
    ];

    $tools['ticket_comment'] = [
      'title' => 'Comment on a ticket',
      'description' => 'Adds a comment to a ticket\'s log: a finding, a decision, a note for whoever picks it up next.',
      'properties' => ['project' => $project, 'ticket' => $ticket, 'text' => ['type' => 'string']],
      'required' => ['ticket', 'text'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $id = $pid($a, $s);
        $key = $a->string('ticket');
        $c->tickets->comment($id, $key, $a->string('text'), $s);
        return ['ticket' => $key, 'history' => array_slice($c->tickets->history($id, $key), -5)];
      },
    ];

    $tools['ticket_assign'] = [
      'title' => 'Hand a ticket to a seat',
      'description' => 'Gives a ticket to an agent\'s seat, or takes it back (no seat). The agent sees it with ticket_mine and starts it with `droost run --ticket=<id>` in its project.',
      'properties' => [
        'project' => $project,
        'ticket' => $ticket,
        'seat' => [
          'type' => 'string',
          'description' => 'The seat\'s name (seat_list). Leave it out to take the ticket back.',
        ],
      ],
      'required' => ['ticket'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $name = $a->optionalString('seat');
        $to = NULL;
        if ($name !== NULL && trim($name) !== '') {
          $to = $c->seats->byName(trim($name));
          if ($to === NULL) {
            throw CockpitError::notFound(sprintf('no seat named %s.', $name));
          }
        }
        return $c->tickets->assign($pid($a, $s), $a->string('ticket'), $to, $s);
      },
    ];

    $tools['ticket_claim'] = [
      'title' => 'Take a ticket',
      'description' => 'Takes a ready ticket nobody holds for your seat: the one named, or with no ticket the next in the queue. Two seats asking at once never get the same one. Claiming does not move the ticket: run it in the project (`droost run --ticket=<id>`), and the run\'s events move it to in_progress and, when its gates pass, to review.',
      'properties' => ['project' => $project, 'ticket' => $ticket],
      'required' => [],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $claimed = $c->tickets->claim($pid($a, $s), $a->optionalString('ticket'), $s);
        return $claimed ?? [
          'ticket' => NULL,
          'note' => 'nothing is ready and unheld. A manager moves a ticket from backlog to ready.',
        ];
      },
    ];

    $tools['ticket_mine'] = [
      'title' => 'My tickets',
      'description' => 'The tickets your seat holds that are not done, in the queue\'s order.',
      'properties' => ['project' => $project],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $mine = array_filter($c->tickets->list($pid($a, $s), NULL, $s->name), static fn (array $t): bool => $t['status'] !== 'done');
        return ['tickets' => array_values($mine)];
      },
    ];

    $tools['ticket_release'] = [
      'title' => 'Let go of a ticket',
      'description' => 'Gives a ticket you hold back to the queue, with why. A manager can release any seat\'s.',
      'properties' => ['project' => $project, 'ticket' => $ticket, 'reason' => ['type' => 'string']],
      'required' => ['ticket'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->tickets->release($pid($a, $s), $a->string('ticket'), $s, $a->optionalString('reason') ?? ''),
    ];

    $tools['run_list'] = [
      'title' => 'List runs',
      'description' => 'A project\'s droost runs, newest first: the ticket, the seat, where the run is (phase, attempts, the gates failing now) and how it ended. status: active (running or waiting on a person), running, waiting, completed, reset, abandoned.',
      'properties' => [
        'project' => $project,
        'status' => ['type' => 'string', 'enum' => ['active', 'running', 'waiting', 'completed', 'reset', 'abandoned']],
        'ticket' => $ticket,
        'limit' => ['type' => 'integer', 'description' => 'Default 20.'],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $runs = [];
        foreach ($c->runs->list($pid($a, $s), $a->optionalString('status'), $a->optionalString('ticket'), $a->optionalInt('limit') ?? 20) as $run) {
          unset($run['levers'], $run['outcome']);
          $runs[] = $run;
        }
        return ['runs' => $runs];
      },
    ];

    $tools['run_get'] = [
      'title' => 'Read a run',
      'description' => 'One run and its events in order, one line each: phases begun and ended, each attempt and the gates that failed in it, questions, follow-ups. With payloads, each event\'s whole record (gate findings and all), which is long.',
      'properties' => [
        'project' => $project,
        'run' => ['type' => 'string', 'description' => 'The run\'s id.'],
        'payloads' => ['type' => 'boolean', 'description' => 'Whole event payloads. Default false.'],
        'limit' => ['type' => 'integer', 'description' => 'The latest this many events. Default 100.'],
      ],
      'required' => ['run'],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->runs->get($pid($a, $s), $a->string('run'), $a->bool('payloads'), $a->optionalInt('limit') ?? 100),
    ];

    $tools['question_list'] = [
      'title' => 'List questions',
      'description' => 'What agents have asked a person: a run paused on a decision, or an intake\'s questions about a design. Each has its options and, when the agent gave one, the index of the option it recommends. status: open (default), answered, all.',
      'properties' => [
        'project' => array_merge($project, ['description' => 'One project\'s questions. A manager bound to no project leaves it out for every project\'s.']),
        'status' => ['type' => 'string', 'enum' => ['open', 'answered', 'all']],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $id = $c->scope($s, $a->optionalString('project'));
        return ['questions' => $c->runs->questions($id, $a->optionalString('status') ?? 'open')];
      },
    ];

    $tools['question_answer'] = [
      'title' => 'Answer a question',
      'description' => 'Records the person\'s answer to a question an agent asked. Show the person the question and its options and give THEIR answer in their words or the option they chose: never answer for them. The answer goes to the project, where the run takes it up.',
      'properties' => [
        'question' => [
          'type' => 'integer',
          'description' => 'The question\'s id, from question_list or cockpit_overview.',
        ],
        'answer' => [
          'type' => 'string',
          'description' => 'The person\'s answer: one of the options, or their own words.',
        ],
      ],
      'required' => ['question', 'answer'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->runs->answer($a->int('question'), $a->string('answer'), $s),
    ];

    $tools['knowledge_search'] = [
      'title' => 'Search what the cockpit knows',
      'description' => 'Finds entries seats and people wrote down (facts, decisions, runbooks, notes), the specs, and the documents projects sent (AGENTS.md, droost wiki, lever file) by their words. Search before deciding how to do something in a project: another seat may have learned it already. With no query, the latest entries.',
      'properties' => [
        'query' => ['type' => 'string'],
        'project' => array_merge($project, ['description' => 'Search one project (and what is known cockpit-wide).']),
        'kind' => ['type' => 'string', 'enum' => array_merge(Knowledge::KINDS, ['document', 'spec'])],
        'limit' => ['type' => 'integer', 'description' => 'Default 20.'],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $id = $c->scope($s, $a->optionalString('project'));
        return ['found' => $c->knowledge->search($a->optionalString('query') ?? '', $id, $a->optionalString('kind'), $a->optionalInt('limit') ?? 20)];
      },
    ];

    $tools['knowledge_get'] = [
      'title' => 'Read an entry',
      'description' => 'One knowledge entry, whole, by the id knowledge_search gave.',
      'properties' => ['id' => ['type' => 'integer']],
      'required' => ['id'],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $entry = $c->knowledge->get($a->int('id'));
        if (is_string($entry['project']) && !$s->mayUse($c->projects->id($entry['project']))) {
          throw CockpitError::notFound(sprintf('no entry %d.', $a->int('id')));
        }
        return $entry;
      },
    ];

    $tools['knowledge_add'] = [
      'title' => 'Write down what was learned',
      'description' => 'Adds an entry every seat can find: a fact about a project (where something lives, how it is built), a decision and its reason, a runbook (the steps that worked), or a note. A spec is written with spec_save. Write it for a reader with none of your context. To correct an older entry, pass its id as supersedes: the old one stays and points to this one. Never put a secret or a token in an entry.',
      'properties' => [
        'kind' => ['type' => 'string', 'enum' => Knowledge::KINDS],
        'title' => ['type' => 'string', 'description' => 'One line that says what the entry holds.'],
        'body' => ['type' => 'string', 'description' => 'The entry, Markdown.'],
        'tags' => ['type' => 'string', 'description' => 'Words to find it by, comma-separated.'],
        'project' => array_merge($project, ['description' => 'The project it is about. A manager bound to no project leaves it out for an entry about every project.']),
        'supersedes' => ['type' => 'integer', 'description' => 'The id of an entry this one replaces.'],
      ],
      'required' => ['kind', 'title', 'body'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $slug = $a->optionalString('project');
        $id = ($slug === NULL || trim($slug) === '') && $s->project === NULL ? NULL : $pid($a, $s);
        return $c->knowledge->add($id, $a->string('kind'), $a->string('title'), $a->string('body'), $a->optionalString('tags') ?? '', $s->name, $a->optionalInt('supersedes'));
      },
    ];

    $pad = static fn (Args $a): string => $a->has('body') ? ($a->optionalString('body') ?? '') : $a->string('body');

    $tools['scratchpad_list'] = [
      'title' => 'List scratchpads',
      'description' => 'The scratchpads you reach, the newest written first, without their text: working documents in Markdown that a seat writes for the people and a person can edit (a status write-up, a comparison, a plan to read). Each has its title, summary, source, who wrote it and its revision. `current` is the id of the newest, the one the Scratchpad page opens. Read one with scratchpad_get.',
      'properties' => [
        'project' => array_merge($project, ['description' => 'One project\'s scratchpads and those of every project. Leave it out for all you reach.']),
        'limit' => ['type' => 'integer', 'description' => 'Default 20.'],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $slug = $a->optionalString('project');
        $pads = $c->scratchpads->latest($s, $slug === NULL || trim($slug) === '' ? NULL : $pid($a, $s), $a->optionalInt('limit') ?? 20);
        return ['current' => $pads[0]['id'] ?? NULL, 'scratchpads' => $pads];
      },
    ];

    $tools['scratchpad_get'] = [
      'title' => 'Read a scratchpad',
      'description' => 'One scratchpad, whole: its text in Markdown, and its `revision`, which scratchpad_rewrite must be given. With no id, the current scratchpad: the newest you reach. A person may have edited it since a seat wrote it, so read it again before rewriting it.',
      'properties' => [
        'id' => [
          'type' => 'integer',
          'description' => 'The scratchpad\'s id (scratchpad_list). Leave it out for the current one.',
        ],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $current = $c->scratchpads->current($s);
        $id = $a->optionalInt('id') ?? $current?->id;
        if ($id === NULL) {
          throw CockpitError::notFound('there is no scratchpad yet: scratchpad_write writes one.');
        }
        return $c->scratchpads->get($id, $s) + ['current' => $id === $current?->id];
      },
    ];

    $tools['scratchpad_write'] = [
      'title' => 'Write a new scratchpad',
      'description' => 'Writes a new scratchpad, which becomes the current one: a working document for the people to read and edit on the Scratchpad page. Use it for something long that will be read as a whole and revised: where a piece of work stands, a comparison, a plan. A short fact, decision or runbook goes in knowledge_add, and what is to be built in spec_save. To change one that is there, use scratchpad_rewrite. Never put a secret or a token in one.',
      'properties' => [
        'title' => ['type' => 'string', 'description' => 'One line, at most 120 characters.'],
        'body' => ['type' => 'string', 'description' => 'The document, Markdown. At most 500,000 characters.'],
        'summary' => [
          'type' => 'string',
          'description' => 'What it holds, in a sentence or two. At most 400 characters.',
        ],
        'source' => [
          'type' => 'string',
          'description' => 'One line: where its content came from and how old that is. At most 255 characters.',
        ],
        'project' => array_merge($project, ['description' => 'The project it is about. A manager bound to no project leaves it out for a scratchpad about every project.']),
      ],
      'required' => ['title', 'body'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid, $pad): array {
        $slug = $a->optionalString('project');
        $id = ($slug === NULL || trim($slug) === '') && $s->project === NULL ? NULL : $pid($a, $s);
        return $c->scratchpads->write($id, $a->string('title'), $a->optionalString('summary') ?? '', $a->optionalString('source') ?? '', $pad($a), $s);
      },
    ];

    $tools['scratchpad_rewrite'] = [
      'title' => 'Rewrite a scratchpad',
      'description' => 'Replaces a scratchpad\'s text in place (give the whole new text). Give the `revision` scratchpad_get answered when you read it: if a person or another seat rewrote it since, this is refused and nothing is saved, so read it again and make your change to what it says now. A title, summary or source left out stays as it was. The text it had before is not kept.',
      'properties' => [
        'id' => ['type' => 'integer', 'description' => 'The scratchpad\'s id.'],
        'revision' => ['type' => 'integer', 'description' => 'The revision you read, from scratchpad_get.'],
        'body' => ['type' => 'string', 'description' => 'The whole new text, Markdown. At most 500,000 characters.'],
        'title' => ['type' => 'string', 'description' => 'A new title. One line, at most 120 characters.'],
        'summary' => ['type' => 'string', 'description' => 'A new summary. At most 400 characters.'],
        'source' => ['type' => 'string', 'description' => 'A new source line. At most 255 characters.'],
      ],
      'required' => ['id', 'revision', 'body'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->scratchpads->rewrite($a->int('id'), $a->int('revision'), $a->optionalString('title'), $a->optionalString('summary'), $a->optionalString('source'), $pad($a), $s),
    ];

    $tools['todo_list'] = [
      'title' => 'List to-dos',
      'description' => 'The to-do list you reach: what a person must do or decide, and reminders with a time. `open` has the open ones, those with a time due first, soonest first; `done` has the ones a person crossed off in the last 7 days, newest first; `older` counts the crossed off ones left out. Each has `overdue`: it is open and its time due is past. Times are UTC. Read it before adding one, so nothing is written down twice.',
      'properties' => [
        'project' => array_merge($project, ['description' => 'One project\'s to-dos and those of every project. Leave it out for all you reach.']),
        'tag' => ['type' => 'string', 'description' => 'Only those with this tag.'],
        'all' => [
          'type' => 'boolean',
          'description' => 'true for every crossed off one, and not only the last 7 days\'.',
        ],
        'due_within' => [
          'type' => 'integer',
          'description' => 'Only the open ones due at or before now plus this many minutes: 0 for what is due or overdue now, 1440 for the next day.',
        ],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $slug = $a->optionalString('project');
        return $c->todos->listing($s, $slug === NULL || trim($slug) === '' ? NULL : $pid($a, $s), $a->optionalString('tag'), $a->bool('all'), $a->optionalInt('due_within'));
      },
    ];

    $tools['todo_add'] = [
      'title' => 'Add a to-do',
      'description' => 'Writes a to-do down for the people: something a person must do or decide, or a reminder with a time. A short title, the detail and any link in the description. A person crosses it off on the To-do page; you do not. Work for an agent is a ticket (ticket_create), and a question a run waits on is asked in the run. Never put a secret or a token in one.',
      'properties' => [
        'title' => ['type' => 'string', 'description' => 'One line, at most 200 characters.'],
        'description' => ['type' => 'string', 'description' => 'The detail, Markdown. At most 20,000 characters.'],
        'due' => [
          'type' => 'string',
          'description' => 'When it is due: a date and time as 2026-12-31T17:00:00Z (UTC when it names no offset), a date alone as 2026-12-31 (09:00 UTC that day), or a number and m, h or d from now, as 90m, 2h, 3d.',
        ],
        'tags' => [
          'type' => 'array',
          'items' => ['type' => 'string'],
          'description' => 'At most 10, each at most 40 characters, with no comma.',
        ],
        'project' => array_merge($project, ['description' => 'The project it is about. A manager bound to no project leaves it out for a to-do about every project.']),
      ],
      'required' => ['title'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $slug = $a->optionalString('project');
        $id = ($slug === NULL || trim($slug) === '') && $s->project === NULL ? NULL : $pid($a, $s);
        return $c->todos->add($id, $a->string('title'), $a->optionalString('description') ?? '', $a->optionalString('due') ?? '', $a->strings('tags'), $s);
      },
    ];

    $tools['todo_edit'] = [
      'title' => 'Edit a to-do',
      'description' => 'Changes a to-do\'s title, description, time due or tags. What is left out stays as it was; an empty `due` clears the time, and an empty list of `tags` clears them. It does not cross it off: that is a person\'s.',
      'properties' => [
        'id' => ['type' => 'integer', 'description' => 'The to-do\'s id (todo_list).'],
        'title' => ['type' => 'string', 'description' => 'A new title. One line, at most 200 characters.'],
        'description' => [
          'type' => 'string',
          'description' => 'A new description, Markdown. At most 20,000 characters.',
        ],
        'due' => [
          'type' => 'string',
          'description' => 'A new time due, as todo_add reads one; an empty string for no time.',
        ],
        'tags' => [
          'type' => 'array',
          'items' => ['type' => 'string'],
          'description' => 'The tags it has from now on; an empty list for none.',
        ],
      ],
      'required' => ['id'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->todos->edit(
        $a->int('id'),
        $a->optionalString('title'),
        $a->optionalString('description'),
        $a->has('due') ? ($a->optionalString('due') ?? '') : NULL,
        $a->has('tags') ? $a->strings('tags') : NULL,
        $s,
      ),
    ];

    $tools['todo_done'] = [
      'title' => 'Cross a to-do off',
      'description' => 'Crosses a to-do off, on the person\'s word: use it when they say it is done, and not because it looks done. One that is crossed off stays as it is, with the time it was first crossed off.',
      'properties' => ['id' => ['type' => 'integer', 'description' => 'The to-do\'s id (todo_list).']],
      'required' => ['id'],
      'reads' => FALSE,
      'manager' => TRUE,
      'refusal' => Todos::A_PERSONS,
      'run' => static fn (Args $a, Seat $s): array => $c->todos->done($a->int('id'), $s),
    ];

    $tools['todo_reopen'] = [
      'title' => 'Put a to-do back',
      'description' => 'Puts a crossed off to-do back on the list as open, on the person\'s word. An open one stays as it is.',
      'properties' => ['id' => ['type' => 'integer', 'description' => 'The to-do\'s id (todo_list).']],
      'required' => ['id'],
      'reads' => FALSE,
      'manager' => TRUE,
      'refusal' => Todos::A_PERSONS,
      'run' => static fn (Args $a, Seat $s): array => $c->todos->reopen($a->int('id'), $s),
    ];

    $tools['document_read'] = [
      'title' => 'Read a project document',
      'description' => 'The text of a document a project sent, by its path (project_get lists them): AGENTS.md, droost/wiki/site.md, droost/droost.yml and the like. It is the project\'s own account of itself, as of when it was last sent.',
      'properties' => ['project' => $project, 'path' => ['type' => 'string']],
      'required' => ['path'],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->knowledge->document($pid($a, $s), $a->string('path')),
    ];

    $tools['seat_list'] = [
      'title' => 'List seats',
      'description' => 'The seats: each agent and desktop app that talks to the cockpit, its role, its project, when it was last seen and the tickets it holds; and for an agent\'s seat which agent its supervisor starts and what one session may cost in US dollars (session_budget_usd; null is no limit).',
      'properties' => ['project' => $project],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        return ['seats' => $c->seatsFor($s, $c->scope($s, $a->optionalString('project')))];
      },
    ];

    $spec = ['type' => 'string', 'description' => 'The spec\'s short name, e.g. news-listing (spec_list).'];

    $tools['spec_list'] = [
      'title' => 'List specs',
      'description' => 'A project\'s specs, the latest changed first, without their text: what is to be built, in words. Each says whether it is a draft or approved and which revision a person approved.',
      'properties' => [
        'project' => $project,
        'retired' => ['type' => 'boolean', 'description' => 'The retired ones too. Default false.'],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => ['specs' => $c->specs->list($pid($a, $s), $a->bool('retired'))],
    ];

    $tools['spec_get'] = [
      'title' => 'Read a spec',
      'description' => 'One spec, whole: its text, its state, its revisions (who wrote each, and whether a person did) and the tickets that build it. With revision, its text as it stood then. Build from the approved revision: when the latest is a draft, say so and ask.',
      'properties' => [
        'project' => $project,
        'spec' => $spec,
        'revision' => ['type' => 'integer', 'description' => 'One revision\'s text. Default the latest.'],
      ],
      'required' => ['spec'],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->specs->get($pid($a, $s), $a->string('spec'), $a->optionalInt('revision')),
    ];

    $tools['spec_save'] = [
      'title' => 'Write a spec',
      'description' => 'Writes a new spec, or a new revision of one (give the whole new text). Every revision is kept, and a spec that changes is a draft again until a person approves it. Write what is wanted and why, what done looks like, and what is out of scope.',
      'properties' => [
        'project' => $project,
        'spec' => array_merge($spec, ['description' => 'The spec\'s short name. Leave it out for a new spec, and one is made from the title.']),
        'title' => ['type' => 'string', 'description' => 'Its title. Needed for a new spec.'],
        'body' => ['type' => 'string', 'description' => 'The whole text, Markdown.'],
        'note' => ['type' => 'string', 'description' => 'What changed, in a line.'],
      ],
      'required' => ['body'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->specs->save($pid($a, $s), $a->optionalString('spec') ?? '', $a->optionalString('title') ?? '', $a->string('body'), $s, $a->optionalString('note') ?? ''),
    ];

    $tools['spec_mark'] = [
      'title' => 'Approve or retire a spec',
      'description' => 'Changes a spec\'s state on the person\'s word: approved (its latest revision is what gets built), retired, or draft. Show the person the spec first and ask: never approve one for them.',
      'properties' => [
        'project' => $project,
        'spec' => $spec,
        'status' => ['type' => 'string', 'enum' => Spec::STATES],
      ],
      'required' => ['spec', 'status'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->specs->mark($pid($a, $s), $a->string('spec'), $a->string('status'), $s),
    ];

    $tools['ticket_diff'] = [
      'title' => 'Read a ticket\'s diff',
      'description' => 'The change a ticket\'s work has made to the code, as the project last sent it: how many files and lines, and with text the unified diff itself, which can be long.',
      'properties' => [
        'project' => $project,
        'ticket' => $ticket,
        'text' => ['type' => 'boolean', 'description' => 'The diff\'s text too. Default false.'],
      ],
      'required' => ['ticket'],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $diff = $c->tickets->diff($c->tickets->entity($pid($a, $s), $a->string('ticket')));
        if ($diff === NULL) {
          return [
            'ticket' => $a->string('ticket'),
            'diff' => NULL,
            'note' => 'the project has sent no diff for this ticket.',
          ];
        }
        return [
          'ticket' => $a->string('ticket'),
          'base' => $diff->base,
          'head' => $diff->head,
          'files' => $diff->files,
          'additions' => $diff->additions,
          'deletions' => $diff->deletions,
          'truncated' => $diff->truncated,
          'sent_by' => $diff->sentBy,
          'at' => Time::text($diff->at),
        ] + ($a->bool('text') ? ['diff' => $diff->body] : []);
      },
    ];

    $tools['ticket_diff_read'] = [
      'title' => 'Read a ticket\'s diff from the checkout',
      'description' => 'Reads the cockpit\'s own checkout of the project now, measured against a base, and keeps the result as the ticket\'s diff in place of the one it had: what the button on a ticket\'s Diff tab does. With HEAD it is the change not yet committed; with a branch, everything since that branch. Only a cockpit that runs beside its project has a checkout to read; one that stands alone is sent diffs by the project, and says so here. Answers the diff\'s numbers; read it with ticket_diff.',
      'properties' => [
        'project' => $project,
        'ticket' => $ticket,
        'base' => [
          'type' => 'string',
          'description' => 'What the change is measured from: a branch, a tag or a commit, e.g. main, v1.2, HEAD~3. Default HEAD.',
        ],
      ],
      'required' => ['ticket'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid, $checkout): array {
        $id = $pid($a, $s);
        // The ticket is looked up first: an id the project lacks is refused
        // before git is asked anything.
        $key = self::key($c->tickets->get($id, $a->string('ticket')));
        $base = trim($a->optionalString('base') ?? '');
        $base = $base === '' ? 'HEAD' : $base;
        $read = $checkout->diff($base);
        return ['ticket' => $key, 'base' => $base, 'head' => $read['head']] + $c->tickets->putDiff($id, $key, $read['diff'], $base, $read['head'], $s);
      },
    ];

    $tools['seat_report'] = [
      'title' => 'Say what you are doing',
      'description' => 'Tells the cockpit what your seat is doing, so the person sees it on the agents page: idle, working (on what), waiting (for an answer), blocked (on what), stopping. Say so when it changes.',
      'properties' => [
        'state' => ['type' => 'string', 'enum' => Seats::STATES],
        'note' => ['type' => 'string', 'description' => 'One line: the ticket, the phase, what you wait for.'],
      ],
      'required' => ['state'],
      'reads' => FALSE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $c->seats->report($s, $a->string('state'), $a->optionalString('note') ?? '');
        return ['seat' => $s->name, 'state' => $s->state, 'note' => $s->stateNote];
      },
    ];

    $tools['session_list'] = [
      'title' => 'List agent sessions',
      'description' => 'The agent sessions a supervisor hosts: the seat, the ticket, whether each is running, waiting on a person, idle, paused or ended, what the agent last said, and what it has cost. A session that is waiting has a request a person must answer (request_list). One the cockpit thinks is stuck says how under `stuck`: silent (its supervisor stopped), quiet (no step for a long while) or repeating (one step over and over; the cockpit paused it). Tell the person.',
      'properties' => [
        'project' => array_merge($project, ['description' => 'One project\'s sessions. A manager bound to no project leaves it out for every project\'s.']),
        'open' => ['type' => 'boolean', 'description' => 'Only the ones that have not ended. Default true.'],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $id = $c->scope($s, $a->optionalString('project'));
        return ['sessions' => array_map($c->sessions->shape(...), $c->sessions->entities($id, $a->bool('open', TRUE), NULL, NULL, 50))];
      },
    ];

    $tools['session_get'] = [
      'title' => 'Read an agent session',
      'description' => 'One agent session: how it stands, its journal in plain words (the latest entries), what it waits on, and what was asked and answered before. Tell the person about a session from its journal, in two or three plain sentences.',
      'properties' => ['session' => ['type' => 'integer', 'description' => 'The session\'s id, from session_list.']],
      'required' => ['session'],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $session = $c->sessions->entity($a->int('session'));
        if (!$s->mayUse($session->project->id)) {
          throw CockpitError::notFound(sprintf('no session %d.', $a->int('session')));
        }
        $journal = [];
        foreach (array_slice($c->sessions->entries($session, 'journal', 200), -20) as $entry) {
          $journal[] = ['at' => $entry->at, 'kind' => $entry->kind, 'plain' => $entry->body];
        }
        return $c->sessions->shape($session) + [
          'journal' => $journal,
          'requests' => array_map($c->sessions->requestShape(...), $c->sessions->requests($session, 20)),
        ];
      },
    ];

    $tools['request_list'] = [
      'title' => 'What sessions wait on',
      'description' => 'What agent sessions are waiting on a person for: a question the agent asked its human, with its options, or a step that needs approval. Show each to the person word for word, and give their answer with request_answer; they may also answer on the cockpit\'s Questions page. A question near to one that has an answer on record has, under `offers` (one for each question, null where there is none), the answer offered, the question on record, who recorded it and the words each question has that the other lacks. An offer is not an answer: show it to the person with the question, and give it only on their word.',
      'properties' => ['project' => array_merge($project, ['description' => 'One project\'s. A manager bound to no project leaves it out for every project\'s.'])],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $id = $c->scope($s, $a->optionalString('project'));
        return ['requests' => array_map($c->sessions->requestShape(...), $c->sessions->waiting($id))];
      },
    ];

    $tools['request_answer'] = [
      'title' => 'Answer what a session waits on',
      'description' => 'Records the person\'s answer to a session\'s request: for a question, one answer for each of its questions (an option\'s label as written, or their own words); for an approval, allow or deny. The answer goes into the agent\'s session as the human\'s, so show the person the request word for word and give only what THEY said, never your own choice. The cockpit records that it came through a seat. An answer offered from the record (request_list\'s `offers`) is given the same way, only when the person says to give it; the cockpit counts it as taken.',
      'properties' => [
        'request' => ['type' => 'integer', 'description' => 'The request\'s id, from request_list.'],
        'answers' => [
          'type' => 'array',
          'items' => ['type' => 'string'],
          'description' => 'For a question: one answer for each of its questions, in their order.',
        ],
        'remember' => [
          'type' => 'boolean',
          'description' => 'For a question, when the person says to keep the answer: puts it on record, so the same question in this project is answered with it from then on. Never for a question the workflow asks.',
        ],
        'decision' => ['type' => 'string', 'enum' => ['allow', 'deny'], 'description' => 'For an approval.'],
        'message' => ['type' => 'string', 'description' => 'For an approval: a word to the agent.'],
      ],
      'required' => ['request'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->sessions->answer($a->int('request'), [
        'answers' => $a->strings('answers'),
        'remember' => $a->bool('remember'),
        'decision' => $a->optionalString('decision') ?? '',
        'message' => $a->optionalString('message') ?? '',
      ], $s),
    ];

    $tools['request_overrule'] = [
      'title' => 'Say an answer from the record was wrong',
      'description' => 'Overrules, on the person\'s word, an answer a session\'s question was given from the record, or an answer on record a person was offered and gave: what the session\'s page does. Use it only when the person says that answer was wrong for that question, and give the right answer in THEIR words when they give one. An answer the record gave by itself comes off the record; one that was offered and taken stays on record for its own words and is counted as wrong for these. The agent is told, with the right answer when there is one. With record, the right answer goes on record for the question\'s words in its place (one question only, and never a question the workflow asks). A request that was answered by a person in their own words, or was overruled already, is refused.',
      'properties' => [
        'request' => ['type' => 'integer', 'description' => 'The request\'s id, from session_get.'],
        'right' => [
          'type' => 'string',
          'description' => 'The right answer, as the person said it. Leave it out to only take the wrong one off the record.',
        ],
        'record' => [
          'type' => 'boolean',
          'description' => 'When the person says to keep the right answer: puts it on record for this question. Default false.',
        ],
      ],
      'required' => ['request'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->sessions->overrule($a->int('request'), $a->optionalString('right') ?? '', $a->bool('record'), $s),
    ];

    $tools['queue_get'] = [
      'title' => 'Read the queue',
      'description' => 'A project\'s queue: in one line what starts next and why, or why nothing does; its limits (held, how many at once, what a day may cost) and what today has cost; who is at work; and the ready tickets in order, each with whether it may start and what it is missing. When the cockpit\'s limits over all projects keep anything from starting, the one line says so. Read this to answer "what is running, what is next, why is nothing happening".',
      'properties' => ['project' => $project],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static fn (Args $a, Seat $s): array => $c->queue->shape($c->projects->entity($pid($a, $s))),
    ];

    $tools['queue_place'] = [
      'title' => 'Arrange the queue',
      'description' => 'Places a ready ticket in the queue, on the person\'s word: top, up, down or bottom, or before another ready ticket (give its id). Answers the queue\'s new order. Agents start tickets in this order, passing over one that is missing something.',
      'properties' => [
        'project' => $project,
        'ticket' => ['type' => 'string', 'description' => 'The ready ticket to place.'],
        'where' => [
          'type' => 'string',
          'description' => 'top, up, down, bottom, or the id of the ready ticket to put it before.',
        ],
      ],
      'required' => ['ticket', 'where'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => ['queue' => $c->tickets->place($pid($a, $s), $a->string('ticket'), $a->string('where'), $s)],
    ];

    $tools['queue_limits'] = [
      'title' => 'Hold the queue, set its limits or what agents are first told',
      'description' => 'On the person\'s word: holds the queue (nothing new starts; what is being worked goes on) or releases it, and sets how many tickets agents work at once (0: one each agent, no other limit), and what a day\'s sessions may cost, in US dollars (0 or null: no limit). What one session may cost is not set here: it is a setting of the agent\'s seat (seat_list shows it), which an admin sets on the seat\'s page or with `cockpit seat:limit`.',
      'properties' => [
        'project' => $project,
        'held' => ['type' => 'boolean'],
        'at_once' => ['type' => 'integer'],
        'day_budget_usd' => ['type' => ['number', 'null']],
        'first_prompt' => [
          'type' => ['string', 'null'],
          'description' => 'What an agent is first told when the queue gives it a ticket. {ticket}, {title} and {body} are filled in from the ticket, and {ticket} has to be in it. Empty or null for the cockpit\'s own words. queue_get shows the words in use.',
        ],
      ],
      'required' => [],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $changes = [];
        if ($a->has('first_prompt')) {
          $changes['first_prompt'] = $a->optionalString('first_prompt');
        }
        if ($a->has('held')) {
          $changes['held'] = $a->bool('held');
        }
        if ($a->has('at_once')) {
          $changes['at_once'] = $a->int('at_once');
        }
        if ($a->has('day_budget_usd')) {
          $changes['day_budget_usd'] = $a->optionalNumber('day_budget_usd');
        }
        return $c->queue->setLimits($c->projects->entity($pid($a, $s)), $changes, $s);
      },
    ];

    $tools['record_list'] = [
      'title' => 'Answers on record',
      'description' => 'The answers a person put on record: when an agent\'s session asks the same question in the same project, the cockpit answers with it instead of asking the person again; a question near to it is offered it, for a person to give or not. Each says who recorded it, how often it was given and how often a person overruled it, and how often its offer was taken (offer_taken), turned down (offer_turned_down), and taken and later said to be wrong (offer_taken_wrong).',
      'properties' => [
        'project' => array_merge($project, ['description' => 'One project\'s. A manager bound to no project leaves it out for every project\'s.']),
        'retired' => ['type' => 'boolean', 'description' => 'The retired ones too. Default false.'],
      ],
      'required' => [],
      'reads' => TRUE,
      'manager' => FALSE,
      'run' => static function (Args $a, Seat $s) use ($c): array {
        $id = $c->scope($s, $a->optionalString('project'));
        return ['answers' => array_map($c->answers->shape(...), $c->answers->entities($id, $a->bool('retired')))];
      },
    ];

    $tools['record_save'] = [
      'title' => 'Put an answer on record',
      'description' => 'Puts an answer on record, on the person\'s word: the question as an agent asks it, word for word, and the person\'s answer (where the agent offers options, one of them). Only what THEY said. A question the workflow asks (a hold, a sign-off, an approval) is refused: those are a person\'s each time. With retire, takes one off the record instead (give its id).',
      'properties' => [
        'project' => $project,
        'question' => ['type' => 'string'],
        'answer' => ['type' => 'string'],
        'retire' => ['type' => 'integer', 'description' => 'The id of an answer on record to retire, from record_list.'],
      ],
      'required' => [],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static function (Args $a, Seat $s) use ($c, $pid): array {
        $retire = $a->optionalInt('retire');
        if ($retire !== NULL) {
          return $c->answers->shape($c->answers->retire($retire, $s));
        }
        return $c->answers->shape($c->answers->save($c->projects->entity($pid($a, $s)), $a->string('question'), $a->string('answer'), $s));
      },
    ];

    $tools['session_command'] = [
      'title' => 'Steer an agent session',
      'description' => 'Asks something of an agent session, on the person\'s word: message (text the agent reads at its next turn), pause (the agent lets go, so the person can work in the session by hand; session_get then shows how), resume (hands a paused session back; text says what the person changed), stop, mode (default, acceptEdits or auto: none skips permissions) or model.',
      'properties' => [
        'session' => ['type' => 'integer'],
        'type' => ['type' => 'string', 'enum' => ['message', 'pause', 'resume', 'stop', 'mode', 'model']],
        'text' => ['type' => 'string', 'description' => 'For message and resume.'],
        'reason' => ['type' => 'string', 'description' => 'For pause.'],
        'mode' => ['type' => 'string', 'enum' => ['default', 'acceptEdits', 'auto']],
        'model' => ['type' => 'string'],
      ],
      'required' => ['session', 'type'],
      'reads' => FALSE,
      'manager' => TRUE,
      'run' => static fn (Args $a, Seat $s): array => $c->sessions->command($a->int('session'), $a->string('type'), array_filter([
        'text' => $a->optionalString('text'),
        'reason' => $a->optionalString('reason'),
        'mode' => $a->optionalString('mode'),
        'model' => $a->optionalString('model'),
      ], static fn (?string $v): bool => $v !== NULL), $s),
    ];

    return $tools;
  }

  /**
   * A ticket's id out of its shape.
   *
   * @param array<string, mixed> $ticket
   *   The ticket.
   */
  private static function key(array $ticket): string {
    return is_string($ticket['id'] ?? NULL) ? $ticket['id'] : '';
  }

}
