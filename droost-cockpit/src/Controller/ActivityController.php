<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What happened lately: to tickets, in runs, to people, and what was removed.
 */
final class ActivityController extends WebController {

  /**
   * The latest of one of the four logs.
   */
  #[Route('/activity', name: 'cockpit_activity', methods: ['GET'])]
  public function index(Request $request): Response {
    $asked = $request->query->get('log');
    $log = in_array($asked, ['runs', 'people', 'removed'], TRUE) ? $asked : 'tickets';
    // A project that is not the person's is read as none named, and none
    // named means theirs. The People log is not kept to one project.
    $slug = strtolower(trim((string) $request->query->get('project')));
    $mine = $this->workbench->projects();
    $project = NULL;
    foreach ($log === 'people' ? [] : $mine as $one) {
      $project = $one->slug === $slug ? $one : $project;
    }
    $of = $project === NULL ? $this->workbench->ids() : [$project->id];
    return $this->render('activity/index.html.twig', [
      'in' => $project,
      'log' => $log,
      'entries' => $log === 'tickets' ? $this->cockpit->tickets->activity($of, 150) : [],
      'events' => $log === 'runs' ? $this->cockpit->runs->latestEvents($of, 150) : [],
      'people' => $log === 'people' ? $this->cockpit->people->activity(150, $of) : [],
      'removals' => $log === 'removed' ? $this->cockpit->removals->latest($this->person(), $this->workbench->ids(), $project?->id, 150) : [],
    ]);
  }

}
