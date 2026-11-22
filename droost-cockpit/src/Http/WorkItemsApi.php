<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Runs;
use Droost\Cockpit\Domain\Seat;
use Droost\Cockpit\Support\Json;

/**
 * The API droost's `droost_cockpit` provider speaks: `/work-items/v1`.
 *
 * The first four routes are droost/workflow's docs/cockpit-provider-api.md,
 * held to it by tests/ContractDocumentTest. The rest are this cockpit's own,
 * which `/v1` allows a server to add: a comment on a ticket, letting go of
 * one, whose seat a token is, the answers a person gave here for the project
 * to take, and the project's documents.
 */
final class WorkItemsApi {

  public const BASE = '/work-items/v1';

  /**
   * The routes, in the order they are matched.
   */
  public const ROUTES = [
    ['GET', '/items/{id}'],
    ['GET', '/items'],
    ['POST', '/items'],
    ['POST', '/events'],
    ['POST', '/items/{id}/comments'],
    ['POST', '/items/{id}/release'],
    ['GET', '/seat'],
    ['GET', '/answers'],
    ['POST', '/answers/{id}/delivered'],
    ['PUT', '/documents'],
  ];

  public function __construct(private readonly Cockpit $cockpit) {}

  /**
   * Answers a request under the base path.
   */
  public function handle(Request $request): Response {
    $route = NULL;
    $id = '';
    $relative = substr($request->path, strlen(self::BASE));
    foreach (self::ROUTES as [$verb, $template]) {
      $pattern = '#^' . str_replace('\{id\}', '([^/]+)', preg_quote($template, '#')) . '$#';
      if ($verb === $request->method && preg_match($pattern, $relative, $m) === 1) {
        $route = $verb . ' ' . $template;
        $id = rawurldecode($m[1] ?? '');
        break;
      }
    }
    if ($route === NULL) {
      return Response::error(404, 'no such route');
    }
    $seat = $this->cockpit->seats->authenticate($request->bearer());
    if ($seat === NULL) {
      return Response::error(401, 'a bearer token is required, and this one is unknown', ['WWW-Authenticate' => 'Bearer']);
    }

    try {
      return $this->route($route, $id, $request, $seat);
    }
    catch (CockpitError $e) {
      return Response::error($e->status, $e->getMessage());
    }
  }

  /**
   * Answers one matched route for a known seat.
   */
  private function route(string $route, string $id, Request $request, Seat $seat): Response {
    $body = Json::object($request->body);

    if ($route === 'POST /events') {
      // The shape and the size are judged before the seat is, as the
      // contract's stub does: a batch that is too large is too large for
      // anyone.
      $events = $body['events'] ?? NULL;
      if (!is_array($events) || !array_is_list($events)) {
        throw CockpitError::invalid('expected {"events": [...]}');
      }
      if (count($events) > Runs::MAX_EVENTS || strlen($request->body) - strlen('{"events":}') > Runs::MAX_BYTES + 2) {
        throw CockpitError::tooLarge('at most 100 events and 256 KiB a request');
      }
      return Response::json(200, $this->cockpit->runs->ingest($this->project($seat, $request, 'post events'), $seat, $events));
    }

    switch ($route) {
      case 'GET /items/{id}':
        $item = $this->cockpit->tickets->find($this->project($seat, $request, 'read that ticket'), $id);
        if ($item === NULL) {
          throw CockpitError::notFound('no ticket ' . $id);
        }
        return Response::json(200, ['item' => $item]);

      case 'GET /items':
        $project = $this->project($seat, $request, 'read tickets');
        return Response::json(200, ['items' => $this->cockpit->tickets->list($project, $request->query['status'] ?? NULL)]);

      case 'POST /items':
        $project = $this->project($seat, $request, 'file tickets');
        $item = $this->cockpit->tickets->create($project, Json::string($body, 'title'), Json::string($body, 'type'), Json::string($body, 'body'), $seat);
        return Response::json(201, ['item' => $item]);

      case 'POST /items/{id}/comments':
        $this->cockpit->tickets->comment($this->project($seat, $request, 'comment on tickets'), $id, Json::string($body, 'text'), $seat);
        return Response::json(201, ['ok' => TRUE]);

      case 'POST /items/{id}/release':
        $item = $this->cockpit->tickets->release($this->project($seat, $request, 'let go of tickets'), $id, $seat, Json::string($body, 'reason'));
        return Response::json(200, ['item' => $item]);

      case 'GET /seat':
        return Response::json(200, [
          'seat' => [
            'name' => $seat->name,
            'role' => $seat->role,
            'project' => $seat->projectId === NULL ? NULL : $this->cockpit->projects->slug($seat->projectId),
          ],
        ]);

      case 'GET /answers':
        return Response::json(200, ['answers' => $this->cockpit->runs->pendingAnswers($this->project($seat, $request, 'read answers'))]);

      case 'POST /answers/{id}/delivered':
        $this->cockpit->runs->delivered($this->project($seat, $request, 'take answers'), (int) $id);
        return Response::json(200, ['ok' => TRUE]);

      default:
        // PUT /documents.
        $project = $this->project($seat, $request, 'send documents');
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
        return Response::json(200, ['documents' => count($paths), 'changed' => $changed, 'removed' => $removed]);
    }
  }

  /**
   * The project a seat's request is for, or 403.
   *
   * A seat bound to a project means that one. A manager bound to none names
   * one in the X-Cockpit-Project header.
   */
  private function project(Seat $seat, Request $request, string $doing): int {
    if ($seat->projectId !== NULL) {
      return $seat->projectId;
    }
    $slug = $request->header('x-cockpit-project');
    if ($slug === '') {
      throw CockpitError::forbidden(sprintf('this seat may not %s: it is bound to no project (name one in X-Cockpit-Project)', $doing));
    }
    $id = $this->cockpit->projects->id($slug);
    if (!$seat->mayUse($id)) {
      throw CockpitError::forbidden(sprintf('this seat may not %s', $doing));
    }
    return $id;
  }

}
