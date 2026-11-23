<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A project's queue: what agents start next, and what keeps one from it.
 */
final class QueueController extends WebController {

  /**
   * The queue: who is at work, the ready tickets in order, the limits.
   */
  #[Route('/p/{project}/queue', name: 'cockpit_queue', methods: ['GET'])]
  public function index(string $project): Response {
    $in = $this->project($project);
    $look = $this->cockpit->queue->look($in);
    $stuck = [];
    foreach ($look['working'] as $at) {
      if ($at['session'] !== NULL) {
        $stuck[$at['session']->id] = $this->cockpit->sessions->stuck($at['session']);
      }
    }
    return $this->render('queue/index.html.twig', ['project' => $in, 'look' => $look, 'stuck' => $stuck]);
  }

  /**
   * Places a ready ticket: top, up, down or bottom.
   */
  #[Route('/p/{project}/queue/place', name: 'cockpit_queue_place', methods: ['POST'])]
  public function place(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'queue');
    $this->attempt(fn () => $this->cockpit->tickets->place($in->id, self::field($request, 'ticket'), self::field($request, 'where'), $this->person()));
    return $this->redirectToRoute('cockpit_queue', ['project' => $in->slug], Response::HTTP_SEE_OTHER);
  }

  /**
   * Holds or releases the queue, or sets its limits.
   */
  #[Route('/p/{project}/queue/limits', name: 'cockpit_queue_limits', methods: ['POST'])]
  public function limits(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'queue');
    $hold = self::field($request, 'hold');
    if ($hold !== '') {
      $changes = ['held' => $hold === '1'];
      $done = $hold === '1' ? 'The queue is held. What is being worked goes on; nothing new starts.' : 'The queue is released.';
    }
    else {
      $changes = [
        'at_once' => self::whole(self::field($request, 'at_once')),
        'day_budget_usd' => self::amount(self::field($request, 'day_budget_usd')),
        'run_budget_usd' => self::amount(self::field($request, 'run_budget_usd')),
      ];
      $done = 'Limits saved.';
    }
    $this->attempt(fn () => $this->cockpit->queue->setLimits($in, $changes, $this->person()), $done);
    return $this->redirectToRoute('cockpit_queue', ['project' => $in->slug], Response::HTTP_SEE_OTHER);
  }

  /**
   * A whole number a person typed; what is no number is given as typed.
   */
  private static function whole(string $typed): int|string {
    $typed = trim($typed);
    return $typed === '' ? 0 : (preg_match('/^\d{1,4}$/', $typed) === 1 ? (int) $typed : $typed);
  }

  /**
   * An amount a person typed, NULL for none; what is no amount as typed.
   */
  private static function amount(string $typed): float|string|null {
    $typed = trim(ltrim(trim($typed), '$'));
    return $typed === '' ? NULL : (is_numeric($typed) ? (float) $typed : $typed);
  }

}
