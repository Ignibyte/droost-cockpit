<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Config;
use Droost\Cockpit\Domain\Seat;
use Droost\Cockpit\Support\Json;

/**
 * The cockpit as a Model Context Protocol server.
 *
 * JSON-RPC 2.0 messages in, answers out, whatever carried them: the HTTP
 * endpoint and the stdio command both call handle(). The server keeps no
 * session: every message is answered from the database and the seat that
 * sent it, so any number of desktop apps and agents talk to one cockpit.
 */
final class Server {

  /**
   * The protocol versions this server speaks, newest first.
   */
  public const PROTOCOLS = ['2025-06-18', '2025-03-26', '2024-11-05'];

  /**
   * The tools this server lists and calls.
   */
  private readonly Tools $tools;

  public function __construct(private readonly Cockpit $cockpit) {
    $this->tools = new Tools($cockpit);
  }

  /**
   * Answers one message.
   *
   * @param mixed $message
   *   The decoded JSON-RPC message.
   * @param \Droost\Cockpit\Domain\Seat $seat
   *   Who sent it.
   *
   * @return array<string, mixed>|null
   *   The answer, or NULL for a notification or an answer to the server,
   *   which get none.
   */
  public function handle(mixed $message, Seat $seat): ?array {
    if (!is_array($message) || array_is_list($message) || ($message['jsonrpc'] ?? NULL) !== '2.0') {
      return self::failure(NULL, -32600, 'not a JSON-RPC 2.0 message');
    }
    $method = $message['method'] ?? NULL;
    $hasId = array_key_exists('id', $message);
    $id = $message['id'] ?? NULL;
    if (!is_string($method)) {
      // An answer to something the server asked. It asks nothing.
      return $hasId && !isset($message['result']) && !isset($message['error']) ? self::failure($id, -32600, 'a request needs its method') : NULL;
    }
    if (!$hasId) {
      // A notification: initialized, cancelled, and the like.
      return NULL;
    }
    $params = Json::record($message['params'] ?? NULL);

    try {
      $result = $this->dispatch($method, $params, $seat);
    }
    catch (ProtocolError $e) {
      return self::failure($id, $e->getCode(), $e->getMessage());
    }
    catch (\Throwable $e) {
      error_log('cockpit mcp: ' . $e::class . ': ' . $e->getMessage());
      return self::failure($id, -32603, 'the cockpit could not answer: ' . $e::class);
    }
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? new \stdClass() : $result];
  }

  /**
   * Answers one request by its method.
   *
   * @param string $method
   *   The method.
   * @param array<string, mixed> $params
   *   Its parameters.
   * @param \Droost\Cockpit\Domain\Seat $seat
   *   Who asks.
   *
   * @return array<string, mixed>
   *   The result.
   */
  private function dispatch(string $method, array $params, Seat $seat): array {
    switch ($method) {
      case 'initialize':
        $asked = Json::string($params, 'protocolVersion');
        return [
          'protocolVersion' => in_array($asked, self::PROTOCOLS, TRUE) ? $asked : self::PROTOCOLS[0],
          'capabilities' => [
            'tools' => ['listChanged' => FALSE],
            'resources' => ['listChanged' => FALSE, 'subscribe' => FALSE],
            'prompts' => ['listChanged' => FALSE],
          ],
          'serverInfo' => ['name' => 'droost-cockpit', 'title' => 'Droost Cockpit', 'version' => Config::VERSION],
          'instructions' => Prompts::instructions($seat),
        ];

      case 'ping':
        return [];

      case 'tools/list':
        return ['tools' => $this->tools->definitions($seat)];

      case 'tools/call':
        return $this->call(Json::string($params, 'name'), Json::record($params['arguments'] ?? NULL), $seat);

      case 'prompts/list':
        return ['prompts' => Prompts::definitions($seat)];

      case 'prompts/get':
        return Prompts::get(Json::string($params, 'name'), Json::record($params['arguments'] ?? NULL), $seat);

      case 'resources/list':
        return ['resources' => $this->resources($seat)];

      case 'resources/templates/list':
        return ['resourceTemplates' => []];

      case 'resources/read':
        return $this->resource(Json::string($params, 'uri'), $seat);
    }
    throw new ProtocolError(sprintf('the cockpit has no method %s', $method), -32601);
  }

  /**
   * Runs a tool.
   *
   * What the cockpit refuses is the tool's answer, marked as an error, so
   * the model reads why and can do the right thing next.
   *
   * @param string $name
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   * @param \Droost\Cockpit\Domain\Seat $seat
   *   Who calls it.
   *
   * @return array<string, mixed>
   *   A CallToolResult.
   */
  private function call(string $name, array $arguments, Seat $seat): array {
    if (!$this->tools->exists($name)) {
      throw new ProtocolError(sprintf('the cockpit has no tool %s', $name), -32602);
    }
    try {
      $answer = $this->tools->call($name, $arguments, $seat);
    }
    catch (CockpitError $e) {
      return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => TRUE];
    }
    return ['content' => [['type' => 'text', 'text' => Json::pretty($answer)]], 'isError' => FALSE];
  }

  /**
   * The documents a seat may read, as resources.
   *
   * @return list<array<string, mixed>>
   *   Each document a project has sent.
   */
  private function resources(Seat $seat): array {
    $resources = [];
    foreach ($this->cockpit->projects->list() as $project) {
      $slug = Json::string($project, 'slug');
      $id = $this->cockpit->projects->id($slug);
      if (!$seat->mayUse($id)) {
        continue;
      }
      foreach ($this->cockpit->knowledge->documents($id) as $document) {
        $resources[] = [
          'uri' => 'cockpit://' . $slug . '/' . $document['path'],
          'name' => $slug . ': ' . $document['path'],
          'description' => sprintf('%s as the project %s last sent it (%s).', $document['path'], $slug, $document['synced_at']),
          'mimeType' => str_ends_with($document['path'], '.md') ? 'text/markdown' : 'text/plain',
          'size' => $document['bytes'],
        ];
      }
    }
    return $resources;
  }

  /**
   * One document's text.
   *
   * @return array<string, mixed>
   *   A ReadResourceResult.
   */
  private function resource(string $uri, Seat $seat): array {
    if (preg_match('#^cockpit://([a-z0-9-]+)/(.+)$#', $uri, $m) !== 1) {
      throw new ProtocolError(sprintf('no resource %s', $uri), -32002);
    }
    try {
      $id = $this->cockpit->projectFor($seat, $m[1]);
      $document = $this->cockpit->knowledge->document($id, $m[2]);
    }
    catch (CockpitError) {
      throw new ProtocolError(sprintf('no resource %s', $uri), -32002);
    }
    return [
      'contents' => [[
        'uri' => $uri,
        'mimeType' => str_ends_with($document['path'], '.md') ? 'text/markdown' : 'text/plain',
        'text' => $document['body'],
      ],
      ],
    ];
  }

  /**
   * A JSON-RPC error answer.
   *
   * @return array<string, mixed>
   *   The answer.
   */
  public static function failure(mixed $id, int $code, string $message): array {
    return [
      'jsonrpc' => '2.0',
      'id' => is_string($id) || is_int($id) ? $id : NULL,
      'error' => ['code' => $code, 'message' => $message],
    ];
  }

}
