<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * The headers every page of the cockpit is sent with.
 *
 * Much of what a page shows was written by an agent or sent by a project.
 * It is shown as text (see the `md` filter), and these headers are the
 * second line: a page runs only the cockpit's own scripts, is never framed,
 * and posts its forms only to the cockpit.
 */
final class PageHeaders {

  /**
   * The two scripts a page runs before it is painted, by name.
   *
   * They are written into the page and named here by their hash, so the
   * policy allows these and no other inline script.
   */
  public const INLINE = [
    'theme' => "try{var t=localStorage.getItem('cockpit.theme');if(t)document.documentElement.setAttribute('data-theme',t)}catch(e){}",
    'sidebar' => "try{if(localStorage.getItem('cockpit.sidebar')==='collapsed')document.currentScript.parentNode.classList.add('is-collapsed')}catch(e){}",
  ];

  /**
   * One of the inline scripts, as its tag.
   */
  public static function script(string $name): string {
    return isset(self::INLINE[$name]) ? '<script>' . self::INLINE[$name] . '</script>' : '';
  }

  /**
   * The content security policy.
   */
  public static function policy(): string {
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
      "form-action 'self'",
      "frame-ancestors 'none'",
    ]);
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
    $type = (string) $headers->get('Content-Type');
    if ($type !== '' && !str_contains($type, 'text/html')) {
      return;
    }
    $headers->set('Content-Security-Policy', self::policy());
    $headers->set('X-Content-Type-Options', 'nosniff');
    $headers->set('X-Frame-Options', 'DENY');
    $headers->set('Referrer-Policy', 'same-origin');
  }

}
