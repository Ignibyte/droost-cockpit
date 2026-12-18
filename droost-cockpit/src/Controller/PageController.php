<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Entity\Page;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages: the list, one page at its own address, and an earlier version.
 *
 * A page is written and rewritten by a seat, through a tool; here a person
 * reads one and removes one. As the scratchpads, they are not under a
 * project: a person is shown those of the projects they are in and those of
 * every project, and another project's is not found. With Pages turned off
 * (COCKPIT_PAGES=0) every one of these addresses is not found.
 */
#[Route('/pages')]
final class PageController extends WebController {

  /**
   * Every page the person reaches, the newest first.
   */
  #[Route('', name: 'cockpit_pages', methods: ['GET'])]
  public function all(): Response {
    $this->on();
    return $this->render('page/index.html.twig', [
      'pages' => $this->cockpit->pages->latest($this->person(), NULL, 500),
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
      'content' => $page->content,
      'shown' => $page->revision,
      'versions' => $this->cockpit->pages->versions($page),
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
      'content' => $version->content,
      'shown' => $version->revision,
      'versions' => $this->cockpit->pages->versions($page),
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
        sprintf('The page “%s” is removed. The Removed log under Activity says so.', $page->title),
      );
      return $removed
        ? $this->redirectToRoute('cockpit_pages', [], Response::HTTP_SEE_OTHER)
        : $this->redirectToRoute('cockpit_page_show', ['id' => $page->id], Response::HTTP_SEE_OTHER);
    }
    return $this->askToRemove(sprintf('Remove the page “%s”?', $page->title), [
      'Page' => $page->title,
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
   * Answers "not found" when this cockpit has Pages turned off.
   */
  private function on(): void {
    if (!$this->cockpit->pages->on()) {
      throw new NotFoundHttpException('This cockpit has Pages turned off (COCKPIT_PAGES is 0).');
    }
  }

}
