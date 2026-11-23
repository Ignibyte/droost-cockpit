<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\Queue;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The projects the cockpit runs tickets for.
 */
final class ProjectController extends WebController {

  /**
   * Every project.
   */
  #[Route('/projects', name: 'cockpit_projects', methods: ['GET'])]
  public function index(): Response {
    $projects = [];
    foreach ($this->cockpit->projects->all() as $project) {
      $projects[] = ['project' => $project, 'counts' => $this->cockpit->projects->counts($project)];
    }
    return $this->render('project/index.html.twig', ['projects' => $projects]);
  }

  /**
   * Adds a project.
   */
  #[Route('/projects/add', name: 'cockpit_project_add', methods: ['POST'])]
  #[IsGranted('ROLE_ADMIN')]
  public function add(Request $request): Response {
    $this->fromOurForm($request, 'project');
    $slug = strtolower(trim(self::field($request, 'slug')));
    $added = $this->attempt(
      fn () => $this->cockpit->projects->create($slug, self::field($request, 'name'), self::field($request, 'description'), self::field($request, 'repo'), self::field($request, 'prefix', 'TICKET') ?: 'TICKET'),
      sprintf('Project %s added. Its agents need a seat: add one under Agents.', $slug),
    );
    return $added
      ? $this->redirectToRoute('cockpit_project', ['project' => $slug], Response::HTTP_SEE_OTHER)
      : $this->redirectToRoute('cockpit_projects', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * One project: what it is, its facts, its documents, its seats.
   */
  #[Route('/p/{project}', name: 'cockpit_project', methods: ['GET'])]
  public function show(string $project): Response {
    $in = $this->project($project);
    return $this->render('project/show.html.twig', [
      'project' => $in,
      'counts' => $this->cockpit->projects->counts($in),
      'documents' => $this->cockpit->knowledge->documentEntities($in->id),
      'seats' => array_values(array_filter($this->cockpit->seats->all($in->id), static fn ($seat): bool => $seat->project !== NULL)),
      'first' => $this->cockpit->queue->firstPrompt($in),
      'first_most' => Queue::FIRST_PROMPT_MOST,
    ]);
  }

  /**
   * Sets what the project's agents are first told.
   *
   * Or goes back to the cockpit's own words.
   */
  #[Route('/p/{project}/first-prompt', name: 'cockpit_project_first_prompt', methods: ['POST'])]
  public function firstPrompt(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'project');
    $default = self::field($request, 'default') === '1';
    $this->attempt(
      fn () => $this->cockpit->queue->setLimits($in, ['first_prompt' => $default ? NULL : self::field($request, 'first_prompt')], $this->person()),
      $default ? 'Agents are told the cockpit\'s own words again.' : 'Saved. The next ticket an agent starts is given these words.',
    );
    return $this->redirectToRoute('cockpit_project', ['project' => $in->slug, '_fragment' => 'first-prompt'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Changes what a project says about itself.
   */
  #[Route('/p/{project}/edit', name: 'cockpit_project_edit', methods: ['POST'])]
  public function edit(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'project');
    $this->attempt(fn () => $this->cockpit->projects->update($in->slug, [
      'name' => self::field($request, 'name'),
      'description' => self::field($request, 'description'),
      'repo' => self::field($request, 'repo'),
    ]), 'Saved.');
    return $this->redirectToRoute('cockpit_project', ['project' => $in->slug], Response::HTTP_SEE_OTHER);
  }

}
