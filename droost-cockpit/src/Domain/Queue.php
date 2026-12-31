<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\AgentSession;
use Droost\Cockpit\Entity\CockpitLimits;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Extension\ReadinessFinding;
use Droost\Cockpit\Support\Json;
use Droost\Cockpit\Support\Time;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The queue: which ready ticket an agent starts next, and whether it may.
 *
 * A person moves tickets to ready and arranges them; that is the plan they
 * approve. An agent's supervisor then asks the queue for work, and the queue
 * gives it the first ready ticket that passes its checks, as long as the
 * project's limits allow one more: how many at once, and what a day may
 * cost. The cockpit's own limits over all projects, set by an admin, hold
 * as well. Why nothing starts is always said in words.
 */
final class Queue {

  /**
   * What an agent is first told, where a project has not set its own words.
   *
   * It names no command and no path, so it holds in any project: the
   * project's own instructions say how work is started there. {ticket},
   * {title} and {body} are filled in from the ticket.
   */
  public const FIRST_PROMPT = <<<'TEXT'
    Work on ticket {ticket}: {title}

    {body}

    Before you change anything, read what this project says about how work is done here (AGENTS.md or CLAUDE.md in the checkout) and follow it. If the project uses droost, start its workflow for this ticket, so that the run is tied to {ticket}, and follow it through its phases. When you need a decision from a person, ask with AskUserQuestion.
    TEXT;

  /**
   * The longest a project's own first words may be, in characters.
   */
  public const FIRST_PROMPT_MOST = 4000;

  /**
   * The most tickets the cockpit may allow at once over all projects.
   */
  public const OVER_ALL_AT_ONCE_MOST = 500;

  /**
   * What is said to whoever sets a project's limit on one session's cost.
   */
  public const NO_RUN_BUDGET = 'a project has no limit on what one session may cost any more: it is a setting of the agent\'s seat, set by an admin on the seat\'s page or with `cockpit seat:limit <seat> <dollars>`.';

  /**
   * The most a day over all projects may be allowed to cost, in US dollars.
   */
  public const OVER_ALL_DAY_MOST = 1000000;

  /**
   * Constructs the queue.
   *
   * @param \Droost\Cockpit\Domain\Unit $unit
   *   The unit of work.
   * @param \Droost\Cockpit\Domain\Tickets $tickets
   *   The tickets.
   * @param \Droost\Cockpit\Domain\Sessions $sessions
   *   The sessions.
   * @param \Droost\Cockpit\Domain\Seats $seats
   *   The seats.
   * @param \Droost\Cockpit\Domain\Projects $projects
   *   The projects, for the limits over all of them.
   * @param iterable<\Droost\Cockpit\Extension\ReadinessCheckInterface> $checks
   *   What is looked at before a ticket starts.
   * @param \Droost\Cockpit\Domain\Extensions $extensions
   *   Which projects an extension that is for projects is on for.
   */
  public function __construct(
    private readonly Unit $unit,
    private readonly Tickets $tickets,
    private readonly Sessions $sessions,
    private readonly Seats $seats,
    private readonly Projects $projects,
    #[AutowireIterator('cockpit.readiness_check')]
    private readonly iterable $checks,
    private readonly Extensions $extensions,
  ) {}

  /**
   * What the checks find for a ticket.
   *
   * @return list<\Droost\Cockpit\Extension\ReadinessFinding>
   *   The findings, the ones that keep it from starting first.
   */
  public function readiness(Ticket $ticket): array {
    $findings = [];
    foreach ($this->checks as $check) {
      // An extension that is off for the ticket's project is not asked.
      if (!$this->extensions->asked($check, $ticket->project)) {
        continue;
      }
      $finding = $check->check($ticket);
      if ($finding !== NULL) {
        $findings[] = $finding;
      }
    }
    usort($findings, static fn (ReadinessFinding $a, ReadinessFinding $b): int => (int) $a->passes <=> (int) $b->passes);
    return $findings;
  }

  /**
   * Whether every check lets a ticket start.
   */
  public function passes(Ticket $ticket): bool {
    foreach ($this->readiness($ticket) as $finding) {
      if (!$finding->passes) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * A project's limits.
   *
   * @return array{held: bool, at_once: int, day_budget_usd: float|null, changed_by: string|null, changed_at: string|null, first_prompt: array{text: string, default: bool, set_by: string|null, set_at: string|null}}
   *   The limits, and what an agent is first told.
   */
  public function limits(Project $project): array {
    return [
      'held' => $project->queueHeld,
      'at_once' => $project->atOnce,
      'day_budget_usd' => $project->dayBudgetUsd,
      'changed_by' => $project->queueChangedBy === '' ? NULL : $project->queueChangedBy,
      'changed_at' => Time::text($project->queueChangedAt),
      'first_prompt' => $this->firstPrompt($project),
    ];
  }

  /**
   * What a project's agents are first told, before a ticket is filled in.
   *
   * @return array{text: string, default: bool, set_by: string|null, set_at: string|null}
   *   The words (never empty), whether they are the cockpit's own, and who
   *   set the project's.
   */
  public function firstPrompt(Project $project): array {
    $own = $project->firstPrompt;
    return [
      'text' => $own ?? self::FIRST_PROMPT,
      'default' => $own === NULL,
      'set_by' => $own === NULL || $project->firstPromptBy === '' ? NULL : $project->firstPromptBy,
      'set_at' => $own === NULL ? NULL : Time::text($project->firstPromptAt),
    ];
  }

  /**
   * What an agent is told as it starts a ticket: the words, filled in.
   */
  public function firstPromptFor(Ticket $ticket): string {
    $body = trim($ticket->body);
    $told = strtr($this->firstPrompt($ticket->project)['text'], [
      '{ticket}' => $ticket->key,
      '{title}' => $ticket->title,
      '{body}' => $body !== '' ? $body : 'The ticket has no text of its own: what is to be built is in its spec.',
    ]);
    return trim((string) preg_replace('/\n{3,}/', "\n\n", $told));
  }

  /**
   * Holds or releases a project's queue, or sets its limits.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param array<string, mixed> $changes
   *   Any of held (bool), at_once (0 for one each seat and no other limit),
   *   day_budget_usd (a number of dollars; 0 or null for no limit), and
   *   first_prompt (what an agent is first told; empty or null for the
   *   cockpit's own words). run_budget_usd, which was the project's limit
   *   on one session's cost, is refused: that limit is the seat's.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who sets them. A manager's.
   *
   * @return array<string, mixed>
   *   The limits as they now stand.
   */
  public function setLimits(Project $project, array $changes, ActorInterface $by): array {
    if (!$by->isManager() || !$by->mayUse($project->id)) {
      throw CockpitError::forbidden('the queue\'s limits are a manager\'s: an agent\'s seat does not set them.');
    }
    $set = [];
    if (is_bool($changes['held'] ?? NULL)) {
      $set['queueHeld'] = $changes['held'];
    }
    if (array_key_exists('at_once', $changes)) {
      if (!is_int($changes['at_once']) || $changes['at_once'] < 0 || $changes['at_once'] > 50) {
        throw CockpitError::invalid('how many at once is a whole number from 0 to 50; 0 is one each seat and no other limit.');
      }
      $set['atOnce'] = $changes['at_once'];
    }
    if (array_key_exists('run_budget_usd', $changes)) {
      throw CockpitError::invalid(self::NO_RUN_BUDGET);
    }
    if (array_key_exists('day_budget_usd', $changes)) {
      $amount = $changes['day_budget_usd'];
      if ($amount !== NULL && !is_int($amount) && !is_float($amount)) {
        throw CockpitError::invalid('a budget is a number of US dollars, or nothing for no limit.');
      }
      if ($amount !== NULL && ($amount < 0 || $amount > 100000)) {
        throw CockpitError::invalid('a budget is between 0 and 100000 US dollars.');
      }
      $set['dayBudgetUsd'] = $amount === NULL || (float) $amount === 0.0 ? NULL : round((float) $amount, 2);
    }
    $words = FALSE;
    if (array_key_exists('first_prompt', $changes)) {
      $typed = $changes['first_prompt'];
      if ($typed !== NULL && !is_string($typed)) {
        throw CockpitError::invalid('what an agent is first told is text, or nothing for the cockpit\'s own words.');
      }
      $typed = trim(str_replace(["\r\n", "\r"], "\n", (string) $typed));
      if ($typed !== '' && !str_contains($typed, '{ticket}')) {
        throw CockpitError::invalid('the words have to name the ticket: put {ticket} where its id goes. {title} and {body} are filled in too.');
      }
      if (mb_strlen($typed) > self::FIRST_PROMPT_MOST) {
        throw CockpitError::invalid(sprintf('what an agent is first told is at most %d characters; this is %d. What is longer belongs in the project\'s AGENTS.md.', self::FIRST_PROMPT_MOST, mb_strlen($typed)));
      }
      // Nothing, or the cockpit's own words as they are: the default again,
      // so a project that never chose its own follows the cockpit's.
      $words = $typed === '' || $typed === self::FIRST_PROMPT ? NULL : $typed;
    }
    if ($set === [] && $words === FALSE) {
      throw CockpitError::invalid('nothing to set: give held, at_once, day_budget_usd or first_prompt.');
    }
    $who = mb_substr($by->actorName() . ($by->isPerson() ? '' : ' (a seat)'), 0, 190);
    foreach ($set as $property => $value) {
      $project->{$property} = $value;
    }
    if ($set !== []) {
      $project->queueChangedBy = $who;
      $project->queueChangedAt = Time::now();
    }
    if ($words !== FALSE && $words !== $project->firstPrompt) {
      $project->firstPrompt = $words;
      $project->firstPromptBy = $who;
      $project->firstPromptAt = Time::now();
    }
    $this->unit->atomic(static fn () => NULL);
    return $this->limits($project);
  }

  /**
   * The limits over all projects, as an admin set them.
   *
   * @return array{at_once: int, day_budget_usd: float|null, changed_by: string|null, changed_at: string|null}
   *   How many tickets may be worked at once (0 for no limit), what a day
   *   may cost (NULL for no limit), and who last changed them and when.
   */
  public function overAllLimits(): array {
    return self::limitsOf($this->row(FALSE));
  }

  /**
   * The plan over all projects: the cockpit's limits, and how it stands.
   *
   * Being worked and today's cost mean over all projects what they mean in
   * one: each is the sum of the projects' own numbers, as their Queue pages
   * show them. Only the projects the cockpit still lists are counted. It is
   * worked out afresh at each call; a page works it out once and hands it
   * to look() for each project.
   *
   * @return array{at_once: int, day_budget_usd: float|null, changed_by: string|null, changed_at: string|null, working: int, spent_today: float, stopped: string|null}
   *   The limits; how many tickets are being worked and what today's
   *   sessions have cost over all projects; and why no queue gives a ticket
   *   because of the limits, or NULL while they allow one more.
   */
  public function overAll(): array {
    return $this->reckon($this->row(FALSE), TRUE);
  }

  /**
   * Sets the limits over all projects.
   *
   * @param array<string, mixed> $changes
   *   Any of at_once (a whole number from 0 to 500; 0 for no limit) and
   *   day_budget_usd (a number of US dollars from 0 to 1000000; 0 or null
   *   for no limit).
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who sets them: an admin, and nobody else.
   *
   * @return array{at_once: int, day_budget_usd: float|null, changed_by: string|null, changed_at: string|null}
   *   The limits as they now stand.
   */
  public function setOverAll(array $changes, ActorInterface $by): array {
    if (!$by instanceof User || !$by->isAdmin()) {
      throw CockpitError::forbidden('the limits over all projects are an admin\'s: an admin sets them on the Projects page, and no seat sets them.');
    }
    $atOnce = NULL;
    if (array_key_exists('at_once', $changes)) {
      $count = $changes['at_once'];
      if (!is_int($count) || $count < 0 || $count > self::OVER_ALL_AT_ONCE_MOST) {
        throw CockpitError::invalid(sprintf('how many tickets may be worked at once over all projects is a whole number from 0 to %d; 0 is no limit.', self::OVER_ALL_AT_ONCE_MOST));
      }
      $atOnce = $count;
    }
    $day = FALSE;
    if (array_key_exists('day_budget_usd', $changes)) {
      $amount = $changes['day_budget_usd'];
      if ($amount !== NULL && (!(is_int($amount) || is_float($amount)) || !is_finite((float) $amount) || $amount < 0 || $amount > self::OVER_ALL_DAY_MOST)) {
        throw CockpitError::invalid(sprintf('what a day may cost over all projects is a number of US dollars from 0 to %d; 0 or nothing is no limit.', self::OVER_ALL_DAY_MOST));
      }
      $rounded = $amount === NULL ? 0.0 : round((float) $amount, 2);
      $day = $rounded === 0.0 ? NULL : $rounded;
    }
    if ($atOnce === NULL && $day === FALSE) {
      throw CockpitError::invalid('nothing to set: give at_once or day_budget_usd.');
    }
    $this->makeRow();
    $this->unit->atomic(function () use ($atOnce, $day, $by): void {
      $row = $this->row(TRUE) ?? throw new \LogicException('The cockpit\'s limits have no row.');
      if ($atOnce !== NULL) {
        $row->atOnce = $atOnce;
      }
      if ($day !== FALSE) {
        $row->dayBudgetUsd = $day;
      }
      $row->changedBy = mb_substr($by->actorName(), 0, 190);
      $row->changedAt = Time::now();
    });
    return $this->overAllLimits();
  }

  /**
   * What a project's sessions have cost today, UTC, in US dollars.
   */
  public function spentToday(Project $project): float {
    // A Codex session's cost is not known in dollars, and is not counted.
    $spent = $this->unit->em->createQuery('SELECT COALESCE(SUM(s.costUsd + s.narratorCostUsd), 0) FROM ' . AgentSession::class . ' s WHERE s.project = :project AND s.startedAt >= :since AND s.agent <> :codex')
      ->setParameter('project', $project)
      ->setParameter('codex', Seat::CODEX)
      ->setParameter('since', Time::now()->setTime(0, 0))
      ->getSingleScalarResult();
    return is_numeric($spent) ? round((float) $spent, 4) : 0.0;
  }

  /**
   * What agents are working in a project now.
   *
   * A seat is at work when it hosts an open session, or holds a ticket in
   * progress: work it began and has not finished is in its checkout.
   *
   * @return list<array{seat: \Droost\Cockpit\Entity\Seat, ticket: string|null, session: \Droost\Cockpit\Entity\AgentSession|null}>
   *   Each seat at work, once.
   */
  public function working(Project $project): array {
    $working = [];
    foreach ($this->sessions->entities($project->id, TRUE) as $session) {
      $working[$session->seat->id] ??= [
        'seat' => $session->seat,
        'ticket' => $session->ticketKey,
        'session' => $session,
      ];
    }
    foreach ($this->tickets->entities($project->id, 'in_progress', NULL, NULL, 1000) as $ticket) {
      $seat = $ticket->assignee;
      if ($seat !== NULL && !$seat->isManager()) {
        $working[$seat->id] ??= ['seat' => $seat, 'ticket' => $ticket->key, 'session' => NULL];
      }
    }
    return array_values($working);
  }

  /**
   * The queue as a person looks at it.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param array{at_once: int, day_budget_usd: float|null, changed_by: string|null, changed_at: string|null, working: int, spent_today: float, stopped: string|null}|null $overAll
   *   The plan over all projects as overAll() gave it, for a page that
   *   looks at many queues at once; NULL to have it worked out.
   *
   * @return array{limits: array<string, mixed>, spent_today: float, working: list<array{seat: \Droost\Cockpit\Entity\Seat, ticket: string|null, session: \Droost\Cockpit\Entity\AgentSession|null}>, queue: list<array{ticket: \Droost\Cockpit\Entity\Ticket, place: int, passes: bool, findings: list<\Droost\Cockpit\Extension\ReadinessFinding>}>, next: string|null, verdict: string, over_all: array{at_once: int, day_budget_usd: float|null, changed_by: string|null, changed_at: string|null, working: int, spent_today: float, stopped: string|null}}
   *   Its limits, what today has cost, who is at work, the ready tickets in
   *   order with what each check found, the ticket that starts next, in
   *   one line what happens next and why, and the plan over all projects.
   */
  public function look(Project $project, ?array $overAll = NULL): array {
    $overAll ??= $this->overAll();
    $working = $this->working($project);
    $at = [];
    foreach ($working as $one) {
      $at[$one['seat']->id] = $one['ticket'];
    }
    $free = $this->free($project, $working);
    $queue = [];
    $next = NULL;
    $nextFor = NULL;
    $later = NULL;
    $begun = 0;
    foreach ($this->tickets->entities($project->id, 'ready', NULL, NULL, 1000) as $i => $ticket) {
      $findings = $this->readiness($ticket);
      $passes = array_filter($findings, static fn (ReadinessFinding $f): bool => !$f->passes) === [];
      $queue[] = ['ticket' => $ticket, 'place' => $i + 1, 'passes' => $passes, 'findings' => $findings];
      $holder = $ticket->assignee;
      // A ready ticket its own agent is at work on has been begun: its
      // session is open and its run has not started yet. It is not next.
      if ($holder !== NULL && array_key_exists($holder->id, $at) && $at[$holder->id] === $ticket->key) {
        $begun++;
        continue;
      }
      if (!$passes || ($holder !== NULL && $holder->isManager())) {
        continue;
      }
      // Next is the first that an agent could start now; a ticket handed to
      // a seat is that seat's to start, and waits while the seat is at work.
      $now = $holder === NULL ? $free !== [] : !array_key_exists($holder->id, $at);
      if ($now && $next === NULL) {
        $next = $ticket->key;
        $nextFor = $holder;
      }
      $later ??= $ticket;
    }
    $stopped = $this->stopped($project, $working, $overAll);
    if ($stopped !== NULL) {
      $verdict = ucfirst($stopped);
    }
    elseif ($queue === []) {
      $verdict = 'Nothing is ready. Move a ticket to ready to put it in the queue.';
    }
    elseif ($later === NULL && $begun === count($queue)) {
      $verdict = sprintf('%s begun by an agent already, and nothing else is ready.', $begun === 1 ? 'The one ready ticket is' : 'Each of the ' . $begun . ' ready tickets is');
    }
    elseif ($later === NULL) {
      $verdict = sprintf('%d ready, and none may start: see what each is missing.', count($queue) - $begun);
    }
    elseif ($next === NULL) {
      $verdict = $later->assignee !== NULL
        ? sprintf('Next is %s, when %s is free: it is handed to that seat, which is at work.', $later->key, $later->assignee->name)
        : sprintf('Next is %s, when an agent is free: each of this project\'s agents is at work, or it has none.', $later->key);
      $next = $later->key;
    }
    else {
      $verdict = sprintf('Next is %s. It starts when %s asks for work.', $next, $nextFor !== NULL ? $nextFor->name : implode(' or ', $free));
    }
    return [
      'limits' => $this->limits($project),
      'spent_today' => $this->spentToday($project),
      'working' => $working,
      'queue' => $queue,
      'next' => $stopped === NULL ? $next : NULL,
      'verdict' => $verdict,
      'over_all' => $overAll,
    ];
  }

  /**
   * The queue as the cockpit's APIs give it.
   *
   * @return array<string, mixed>
   *   What look() finds, in plain values.
   */
  public function shape(Project $project): array {
    $look = $this->look($project);
    return [
      'project' => $project->slug,
      'verdict' => $look['verdict'],
      'next' => $look['next'],
      'limits' => $look['limits'],
      'spent_today_usd' => $look['spent_today'],
      'working' => array_map(fn (array $at): array => [
        'seat' => $at['seat']->name,
        'ticket' => $at['ticket'],
        'session' => $at['session']?->id,
        'status' => $at['session'] === NULL ? 'in progress, no session' : $at['session']->status,
        'stuck' => $at['session'] === NULL ? NULL : $this->sessions->stuck($at['session']),
      ], $look['working']),
      'queue' => array_map(static fn (array $row): array => [
        'place' => $row['place'],
        'ticket' => $row['ticket']->key,
        'title' => $row['ticket']->title,
        'held_by' => $row['ticket']->assignee?->name,
        'may_start' => $row['passes'],
        'checks' => array_map(static fn (ReadinessFinding $f): array => $f->shape(), $row['findings']),
      ], $look['queue']),
    ];
  }

  /**
   * Gives an agent's seat the ticket it starts next, when it may start one.
   *
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   The seat that asks for work.
   * @param array<string, mixed> $given
   *   Optional: `ticket`, to ask for one ticket only; `session`, what the
   *   supervisor says of the session it will host (title, cwd, host, model,
   *   permission_mode), to have it opened with the ticket.
   *
   * @return array{ticket: array<string, mixed>|null, why: string, session: array<string, mixed>|null, session_budget_usd: float|null, first_prompt: string|null, agent: string}
   *   The ticket, now held by the seat, with the session when one was asked
   *   for, what one session of the seat may cost (NULL for no limit) and
   *   what the agent is first told; or no ticket and why. Either way, which
   *   agent the seat's supervisor starts.
   */
  public function next(Seat $seat, array $given): array {
    $project = $seat->project;
    if ($project === NULL || $seat->isManager()) {
      throw CockpitError::forbidden('the queue gives a ticket to an agent\'s seat that is bound to a project.');
    }
    $wanted = trim(Json::string($given, 'ticket'));
    $session = Json::record($given['session'] ?? NULL);
    $this->makeRow();
    return $this->unit->atomic(function () use ($seat, $project, $wanted, $session): array {
      // One seat is given its ticket at a time over all projects, so two
      // that ask at once, in one project or in two, cannot both take the
      // last free place. The lock is the first statement: what is read
      // after it is read as it stands once the other request is kept.
      $limits = $this->row(TRUE);
      $this->unit->em->refresh($project);
      $none = static fn (string $why): array => [
        'ticket' => NULL,
        'why' => $why,
        'session' => NULL,
        'session_budget_usd' => NULL,
        'first_prompt' => NULL,
        'agent' => $seat->agent,
      ];
      $working = $this->working($project);
      foreach ($working as $at) {
        if ($at['seat']->id === $seat->id) {
          return $none($at['session'] !== NULL
            ? sprintf('this seat hosts session %d%s already: one at a time.', $at['session']->id, $at['ticket'] !== NULL ? ' on ' . $at['ticket'] : '')
            : sprintf('this seat still holds %s in progress, with no session on it. A person moves it on, or puts it back in the queue.', $at['ticket'] ?? 'a ticket'));
        }
      }
      // The totals over all projects are counted only while a limit over
      // all projects is set: without one there is nothing to count against.
      $stopped = $this->stopped($project, $working, $this->reckon($limits, $limits !== NULL && ($limits->atOnce > 0 || $limits->dayBudgetUsd !== NULL)));
      if ($stopped !== NULL) {
        return $none($stopped);
      }
      $missing = 0;
      foreach ($this->tickets->entities($project->id, 'ready', NULL, NULL, 1000) as $ticket) {
        if (($wanted !== '' && $ticket->key !== $wanted) || ($ticket->assignee !== NULL && $ticket->assignee->id !== $seat->id)) {
          continue;
        }
        if (!$this->passes($ticket)) {
          $missing++;
          continue;
        }
        if ($ticket->assignee === NULL) {
          $this->tickets->claim($project->id, $ticket->key, $seat);
        }
        return [
          'ticket' => $this->tickets->shape($ticket),
          'why' => '',
          'session' => $session === [] ? NULL : $this->sessions->open($seat, ['ticket' => $ticket->key] + $session + ['title' => $ticket->key . ' ' . $ticket->title]),
          'session_budget_usd' => $seat->sessionBudgetUsd,
          'first_prompt' => $this->firstPromptFor($ticket),
          'agent' => $seat->agent,
        ];
      }
      if ($missing > 0) {
        return $none(sprintf('%d ready ticket%s may not start yet: the Queue page says what each is missing.', $missing, $missing === 1 ? '' : 's'));
      }
      return $none($wanted !== '' ? sprintf('%s is not a ready ticket this seat may take.', $wanted) : 'nothing is ready for this seat.');
    });
  }

  /**
   * Why a project's queue gives no ticket now, or NULL when it may give one.
   *
   * The project's own reasons are said before the cockpit's: a member can
   * act on their project's, and the cockpit's are an admin's.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param list<array{seat: \Droost\Cockpit\Entity\Seat, ticket: string|null, session: \Droost\Cockpit\Entity\AgentSession|null}> $working
   *   Who is at work.
   * @param array{stopped: string|null} $overAll
   *   The plan over all projects.
   */
  private function stopped(Project $project, array $working, array $overAll): ?string {
    if ($project->queueHeld) {
      return 'the queue is held' . ($project->queueChangedBy !== '' ? ' by ' . $project->queueChangedBy : '') . ': nothing starts until it is released.';
    }
    if ($project->atOnce > 0 && count($working) >= $project->atOnce) {
      return sprintf('%d ticket%s being worked, and the project allows %d at once.', count($working), count($working) === 1 ? ' is' : 's are', $project->atOnce);
    }
    if ($project->dayBudgetUsd !== NULL) {
      $spent = $this->spentToday($project);
      if ($spent >= $project->dayBudgetUsd) {
        return sprintf('today\'s sessions have cost $%s of the $%s a day may cost: the queue goes on tomorrow (UTC), or when the limit is raised.', number_format($spent, 2), number_format($project->dayBudgetUsd, 2));
      }
    }
    return $overAll['stopped'];
  }

  /**
   * The limits over all projects, with how it stands against them.
   *
   * @param \Droost\Cockpit\Entity\CockpitLimits|null $row
   *   The cockpit's row; NULL where there is none yet, which is no limit.
   * @param bool $count
   *   Whether to count what is being worked and what today has cost; when
   *   not, both are 0 and no limit is reached.
   *
   * @return array{at_once: int, day_budget_usd: float|null, changed_by: string|null, changed_at: string|null, working: int, spent_today: float, stopped: string|null}
   *   As overAll() answers.
   */
  private function reckon(?CockpitLimits $row, bool $count): array {
    $limits = self::limitsOf($row);
    $working = 0;
    $spent = 0.0;
    if ($count) {
      foreach ($this->projects->all() as $project) {
        $working += count($this->working($project));
        $spent += $this->spentToday($project);
      }
    }
    $spent = round($spent, 4);
    $stopped = NULL;
    if ($limits['at_once'] > 0 && $working >= $limits['at_once']) {
      $stopped = sprintf('%d ticket%s being worked over all projects, and the cockpit allows %d at once.', $working, $working === 1 ? ' is' : 's are', $limits['at_once']);
    }
    elseif ($limits['day_budget_usd'] !== NULL && $spent >= $limits['day_budget_usd']) {
      $stopped = sprintf('today\'s sessions over all projects have cost $%s of the $%s a day may cost over all projects: nothing new starts until tomorrow (UTC), or until an admin raises the limit.', number_format($spent, 2), number_format($limits['day_budget_usd'], 2));
    }
    return $limits + ['working' => $working, 'spent_today' => $spent, 'stopped' => $stopped];
  }

  /**
   * The limits a row holds; no limit where there is no row.
   *
   * @return array{at_once: int, day_budget_usd: float|null, changed_by: string|null, changed_at: string|null}
   *   The limits, and who last changed them and when.
   */
  private static function limitsOf(?CockpitLimits $row): array {
    return [
      'at_once' => $row->atOnce ?? 0,
      'day_budget_usd' => $row?->dayBudgetUsd,
      'changed_by' => $row === NULL || $row->changedBy === '' ? NULL : $row->changedBy,
      'changed_at' => Time::text($row?->changedAt),
    ];
  }

  /**
   * The cockpit's row, read as the database has it now.
   *
   * @param bool $lock
   *   Whether to lock it for the open transaction.
   */
  private function row(bool $lock): ?CockpitLimits {
    $query = $this->unit->em->createQuery('SELECT l FROM ' . CockpitLimits::class . ' l WHERE l.id = :id')
      ->setParameter('id', CockpitLimits::ID)
      ->setHint(Query::HINT_REFRESH, TRUE);
    if ($lock) {
      $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
    }
    $row = $query->getOneOrNullResult();
    return $row instanceof CockpitLimits ? $row : NULL;
  }

  /**
   * Makes the cockpit's row where it is missing, with no limit in it.
   *
   * Before a transaction opens, so the lock is still its first statement.
   * A row that is there is only read, which waits on no lock; two that find
   * none and make it at once make one, as the second insert is skipped.
   */
  private function makeRow(): void {
    $connection = $this->unit->em->getConnection();
    if ($connection->fetchOne('SELECT 1 FROM cockpit_limits WHERE id = ?', [CockpitLimits::ID]) !== FALSE) {
      return;
    }
    $connection->executeStatement("INSERT IGNORE INTO cockpit_limits (id, at_once, day_budget_usd, changed_by, changed_at) VALUES (?, 0, NULL, '', NULL)", [CockpitLimits::ID]);
  }

  /**
   * The project's agents that are not at work, by name.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param list<array{seat: \Droost\Cockpit\Entity\Seat, ticket: string|null, session: \Droost\Cockpit\Entity\AgentSession|null}> $working
   *   Who is at work.
   *
   * @return list<string>
   *   Their names.
   */
  private function free(Project $project, array $working): array {
    $busy = array_map(static fn (array $at): int => $at['seat']->id, $working);
    $free = [];
    foreach ($this->seats->all($project->id) as $seat) {
      if (!$seat->isManager() && !in_array($seat->id, $busy, TRUE)) {
        $free[] = $seat->name;
      }
    }
    return $free;
  }

}
