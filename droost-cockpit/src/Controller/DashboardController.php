<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The dashboard: every panel the cockpit and its extensions have.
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
        $rendered[] = ['id' => $panel->id(), 'width' => $panel->width(), 'html' => $html];
      }
    }
    return $this->render('dashboard/index.html.twig', ['panels' => $rendered]);
  }

  /**
   * Turns to another project.
   */
  #[Route('/switch', name: 'cockpit_switch', methods: ['POST'])]
  public function switch(Request $request): Response {
    $project = $this->theirs(self::field($request, 'project'));
    $this->fromOurForm($request, 'switch');
    $this->workbench->remember($project);
    return $this->redirectToRoute('cockpit_tickets', ['project' => $project->slug], Response::HTTP_SEE_OTHER);
  }

}
