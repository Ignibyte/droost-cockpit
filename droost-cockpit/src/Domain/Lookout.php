<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\Entity\AgentSession;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\SessionRequest;
use Droost\Cockpit\Support\Json;
use Droost\Cockpit\Support\Time;

/**
 * One look over the cockpit for the person: what waits on them, and the rest.
 *
 * The cockpit notices things (a question, a session going round, a ticket
 * that may not start) and shows them on its pages, where they wait until a
 * person looks. The person's own agent (the manager's seat in their desktop
 * app) looks for them with this: when they ask how things stand, and from
 * time to time by itself. It reads, and changes nothing.
 *
 * A look answers with the time it was made. Given back as `since`, the next
 * look marks what is new, so a look that finds nothing new can say nothing.
 */
final class Lookout {

  /**
   * What a look says to do about each kind of thing that waits.
   */
  private const DO = [
    'question' => 'Show the person the question with its options, and give request_answer their own words. Do not answer for them.',
    'approval' => 'Show the person what the agent wants to do and why, and give request_answer their decision. Do not decide for them.',
    'run_question' => 'Show the person the question with its options and the agent\'s recommendation, and give question_answer their own words.',
    'repeating' => 'The cockpit paused it. Read what it was doing (session_get), tell the person, and on their word hand it back with a note for the agent (session_command resume) or stop it.',
    'quiet' => 'It may be one long command, or it may have hung. Tell the person how long it has been; on their word leave it, or pause it (session_command pause).',
    'silent' => 'The cockpit cannot reach it. Its supervisor has to be started again on its own machine: tell the person which seat and host.',
    'paused' => 'It waits to be handed back. Read why it paused (session_get), tell the person, and on their word hand it back (session_command resume) or stop it.',
    'blocked' => 'The agent\'s own checkout is not fit to start in. Tell the person what it says; it is theirs to put right on that machine.',
    'review' => 'Walk the person through what the run did (ticket_get, run_get, ticket_diff) and move it only on their word.',
  ];

  public function __construct(
    private readonly Projects $projects,
    private readonly Tickets $tickets,
    private readonly Runs $runs,
    private readonly Sessions $sessions,
    private readonly Seats $seats,
    private readonly Queue $queue,
  ) {}

  /**
   * Looks over every project an actor may use.
   *
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who looks.
   * @param string|null $since
   *   The `as_of` of their last look, to have what is new marked and what
   *   happened to tickets since told; NULL for a first look.
   * @param string|null $project
   *   One project's slug, or NULL for every project they may use.
   *
   * @return array<string, mixed>
   *   When the look was made; in one line what it found; what waits on the
   *   person, the oldest first; what is under way; each queue's verdict;
   *   the limits over all projects and how it stands against them, the
   *   same whichever projects the actor may use; and, with `since`, what
   *   happened to tickets since then.
   */
  public function look(ActorInterface $by, ?string $since = NULL, ?string $project = NULL): array {
    $asOf = Time::now();
    $from = Time::parse($since);
    $waits = [];
    $underWay = [];
    $queues = [];
    $happened = [];
    // Worked out once for the look, and handed to each project's queue.
    $overAll = $this->queue->overAll();
    foreach ($this->projects->all() as $in) {
      if (!$by->mayUse($in->id) || ($project !== NULL && $project !== '' && $in->slug !== strtolower(trim($project)))) {
        continue;
      }
      $look = $this->queue->look($in, $overAll);
      $queues[] = [
        'project' => $in->slug,
        'verdict' => $look['verdict'],
        'next' => $look['next'],
        'ready' => count($look['queue']),
        'held' => $look['limits']['held'],
        'spent_today_usd' => $look['spent_today'],
      ];
      $asked = $this->requests($in, $waits);
      $this->runQuestions($in, $asked, $waits);
      $this->sessionsOf($in, $waits, $underWay);
      $this->seatsOf($in, $waits);
      foreach ($look['queue'] as $row) {
        if ($row['passes']) {
          continue;
        }
        // What will pass by itself is not brought to the person.
        foreach ($row['findings'] as $finding) {
          if (!$finding->passes && !$finding->waits) {
            $waits[] = self::item('held_back', $in, sprintf('%s is ready and may not start: %s', $row['ticket']->key, $finding->text), $row['ticket']->updatedAt, $finding->fix !== '' ? $finding->fix : 'Tell the person what it is missing.', $row['ticket']->key);
            break;
          }
        }
      }
      foreach ($this->tickets->entities($in->id, 'review', NULL, NULL, 200) as $ticket) {
        $waits[] = self::item('review', $in, sprintf('%s "%s" is in review: its run passed, and a person should look before it is done.', $ticket->key, $ticket->title), $ticket->updatedAt, self::DO['review'], $ticket->key);
      }
      if ($from !== NULL) {
        foreach ($this->tickets->activity($in->id, 200) as $entry) {
          if ($entry->at > $from && ($entry->toStatus !== NULL || in_array($entry->kind, [
            'released',
            'assigned',
            'claimed',
          ], TRUE))) {
            $happened[] = [
              'id' => $entry->id,
              'at' => Time::text($entry->at),
              'project' => $in->slug,
              'ticket' => $entry->ticket->key,
              'by' => $entry->actor,
              'what' => $entry->toStatus === NULL
                ? $entry->kind . ($entry->body !== '' ? ': ' . mb_substr($entry->body, 0, 200) : '')
                : ($entry->fromStatus === NULL ? 'filed in ' . $entry->toStatus : sprintf('moved from %s to %s', $entry->fromStatus, $entry->toStatus)),
            ];
          }
        }
      }
    }
    usort($waits, static fn (array $a, array $b): int => strcmp(self::when($a) ?? '', self::when($b) ?? ''));
    usort($happened, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);
    $happened = array_map(static fn (array $entry): array => array_diff_key($entry, ['id' => TRUE]), array_slice($happened, -50));
    $new = 0;
    foreach ($waits as $i => $item) {
      $at = Time::parse(self::when($item));
      $waits[$i]['new'] = $from === NULL || ($at !== NULL && $at > $from);
      $new += $from !== NULL && $waits[$i]['new'] ? 1 : 0;
    }
    return [
      'as_of' => Time::text($asOf),
      'since' => $from === NULL ? NULL : Time::text($from),
      'say' => self::say(count($waits), $new, count($underWay), count($happened), $from !== NULL),
      'nothing_new' => $from !== NULL && $new === 0 && $happened === [],
      'needs_you' => $waits,
      'under_way' => $underWay,
      'queues' => $queues,
      'over_all' => [
        'at_once' => $overAll['at_once'],
        'day_budget_usd' => $overAll['day_budget_usd'],
        'working' => $overAll['working'],
        'spent_today_usd' => $overAll['spent_today'],
        'stopped' => $overAll['stopped'],
      ],
      'happened' => $happened,
    ];
  }

  /**
   * What a look found, in one line.
   */
  private static function say(int $waits, int $new, int $underWay, int $happened, bool $again): string {
    $things = static fn (int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
    $parts = [];
    $parts[] = $waits === 0
      ? 'Nothing waits on the person'
      : $things($waits, 'thing waits', 'things wait') . ' on the person' . ($again ? sprintf(' (%d new since the last look)', $new) : '');
    $parts[] = $underWay === 0 ? 'no agent is at work' : $things($underWay, 'agent is', 'agents are') . ' at work';
    if ($again) {
      $parts[] = $happened === 0 ? 'no ticket moved since' : $things($happened, 'ticket change', 'ticket changes') . ' since';
    }
    return implode('; ', $parts) . '.';
  }

  /**
   * The open requests of a project's sessions.
   *
   * @param \Droost\Cockpit\Entity\Project $in
   *   The project.
   * @param list<array<string, mixed>> $waits
   *   What waits on the person; added to.
   *
   * @return list<string>
   *   The tickets whose session asks a question now.
   */
  private function requests(Project $in, array &$waits): array {
    $asked = [];
    foreach ($this->sessions->waiting($in->id) as $request) {
      $session = $request->session;
      $where = $session->ticketKey ?? ('session ' . $session->id);
      if ($request->kind === SessionRequest::QUESTION) {
        $lines = [];
        $offers = $this->sessions->offers($request);
        foreach ($request->questions as $i => $question) {
          $question = Json::record($question);
          $labels = self::labels($question['options'] ?? NULL);
          $offer = $offers[$i] ?? NULL;
          $lines[] = Json::string($question, 'question') . ($labels === [] ? '' : ' (' . implode(' / ', $labels) . ')')
            . ($offer === NULL ? '' : sprintf(' [offered from the record, for a question near to it: "%s", recorded by %s; give it only on the person\'s word]', $offer->recorded->answer, $offer->recorded->recordedBy));
        }
        if ($session->ticketKey !== NULL) {
          $asked[] = $session->ticketKey;
        }
        $line = sprintf('%s asks: %s', $where, implode(' ', $lines));
      }
      else {
        $what = $request->title !== '' ? $request->title : ($request->summary !== '' ? $request->summary : $request->tool);
        $line = sprintf('%s wants approval: %s', $where, $what) . ($request->reason !== '' ? ' (' . $request->reason . ')' : '');
      }
      $waits[] = self::item($request->kind, $in, mb_substr($line, 0, 1000), $request->askedAt, self::DO[$request->kind === SessionRequest::QUESTION ? 'question' : 'approval'], $session->ticketKey, $session, ['request' => $request->id]);
    }
    return $asked;
  }

  /**
   * A project's open run questions that no session asks through its own.
   *
   * A run under a supervisor asks through its session, and that request is
   * the one answered: the same question is not told twice.
   *
   * @param \Droost\Cockpit\Entity\Project $in
   *   The project.
   * @param list<string> $asked
   *   The tickets whose session asks a question now.
   * @param list<array<string, mixed>> $waits
   *   What waits on the person; added to.
   */
  private function runQuestions(Project $in, array $asked, array &$waits): void {
    foreach ($this->runs->questions($in->id) as $question) {
      $ticket = is_string($question['ticket'] ?? NULL) ? $question['ticket'] : NULL;
      if ($ticket !== NULL && in_array($ticket, $asked, TRUE)) {
        continue;
      }
      $options = self::labels($question['options'] ?? NULL);
      $at = $question['asked_at'] ?? NULL;
      $waits[] = self::item(
        'run_question',
        $in,
        mb_substr(sprintf('%s asks: %s', $ticket ?? 'A run', Json::string($question, 'question')) . ($options === [] ? '' : ' (' . implode(' / ', $options) . ')'), 0, 1000),
        $at instanceof \DateTimeInterface ? $at : Time::parse(is_string($at) ? $at : NULL),
        self::DO['run_question'],
        $ticket,
        NULL,
        ['question' => $question['id'] ?? NULL],
      );
    }
  }

  /**
   * A project's open sessions: the ones that wait, and all that are at work.
   *
   * @param \Droost\Cockpit\Entity\Project $in
   *   The project.
   * @param list<array<string, mixed>> $waits
   *   What waits on the person; added to.
   * @param list<array<string, mixed>> $underWay
   *   What is under way; added to.
   */
  private function sessionsOf(Project $in, array &$waits, array &$underWay): void {
    foreach ($this->sessions->entities($in->id, TRUE) as $session) {
      $stuck = $this->sessions->stuck($session);
      $where = sprintf('Session %d%s (%s)', $session->id, $session->ticketKey !== NULL ? ' on ' . $session->ticketKey : '', $session->seat->name);
      if ($stuck !== NULL) {
        $waits[] = self::item('stuck', $in, sprintf('%s is %s. %s', $where, $stuck['kind'], $stuck['detail']), Time::parse($stuck['since']) ?? $session->heartbeatAt, self::DO[$stuck['kind']], $session->ticketKey, $session, ['stuck' => $stuck['kind']]);
      }
      elseif ($session->status === 'paused') {
        $waits[] = self::item('paused', $in, sprintf('%s is paused%s', $where, $session->headline !== '' ? ': ' . $session->headline : '.'), $session->activityAt ?? $session->heartbeatAt, self::DO['paused'], $session->ticketKey, $session);
      }
      $underWay[] = [
        'project' => $in->slug,
        'seat' => $session->seat->name,
        'ticket' => $session->ticketKey,
        'session' => $session->id,
        'status' => $session->status,
        'stuck' => $stuck['kind'] ?? NULL,
        'doing' => $session->headline !== '' ? $session->headline : mb_substr($session->lastText, 0, 300),
        'cost_usd' => round($session->costUsd + $session->narratorCostUsd, 4),
        'budget_usd' => $session->budgetUsd,
        'started_at' => Time::text($session->startedAt),
      ];
    }
  }

  /**
   * A project's agents whose checkout is not fit to start a ticket in.
   *
   * @param \Droost\Cockpit\Entity\Project $in
   *   The project.
   * @param list<array<string, mixed>> $waits
   *   What waits on the person; added to.
   */
  private function seatsOf(Project $in, array &$waits): void {
    foreach ($this->seats->all($in->id) as $seat) {
      // Said by a supervisor that is still there: an old word of a seat
      // nobody runs is not something that waits.
      $seen = Time::ago($seat->lastSeenAt);
      if ($seat->isManager() || $seat->state !== 'blocked' || $seen === NULL || $seen > 600) {
        continue;
      }
      $item = self::item('blocked', $in, sprintf('%s is blocked: %s', $seat->name, $seat->stateNote !== '' ? $seat->stateNote : 'it does not say why.'), $seat->stateAt ?? $seat->lastSeenAt, self::DO['blocked']);
      $item['seat'] = $seat->name;
      $waits[] = $item;
    }
  }

  /**
   * Since when a thing has waited, as the cockpit writes a time.
   *
   * @param array<string, mixed> $item
   *   The thing.
   */
  private static function when(array $item): ?string {
    return is_string($item['since'] ?? NULL) ? $item['since'] : NULL;
  }

  /**
   * The options a question offers, by their words.
   *
   * @return list<string>
   *   Each option's label.
   */
  private static function labels(mixed $options): array {
    $labels = [];
    foreach (is_array($options) ? $options : [] as $option) {
      $label = is_string($option) ? $option : Json::string(Json::record($option), 'label');
      if (trim($label) !== '') {
        $labels[] = trim($label);
      }
    }
    return $labels;
  }

  /**
   * One thing that waits on the person.
   *
   * @param string $kind
   *   What it is.
   * @param \Droost\Cockpit\Entity\Project $in
   *   Its project.
   * @param string $line
   *   It, in a line.
   * @param \DateTimeInterface|null $since
   *   Since when it has waited.
   * @param string $do
   *   What the person's agent does about it.
   * @param string|null $ticket
   *   Its ticket.
   * @param \Droost\Cockpit\Entity\AgentSession|null $session
   *   Its session.
   * @param array<string, mixed> $more
   *   What else names it: a request's or a question's id.
   *
   * @return array<string, mixed>
   *   The item.
   */
  private static function item(string $kind, Project $in, string $line, ?\DateTimeInterface $since, string $do, ?string $ticket = NULL, ?AgentSession $session = NULL, array $more = []): array {
    $line = trim((string) preg_replace('/\s+/', ' ', $line));
    return [
      'kind' => $kind,
      'project' => $in->slug,
      'ticket' => $ticket,
      'session' => $session?->id,
      'seat' => $session?->seat->name,
    ] + $more + [
      'line' => $line,
      'since' => Time::text($since),
      'new' => TRUE,
      'do' => $do,
    ];
  }

}
