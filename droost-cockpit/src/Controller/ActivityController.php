<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The address the Activity page had, which leads to the Agents page.
 *
 * The four logs (tickets, run events, people, removed) are the lower part
 * of the Agents page now. An address a person kept still works: it leads
 * to that part, with the log and the project it was asked with. It shows
 * nobody a log itself.
 */
final class ActivityController extends WebController {

  /**
   * Leads to the Activity part of the Agents page, for good.
   */
  #[Route('/activity', name: 'cockpit_activity', methods: ['GET'])]
  public function index(Request $request): Response {
    $to = [];
    $log = $request->query->get('log');
    if (in_array($log, ['runs', 'people', 'removed'], TRUE)) {
      $to['log'] = $log;
    }
    $project = trim((string) $request->query->get('project'));
    if ($project !== '') {
      $to['project'] = $project;
    }
    return $this->redirectToRoute('cockpit_agents', $to + ['_fragment' => 'activity'], Response::HTTP_MOVED_PERMANENTLY);
  }

}
