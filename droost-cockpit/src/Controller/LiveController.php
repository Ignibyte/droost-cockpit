<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Changes;
use Droost\Cockpit\Web\Live;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\HttpFoundation\EventStreamResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages' stream: that something a page shows changed, as it happens.
 *
 * Everything the stream needs of the request is read here, before the
 * answer is sent: Symfony saves and lets go of the person's session then,
 * so their other pages are not held up by a stream. Nothing that is sent
 * from inside the stream reads the session again.
 */
final class LiveController extends WebController {

  public function __construct(
    Cockpit $cockpit,
    Workbench $workbench,
    private readonly Live $live,
    private readonly Changes $changes,
  ) {
    parent::__construct($cockpit, $workbench);
  }

  /**
   * Tells an open page of the changes it shows, for one hold.
   *
   * `topics` names what the page shows; `project` keeps it to one project,
   * answered "not found" as that project's pages answer it for a person
   * who is not in it. It goes on from the Last-Event-ID the browser sends
   * when it opens the stream again, else from `since`, else from now.
   */
  #[Route('/live', name: 'cockpit_live', methods: ['GET'])]
  public function listen(Request $request): Response {
    $person = $this->person();
    $slug = $request->query->get('project');
    $projectId = is_string($slug) && trim($slug) !== '' ? $this->theirs($slug)->id : NULL;
    $topics = Live::topics((string) $request->query->get('topics', ''));
    $cursor = $this->changes->cursor();
    foreach ([$request->headers->get('Last-Event-ID'), $request->query->get('since')] as $given) {
      if (is_string($given) && preg_match('/^\d{1,18}$/', $given) === 1) {
        $cursor = (int) $given;
        break;
      }
    }

    $place = $this->live->take();
    if ($place === NULL) {
      $said = $this->live->limit() === 0
        ? 'This cockpit holds no live streams (COCKPIT_LIVE_STREAMS is 0): the page goes on asking on its own every few seconds.'
        : sprintf('This cockpit holds %d live streams at once and every one is taken: the page goes on asking on its own every few seconds.', $this->live->limit());
      return new Response($said . "\n", Response::HTTP_SERVICE_UNAVAILABLE, [
        'Content-Type' => 'text/plain; charset=utf-8',
        'Cache-Control' => 'no-store',
      ]);
    }
    return new EventStreamResponse(
      fn () => $this->live->events($person, $projectId, $topics, $cursor, $place),
      Response::HTTP_OK,
      // Not compressed: Caddy leaves an answer marked no-transform alone.
      ['Cache-Control' => 'no-cache, no-transform'],
      1000,
    );
  }

}
