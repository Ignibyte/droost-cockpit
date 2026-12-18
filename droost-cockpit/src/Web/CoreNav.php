<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web;

use Droost\Cockpit\Domain\Pages;
use Droost\Cockpit\Domain\Research;
use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\NavItem;
use Droost\Cockpit\Extension\NavProviderInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The cockpit's own navigation links.
 */
final class CoreNav implements NavProviderInterface {

  public function __construct(
    private readonly Runs $runs,
    private readonly Sessions $sessions,
    private readonly Security $security,
    private readonly Workbench $workbench,
    private readonly Research $research,
    private readonly Pages $pages,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function items(?Project $project): iterable {
    // What waits in the person's projects, and in no other.
    $mine = $this->workbench->ids();
    $open = count($this->sessions->waiting($mine)) + count($this->runs->questionEntities($mine, 'open'));
    yield new NavItem('Dashboard', 'cockpit_dashboard', [], 'dashboard', '', 0);
    yield new NavItem('Questions', 'cockpit_questions', [], 'questions', '', 10, $open > 0 ? $open : NULL, 'cockpit_question');
    yield new NavItem('Agents', 'cockpit_agents', [], 'agents', '', 20, NULL, 'cockpit_agent');
    yield new NavItem('Activity', 'cockpit_activity', [], 'activity', '', 30);
    yield new NavItem('Scratchpad', 'cockpit_scratchpad', [], 'scratchpad', '', 40, NULL, 'cockpit_scratchpad');
    if ($this->research->on()) {
      // Turned off, Research has no page, so nobody is shown the link.
      yield new NavItem('Research', 'cockpit_research', [], 'research', '', 45, NULL, 'cockpit_research');
    }
    if ($this->pages->on()) {
      // Turned off, Pages have no address, so nobody is shown the link.
      yield new NavItem('Pages', 'cockpit_pages', [], 'pages', '', 47, NULL, 'cockpit_page');
    }
    yield new NavItem('To-do', 'cockpit_todos', [], 'todo', '', 50, NULL, 'cockpit_todo');
    yield new NavItem('Vault', 'cockpit_vault', [], 'vault', '', 60, NULL, 'cockpit_vault');
    if ($project !== NULL) {
      $in = ['project' => $project->slug];
      yield new NavItem('Tickets', 'cockpit_tickets', $in, 'tickets', $project->name, 0, NULL, 'cockpit_ticket');
      yield new NavItem('Queue', 'cockpit_queue', $in, 'queue', $project->name, 5, NULL, 'cockpit_queue');
      yield new NavItem('Runs', 'cockpit_runs', $in, 'runs', $project->name, 10, NULL, 'cockpit_run');
      yield new NavItem('Specs', 'cockpit_specs', $in, 'specs', $project->name, 20, NULL, 'cockpit_spec');
      yield new NavItem('Knowledge', 'cockpit_knowledge', $in, 'knowledge', $project->name, 30, NULL, 'cockpit_knowledge');
      yield new NavItem('About', 'cockpit_project', $in, 'settings', $project->name, 40, NULL, 'cockpit_project_');
    }
    yield new NavItem('Projects', 'cockpit_projects', [], 'projects', 'Cockpit', 0);
    if ($this->security->isGranted('ROLE_ADMIN')) {
      // Only an admin may open it, so nobody else is shown the link.
      yield new NavItem('People', 'cockpit_people', [], 'user', 'Cockpit', 5, NULL, 'cockpit_people');
    }
    yield new NavItem('Extensions', 'cockpit_extensions', [], 'extensions', 'Cockpit', 10);
  }

}
