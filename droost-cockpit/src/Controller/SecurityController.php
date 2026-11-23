<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Droost\Cockpit\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Signing in to the cockpit's pages, and out.
 */
final class SecurityController extends AbstractController {

  /**
   * The sign-in page. Symfony's firewall takes the form when it is sent.
   */
  #[Route('/login', name: 'cockpit_login', methods: ['GET', 'POST'])]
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
   * Signing out. The firewall answers this before it is reached.
   */
  #[Route('/logout', name: 'cockpit_logout', methods: ['POST', 'GET'])]
  public function logout(): never {
    throw new \LogicException('The firewall signs a person out before this is reached.');
  }

}
