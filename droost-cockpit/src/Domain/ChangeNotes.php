<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\Entity\Removal;
use Droost\Cockpit\Event\QuestionAnswered;
use Droost\Cockpit\Event\QuestionAsked;
use Droost\Cockpit\Event\Removed;
use Droost\Cockpit\Event\RunEventReceived;
use Droost\Cockpit\Event\SeatReported;
use Droost\Cockpit\Event\SessionChanged;
use Droost\Cockpit\Event\SessionRequestAnswered;
use Droost\Cockpit\Event\SessionRequested;
use Droost\Cockpit\Event\SessionStuck;
use Droost\Cockpit\Event\TicketChanged;
use Droost\Cockpit\Event\TicketCommented;
use Droost\Cockpit\Event\TicketCreated;
use Droost\Cockpit\Event\TicketEvent;
use Droost\Cockpit\Event\TicketMoved;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Notes each change the pages show, from the cockpit's own events.
 *
 * Each event is sent once its change is kept, so a page told to look finds
 * the change there. What is noted is the project and the kind of thing,
 * never its words (Changes).
 */
final class ChangeNotes {

  public function __construct(private readonly Changes $changes) {}

  /**
   * A ticket was filed, moved, changed or commented on.
   */
  #[AsEventListener(TicketCreated::class)]
  #[AsEventListener(TicketMoved::class)]
  #[AsEventListener(TicketChanged::class)]
  #[AsEventListener(TicketCommented::class)]
  public function onTicket(TicketEvent $event): void {
    $this->changes->note($event->ticket->project, 'tickets');
  }

  /**
   * A run event the cockpit did not have was taken in.
   */
  #[AsEventListener]
  public function onRunEvent(RunEventReceived $event): void {
    $this->changes->note($event->project, 'runs');
  }

  /**
   * A run's agent asked its human something.
   */
  #[AsEventListener]
  public function onQuestionAsked(QuestionAsked $event): void {
    $this->changes->note($event->question->project, 'questions');
  }

  /**
   * A run's question was answered, here or in the project.
   */
  #[AsEventListener]
  public function onQuestionAnswered(QuestionAnswered $event): void {
    $this->changes->note($event->question->project, 'questions');
  }

  /**
   * A session waits on a person.
   */
  #[AsEventListener]
  public function onSessionRequested(SessionRequested $event): void {
    $this->changes->note($event->request->session->project, 'questions');
  }

  /**
   * What a session waited on was answered.
   */
  #[AsEventListener]
  public function onSessionRequestAnswered(SessionRequestAnswered $event): void {
    $this->changes->note($event->request->session->project, 'questions');
  }

  /**
   * A seat's heartbeat: told only when it says something new.
   *
   * A seat bound to no project is noted with none, and is told to admins
   * only, as only an admin is shown it.
   */
  #[AsEventListener]
  public function onSeatReported(SeatReported $event): void {
    if ($event->changed) {
      $this->changes->note($event->seat->project, 'agents');
    }
  }

  /**
   * The cockpit noticed a session is stuck.
   */
  #[AsEventListener]
  public function onSessionStuck(SessionStuck $event): void {
    $this->changes->note($event->session->project, 'sessions');
  }

  /**
   * A session opened, changed state, ended, or got lines.
   *
   * Lines are told on the session's own journal topic, so a sync every
   * second or two refreshes its own page and no other.
   */
  #[AsEventListener]
  public function onSessionChanged(SessionChanged $event): void {
    $session = $event->session;
    $this->changes->note($session->project, $event->what === SessionChanged::LINES ? 'journal:' . $session->id : 'sessions');
  }

  /**
   * A ticket, a spec or a seat was removed.
   *
   * A removed project's things are told to nobody, so its own removal is
   * not noted either.
   */
  #[AsEventListener]
  public function onRemoved(Removed $event): void {
    $removal = $event->removal;
    $topic = match ($removal->kind) {
      Removal::TICKET, Removal::SPEC => 'tickets',
      Removal::SEAT => 'agents',
      default => NULL,
    };
    if ($topic !== NULL) {
      $this->changes->note($removal->project, $topic);
    }
  }

}
