<?php

declare(strict_types=1);

namespace Droost\Cockpit\Security;

use Doctrine\ORM\EntityManagerInterface;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Support\Time;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Notes when a person last signed in.
 */
final class LoginListener {

  public function __construct(private readonly EntityManagerInterface $em) {}

  /**
   * Keeps the time of a sign-in.
   */
  #[AsEventListener]
  public function onLogin(LoginSuccessEvent $event): void {
    $user = $event->getUser();
    if ($user instanceof User) {
      $user->lastLoginAt = Time::now();
      $this->em->flush();
    }
  }

}
