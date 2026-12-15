<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller\Api;

use Droost\Cockpit\Domain\Connectors;
use Droost\Cockpit\Http\SeatGate;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Support\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The MCP endpoint: streamable HTTP, answered as plain JSON.
 *
 * Each message is answered from the database and the seat that sent it, so
 * the endpoint keeps no session and opens no stream.
 */
final class McpController {

  public function __construct(
    private readonly SeatGate $gate,
    private readonly Server $server,
    private readonly Connectors $connectors,
  ) {}

  /**
   * Answers one message, or a batch of them.
   */
  #[Route('/mcp', name: 'cockpit_mcp')]
  public function __invoke(Request $request): Response {
    if ($request->getMethod() !== 'POST') {
      return new JsonResponse(['error' => 'the cockpit\'s MCP endpoint answers POST'], 405, ['Allow' => 'POST']);
    }
    // A browser page on another site must not be able to drive a local
    // cockpit with the person's network position. A desktop app sends no
    // Origin; one that is sent has to be the cockpit's own host, or a host
    // whose apps are let in (COCKPIT_CONNECTOR_HOSTS), which still needs a
    // token like any other request.
    $origin = $request->headers->get('Origin') ?? '';
    $from = parse_url($origin, PHP_URL_HOST);
    if ($origin !== '' && $from !== parse_url('http://' . ($request->headers->get('Host') ?? ''), PHP_URL_HOST) && !(is_string($from) && $this->connectors->lets($from))) {
      return new JsonResponse(['error' => 'this origin may not use the cockpit'], 403);
    }
    $seat = $this->gate->mcp($request);
    try {
      $message = json_decode($request->getContent(), TRUE, 64, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      return new JsonResponse(Server::failure(NULL, -32700, 'the body is not JSON'), 400);
    }
    if (is_array($message) && array_is_list($message) && $message !== []) {
      $answers = [];
      foreach ($message as $one) {
        $answer = $this->server->handle($one, $seat);
        if ($answer !== NULL) {
          $answers[] = $answer;
        }
      }
      return $answers === [] ? new Response('', 202) : self::json($answers);
    }
    $answer = $this->server->handle($message, $seat);
    return $answer === NULL ? new Response('', 202) : self::json($answer);
  }

  /**
   * A JSON answer, written as the cockpit writes JSON.
   *
   * @param array<array-key, mixed> $answer
   *   The answer.
   */
  private static function json(array $answer): Response {
    return new Response(Json::encode($answer), 200, ['Content-Type' => 'application/json']);
  }

}
