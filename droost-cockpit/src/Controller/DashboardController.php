<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Extension\DashboardPanelInterface;
use Droost\Cockpit\Extension\DashboardPanelTitleInterface;
use Droost\Cockpit\Extension\Does;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The dashboard: every panel the cockpit and its extensions have.
 *
 * It is also where an admin sets the limits over all projects.
 */
final class DashboardController extends WebController {

  /**
   * Constructs the controller.
   *
   * @param \Droost\Cockpit\Cockpit $cockpit
   *   The cockpit.
   * @param \Droost\Cockpit\Web\Workbench $workbench
   *   Which project is being looked at.
   * @param iterable<\Droost\Cockpit\Extension\DashboardPanelInterface> $panels
   *   The panels.
   */
  public function __construct(
    Cockpit $cockpit,
    Workbench $workbench,
    #[AutowireIterator('cockpit.dashboard_panel')]
    private readonly iterable $panels,
  ) {
    parent::__construct($cockpit, $workbench);
  }

  /**
   * The cockpit at a glance.
   */
  #[Route('/', name: 'cockpit_dashboard', methods: ['GET'])]
  public function index(): Response {
    $panels = [];
    foreach ($this->panels as $panel) {
      $panels[] = $panel;
    }
    usort($panels, static fn ($a, $b): int => $a->weight() <=> $b->weight());
    $rendered = [];
    foreach ($panels as $panel) {
      $html = $panel->render(NULL);
      if ($html !== NULL) {
        $rendered[] = ['id' => $panel->id(), 'title' => self::heading($panel), 'html' => $html];
      }
    }
    return $this->render('dashboard/index.html.twig', [
      'panels' => $rendered,
      'over_all' => $this->cockpit->queue->overAllLimits(),
    ]);
  }

  /**
   * What a panel's section is headed.
   *
   * The title the panel gives, when it gives one. Otherwise its id, with
   * its dashes as spaces and its first letter a capital.
   */
  public static function heading(DashboardPanelInterface $panel): string {
    $title = $panel instanceof DashboardPanelTitleInterface ? trim($panel->title()) : '';
    return $title !== '' ? $title : ucfirst(trim(str_replace('-', ' ', $panel->id())));
  }

  /**
   * Sets the limits over all projects. An admin's.
   */
  #[Route('/limits', name: 'cockpit_limits', methods: ['POST'])]
  #[Does(ticket: 'TICKET-80')]
  #[IsGranted('ROLE_ADMIN')]
  public function limits(Request $request): Response {
    $this->fromOurForm($request, 'limits');
    $this->attempt(fn () => $this->cockpit->queue->setOverAll([
      'at_once' => self::whole(self::field($request, 'at_once')),
      'day_budget_usd' => self::amount(self::field($request, 'day_budget_usd')),
    ], $this->person()), 'The limits over all projects are saved.');
    return $this->redirectToRoute('cockpit_dashboard', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Turns to another project.
   */
  #[Route('/switch', name: 'cockpit_switch', methods: ['POST'])]
  #[Does(except: 'browser')]
  public function switch(Request $request): Response {
    $project = $this->theirs(self::field($request, 'project'));
    $this->fromOurForm($request, 'switch');
    $this->workbench->remember($project);
    return $this->redirectToRoute('cockpit_tickets', ['project' => $project->slug], Response::HTTP_SEE_OTHER);
  }

}
