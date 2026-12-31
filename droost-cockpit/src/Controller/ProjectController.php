<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The projects the cockpit runs tickets for.
 */
final class ProjectController extends WebController {

  /**
   * The projects the person is in; every project, for an admin.
   *
   * An admin has the form of the limits over all projects here as well.
   */
  #[Route('/projects', name: 'cockpit_projects', methods: ['GET'])]
  public function index(): Response {
    $projects = [];
    foreach ($this->workbench->projects() as $project) {
      $projects[] = ['project' => $project, 'counts' => $this->cockpit->projects->counts($project)];
    }
    return $this->render('project/index.html.twig', [
      'projects' => $projects,
      'over_all' => $this->cockpit->queue->overAllLimits(),
    ]);
  }

  /**
   * Adds a project.
   */
  #[Route('/projects/add', name: 'cockpit_project_add', methods: ['POST'])]
  #[Does(tool: 'project_create', command: 'project:add')]
  #[IsGranted('ROLE_ADMIN')]
  public function add(Request $request): Response {
    $this->fromOurForm($request, 'project');
    $slug = strtolower(trim(self::field($request, 'slug')));
    $added = $this->attempt(
      fn () => $this->cockpit->projects->create($slug, self::field($request, 'name'), self::field($request, 'description'), self::field($request, 'repo'), self::field($request, 'prefix', 'TICKET') ?: 'TICKET'),
      sprintf('Project %s added. Its agents need a seat: add one under Agents.', $slug),
    );
    return $added
      ? $this->redirectToRoute('cockpit_settings', ['project' => $slug], Response::HTTP_SEE_OTHER)
      : $this->redirectToRoute('cockpit_projects', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Removes a project: a page that asks once more, and the form on it.
   *
   * An admin's. Under /projects and not under the project's own pages, so
   * it is forbidden to anyone else whatever slug they ask for, and says
   * nothing of whether there is such a project.
   */
  #[Route('/projects/{project}/remove', name: 'cockpit_project_remove', methods: ['GET', 'POST'])]
  #[Does(except: 'removing')]
  #[IsGranted('ROLE_ADMIN')]
  public function remove(Request $request, string $project): Response {
    $in = $this->theirs($project);
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'remove');
      $removed = $this->attempt(
        fn () => $this->cockpit->projects->remove($in->slug, $this->person(), self::field($request, 'reason')),
        sprintf('The project %s is removed, with everything in it. Its slug is free.', $in->slug),
      );
      return $removed
        ? $this->redirectToRoute('cockpit_projects', [], Response::HTTP_SEE_OTHER)
        : $this->redirectToRoute('cockpit_settings', ['project' => $in->slug, '_fragment' => 'remove'], Response::HTTP_SEE_OTHER);
    }
    $goes = ['It leaves the list of projects, and nothing of it is on any page, in any tool\'s answer or in any program\'s: its tickets, runs, questions, sessions, specs, knowledge and log lines. Its pages answer "not found".'];
    $seats = array_values(array_filter($this->cockpit->seats->all($in->id), static fn (Seat $seat): bool => $seat->project !== NULL));
    if ($seats !== []) {
      $goes[] = sprintf('Its seats are ended, and their tokens stop working: %s.', implode(', ', array_map(static fn (Seat $seat): string => $seat->name, $seats)));
    }
    $counts = $this->cockpit->projects->counts($in);
    return $this->askToRemove(sprintf('Remove the project %s?', $in->name), [
      'Project' => $in->name,
      'Slug' => $in->slug,
      'Tickets' => (string) array_sum($counts),
    ], $goes, [
      'Every row of it is kept: nothing is erased, and whoever runs the cockpit can put it back.',
      sprintf('Its slug, %s, is free for a new project, whose first ticket is number 1.', $in->slug),
    ], [
      ['Projects', $this->generateUrl('cockpit_projects')],
      [$in->name, $this->generateUrl('cockpit_settings', ['project' => $in->slug])],
    ]);
  }

  /**
   * A project's own address, which leads to its Skills page.
   *
   * To a person who is not in the project it is not there.
   */
  #[Route('/p/{project}', name: 'cockpit_project', methods: ['GET'])]
  public function show(string $project): Response {
    $in = $this->project($project);
    return $this->redirectToRoute('cockpit_skills', ['project' => $in->slug], Response::HTTP_MOVED_PERMANENTLY);
  }

}
