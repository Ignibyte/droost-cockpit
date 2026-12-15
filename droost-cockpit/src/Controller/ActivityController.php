<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What happened lately: to tickets, in runs, and to people's passwords.
 */
final class ActivityController extends WebController {

  /**
   * The latest of one of the three logs.
   */
  #[Route('/activity', name: 'cockpit_activity', methods: ['GET'])]
  public function index(Request $request): Response {
    $slug = trim((string) $request->query->get('project'));
    $project = $slug === '' ? NULL : $this->cockpit->projects->find($slug);
    $asked = $request->query->get('log');
    $log = in_array($asked, ['runs', 'people'], TRUE) ? $asked : 'tickets';
    if ($log === 'people') {
      // A person is of no project.
      $project = NULL;
    }
    return $this->render('activity/index.html.twig', [
      'in' => $project,
      'log' => $log,
      'entries' => $log === 'tickets' ? $this->cockpit->tickets->activity($project?->id, 150) : [],
      'events' => $log === 'runs' ? $this->cockpit->runs->latestEvents($project?->id, 150) : [],
      'people' => $log === 'people' ? $this->cockpit->people->activity(150) : [],
    ]);
  }

}
