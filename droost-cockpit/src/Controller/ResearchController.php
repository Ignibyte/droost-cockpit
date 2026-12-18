<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\Research;
use Droost\Cockpit\Entity\ResearchPiece;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Research: the list of pieces, one piece, and their forms.
 *
 * As the scratchpads, they are not under a project: a person is shown those
 * of the projects they are in and those of every project, and another
 * project's is not found. With Research turned off (COCKPIT_RESEARCH=0)
 * every one of these pages is not found.
 */
#[Route('/research')]
final class ResearchController extends WebController {

  /**
   * The parts a form sends, a piece's title first.
   */
  private const FIELDS = ['title', 'question', 'sources', 'verified', 'inferred', 'age', 'decisions', 'body'];

  /**
   * Every piece the person reaches, the newest first.
   */
  #[Route('', name: 'cockpit_research', methods: ['GET'])]
  public function all(): Response {
    $this->on();
    return $this->render('research/index.html.twig', [
      'pieces' => $this->cockpit->research->latest($this->person(), NULL, 500),
    ]);
  }

  /**
   * Writes a new piece.
   */
  #[Route('/new', name: 'cockpit_research_new', methods: ['GET', 'POST'])]
  #[Does(tool: 'research_write')]
  public function new(Request $request): Response {
    $this->on();
    $values = array_fill_keys(self::FIELDS, '');
    $about = $this->workbench->project()->slug ?? '';
    if ($request->isMethod('POST')) {
      $about = self::field($request, 'project');
      foreach (self::FIELDS as $name) {
        $values[$name] = self::field($request, $name);
      }
      // A project that is not the person's is answered as one that is not
      // there, before anything else is said.
      $in = $about === '' ? NULL : $this->theirs($about);
      $this->fromOurForm($request, 'research');
      $id = NULL;
      $saved = $this->attempt(function () use ($in, $values, &$id): void {
        $piece = $this->cockpit->research->write($in?->id, $values, $this->person());
        $id = is_int($piece['id']) ? $piece['id'] : 0;
      }, 'Written.');
      if ($saved && is_int($id)) {
        return $this->redirectToRoute('cockpit_research_show', ['id' => $id], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('research/form.html.twig', [
      'piece' => NULL,
      'values' => $values,
      'about' => $about,
      'revision' => 0,
      'projects' => $this->workbench->projects(),
    ]);
  }

  /**
   * One piece, every part under its heading.
   */
  #[Route('/{id}', name: 'cockpit_research_show', methods: ['GET'], requirements: ['id' => '\d+'])]
  public function show(int $id): Response {
    $piece = $this->piece($id);
    return $this->render('research/show.html.twig', [
      'piece' => $piece,
      'parts' => Research::parts($piece),
      'headings' => array_map(static fn (array $part): string => $part[0], Research::PARTS),
    ]);
  }

  /**
   * Rewrites a piece, if it is as the person read it.
   */
  #[Route('/{id}/edit', name: 'cockpit_research_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'research_rewrite')]
  public function edit(Request $request, int $id): Response {
    $piece = $this->piece($id);
    $values = ['title' => $piece->title] + Research::parts($piece);
    // The revision the form was opened at: a form shown again after a
    // refusal keeps the one it came with, so it stays refused.
    $revision = $piece->revision;
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'research');
      foreach (self::FIELDS as $name) {
        $values[$name] = self::field($request, $name);
      }
      $read = self::field($request, 'revision');
      $revision = preg_match('/^\d{1,9}$/', $read) === 1 ? (int) $read : 0;
      $saved = $this->attempt(
        fn () => $this->cockpit->research->rewrite($piece->id, $revision, $values, $this->person()),
        'Saved.',
      );
      if ($saved) {
        return $this->redirectToRoute('cockpit_research_show', ['id' => $piece->id], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('research/form.html.twig', [
      'piece' => $piece,
      'values' => $values,
      'about' => '',
      'revision' => $revision,
      'projects' => [],
    ]);
  }

  /**
   * Removes a piece: a page that asks once more, and the form on it.
   */
  #[Route('/{id}/remove', name: 'cockpit_research_remove', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
  #[Does(except: 'removing')]
  public function remove(Request $request, int $id): Response {
    $piece = $this->piece($id);
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'remove');
      $removed = $this->attempt(
        fn () => $this->cockpit->research->remove($piece->id, $this->person(), self::field($request, 'reason')),
        sprintf('The research “%s” is removed. The Removed log under Activity says so.', $piece->title),
      );
      return $removed
        ? $this->redirectToRoute('cockpit_research', [], Response::HTTP_SEE_OTHER)
        : $this->redirectToRoute('cockpit_research_show', ['id' => $piece->id], Response::HTTP_SEE_OTHER);
    }
    return $this->askToRemove(sprintf('Remove the research “%s”?', $piece->title), [
      'Research' => $piece->title,
      'The question asked' => $piece->question,
      'About' => $piece->project === NULL ? 'Every project' : $piece->project->name,
      'Written by' => $piece->author,
      'Revision' => (string) $piece->revision,
    ], [
      'It leaves the Research page and every tool\'s answer. Its page answers "not found".',
    ], [
      'Every part of it as it stands, and who wrote it, are kept.',
      'Nothing is erased: whoever runs the cockpit can put it back.',
    ], [
      ['Research', $this->generateUrl('cockpit_research')],
      [$piece->title, $this->generateUrl('cockpit_research_show', ['id' => $piece->id])],
    ]);
  }

  /**
   * A piece the person reaches, or the page's "not found".
   */
  private function piece(int $id): ResearchPiece {
    $this->on();
    return $this->found(fn () => $this->cockpit->research->entity($id, $this->person()));
  }

  /**
   * Answers "not found" when this cockpit has Research turned off.
   */
  private function on(): void {
    if (!$this->cockpit->research->on()) {
      throw new NotFoundHttpException('This cockpit has Research turned off (COCKPIT_RESEARCH is 0).');
    }
  }

}
