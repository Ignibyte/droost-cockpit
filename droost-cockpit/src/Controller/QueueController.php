<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A project's queue: what agents start next, and what keeps one from it.
 */
final class QueueController extends WebController {

  /**
   * The queue: who is at work and the ready tickets in order.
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
  #[Does(tool: 'queue_place')]
  public function place(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'queue');
    $this->attempt(fn () => $this->cockpit->tickets->place($in->id, self::field($request, 'ticket'), self::field($request, 'where'), $this->person()));
    return $this->redirectToRoute('cockpit_queue', ['project' => $in->slug], Response::HTTP_SEE_OTHER);
  }

  /**
   * Holds the queue or releases it.
   *
   * The project's limits are set on its Settings page.
   */
  #[Route('/p/{project}/queue/hold', name: 'cockpit_queue_hold', methods: ['POST'])]
  #[Does(tool: 'queue_limits')]
  public function hold(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'queue');
    // "1" holds and "0" releases; anything else is the rule's to refuse.
    $hold = self::field($request, 'hold');
    $held = $hold === '1' ? TRUE : ($hold === '0' ? FALSE : NULL);
    $this->attempt(
      fn () => $this->cockpit->queue->setLimits($in, ['held' => $held], $this->person()),
      $held === TRUE ? 'The queue is held. What is being worked goes on; nothing new starts.' : 'The queue is released.',
    );
    return $this->redirectToRoute('cockpit_queue', ['project' => $in->slug], Response::HTTP_SEE_OTHER);
  }

}
