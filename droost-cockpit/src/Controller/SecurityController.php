<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Droost\Cockpit\Domain\LoginLinks;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Extension\Does;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\PeekableRequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Signing in to the cockpit's pages, and out.
 */
final class SecurityController extends AbstractController {

  /**
   * What the sign-in form says of a link that did not sign anyone in.
   *
   * One sentence for a link that was used, one that ran out and one that
   * was never made: which of the three it was is not told.
   */
  public const NO_SUCH_LINK = 'That sign-in link does not work: it was used, has run out or was never made.';

  /**
   * The name the sign-in form's limiter counts links under, for an address.
   *
   * The form counts wrong passwords by the name typed and the address. A
   * link names nobody until it works, so its tries are counted by the
   * address alone, under a name no person can have.
   */
  private const LIMITED_AS = 'one-time link';

  /**
   * The sign-in page. Symfony's firewall takes the form when it is sent.
   */
  #[Route('/login', name: 'cockpit_login', methods: ['GET', 'POST'])]
  #[Does(except: 'credentials')]
  public function login(AuthenticationUtils $authentication, EntityManagerInterface $em): Response {
    if ($this->getUser() !== NULL) {
      return $this->redirectToRoute('cockpit_dashboard');
    }
    return $this->render('security/login.html.twig', [
      'last_username' => $authentication->getLastUsername(),
      'error' => $authentication->getLastAuthenticationError(),
      'nobody' => $em->getRepository(User::class)->count([]) === 0,
    ]);
  }

  /**
   * A one-time sign-in link, made by `cockpit user:login` on the host.
   *
   * A good link is used up and signs its person in as the form does: through
   * the firewall, which renews the session's id and tells the listeners,
   * one of which notes the time. Then the dashboard. Any other link goes to
   * the sign-in form, which says one sentence. The tries are counted by the
   * form's own limiter: after five that did not work from one address, a
   * quarter of an hour passes before another is looked at, a good one's too.
   */
  #[Route('/login/once/{token}', name: 'cockpit_login_once', methods: ['GET'])]
  #[Does(except: 'credentials')]
  public function once(
    #[\SensitiveParameter]
    string $token,
    Request $request,
    LoginLinks $links,
    Security $security,
    #[Autowire(service: 'security.login_throttling.main.limiter')]
    PeekableRequestRateLimiterInterface $limiter,
  ): Response {
    $request->attributes->set(SecurityRequestAttributes::LAST_USERNAME, self::LIMITED_AS);
    $limit = $limiter->peek($request);
    if (!$limit->isAccepted() || $limit->getRemainingTokens() === 0) {
      $minutes = max(1, (int) ceil(($limit->getRetryAfter()->getTimestamp() - time()) / 60));
      $this->addFlash('once', sprintf('Too many sign-in links that do not work were tried from here. Wait %d %s, then make a new one.', $minutes, $minutes === 1 ? 'minute' : 'minutes'));
      return $this->redirectToRoute('cockpit_login');
    }
    $person = $links->take($token);
    if ($person === NULL) {
      $limiter->consume($request);
      $this->addFlash('once', self::NO_SUCH_LINK);
      return $this->redirectToRoute('cockpit_login');
    }
    // The form's own way in. What it answers (where the form would go) is
    // left: a link goes to the dashboard.
    $security->login($person, 'form_login', 'main');
    return $this->redirectToRoute('cockpit_dashboard');
  }

  /**
   * Signing out. The firewall answers this before it is reached.
   */
  #[Route('/logout', name: 'cockpit_logout', methods: ['POST', 'GET'])]
  #[Does(except: 'credentials')]
  public function logout(): never {
    throw new \LogicException('The firewall signs a person out before this is reached.');
  }

}
