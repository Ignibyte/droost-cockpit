<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What happened lately: to tickets, and in runs.
 */
final class ActivityController extends WebController {

  /**
   * The latest of both logs.
   */
  #[Route('/activity', name: 'cockpit_activity', methods: ['GET'])]
  public function index(Request $request): Response {
    $slug = trim((string) $request->query->get('project'));
    $project = $slug === '' ? NULL : $this->cockpit->projects->find($slug);
    $log = $request->query->get('log') === 'runs' ? 'runs' : 'tickets';
    return $this->render('activity/index.html.twig', [
      'in' => $project,
      'log' => $log,
      'entries' => $log === 'tickets' ? $this->cockpit->tickets->activity($project?->id, 150) : [],
      'events' => $log === 'runs' ? $this->cockpit->runs->latestEvents($project?->id, 150) : [],
    ]);
  }

}
