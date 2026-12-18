<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Connectors;
use Droost\Cockpit\Extension\Does;
use Droost\Cockpit\Http\PageHeaders;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The page that asks a person whether to let an app in.
 *
 * An app sends the person's browser here (OAuth's authorization endpoint).
 * Someone not signed in signs in first and comes back. A request the
 * cockpit cannot trust is refused on this page, and the browser is sent
 * nowhere else. One it can trust is kept in the session under a key made
 * for it, good once, so the yes neither trusts the form's fields nor reads
 * the app's document again.
 */
final class AuthorizeController extends WebController {

  /**
   * What a request kept in the session is filed under, before its key.
   */
  private const KEPT = 'cockpit.authorize.';

  /**
   * How long the page that asks may wait for the person, in seconds.
   */
  private const WAIT = 600;

  /**
   * Asks, on GET; takes the person's answer, on POST.
   */
  #[Route('/oauth/authorize', name: 'cockpit_oauth_authorize', methods: ['GET', 'POST'])]
  #[Does(except: 'credentials')]
  public function authorize(Request $request): Response {
    return $request->isMethod('POST') ? $this->answer($request) : $this->ask($request);
  }

  /**
   * The page that asks, or a refusal, or the app told what is wrong.
   */
  private function ask(Request $request): Response {
    $origin = $request->getSchemeAndHttpHost();
    try {
      $asked = $this->cockpit->connectors->authorization($request->query->all(), $origin . '/mcp');
    }
    catch (CockpitError $refused) {
      return $this->refuse(ucfirst($refused->getMessage()));
    }
    $app = $asked['app'];
    $error = $asked['error'];
    if ($error !== NULL) {
      return self::toApp($app['redirect_uri'], ['error' => $error, 'state' => $asked['state'], 'iss' => $origin]);
    }
    $key = bin2hex(random_bytes(16));
    $request->getSession()->set(self::KEPT . $key, [
      'app' => $app,
      'state' => $asked['state'],
      'challenge' => $asked['challenge'],
      'until' => time() + self::WAIT,
    ]);
    // The answer goes to the app's address: the page's policy lets its form
    // be sent on there, and nowhere else but the cockpit.
    $request->attributes->set(PageHeaders::FORM_ACTION, [$app['redirect_origin']]);
    return $this->render('oauth/authorize.html.twig', [
      'client' => $app,
      'key' => $key,
      'person' => $this->person(),
    ]);
  }

  /**
   * The person's yes or no, sent back to the app.
   */
  private function answer(Request $request): Response {
    $this->fromOurForm($request, 'authorize');
    $session = $request->getSession();
    $key = self::field($request, 'request');
    $kept = preg_match('/^[0-9a-f]{32}$/', $key) === 1 ? $session->get(self::KEPT . $key) : NULL;
    $session->remove(self::KEPT . $key);
    if (!is_array($kept) || !is_int($kept['until'] ?? NULL) || $kept['until'] < time() || !is_array($kept['app'] ?? NULL)) {
      return $this->refuse('This sign-in has run out or was answered already. Go back to the app and connect again.');
    }
    /** @var array{client_id: string, client_name: string, redirect_uri: string, host: string, redirect_host: string, redirect_origin: string, loopback: bool} $app */
    $app = $kept['app'];
    $state = is_string($kept['state'] ?? NULL) ? $kept['state'] : NULL;
    $challenge = is_string($kept['challenge'] ?? NULL) ? $kept['challenge'] : '';
    $origin = $request->getSchemeAndHttpHost();
    if (self::field($request, 'decision') !== 'allow') {
      return self::toApp($app['redirect_uri'], ['error' => 'access_denied', 'state' => $state, 'iss' => $origin]);
    }
    $code = $this->cockpit->connectors->allow($this->person(), $app, $challenge);
    return self::toApp($app['redirect_uri'], ['code' => $code, 'state' => $state, 'iss' => $origin]);
  }

  /**
   * The browser sent back to the app, with what it is told.
   *
   * @param string $redirectUri
   *   The app's redirect address, checked against its client document.
   * @param array<string, string|null> $parameters
   *   What the app is told; a NULL is left out.
   */
  private static function toApp(string $redirectUri, array $parameters): RedirectResponse {
    return new RedirectResponse(Connectors::back($redirectUri, $parameters));
  }

  /**
   * The page that says why a request is refused; it sends no one on.
   */
  private function refuse(string $why): Response {
    return $this->render('oauth/refused.html.twig', ['why' => $why], new Response('', Response::HTTP_BAD_REQUEST));
  }

}
