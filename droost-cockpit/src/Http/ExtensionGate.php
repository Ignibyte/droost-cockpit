<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Droost\Cockpit\Domain\Extensions;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Answers a page of an extension that is off as a page that is not there.
 *
 * It looks at the controller a request found before that controller runs.
 * A controller of an extension that is for projects answers a page whose
 * address names a project only when the extension is on for that project,
 * and a page that names none only when it is on for at least one project
 * the person may use. A project that is not the person's is answered as one
 * that is not there, whether the extension is on for it or off. Every other
 * controller is let be.
 */
final class ExtensionGate {

  public function __construct(
    private readonly Extensions $extensions,
    private readonly Projects $projects,
    private readonly Workbench $workbench,
  ) {}

  /**
   * Refuses the controller of an extension that is off here.
   */
  #[AsEventListener]
  public function onController(ControllerEvent $event): void {
    $controller = $event->getController();
    $object = is_array($controller) ? $controller[0] : $controller;
    if (!is_object($object) && !is_string($object)) {
      return;
    }
    $extension = $this->extensions->of($object);
    if ($extension === NULL) {
      return;
    }
    $person = $this->workbench->person();
    $attributes = $event->getRequest()->attributes;
    if ($attributes->has('project')) {
      $slug = $attributes->get('project');
      $slug = is_string($slug) ? $slug : '';
      $project = $this->projects->find($slug);
      if ($project === NULL || $person === NULL || !$person->mayUse($project->id)) {
        throw new NotFoundHttpException(sprintf('No project %s.', $slug));
      }
      if (!$this->extensions->on($extension['name'], $project)) {
        throw new NotFoundHttpException(sprintf('%s is off for %s.', $extension['title'], $project->name));
      }
      return;
    }
    if ($person === NULL || $this->extensions->projects($extension['name'], $person) === []) {
      throw new NotFoundHttpException(sprintf('%s is on for none of your projects.', $extension['title']));
    }
  }

}
