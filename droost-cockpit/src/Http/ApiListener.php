<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Doctrine\DBAL\Exception as DatabaseException;
use Droost\Cockpit\CockpitError;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Gives the cockpit's APIs their one way of refusing: {"error": "a line"}.
 *
 * The pages for people answer as pages do. This is for the paths programs
 * call: /work-items/v1, /mcp, /health, the token endpoint (/oauth/token)
 * and the documents under /.well-known.
 */
final class ApiListener {

  /**
   * The most bytes a request to the APIs may carry: 2 MiB.
   */
  public const MAX_BODY = 2097152;

  public function __construct(private readonly LoggerInterface $logger) {}

  /**
   * Whether a request is to one of the paths programs call.
   */
  public static function isApi(Request $request): bool {
    $path = $request->getPathInfo();
    return $path === '/mcp' || $path === '/health' || $path === '/oauth/token' || $path === '/work-items/v1'
      || str_starts_with($path, '/work-items/v1/') || str_starts_with($path, '/.well-known/');
  }

  /**
   * What a 401 says: for /mcp, also where to learn how to sign in.
   *
   * The address is built from the request, as the trusted proxy says it
   * was, so the cockpit says its address as it was asked by.
   */
  public static function challenge(Request $request): string {
    if ($request->getPathInfo() !== '/mcp') {
      return 'Bearer';
    }
    return sprintf('Bearer resource_metadata="%s/.well-known/oauth-protected-resource/mcp"', $request->getSchemeAndHttpHost());
  }

  /**
   * Refuses a body that is too large, before anything else looks at it.
   */
  #[AsEventListener(priority: 512)]
  public function onRequest(RequestEvent $event): void {
    $request = $event->getRequest();
    if ($event->isMainRequest() && self::isApi($request) && strlen($request->getContent()) > self::MAX_BODY) {
      $event->setResponse(new JsonResponse(['error' => 'a request body is at most 2 MiB'], 413));
    }
  }

  /**
   * Answers whatever went wrong on an API path as one line of JSON.
   */
  #[AsEventListener]
  public function onException(ExceptionEvent $event): void {
    if (!self::isApi($event->getRequest())) {
      return;
    }
    $error = $event->getThrowable();
    if ($error instanceof CockpitError) {
      $headers = $error->status === 401 ? ['WWW-Authenticate' => self::challenge($event->getRequest())] : [];
      $event->setResponse(new JsonResponse(['error' => $error->getMessage()], $error->status, $headers));
      return;
    }
    if ($error instanceof HttpExceptionInterface) {
      $status = $error->getStatusCode();
      // A path the API does not have, or has for another method, is "no
      // such route", as droost's contract says.
      $event->setResponse(new JsonResponse(['error' => in_array($status, [404, 405], TRUE) ? 'no such route' : $error->getMessage()], $status === 405 ? 404 : $status));
      return;
    }
    $this->logger->error('cockpit: {class}: {message}', [
      'class' => $error::class,
      'message' => $error->getMessage(),
      'exception' => $error,
    ]);
    if ($error instanceof DatabaseException) {
      $event->setResponse(new JsonResponse(['error' => 'the cockpit\'s database did not answer'], 503));
      return;
    }
    $event->setResponse(new JsonResponse(['error' => 'the cockpit could not answer: ' . $error::class], 500));
  }

}
