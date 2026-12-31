<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller\Api;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Http\SeatGate;
use Droost\Cockpit\Support\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The work-items API, version 1: what droost's cockpit provider speaks.
 *
 * The first four routes are droost/workflow's contract
 * (docs/cockpit-provider-api.md) and answer as its stub does. The rest are
 * this cockpit's own, which `/v1` allows a server to add: a comment, letting
 * go of a ticket, whose token this is, the answers a project has yet to
 * take, the project's documents, a seat's heartbeat, a ticket's diff and the
 * spec a run wrote for it.
 */
#[Route('/work-items/v1', format: 'json')]
final class WorkItemsController {

  public function __construct(
    private readonly Cockpit $cockpit,
    private readonly SeatGate $gate,
  ) {}

  /**
   * GET /items/{id}: one ticket.
   */
  #[Route('/items/{id}', methods: ['GET'], requirements: ['id' => '[^/]+'])]
  public function item(Request $request, string $id): JsonResponse {
    $seat = $this->gate->seat($request);
    $item = $this->cockpit->tickets->find($this->gate->project($seat, $request, 'read that ticket'), $id);
    if ($item === NULL) {
      throw CockpitError::notFound('no ticket ' . $id);
    }
    return new JsonResponse(['item' => $item]);
  }

  /**
   * GET /items[?status=]: the project's tickets.
   */
  #[Route('/items', methods: ['GET'])]
  public function items(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    $project = $this->gate->project($seat, $request, 'read tickets');
    $status = $request->query->get('status');
    return new JsonResponse(['items' => $this->cockpit->tickets->list($project, is_string($status) ? $status : NULL)]);
  }

  /**
   * POST /items: file a ticket.
   */
  #[Route('/items', methods: ['POST'])]
  public function create(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    $body = Json::object($request->getContent());
    $project = $this->gate->project($seat, $request, 'file tickets');
    $item = $this->cockpit->tickets->create($project, Json::string($body, 'title'), Json::string($body, 'type'), Json::string($body, 'body'), $seat);
    return new JsonResponse(['item' => $item], 201);
  }

  /**
   * POST /events: a batch of run events.
   */
  #[Route('/events', methods: ['POST'])]
  public function events(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    $content = $request->getContent();
    // The shape and the size are judged before the seat's project is, as
    // the contract's stub does: a batch that is too large is too large for
    // anyone.
    $events = Json::object($content)['events'] ?? NULL;
    if (!is_array($events) || !array_is_list($events)) {
      throw CockpitError::invalid('expected {"events": [...]}');
    }
    if (count($events) > Runs::MAX_EVENTS || strlen($content) - strlen('{"events":}') > Runs::MAX_BYTES + 2) {
      throw CockpitError::tooLarge('at most 100 events and 256 KiB a request');
    }
    return new JsonResponse($this->cockpit->runs->ingest($this->gate->project($seat, $request, 'post events'), $seat, $events));
  }

  /**
   * POST /items/{id}/comments: a line on the ticket's log.
   */
  #[Route('/items/{id}/comments', methods: ['POST'], requirements: ['id' => '[^/]+'])]
  public function comment(Request $request, string $id): JsonResponse {
    $seat = $this->gate->seat($request);
    $body = Json::object($request->getContent());
    $this->cockpit->tickets->comment($this->gate->project($seat, $request, 'comment on tickets'), $id, Json::string($body, 'text'), $seat);
    return new JsonResponse(['ok' => TRUE], 201);
  }

  /**
   * POST /items/{id}/release: the seat lets go of a ticket it holds.
   */
  #[Route('/items/{id}/release', methods: ['POST'], requirements: ['id' => '[^/]+'])]
  public function release(Request $request, string $id): JsonResponse {
    $seat = $this->gate->seat($request);
    $body = Json::object($request->getContent());
    $item = $this->cockpit->tickets->release($this->gate->project($seat, $request, 'let go of tickets'), $id, $seat, Json::string($body, 'reason'));
    return new JsonResponse(['item' => $item]);
  }

  /**
   * PUT /items/{id}/diff: the change the ticket's work has made.
   */
  #[Route('/items/{id}/diff', methods: ['PUT'], requirements: ['id' => '[^/]+'])]
  public function diff(Request $request, string $id): JsonResponse {
    $seat = $this->gate->seat($request);
    $body = Json::object($request->getContent());
    $project = $this->gate->project($seat, $request, 'send diffs');
    $diff = $body['diff'] ?? NULL;
    if (!is_string($diff)) {
      throw CockpitError::invalid('expected {"diff": "<a unified diff>", "base": "…", "head": "…"}');
    }
    return new JsonResponse($this->cockpit->tickets->putDiff($project, $id, $diff, Json::string($body, 'base'), Json::string($body, 'head'), $seat));
  }

  /**
   * PUT /items/{id}/spec: the spec a droost run wrote for the ticket.
   */
  #[Route('/items/{id}/spec', methods: ['PUT'], requirements: ['id' => '[^/]+'])]
  public function spec(Request $request, string $id): JsonResponse {
    $seat = $this->gate->seat($request);
    $body = Json::object($request->getContent());
    $project = $this->gate->project($seat, $request, 'send specs');
    $text = $body['body'] ?? NULL;
    if (!is_string($text)) {
      throw CockpitError::invalid('expected {"body": "<the spec, Markdown>", "title": "…", "run": "…"}');
    }
    return new JsonResponse($this->cockpit->specs->keep($project, $id, $text, Json::string($body, 'title'), Json::string($body, 'run'), $seat));
  }

  /**
   * GET /seat: whose token this is.
   */
  #[Route('/seat', methods: ['GET'])]
  public function seat(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    return new JsonResponse([
      'seat' => [
        'name' => $seat->name,
        'role' => $seat->role,
        'project' => $seat->project?->slug,
        'agent' => $seat->agent,
        'session_budget_usd' => $seat->sessionBudgetUsd,
      ],
    ]);
  }

  /**
   * POST /heartbeat: what the seat is doing.
   */
  #[Route('/heartbeat', methods: ['POST'])]
  public function heartbeat(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    $body = Json::object($request->getContent());
    $this->cockpit->seats->report($seat, Json::string($body, 'state', 'idle'), Json::string($body, 'note'), Json::record($body['about'] ?? NULL));
    return new JsonResponse([
      'ok' => TRUE,
      'holding' => array_map(static fn ($ticket): string => $ticket->key, $this->cockpit->seats->holding($seat)),
    ]);
  }

  /**
   * GET /answers: the answers the project has not taken.
   */
  #[Route('/answers', methods: ['GET'])]
  public function answers(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    return new JsonResponse(['answers' => $this->cockpit->runs->pendingAnswers($this->gate->project($seat, $request, 'read answers'))]);
  }

  /**
   * POST /answers/{id}/delivered: the project took one.
   */
  #[Route('/answers/{id}/delivered', methods: ['POST'], requirements: ['id' => '[^/]+'])]
  public function delivered(Request $request, string $id): JsonResponse {
    $seat = $this->gate->seat($request);
    $this->cockpit->runs->delivered($this->gate->project($seat, $request, 'take answers'), (int) $id);
    return new JsonResponse(['ok' => TRUE]);
  }

  /**
   * PUT /documents: the project's own files.
   */
  #[Route('/documents', methods: ['PUT'])]
  public function documents(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    $body = Json::object($request->getContent());
    $project = $this->gate->project($seat, $request, 'send documents');
    $documents = $body['documents'] ?? NULL;
    if (!is_array($documents) || !array_is_list($documents)) {
      throw CockpitError::invalid('expected {"documents": [{"path": "…", "body": "…"}, …]}');
    }
    $changed = 0;
    $paths = [];
    foreach ($documents as $document) {
      $document = Json::record($document);
      $path = ltrim(trim(Json::string($document, 'path')), '/');
      $changed += $this->cockpit->knowledge->putDocument($project, $path, Json::string($document, 'body')) ? 1 : 0;
      $paths[] = $path;
    }
    $removed = ($body['prune'] ?? FALSE) === TRUE ? $this->cockpit->knowledge->pruneDocuments($project, $paths) : 0;
    return new JsonResponse(['documents' => count($paths), 'changed' => $changed, 'removed' => $removed]);
  }

  /**
   * POST /queue/next: an agent's seat asks the queue for the ticket to start.
   */
  #[Route('/queue/next', methods: ['POST'])]
  public function queueNext(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    $body = trim($request->getContent());
    return new JsonResponse($this->cockpit->queue->next($seat, $body === '' ? [] : Json::object($body)));
  }

  /**
   * POST /sessions: a supervisor opens an agent's session.
   */
  #[Route('/sessions', methods: ['POST'])]
  public function sessionOpen(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    return new JsonResponse(['session' => $this->cockpit->sessions->open($seat, Json::object($request->getContent()))], 201);
  }

  /**
   * GET /sessions[?status=open]: the seat's own sessions.
   */
  #[Route('/sessions', methods: ['GET'])]
  public function sessions(Request $request): JsonResponse {
    $seat = $this->gate->seat($request);
    $sessions = $this->cockpit->sessions->entities($seat->projectId(), $request->query->get('status') === 'open', $seat);
    return new JsonResponse(['sessions' => array_map($this->cockpit->sessions->shape(...), $sessions)]);
  }

  /**
   * POST /sessions/{id}/sync: the supervisor's heartbeat, both ways.
   */
  #[Route('/sessions/{id}/sync', methods: ['POST'], requirements: ['id' => '\d+'])]
  public function sessionSync(Request $request, int $id): JsonResponse {
    $seat = $this->gate->seat($request);
    return new JsonResponse($this->cockpit->sessions->sync($seat, $id, Json::object($request->getContent())));
  }

  /**
   * POST /sessions/{id}/requests: the session waits on a person.
   */
  #[Route('/sessions/{id}/requests', methods: ['POST'], requirements: ['id' => '\d+'])]
  public function sessionRequest(Request $request, int $id): JsonResponse {
    $seat = $this->gate->seat($request);
    return new JsonResponse(['request' => $this->cockpit->sessions->request($seat, $id, Json::object($request->getContent()))], 201);
  }

}
