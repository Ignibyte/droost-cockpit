<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * The headers every page of the cockpit is sent with.
 *
 * Much of what a page shows was written by an agent or sent by a project.
 * It is shown as text (see the `md` filter), and these headers are the
 * second line: a page runs only the cockpit's own scripts, is never framed,
 * and posts its forms only to the cockpit. The one exception is the page
 * that asks a person whether to let an app in: its answer is sent on to the
 * app's address, which its controller names in FORM_ACTION.
 *
 * Every answer to a request under /vault is also sent with no-store: a
 * shown value is in one answer, and no cache keeps it. So is every answer to
 * a one-time sign-in link, whose address is its secret: no cache keeps the
 * answer, and the page that follows is told nothing of where it came from.
 */
final class PageHeaders {

  /**
   * The request attribute a controller names more form targets in.
   *
   * A list of origins (scheme, host and port) a page's form, or where the
   * form's answer redirects, may go to beside the cockpit.
   */
  public const FORM_ACTION = '_cockpit_form_action';

  /**
   * The scripts a page runs before it is painted, by name.
   *
   * They are written into the page and named here by their hash, so the
   * policy allows these and no other inline script.
   */
  public const INLINE = [
    'theme' => "try{var t=localStorage.getItem('cockpit.theme');if(t)document.documentElement.setAttribute('data-theme',t)}catch(e){}",
    // The bars of links are icons, unless the person turned the names on.
    'links' => "try{if(localStorage.getItem('cockpit.links')==='names')document.documentElement.setAttribute('data-links','names')}catch(e){}",
    // The Dashboard's sections a person folded shut, shut as the page is read.
    'fold' => "try{var f=document.querySelector('[data-fold]'),k=JSON.parse(localStorage.getItem('cockpit.fold.'+f.getAttribute('data-fold')));if(Array.isArray(k))k.forEach(function(i){var s=document.getElementById('panel-'+i),d=s&&s.firstElementChild;if(d&&d.className==='dashboard__fold')d.open=false})}catch(e){}",
  ];

  /**
   * One of the inline scripts, as its tag.
   */
  public static function script(string $name): string {
    return isset(self::INLINE[$name]) ? '<script>' . self::INLINE[$name] . '</script>' : '';
  }

  /**
   * The content security policy.
   *
   * @param list<string> $formAction
   *   Origins a form may go to beside the cockpit's own; one that is not a
   *   plain origin is left out.
   */
  public static function policy(array $formAction = []): string {
    $targets = ["'self'"];
    foreach ($formAction as $origin) {
      if (preg_match('#^https?://[A-Za-z0-9.\-]+(:\d{1,5})?$|^http://\[::1\](:\d{1,5})?$#', $origin) === 1) {
        $targets[] = $origin;
      }
    }
    $hashes = [];
    foreach (self::INLINE as $script) {
      $hashes[] = "'sha256-" . base64_encode(hash('sha256', $script, TRUE)) . "'";
    }
    return implode('; ', [
      "default-src 'self'",
      "script-src 'self' " . implode(' ', $hashes),
      "style-src 'self' 'unsafe-inline'",
      "img-src 'self' data:",
      "base-uri 'self'",
      'form-action ' . implode(' ', array_unique($targets)),
      "frame-ancestors 'none'",
    ]);
  }

  /**
   * Whether a request is to the Vault: /vault and what is under it.
   */
  public static function isVault(Request $request): bool {
    $path = $request->getPathInfo();
    return $path === '/vault' || str_starts_with($path, '/vault/');
  }

  /**
   * Whether a request is to a one-time sign-in link: /login/once/….
   */
  public static function isOnce(Request $request): bool {
    return str_starts_with($request->getPathInfo(), '/login/once/');
  }

  /**
   * Adds the headers to a page's answer.
   */
  #[AsEventListener]
  public function onResponse(ResponseEvent $event): void {
    if (!$event->isMainRequest() || ApiListener::isApi($event->getRequest())) {
      return;
    }
    $headers = $event->getResponse()->headers;
    $once = self::isOnce($event->getRequest());
    if ($once) {
      // Whatever the answer is, and whatever its type.
      $headers->set('Referrer-Policy', 'no-referrer');
    }
    if ($once || self::isVault($event->getRequest())) {
      // An answer that may carry a value, or follows one, is for no cache:
      // the page, a redirect, a refusal and the way to sign in alike.
      $headers->set('Cache-Control', 'no-store');
    }
    $type = (string) $headers->get('Content-Type');
    if ($type !== '' && !str_contains($type, 'text/html')) {
      return;
    }
    $more = $event->getRequest()->attributes->get(self::FORM_ACTION);
    $headers->set('Content-Security-Policy', self::policy(is_array($more) ? array_values(array_filter($more, is_string(...))) : []));
    $headers->set('X-Content-Type-Options', 'nosniff');
    $headers->set('X-Frame-Options', 'DENY');
    $headers->set('Referrer-Policy', $once ? 'no-referrer' : 'same-origin');
  }

}
