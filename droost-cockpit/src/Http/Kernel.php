<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Config;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Support\Json;

/**
 * The cockpit's HTTP face: three things, and nothing else.
 *
 * - `/work-items/v1/…`, the API droost speaks (WorkItemsApi);
 * - `/mcp`, the Model Context Protocol endpoint (streamable HTTP, answered
 *   as plain JSON, no session and no stream);
 * - `/health`, which says the cockpit is up and its schema is current.
 *
 * Everything but `/health` needs a seat's bearer token.
 */
final class Kernel {

  /**
   * The largest body the cockpit reads: 2 MiB.
   */
  public const MAX_BODY = 2097152;

  /**
   * Makes the kernel.
   *
   * @param \Closure(): \Droost\Cockpit\Cockpit $boot
   *   Makes the cockpit, when a request needs it.
   */
  public function __construct(private readonly \Closure $boot) {}

  /**
   * The cockpit, made when a request first needs it.
   */
  private ?Cockpit $made = NULL;

  /**
   * The cockpit.
   */
  private function cockpit(): Cockpit {
    return $this->made ??= ($this->boot)();
  }

  /**
   * Answers a request.
   */
  public function handle(Request $request): Response {
    try {
      return $this->route($request);
    }
    catch (\PDOException $e) {
      error_log('cockpit: database: ' . $e->getMessage());
      return Response::error(503, 'the cockpit\'s database did not answer');
    }
    catch (\Throwable $e) {
      error_log('cockpit: ' . $e::class . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
      return Response::error(500, 'the cockpit could not answer: ' . $e::class);
    }
  }

  /**
   * Finds what a request is for.
   */
  private function route(Request $request): Response {
    if (strlen($request->body) > self::MAX_BODY) {
      return Response::error(413, 'a request body is at most 2 MiB');
    }
    $path = rtrim($request->path, '/');

    if ($path === '/health') {
      $cockpit = $this->cockpit();
      $pending = $cockpit->migrator()->pending();
      return Response::json($pending === [] ? 200 : 503, [
        'ok' => $pending === [],
        'cockpit' => Config::VERSION,
        'pending_migrations' => $pending,
      ]);
    }
    if ($path === '') {
      return Response::json(200, [
        'cockpit' => 'Droost Cockpit ' . Config::VERSION,
        'mcp' => '/mcp',
        'work_items' => WorkItemsApi::BASE,
        'health' => '/health',
      ]);
    }
    if ($path === WorkItemsApi::BASE || str_starts_with($path, WorkItemsApi::BASE . '/')) {
      return (new WorkItemsApi($this->cockpit()))->handle($request);
    }
    if ($path === '/mcp') {
      return $this->mcp($request);
    }
    return Response::error(404, 'no such route');
  }

  /**
   * The MCP endpoint.
   *
   * A POST carries one JSON-RPC message (or, from an older client, a
   * batch) and is answered with JSON. There is no stream to open and no
   * session to end, so GET and DELETE are 405, as the protocol allows.
   */
  private function mcp(Request $request): Response {
    if ($request->method !== 'POST') {
      return Response::error(405, 'the cockpit\'s MCP endpoint answers POST', ['Allow' => 'POST']);
    }
    // A browser page on another site must not be able to drive a local
    // cockpit with the person's network position. A desktop app sends no
    // Origin; one that is sent has to be the cockpit's own host.
    $origin = $request->header('origin');
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('http://' . $request->header('host'), PHP_URL_HOST)) {
      return Response::error(403, 'this origin may not use the cockpit');
    }
    $cockpit = $this->cockpit();
    $seat = $cockpit->seats->authenticate($request->bearer());
    if ($seat === NULL) {
      return Response::error(401, 'a bearer token is required, and this one is unknown', ['WWW-Authenticate' => 'Bearer']);
    }
    try {
      $message = json_decode($request->body, TRUE, 64, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      return Response::json(400, Server::failure(NULL, -32700, 'the body is not JSON'));
    }
    $server = new Server($cockpit);
    if (is_array($message) && array_is_list($message) && $message !== []) {
      $answers = [];
      foreach ($message as $one) {
        $answer = $server->handle($one, $seat);
        if ($answer !== NULL) {
          $answers[] = $answer;
        }
      }
      return $answers === [] ? new Response(202) : new Response(200, Json::encode($answers), ['Content-Type' => 'application/json']);
    }
    $answer = $server->handle($message, $seat);
    return $answer === NULL ? new Response(202) : Response::json(200, $answer);
  }

}
