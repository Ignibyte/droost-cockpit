<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A project's droost runs, as their events tell them.
 */
#[Route('/p/{project}/runs')]
final class RunController extends WebController {

  /**
   * The runs, newest first.
   */
  #[Route('', name: 'cockpit_runs', methods: ['GET'])]
  public function index(Request $request, string $project): Response {
    $in = $this->project($project);
    $status = (string) $request->query->get('status');
    $status = in_array($status, ['active', 'running', 'waiting', 'completed', 'reset', 'abandoned'], TRUE) ? $status : '';
    return $this->render('run/index.html.twig', [
      'project' => $in,
      'status' => $status,
      'runs' => $this->cockpit->runs->entities($in->id, $status === '' ? NULL : $status, NULL, 200),
    ]);
  }

  /**
   * One run and its events.
   */
  #[Route('/{run}', name: 'cockpit_run', methods: ['GET'])]
  public function show(string $project, string $run): Response {
    $in = $this->project($project);
    $entity = $this->found(fn () => $this->cockpit->runs->entity($in->id, $run));
    return $this->render('run/show.html.twig', [
      'project' => $in,
      'run' => $entity,
      'events' => $this->cockpit->runs->events($entity, 500),
      'questions' => $this->cockpit->runs->questionEntities($in->id, 'all', $entity->runId),
    ]);
  }

}
