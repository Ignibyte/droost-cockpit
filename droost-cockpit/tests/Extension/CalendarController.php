<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Controller\WebController;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\Does;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * An extension's pages: one of a project, one of every project.
 *
 * Neither asks who is signed in: the page of a project takes it from
 * WebController::project(), and the other asks the cockpit which projects
 * there are, as a template and as a class would.
 */
final class CalendarController extends WebController {

  public function __construct(
    Cockpit $cockpit,
    Workbench $workbench,
    private readonly Environment $twig,
  ) {
    parent::__construct($cockpit, $workbench);
  }

  /**
   * One project's releases.
   */
  #[Route('/p/{project}/release-calendar', name: 'release_calendar_project', methods: ['GET'])]
  public function ofProject(string $project): Response {
    $in = $this->project($project);
    return new Response(sprintf('<p id="releases">Releases of %s.</p>', htmlspecialchars($in->name)));
  }

  /**
   * Every project's releases: what Twig and the workbench give an extension.
   */
  #[Route('/release-calendar', name: 'release_calendar', methods: ['GET'])]
  public function all(): Response {
    $template = '<p id="twig-current">{{ cockpit_project() ? cockpit_project().slug : "none" }}</p>'
      . '<p id="twig-all">{% for one in cockpit_projects() %}{{ one.slug }} {% endfor %}</p>';
    $slugs = array_map(static fn (Project $one): string => $one->slug, $this->workbench->projects());
    return new Response($this->twig->createTemplate($template)->render() . sprintf('<p id="workbench-all">%s</p>', htmlspecialchars(implode(' ', $slugs))));
  }

  /**
   * An action that says which of the extension's tools does the same.
   *
   * It has no route of its own: ActionsTest gives it one, to see that the
   * check reads an extension's controller as it reads the cockpit's.
   */
  #[Does(tool: 'release_calendar')]
  public function plan(): Response {
    return new Response('', Response::HTTP_NO_CONTENT);
  }

  /**
   * An action that says nothing of what else does the same.
   */
  public function clear(): Response {
    return new Response('', Response::HTTP_NO_CONTENT);
  }

}
