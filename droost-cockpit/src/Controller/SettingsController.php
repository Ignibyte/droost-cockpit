<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\Queue;
use Droost\Cockpit\Entity\Membership;
use Droost\Cockpit\Entity\User;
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
   * The project's settings.
   *
   * Its two limits, what it says of itself, what its agents are told first,
   * its facts to read, who is in it, where its tickets are read from, and,
   * for an admin, the way to remove it.
   */
  #[Route('/p/{project}/settings', name: 'cockpit_settings', methods: ['GET'])]
  public function index(string $project): Response {
    $in = $this->project($project);
    $members = $this->cockpit->members->of($in);
    $listed = array_map(static fn (Membership $membership): int => $membership->user->id, $members);
    return $this->render('settings/index.html.twig', [
      'project' => $in,
      'limits' => $this->cockpit->queue->limits($in),
      'over_all' => $this->cockpit->queue->overAllLimits(),
      'first' => $this->cockpit->queue->firstPrompt($in),
      'first_most' => Queue::FIRST_PROMPT_MOST,
      'members' => $members,
      'admins' => $this->cockpit->members->admins(),
      // Whom an admin can still let in: an admin is in already.
      'outside' => array_values(array_filter($this->cockpit->people->all(), static fn (User $person): bool => !$person->isAdmin() && !in_array($person->id, $listed, TRUE))),
      // Where its tickets are read from, once it reads Jira; and, for an
      // admin, the accounts the environment names to choose from.
      'jira' => $in->readsJira() ? $this->cockpit->jira->about($in) : NULL,
      'jira_accounts' => $this->isGranted('ROLE_ADMIN') ? $this->cockpit->jira->accounts() : [],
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

  /**
   * Changes what a project says about itself.
   */
  #[Route('/p/{project}/settings/about', name: 'cockpit_settings_about', methods: ['POST'])]
  #[Does(tool: 'project_update')]
  public function about(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'project');
    $this->attempt(fn () => $this->cockpit->projects->update($in->slug, [
      'name' => self::field($request, 'name'),
      'description' => self::field($request, 'description'),
      'repo' => self::field($request, 'repo'),
    ]), 'Saved.');
    return $this->redirectToRoute('cockpit_settings', ['project' => $in->slug, '_fragment' => 'about'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Sets what the project's agents are first told.
   *
   * Or goes back to the cockpit's own words.
   */
  #[Route('/p/{project}/settings/first-prompt', name: 'cockpit_settings_first_prompt', methods: ['POST'])]
  #[Does(tool: 'queue_limits')]
  public function firstPrompt(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'project');
    $default = self::field($request, 'default') === '1';
    $this->attempt(
      fn () => $this->cockpit->queue->setLimits($in, ['first_prompt' => $default ? NULL : self::field($request, 'first_prompt')], $this->person()),
      $default ? 'Agents are told the cockpit\'s own words again.' : 'Saved. The next ticket an agent starts is given these words.',
    );
    return $this->redirectToRoute('cockpit_settings', ['project' => $in->slug, '_fragment' => 'first-prompt'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Lets a person into the project. An admin's.
   */
  #[Route('/p/{project}/settings/members/add', name: 'cockpit_settings_member_add', methods: ['POST'])]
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
    return $this->redirectToRoute('cockpit_settings', ['project' => $in->slug, '_fragment' => 'members'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Takes a person out of the project. An admin's.
   */
  #[Route('/p/{project}/settings/members/remove', name: 'cockpit_settings_member_remove', methods: ['POST'])]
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
    return $this->redirectToRoute('cockpit_settings', ['project' => $in->slug, '_fragment' => 'members'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Says where a project's tickets are read from: Jira, or nowhere.
   *
   * An admin's. The form names an account of the cockpit's environment and
   * the Jira project; it has no field for a site, a user or a token.
   */
  #[Route('/p/{project}/settings/jira', name: 'cockpit_settings_jira', methods: ['POST'])]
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
    return $this->redirectToRoute('cockpit_settings', ['project' => $in->slug, '_fragment' => 'jira'], Response::HTTP_SEE_OTHER);
  }

}
