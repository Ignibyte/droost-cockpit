<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller\Api;

use Droost\Cockpit\Domain\Connectors;
use Droost\Cockpit\Domain\OAuthError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What an app reads to sign in to /mcp, and where it trades a code.
 *
 * The two metadata documents (RFC 9728 for /mcp, RFC 8414 for the cockpit
 * as its own authorization server) and the token endpoint. Each answers
 * without a session and without a token. Every address in them is built
 * from the request, as the trusted proxy says it was.
 */
final class OAuthController {

  public function __construct(private readonly Connectors $connectors) {}

  /**
   * The protected resource's metadata: /mcp, and who signs a person in.
   */
  #[Route('/.well-known/oauth-protected-resource', name: 'cockpit_oauth_resource', methods: ['GET'])]
  #[Route('/.well-known/oauth-protected-resource/mcp', name: 'cockpit_oauth_resource_mcp', methods: ['GET'])]
  public function resource(Request $request): JsonResponse {
    $origin = $request->getSchemeAndHttpHost();
    return new JsonResponse([
      'resource' => $origin . '/mcp',
      'authorization_servers' => [$origin],
      'bearer_methods_supported' => ['header'],
      'resource_name' => 'Droost Cockpit',
    ]);
  }

  /**
   * The authorization server's metadata.
   */
  #[Route('/.well-known/oauth-authorization-server', name: 'cockpit_oauth_server', methods: ['GET'])]
  public function server(Request $request): JsonResponse {
    $origin = $request->getSchemeAndHttpHost();
    return new JsonResponse([
      'issuer' => $origin,
      'authorization_endpoint' => $origin . '/oauth/authorize',
      'token_endpoint' => $origin . '/oauth/token',
      'response_types_supported' => ['code'],
      'grant_types_supported' => ['authorization_code', 'refresh_token'],
      'code_challenge_methods_supported' => ['S256'],
      'token_endpoint_auth_methods_supported' => ['none'],
      'client_id_metadata_document_supported' => TRUE,
      'authorization_response_iss_parameter_supported' => TRUE,
    ]);
  }

  /**
   * The token endpoint: a code, or a refresh token, for tokens.
   *
   * It takes a form, as OAuth has it, and answers RFC 6749's JSON: the
   * tokens, or {"error": "<code>", "error_description": "<a line>"}.
   */
  #[Route('/oauth/token', name: 'cockpit_oauth_token', methods: ['POST'])]
  public function token(Request $request): JsonResponse {
    $field = static function (string $name) use ($request): string {
      $value = $request->request->get($name);
      return is_string($value) ? $value : '';
    };
    try {
      if ($request->request->has('resource') && $field('resource') !== $request->getSchemeAndHttpHost() . '/mcp') {
        throw new OAuthError('invalid_target', 'the only resource this cockpit gives tokens for is its /mcp address.');
      }
      $tokens = match ($field('grant_type')) {
        'authorization_code' => $this->connectors->redeem($field('code'), $field('client_id'), $field('redirect_uri'), $field('code_verifier')),
        'refresh_token' => $this->connectors->refresh($field('refresh_token'), $field('client_id')),
        default => throw new OAuthError('unsupported_grant_type', 'the cockpit takes grant_type authorization_code or refresh_token.'),
      };
    }
    catch (OAuthError $refused) {
      return self::answer(['error' => $refused->error, 'error_description' => $refused->getMessage()], 400);
    }
    return self::answer($tokens, 200);
  }

  /**
   * An answer of the token endpoint, which no cache keeps.
   *
   * @param array<string, mixed> $body
   *   The answer.
   * @param int $status
   *   Its status.
   */
  private static function answer(array $body, int $status): JsonResponse {
    return new JsonResponse($body, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
  }

}
