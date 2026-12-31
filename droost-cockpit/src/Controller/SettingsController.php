<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A project's settings: a page of cards, one for each thing that is set.
 *
 * The cockpit has no Settings page for all projects: what is set here is
 * this project's and no other's.
 */
final class SettingsController extends WebController {

  /**
   * The project's settings: its two limits.
   */
  #[Route('/p/{project}/settings', name: 'cockpit_settings', methods: ['GET'])]
  public function index(string $project): Response {
    $in = $this->project($project);
    return $this->render('settings/index.html.twig', [
      'project' => $in,
      'limits' => $this->cockpit->queue->limits($in),
      'over_all' => $this->cockpit->queue->overAllLimits(),
    ]);
  }

  /**
   * Sets the project's limits: how many at once, and what a day may cost.
   */
  #[Route('/p/{project}/settings/limits', name: 'cockpit_settings_limits', methods: ['POST'])]
  #[Does(tool: 'queue_limits')]
  public function limits(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'settings');
    $this->attempt(fn () => $this->cockpit->queue->setLimits($in, [
      'at_once' => self::whole(self::field($request, 'at_once')),
      'day_budget_usd' => self::amount(self::field($request, 'day_budget_usd')),
    ], $this->person()), 'Limits saved.');
    return $this->redirectToRoute('cockpit_settings', ['project' => $in->slug, '_fragment' => 'limits'], Response::HTTP_SEE_OTHER);
  }

}
