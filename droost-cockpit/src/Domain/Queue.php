<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\AgentSession;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Ticket;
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
 * cost. Why nothing starts is always said in words.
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
   * @param iterable<\Droost\Cockpit\Extension\ReadinessCheckInterface> $checks
   *   What is looked at before a ticket starts.
   */
  public function __construct(
    private readonly Unit $unit,
    private readonly Tickets $tickets,
    private readonly Sessions $sessions,
    private readonly Seats $seats,
    #[AutowireIterator('cockpit.readiness_check')]
    private readonly iterable $checks,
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
   * @return array{held: bool, at_once: int, day_budget_usd: float|null, run_budget_usd: float|null, changed_by: string|null, changed_at: string|null, first_prompt: array{text: string, default: bool, set_by: string|null, set_at: string|null}}
   *   The limits, and what an agent is first told.
   */
  public function limits(Project $project): array {
    return [
      'held' => $project->queueHeld,
      'at_once' => $project->atOnce,
      'day_budget_usd' => $project->dayBudgetUsd,
      'run_budget_usd' => $project->runBudgetUsd,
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
   *   day_budget_usd and run_budget_usd (a number of dollars; 0 or null for
   *   no limit), and first_prompt (what an agent is first told; empty or
   *   null for the cockpit's own words).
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
    foreach (['day_budget_usd' => 'dayBudgetUsd', 'run_budget_usd' => 'runBudgetUsd'] as $key => $property) {
      if (!array_key_exists($key, $changes)) {
        continue;
      }
      $amount = $changes[$key];
      if ($amount !== NULL && !is_int($amount) && !is_float($amount)) {
        throw CockpitError::invalid('a budget is a number of US dollars, or nothing for no limit.');
      }
      if ($amount !== NULL && ($amount < 0 || $amount > 100000)) {
        throw CockpitError::invalid('a budget is between 0 and 100000 US dollars.');
      }
      $set[$property] = $amount === NULL || (float) $amount === 0.0 ? NULL : round((float) $amount, 2);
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
      throw CockpitError::invalid('nothing to set: give held, at_once, day_budget_usd, run_budget_usd or first_prompt.');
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
   * What a project's sessions have cost today, UTC, in US dollars.
   */
  public function spentToday(Project $project): float {
    $spent = $this->unit->em->createQuery('SELECT COALESCE(SUM(s.costUsd + s.narratorCostUsd), 0) FROM ' . AgentSession::class . ' s WHERE s.project = :project AND s.startedAt >= :since')
      ->setParameter('project', $project)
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
   * @return array{limits: array<string, mixed>, spent_today: float, working: list<array{seat: \Droost\Cockpit\Entity\Seat, ticket: string|null, session: \Droost\Cockpit\Entity\AgentSession|null}>, queue: list<array{ticket: \Droost\Cockpit\Entity\Ticket, place: int, passes: bool, findings: list<\Droost\Cockpit\Extension\ReadinessFinding>}>, next: string|null, verdict: string}
   *   Its limits, what today has cost, who is at work, the ready tickets in
   *   order with what each check found, the ticket that starts next, and in
   *   one line what happens next and why.
   */
  public function look(Project $project): array {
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
    $stopped = $this->stopped($project, $working);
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
   * @return array{ticket: array<string, mixed>|null, why: string, session: array<string, mixed>|null, run_budget_usd: float|null, first_prompt: string|null}
   *   The ticket, now held by the seat, with the session when one was asked
   *   for and what the agent is first told; or no ticket and why.
   */
  public function next(Seat $seat, array $given): array {
    $project = $seat->project;
    if ($project === NULL || $seat->isManager()) {
      throw CockpitError::forbidden('the queue gives a ticket to an agent\'s seat that is bound to a project.');
    }
    $wanted = trim(Json::string($given, 'ticket'));
    $session = Json::record($given['session'] ?? NULL);
    return $this->unit->atomic(function () use ($seat, $project, $wanted, $session): array {
      // One seat is given its ticket at a time, so two that ask at once
      // cannot both take the last free place.
      $this->unit->em->createQuery('SELECT p FROM ' . Project::class . ' p WHERE p.id = :id')
        ->setParameter('id', $project->id)
        ->setLockMode(LockMode::PESSIMISTIC_WRITE)
        ->setHint(Query::HINT_REFRESH, TRUE)
        ->getOneOrNullResult();
      $none = static fn (string $why): array => [
        'ticket' => NULL,
        'why' => $why,
        'session' => NULL,
        'run_budget_usd' => NULL,
        'first_prompt' => NULL,
      ];
      $working = $this->working($project);
      foreach ($working as $at) {
        if ($at['seat']->id === $seat->id) {
          return $none($at['session'] !== NULL
            ? sprintf('this seat hosts session %d%s already: one at a time.', $at['session']->id, $at['ticket'] !== NULL ? ' on ' . $at['ticket'] : '')
            : sprintf('this seat still holds %s in progress, with no session on it. A person moves it on, or puts it back in the queue.', $at['ticket'] ?? 'a ticket'));
        }
      }
      $stopped = $this->stopped($project, $working);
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
          'session' => $session === [] ? NULL : $this->sessions->open($seat, ['ticket' => $ticket->key] + $session + ['title' => $ticket->key . ' ' . $ticket->title], $project->runBudgetUsd),
          'run_budget_usd' => $project->runBudgetUsd,
          'first_prompt' => $this->firstPromptFor($ticket),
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
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param list<array{seat: \Droost\Cockpit\Entity\Seat, ticket: string|null, session: \Droost\Cockpit\Entity\AgentSession|null}> $working
   *   Who is at work.
   */
  private function stopped(Project $project, array $working): ?string {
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
    return NULL;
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
