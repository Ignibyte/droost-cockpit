<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\ClaudeFiles;
use Droost\Cockpit\Domain\Diff;
use Droost\Cockpit\Domain\DocumentEdits;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Extension\Does;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A project's Skills page: what an agent is told there, its hooks, its skills.
 *
 * Three things and nothing else. The project's AGENTS.md and CLAUDE.md, as
 * it last sent them, each with a box a person writes an edit in; the hooks
 * in its `.claude/settings.json`; and its skills and commands. The hooks,
 * the skills and the commands are read here and never changed. An edit is
 * kept by the cockpit and written into no checkout (DocumentEdits).
 */
#[Route('/p/{project}/skills')]
final class SkillsController extends WebController {

  public function __construct(
    Cockpit $cockpit,
    Workbench $workbench,
    private readonly DocumentEdits $edits,
  ) {
    parent::__construct($cockpit, $workbench);
  }

  /**
   * The page.
   */
  #[Route('', name: 'cockpit_skills', methods: ['GET'])]
  public function index(string $project): Response {
    return $this->page($this->project($project));
  }

  /**
   * Keeps a person's edit of AGENTS.md or CLAUDE.md.
   *
   * A refusal is shown on the page with what was typed still in the box.
   */
  #[Route('/edit', name: 'cockpit_skills_edit', methods: ['POST'])]
  #[Does(except: 'told')]
  public function edit(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'skills');
    $path = self::field($request, 'path');
    $typed = self::field($request, 'body');
    try {
      $file = $this->cockpit->knowledge->document($in->id, $path)['body'];
      $typed = DocumentEdits::typed($typed, $file);
    }
    catch (CockpitError) {
      // The rule says what is wrong with the path, below.
    }
    try {
      $this->edits->save($in, $path, $typed, $this->person(), (int) self::field($request, 'seen', '0'));
    }
    catch (CockpitError $refused) {
      $this->addFlash('error', ucfirst($refused->getMessage()));
      return $this->page($in, [$path => $typed], $refused->status);
    }
    $this->addFlash('success', sprintf('The edit of %s is kept. It is not in the project yet: the page says how it gets there.', $path));
    return $this->redirectToRoute('cockpit_skills', ['project' => $in->slug, '_fragment' => self::anchor($path)], Response::HTTP_SEE_OTHER);
  }

  /**
   * Withdraws the edit that waits for a file.
   */
  #[Route('/withdraw', name: 'cockpit_skills_withdraw', methods: ['POST'])]
  #[Does(except: 'told')]
  public function withdraw(Request $request, string $project): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'skills');
    $path = self::field($request, 'path');
    $this->attempt(
      fn () => $this->edits->withdraw($in, $path, $this->person()),
      sprintf('The edit of %s is withdrawn. The file is shown as the project sent it.', $path),
    );
    return $this->redirectToRoute('cockpit_skills', ['project' => $in->slug, '_fragment' => self::anchor($path)], Response::HTTP_SEE_OTHER);
  }

  /**
   * The waiting edit's text, as a file of plain text to download.
   *
   * The same bytes `cockpit project:edited` prints.
   */
  #[Route('/edited/{path}', name: 'cockpit_skills_edited', methods: ['GET'], requirements: ['path' => 'AGENTS\.md|CLAUDE\.md'])]
  public function edited(string $project, string $path): Response {
    $in = $this->project($project);
    $text = $this->found(fn () => $this->edits->text($in, $path));
    return new Response($text, Response::HTTP_OK, [
      'Content-Type' => 'text/plain; charset=UTF-8',
      'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $path),
      'X-Content-Type-Options' => 'nosniff',
      'Cache-Control' => 'no-store',
    ]);
  }

  /**
   * Draws the page.
   *
   * @param \Droost\Cockpit\Entity\Project $in
   *   The project.
   * @param array<string, string> $typed
   *   What a person typed in a file's box and could not save, by path.
   * @param int $status
   *   The answer's status.
   */
  private function page(Project $in, array $typed = [], int $status = Response::HTTP_OK): Response {
    $files = [];
    foreach ($this->edits->files($in) as $file) {
      $files[] = $file + [
        'anchor' => self::anchor($file['path']),
        'lines' => $file['diff'] === '' ? [] : Diff::files($file['diff']),
        'text' => $typed[$file['path']] ?? ($file['waiting'] !== NULL ? $file['waiting']->body : $file['document']->body),
      ];
    }
    $documents = $this->cockpit->knowledge->documentEntities($in->id);
    $settings = NULL;
    foreach ($documents as $document) {
      if ($document->path === ClaudeFiles::SETTINGS) {
        $settings = $document;
      }
    }
    return $this->render('skills/index.html.twig', [
      'project' => $in,
      'files' => $files,
      'settings' => $settings,
      'hooks' => $settings === NULL ? NULL : ClaudeFiles::hooks($settings->body),
      'skills' => ClaudeFiles::skills($documents),
      'commands' => ClaudeFiles::commands($documents),
    ], new Response('', $status));
  }

  /**
   * A file's place on the page: `file-agents-md`.
   */
  private static function anchor(string $path): string {
    return 'file-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($path)), '-');
  }

}
