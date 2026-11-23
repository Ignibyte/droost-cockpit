<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web;

use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Entity\Project;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Which project the person at the pages is looking at.
 *
 * A page under /p/<project> says so itself. Elsewhere it is the one they
 * last looked at, or the cockpit's first.
 */
final class Workbench {

  public function __construct(
    private readonly RequestStack $requests,
    private readonly Projects $projects,
  ) {}

  /**
   * The project being looked at, or NULL when the cockpit has none.
   */
  public function project(): ?Project {
    $request = $this->requests->getMainRequest();
    $slug = $request?->attributes->get('project');
    if (!is_string($slug) || $slug === '') {
      $slug = $request !== NULL && $request->hasSession() ? $request->getSession()->get('cockpit.project') : NULL;
    }
    $project = is_string($slug) && $slug !== '' ? $this->projects->find($slug) : NULL;
    return $project ?? ($this->projects->all()[0] ?? NULL);
  }

  /**
   * Remembers the project a person turned to.
   */
  public function remember(Project $project): void {
    $request = $this->requests->getMainRequest();
    if ($request !== NULL && $request->hasSession()) {
      $request->getSession()->set('cockpit.project', $project->slug);
    }
  }

}
