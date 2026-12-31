<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The addresses scratchpads and research had, which lead to the pages.
 *
 * Scratchpads and research are pages now, of the kinds note and research.
 * An address a person kept still works: the list of each leads to the
 * Pages list of that kind, and one scratchpad or one piece of research to
 * the page it was carried to. One there was none of, or one the person does
 * not reach, is not found, in the words it always was. With Pages turned
 * off (COCKPIT_PAGES=0) none of these addresses is there.
 */
final class LegacyPageController extends WebController {

  /**
   * The Scratchpad page and the list of scratchpads: the notes.
   */
  #[Route('/scratchpad', name: 'cockpit_scratchpad', methods: ['GET'])]
  #[Route('/scratchpad/all', name: 'cockpit_scratchpads', methods: ['GET'])]
  public function notes(): Response {
    $this->on();
    return $this->redirectToRoute('cockpit_pages', ['kind' => 'note'], Response::HTTP_MOVED_PERMANENTLY);
  }

  /**
   * The Research page: the pages of kind research.
   */
  #[Route('/research', name: 'cockpit_research', methods: ['GET'])]
  public function research(): Response {
    $this->on();
    return $this->redirectToRoute('cockpit_pages', ['kind' => 'research'], Response::HTTP_MOVED_PERMANENTLY);
  }

  /**
   * One scratchpad or one piece of research: the page it was carried to.
   */
  #[Route(
    '/{from}/{id}',
    name: 'cockpit_carried',
    methods: ['GET'],
    requirements: ['from' => 'scratchpad|research', 'id' => '\d{1,9}'],
  )]
  public function one(string $from, int $id): Response {
    $this->on();
    $page = $this->found(fn () => $this->cockpit->pages->carried($from, $id, $this->person()));
    return $this->redirectToRoute('cockpit_page_show', ['id' => $page->id], Response::HTTP_MOVED_PERMANENTLY);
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
