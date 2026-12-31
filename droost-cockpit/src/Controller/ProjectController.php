<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Entity\Membership;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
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
      ? $this->redirectToRoute('cockpit_project', ['project' => $slug], Response::HTTP_SEE_OTHER)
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
        : $this->redirectToRoute('cockpit_project', ['project' => $in->slug], Response::HTTP_SEE_OTHER);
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
      [$in->name, $this->generateUrl('cockpit_project', ['project' => $in->slug])],
    ]);
  }

  /**
   * One project: what it is, its facts, its documents, its seats, its people.
   */
  #[Route('/p/{project}', name: 'cockpit_project', methods: ['GET'])]
  public function show(string $project): Response {
    $in = $this->project($project);
    $members = $this->cockpit->members->of($in);
    $listed = array_map(static fn (Membership $membership): int => $membership->user->id, $members);
    return $this->render('project/show.html.twig', [
      'project' => $in,
      'members' => $members,
      'admins' => $this->cockpit->members->admins(),
      // Whom an admin can still let in: an admin is in already.
      'outside' => array_values(array_filter($this->cockpit->people->all(), static fn (User $person): bool => !$person->isAdmin() && !in_array($person->id, $listed, TRUE))),
      'counts' => $this->cockpit->projects->counts($in),
      'documents' => $this->cockpit->knowledge->documentEntities($in->id),
      'seats' => array_values(array_filter($this->cockpit->seats->all($in->id), static fn ($seat): bool => $seat->project !== NULL)),
      'first' => $this->cockpit->queue->firstPrompt($in),
      'first_most' => Queue::FIRST_PROMPT_MOST,
      // Where its tickets are read from, once it reads Jira; and, for an
      // admin, the accounts the environment names to choose from.
      'jira' => $in->readsJira() ? $this->cockpit->jira->about($in) : NULL,
      'jira_accounts' => $this->isGranted('ROLE_ADMIN') ? $this->cockpit->jira->accounts() : [],
    ]);
  }

  /**
   * Says where a project's tickets are read from: Jira, or nowhere.
   *
   * An admin's. The form names an account of the cockpit's environment and
   * the Jira project; it has no field for a site, a user or a token.
   */
  #[Route('/p/{project}/jira', name: 'cockpit_project_jira', methods: ['POST'])]
  #[Does(command: 'project:jira')]
  public function jira(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->denyAccessUnlessGranted('ROLE_ADMIN');
    $this->fromOurForm($request, 'project-jira');
    if (self::field($request, 'off') === '1') {
      $this->attempt(
        fn () => $this->cockpit->jira->off($in->slug, $this->person()),
        sprintf('%s no longer reads its tickets from Jira. They stay, as ordinary tickets.', $in->name),
      );
    }
    else {
      $this->attempt(
        fn () => $this->cockpit->jira->set($in->slug, self::field($request, 'account'), self::field($request, 'jira_project'), $this->person()),
        sprintf('%s reads its tickets from Jira. Read them now on its Tickets page, or: cockpit jira:read %s.', $in->name, $in->slug),
      );
    }
    return $this->redirectToRoute('cockpit_project', ['project' => $in->slug, '_fragment' => 'jira'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Sets what the project's agents are first told.
   *
   * Or goes back to the cockpit's own words.
   */
  #[Route('/p/{project}/first-prompt', name: 'cockpit_project_first_prompt', methods: ['POST'])]
  #[Does(tool: 'queue_limits')]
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
   * Lets a person into the project. An admin's.
   */
  #[Route('/p/{project}/members/add', name: 'cockpit_project_member_add', methods: ['POST'])]
  #[Does(command: 'member:add')]
  public function memberAdd(Request $request, string $project): Response {
    // The project first: to whoever is not in it, it is not there. Then
    // the admin, which says nothing of a project.
    $in = $this->project($project);
    $this->denyAccessUnlessGranted('ROLE_ADMIN');
    $this->fromOurForm($request, 'members');
    $username = trim(self::field($request, 'person'));
    $this->attempt(
      fn () => $this->cockpit->members->add($in, $this->cockpit->people->entity($username), $this->person()),
      sprintf('%s is in %s now. Its pages open for them at their next click.', $username, $in->name),
    );
    return $this->redirectToRoute('cockpit_project', ['project' => $in->slug, '_fragment' => 'members'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Takes a person out of the project. An admin's.
   */
  #[Route('/p/{project}/members/remove', name: 'cockpit_project_member_remove', methods: ['POST'])]
  #[Does(command: 'member:remove')]
  public function memberRemove(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->denyAccessUnlessGranted('ROLE_ADMIN');
    $this->fromOurForm($request, 'members');
    $username = trim(self::field($request, 'person'));
    $this->attempt(
      fn () => $this->cockpit->members->remove($in, $this->cockpit->people->entity($username), $this->person()),
      sprintf('%s is taken out of %s. Its pages are not there for them from their next click.', $username, $in->name),
    );
    return $this->redirectToRoute('cockpit_project', ['project' => $in->slug, '_fragment' => 'members'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Changes what a project says about itself.
   */
  #[Route('/p/{project}/edit', name: 'cockpit_project_edit', methods: ['POST'])]
  #[Does(tool: 'project_update')]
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
