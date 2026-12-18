<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\People;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The people who sign in: a person's own account, and an admin's list.
 *
 * A person's account page is also where they see the apps they let in and
 * end a connection.
 */
final class PeopleController extends WebController {

  /**
   * A person's own account: their password, and the apps they let in.
   */
  #[Route('/account', name: 'cockpit_account', methods: ['GET', 'POST'])]
  #[Does(except: 'credentials')]
  public function account(Request $request): Response {
    $person = $this->person();
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'account');
      // The person changed is the one the sign-in holds, so this browser's
      // session is written with the new hash and stays; any other is signed
      // out at its next request.
      $this->attempt(
        fn () => $this->cockpit->people->change($person, self::field($request, 'current'), self::field($request, 'new'), self::field($request, 'again')),
        'Your password is changed. Any other browser you were signed in with is signed out.',
      );
      return $this->redirectToRoute('cockpit_account', [], Response::HTTP_SEE_OTHER);
    }
    return $this->render('people/account.html.twig', [
      'person' => $person,
      'min_password' => People::MIN_PASSWORD,
      'connections' => $this->cockpit->connectors->of($person),
    ]);
  }

  /**
   * Ends one of the person's connections; another's is not there.
   */
  #[Route('/account/connections/{id}/end', name: 'cockpit_account_connection_end', methods: ['POST'], requirements: ['id' => '\d+'])]
  #[Does(except: 'credentials')]
  public function endConnection(Request $request, int $id): Response {
    $this->fromOurForm($request, 'account');
    $this->found(fn () => $this->cockpit->connectors->end($id, $this->person()));
    $this->addFlash('success', 'The connection is ended: the app it was signs in again before it reaches the cockpit.');
    return $this->redirectToRoute('cockpit_account', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Everyone who can sign in.
   */
  #[Route('/people', name: 'cockpit_people', methods: ['GET'])]
  #[IsGranted('ROLE_ADMIN')]
  public function index(): Response {
    return $this->render('people/index.html.twig', ['people' => $this->cockpit->people->all()]);
  }

  /**
   * Gives a person a new password, and shows it this once.
   */
  #[Route('/people/{username}/password', name: 'cockpit_person_password', methods: ['POST'])]
  #[Does(command: 'user:password')]
  #[IsGranted('ROLE_ADMIN')]
  public function password(Request $request, string $username): Response {
    $this->fromOurForm($request, 'people');
    $person = $this->found(fn () => $this->cockpit->people->entity($username));
    $password = NULL;
    $this->attempt(function () use ($person, &$password): void {
      $password = $this->cockpit->people->reset($person->username, $this->person());
    });
    if (!is_string($password)) {
      return $this->redirectToRoute('cockpit_people', [], Response::HTTP_SEE_OTHER);
    }
    // The password is shown on this answer and kept nowhere: not in the
    // session, so a reload of the page no longer has it.
    return $this->render('people/password.html.twig', ['person' => $person, 'password' => $password]);
  }

}
