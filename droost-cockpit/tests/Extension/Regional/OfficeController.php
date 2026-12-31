<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Extension\Regional;

use Droost\Cockpit\Controller\WebController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The extension's pages: one of a project, one that names no project.
 */
final class OfficeController extends WebController {

  /**
   * Each page that ran, as "project <slug>" or "all".
   *
   * @var list<string>
   */
  public array $ran = [];

  /**
   * One project's offices.
   */
  #[Route('/p/{project}/offices', name: 'regional_offices_project', methods: ['GET'])]
  public function ofProject(string $project): Response {
    $this->ran[] = 'project ' . $project;
    return new Response(sprintf('<p id="offices">Offices of %s.</p>', htmlspecialchars($this->project($project)->name)));
  }

  /**
   * Every office.
   */
  #[Route('/offices', name: 'regional_offices', methods: ['GET'])]
  public function all(): Response {
    $this->ran[] = 'all';
    return new Response('<p id="all-offices">Every office.</p>');
  }

}
