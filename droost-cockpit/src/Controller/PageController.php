<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\Pages;
use Droost\Cockpit\Entity\Page;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages: the list, the forms, one page at its own address, and its versions.
 *
 * A page is written and rewritten by a seat, through a tool, and by a
 * person, here. They are not under a project: a person is shown those of
 * the projects they are in and those of every project, and another
 * project's is not found. With Pages turned off (COCKPIT_PAGES=0) every one
 * of these addresses is not found, and so are the ones scratchpads and
 * research had (LegacyPageController).
 */
#[Route('/pages')]
final class PageController extends WebController {

  /**
   * What a form of a page holds, by the names of its fields.
   */
  private const FIELDS = ['title', 'kind', 'summary', 'source', 'content'];

  /**
   * Every page the person reaches, the newest first, or those of one kind.
   */
  #[Route('', name: 'cockpit_pages', methods: ['GET'])]
  public function all(Request $request): Response {
    $this->on();
    $kind = $this->kindAsked($request);
    return $this->render('page/index.html.twig', [
      'pages' => $this->cockpit->pages->latest($this->person(), NULL, 500, $kind),
      'kind' => $kind,
      'kinds' => Pages::KINDS,
    ]);
  }

  /**
   * Writes a new page.
   */
  #[Route('/new', name: 'cockpit_page_new', methods: ['GET', 'POST'])]
  #[Does(tool: 'page_write')]
  public function new(Request $request): Response {
    $this->on();
    $kind = $this->kindAsked($request) ?? 'note';
    $values = [
      'title' => '',
      'kind' => $kind,
      'summary' => '',
      'source' => '',
      'content' => Pages::template($kind),
    ];
    $about = $this->workbench->project()->slug ?? '';
    if ($request->isMethod('POST')) {
      $about = self::field($request, 'project');
      foreach (self::FIELDS as $name) {
        $values[$name] = self::field($request, $name);
      }
      // A project that is not the person's is answered as one that is not
      // there, before anything else is said.
      $in = $about === '' ? NULL : $this->theirs($about);
      $this->fromOurForm($request, 'page');
      $id = NULL;
      $saved = $this->attempt(function () use ($in, $values, &$id): void {
        $page = $this->cockpit->pages->write($in?->id, $values['kind'], $values['title'], $values['summary'], $values['source'], $values['content'], $this->person());
        $id = is_int($page['id']) ? $page['id'] : 0;
      }, 'Written.');
      if ($saved && is_int($id)) {
        return $this->redirectToRoute('cockpit_page_show', ['id' => $id], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('page/form.html.twig', [
      'page' => NULL,
      'values' => $values + ['project' => $about],
      'revision' => 0,
      'projects' => $this->workbench->projects(),
      'kinds' => Pages::KINDS,
    ]);
  }

  /**
   * Rewrites a page, if it is as the person read it.
   */
  #[Route('/{id}/edit', name: 'cockpit_page_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'page_rewrite')]
  public function edit(Request $request, int $id): Response {
    $page = $this->page($id);
    $values = [
      'title' => $page->title,
      'kind' => $page->kind,
      'summary' => $page->summary,
      'source' => $page->source,
      'content' => $page->content,
    ];
    // The revision the form was opened at: a form shown again after a
    // refusal keeps the one it came with, so it stays refused.
    $revision = $page->revision;
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'page');
      foreach (self::FIELDS as $name) {
        $values[$name] = self::field($request, $name);
      }
      $read = self::field($request, 'revision');
      $revision = preg_match('/^\d{1,9}$/', $read) === 1 ? (int) $read : 0;
      $saved = $this->attempt(
        fn () => $this->cockpit->pages->rewrite($page->id, $revision, $values, $this->person()),
        'Saved. The version before is kept, under Versions.',
      );
      if ($saved) {
        return $this->redirectToRoute('cockpit_page_show', ['id' => $page->id], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('page/form.html.twig', [
      'page' => $page,
      'values' => $values,
      'revision' => $revision,
      'projects' => [],
      'kinds' => Pages::KINDS,
    ]);
  }

  /**
   * One page as it stands.
   */
  #[Route('/{id}', name: 'cockpit_page_show', methods: ['GET'], requirements: ['id' => '\d+'])]
  public function show(int $id): Response {
    $page = $this->page($id);
    return $this->render('page/show.html.twig', [
      'page' => $page,
      'title' => $page->title,
      'summary' => $page->summary,
      'source' => $page->source,
      'content' => $page->content,
      'shown' => $page->revision,
      'versions' => $this->cockpit->pages->versions($page),
      'kinds' => Pages::KINDS,
    ]);
  }

  /**
   * One page as it stood at an earlier revision.
   */
  #[Route(
    '/{id}/versions/{revision}',
    name: 'cockpit_page_version',
    methods: ['GET'],
    requirements: ['id' => '\d+', 'revision' => '\d{1,9}'],
  )]
  public function version(int $id, int $revision): Response {
    $page = $this->page($id);
    $version = $this->found(fn () => $this->cockpit->pages->version($page, $revision));
    return $this->render('page/show.html.twig', [
      'page' => $page,
      'title' => $version->title,
      'summary' => $version->summary,
      'source' => $version->source,
      'content' => $version->content,
      'shown' => $version->revision,
      'versions' => $this->cockpit->pages->versions($page),
      'kinds' => Pages::KINDS,
    ]);
  }

  /**
   * The styles of every component of a page, as one stylesheet.
   *
   * Each component's folder holds its stylesheet, an extension's too, and
   * none of them is under public/: they are served from here.
   */
  #[Route('/components.css', name: 'cockpit_page_components_css', methods: ['GET'])]
  public function styles(): Response {
    $this->on();
    return new Response($this->cockpit->pages->components->stylesheet(), Response::HTTP_OK, [
      'Content-Type' => 'text/css; charset=UTF-8',
      'X-Content-Type-Options' => 'nosniff',
    ]);
  }

  /**
   * Removes a page: a page that asks once more, and the form on it.
   */
  #[Route('/{id}/remove', name: 'cockpit_page_remove', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
  #[Does(except: 'removing')]
  public function remove(Request $request, int $id): Response {
    $page = $this->page($id);
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'remove');
      $removed = $this->attempt(
        fn () => $this->cockpit->pages->remove($page->id, $this->person(), self::field($request, 'reason')),
        sprintf('The page “%s” is removed. The Removed log on the Agents page says so.', $page->title),
      );
      return $removed
        ? $this->redirectToRoute('cockpit_pages', [], Response::HTTP_SEE_OTHER)
        : $this->redirectToRoute('cockpit_page_show', ['id' => $page->id], Response::HTTP_SEE_OTHER);
    }
    return $this->askToRemove(sprintf('Remove the page “%s”?', $page->title), [
      'Page' => $page->title,
      'Kind' => Pages::KINDS[$page->kind] ?? $page->kind,
      'About' => $page->project === NULL ? 'Every project' : $page->project->name,
      'Written by' => $page->author,
      'Revision' => (string) $page->revision,
    ], [
      'It leaves the Pages list and every tool\'s answer. Its address answers "not found".',
    ], [
      'The page as it stands, every earlier version of it, and who wrote each, are kept.',
      'Nothing is erased: whoever runs the cockpit can put it back.',
    ], [
      ['Pages', $this->generateUrl('cockpit_pages')],
      [$page->title, $this->generateUrl('cockpit_page_show', ['id' => $page->id])],
    ]);
  }

  /**
   * A page the person reaches, or the cockpit's "not found".
   */
  private function page(int $id): Page {
    $this->on();
    return $this->found(fn () => $this->cockpit->pages->entity($id, $this->person()));
  }

  /**
   * The kind an address names, or NULL when it names none.
   *
   * One that is no kind of page is answered as an address that is not
   * there.
   */
  private function kindAsked(Request $request): ?string {
    $kind = $request->query->get('kind');
    if (!is_string($kind) || $kind === '') {
      return NULL;
    }
    if (!isset(Pages::KINDS[$kind])) {
      throw new NotFoundHttpException(sprintf('There is no kind of page of that name: a page is one of %s.', implode(', ', array_keys(Pages::KINDS))));
    }
    return $kind;
  }

  /**
   * Answers "not found" when this cockpit has Pages turned off.
   */
  private function on(): void {
    if (!$this->cockpit->pages->on()) {
      throw new NotFoundHttpException('This cockpit has Pages turned off (COCKPIT_PAGES is 0).');
    }
  }

}
