<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Question;
use Droost\Cockpit\Entity\Run;
use Droost\Cockpit\Entity\SessionRequest;
use Droost\Cockpit\Entity\Spec;
use Droost\Cockpit\Entity\Ticket;

/**
 * What a question is about, and the questions open on a ticket.
 *
 * A person asked "does this look right?" has to find what "this" is. This
 * says which ticket a question is on and what the cockpit holds to read
 * before answering: the spec the ticket builds, the run, the agent's
 * session. It names only what the cockpit holds: a key no ticket has is a
 * key and nothing more, and a file a run names in the project's checkout
 * is not a spec here.
 *
 * It reads, and changes nothing. It does not ask who is looking: a page
 * shows a question only to someone in its project, and asks this after.
 */
final class Reading {

  public function __construct(private readonly Unit $unit) {}

  /**
   * What a question, or a session's request, is about.
   *
   * A run's question is on its run's ticket and reads its own run. A
   * session's request is on its session's ticket and reads that ticket's
   * latest run that is running or waiting, when there is one.
   *
   * `also` is for a run's question alone: the oldest open question of a
   * session on the same ticket. Under a supervisor the same hold is asked
   * twice, by the agent in its session and by droost in the run, and the
   * session's answer is the one that reaches the agent. The cockpit does
   * not judge whether the two are the same: it says the other is there.
   *
   * @return array{key: ?string, ticket: ?\Droost\Cockpit\Entity\Ticket, spec: ?\Droost\Cockpit\Entity\Spec, run: ?\Droost\Cockpit\Entity\Run, session: ?\Droost\Cockpit\Entity\AgentSession, also: ?\Droost\Cockpit\Entity\SessionRequest}
   *   The ticket's key as the run or the session names it, the ticket and
   *   its spec when the cockpit holds them, the run, the session, and the
   *   session's question that waits beside a run's.
   */
  public function about(Question|SessionRequest $asked): array {
    if ($asked instanceof Question) {
      $project = $asked->project;
      $run = $this->unit->em->getRepository(Run::class)->findOneBy(['project' => $project, 'runId' => $asked->runId]);
      $key = $run?->ticketKey;
      $session = NULL;
    }
    else {
      $session = $asked->session;
      $project = $session->project;
      $key = $session->ticketKey;
      $run = $key === NULL ? NULL : $this->underWay($project, $key);
    }
    $key = $key === NULL || trim($key) === '' ? NULL : $key;
    $ticket = $key === NULL ? NULL : $this->ticket($project, $key);
    return [
      'key' => $key,
      'ticket' => $ticket,
      'spec' => self::spec($ticket),
      'run' => $run,
      'session' => $session,
      'also' => $asked instanceof Question && $key !== NULL ? $this->beside($project, $key) : NULL,
    ];
  }

  /**
   * The open requests of the sessions on a ticket, the oldest first.
   *
   * @return list<\Droost\Cockpit\Entity\SessionRequest>
   *   The requests: questions and steps that need approval.
   */
  public function requests(Ticket $ticket): array {
    return $this->unit->em->createQueryBuilder()
      ->select('r', 's')
      ->from(SessionRequest::class, 'r')
      ->join('r.session', 's')
      ->where("r.status = 'open'")
      ->andWhere('s.project = :project')
      ->andWhere('s.ticketKey = :key')
      ->orderBy('r.id', 'ASC')
      ->setParameter('project', $ticket->project)
      ->setParameter('key', $ticket->key)
      ->getQuery()
      ->getResult();
  }

  /**
   * The open questions of the runs on a ticket, the oldest first.
   *
   * @return list<array{question: \Droost\Cockpit\Entity\Question, run: \Droost\Cockpit\Entity\Run}>
   *   Each question with its run.
   */
  public function questions(Ticket $ticket): array {
    $runs = [];
    $of = ['project' => $ticket->project, 'ticketKey' => $ticket->key];
    foreach ($this->unit->em->getRepository(Run::class)->findBy($of) as $run) {
      $runs[$run->runId] = $run;
    }
    if ($runs === []) {
      return [];
    }
    $open = $this->unit->em->getRepository(Question::class)->findBy([
      'project' => $ticket->project,
      'runId' => array_map(strval(...), array_keys($runs)),
      'status' => 'open',
    ], ['id' => 'ASC']);
    $questions = [];
    foreach ($open as $question) {
      $questions[] = ['question' => $question, 'run' => $runs[$question->runId]];
    }
    return $questions;
  }

  /**
   * A ticket the cockpit holds, or NULL; a removed one is not held.
   */
  private function ticket(Project $project, string $key): ?Ticket {
    return $this->unit->em->getRepository(Ticket::class)->findOneBy([
      'project' => $project,
      'key' => trim($key),
      'removedAt' => NULL,
    ]);
  }

  /**
   * The spec a ticket builds, when the cockpit holds it.
   */
  private static function spec(?Ticket $ticket): ?Spec {
    $spec = $ticket?->spec;
    return $spec === NULL || $spec->removedAt !== NULL ? NULL : $spec;
  }

  /**
   * A ticket's latest run that is running or waiting, or NULL.
   */
  private function underWay(Project $project, string $key): ?Run {
    return $this->unit->em->getRepository(Run::class)->findOneBy([
      'project' => $project,
      'ticketKey' => $key,
      'status' => ['running', 'waiting'],
    ], ['id' => 'DESC']);
  }

  /**
   * The oldest open question of a session on a ticket, or NULL.
   */
  private function beside(Project $project, string $key): ?SessionRequest {
    $found = $this->unit->em->createQueryBuilder()
      ->select('r', 's')
      ->from(SessionRequest::class, 'r')
      ->join('r.session', 's')
      ->where("r.status = 'open'")
      ->andWhere('r.kind = :kind')
      ->andWhere('s.project = :project')
      ->andWhere('s.ticketKey = :key')
      ->orderBy('r.id', 'ASC')
      ->setMaxResults(1)
      ->setParameter('kind', SessionRequest::QUESTION)
      ->setParameter('project', $project)
      ->setParameter('key', $key)
      ->getQuery()
      ->getOneOrNullResult();
    return $found instanceof SessionRequest ? $found : NULL;
  }

}
