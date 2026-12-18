<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Entity\Scratchpad;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The scratchpads: the current one, the list, one, and their forms.
 *
 * They are not under a project: a person is shown those of the projects
 * they are in and those of every project, and another project's is not
 * found.
 */
#[Route('/scratchpad')]
final class ScratchpadController extends WebController {

  /**
   * The current scratchpad: the newest the person reaches.
   */
  #[Route('', name: 'cockpit_scratchpad', methods: ['GET'])]
  public function current(): Response {
    return $this->render('scratchpad/show.html.twig', [
      'pad' => $this->cockpit->scratchpads->current($this->person()),
      'current' => TRUE,
    ]);
  }

  /**
   * Every scratchpad the person reaches, the newest first.
   */
  #[Route('/all', name: 'cockpit_scratchpads', methods: ['GET'])]
  public function all(): Response {
    return $this->render('scratchpad/index.html.twig', [
      'pads' => $this->cockpit->scratchpads->latest($this->person(), NULL, 500),
    ]);
  }

  /**
   * Writes a new scratchpad.
   */
  #[Route('/new', name: 'cockpit_scratchpad_new', methods: ['GET', 'POST'])]
  #[Does(tool: 'scratchpad_write')]
  public function new(Request $request): Response {
    $values = [
      'project' => $this->workbench->project()->slug ?? '',
      'title' => '',
      'summary' => '',
      'source' => '',
      'body' => '',
    ];
    if ($request->isMethod('POST')) {
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      // A project that is not the person's is answered as one that is not
      // there, before anything else is said.
      $in = $values['project'] === '' ? NULL : $this->theirs($values['project']);
      $this->fromOurForm($request, 'scratchpad');
      $id = NULL;
      $saved = $this->attempt(function () use ($in, $values, &$id): void {
        $pad = $this->cockpit->scratchpads->write($in?->id, $values['title'], $values['summary'], $values['source'], $values['body'], $this->person());
        $id = is_int($pad['id']) ? $pad['id'] : 0;
      }, 'Written. It is the current scratchpad.');
      if ($saved && is_int($id)) {
        return $this->redirectToRoute('cockpit_scratchpad_show', ['id' => $id], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('scratchpad/form.html.twig', [
      'pad' => NULL,
      'values' => $values,
      'revision' => 0,
      'projects' => $this->workbench->projects(),
    ]);
  }

  /**
   * One scratchpad.
   */
  #[Route('/{id}', name: 'cockpit_scratchpad_show', methods: ['GET'], requirements: ['id' => '\d+'])]
  public function show(int $id): Response {
    $pad = $this->pad($id);
    return $this->render('scratchpad/show.html.twig', [
      'pad' => $pad,
      'current' => $this->cockpit->scratchpads->current($this->person())?->id === $pad->id,
    ]);
  }

  /**
   * Rewrites a scratchpad, if it is as the person read it.
   */
  #[Route('/{id}/edit', name: 'cockpit_scratchpad_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'scratchpad_rewrite')]
  public function edit(Request $request, int $id): Response {
    $pad = $this->pad($id);
    $values = [
      'title' => $pad->title,
      'summary' => $pad->summary,
      'source' => $pad->source,
      'body' => $pad->body,
    ];
    // The revision the form was opened at: a form shown again after a
    // refusal keeps the one it came with, so it stays refused.
    $revision = $pad->revision;
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'scratchpad');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $read = self::field($request, 'revision');
      $revision = preg_match('/^\d{1,9}$/', $read) === 1 ? (int) $read : 0;
      $saved = $this->attempt(
        fn () => $this->cockpit->scratchpads->rewrite($pad->id, $revision, $values['title'], $values['summary'], $values['source'], $values['body'], $this->person()),
        'Saved.',
      );
      if ($saved) {
        return $this->redirectToRoute('cockpit_scratchpad_show', ['id' => $pad->id], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('scratchpad/form.html.twig', [
      'pad' => $pad,
      'values' => $values,
      'revision' => $revision,
      'projects' => [],
    ]);
  }

  /**
   * Removes a scratchpad: a page that asks once more, and the form on it.
   */
  #[Route('/{id}/remove', name: 'cockpit_scratchpad_remove', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
  #[Does(except: 'removing')]
  public function remove(Request $request, int $id): Response {
    $pad = $this->pad($id);
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'remove');
      $removed = $this->attempt(
        fn () => $this->cockpit->scratchpads->remove($pad->id, $this->person(), self::field($request, 'reason')),
        sprintf('The scratchpad “%s” is removed. The Removed log under Activity says so.', $pad->title),
      );
      return $removed
        ? $this->redirectToRoute('cockpit_scratchpads', [], Response::HTTP_SEE_OTHER)
        : $this->redirectToRoute('cockpit_scratchpad_show', ['id' => $pad->id], Response::HTTP_SEE_OTHER);
    }
    return $this->askToRemove(sprintf('Remove the scratchpad “%s”?', $pad->title), [
      'Scratchpad' => $pad->title,
      'About' => $pad->project === NULL ? 'Every project' : $pad->project->name,
      'Written by' => $pad->author,
      'Revision' => (string) $pad->revision,
    ], [
      'It leaves the Scratchpad page, the list of scratchpads and every tool\'s answer. Its page answers "not found".',
      'When it is the current scratchpad, the one written before it becomes the current one.',
    ], [
      'Its text as it stands, and who wrote it, are kept.',
      'Nothing is erased: whoever runs the cockpit can put it back.',
    ], [
      ['Scratchpad', $this->generateUrl('cockpit_scratchpad')],
      ['All', $this->generateUrl('cockpit_scratchpads')],
      [$pad->title, $this->generateUrl('cockpit_scratchpad_show', ['id' => $pad->id])],
    ]);
  }

  /**
   * A scratchpad the person reaches, or the page's "not found".
   */
  private function pad(int $id): Scratchpad {
    return $this->found(fn () => $this->cockpit->scratchpads->entity($id, $this->person()));
  }

}
