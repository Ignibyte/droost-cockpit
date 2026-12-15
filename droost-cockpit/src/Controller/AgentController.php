<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Entity\Seat;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The seats: each agent and desktop app, how it is and what it holds.
 */
final class AgentController extends WebController {

  /**
   * The seats the person is shown, each with its health.
   */
  #[Route('/agents', name: 'cockpit_agents', methods: ['GET'])]
  public function index(): Response {
    return $this->render('agent/index.html.twig', ['seats' => $this->workbench->seats()]);
  }

  /**
   * Makes a seat, and shows its token this once.
   */
  #[Route('/agents/new', name: 'cockpit_agent_new', methods: ['GET', 'POST'], priority: 10)]
  #[IsGranted('ROLE_ADMIN')]
  public function new(Request $request): Response {
    $values = ['name' => '', 'role' => Seat::AGENT, 'project' => $this->workbench->project()->slug ?? '', 'host' => ''];
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'seat');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $made = NULL;
      $this->attempt(function () use ($values, &$made): void {
        $project = trim($values['project']) === '' ? NULL : $this->cockpit->projects->id($values['project']);
        $made = $this->cockpit->seats->create($values['name'], $values['role'], $project, $values['host']);
      });
      if (is_array($made)) {
        // The token is shown on this answer and kept nowhere: a reload of
        // the page no longer has it.
        return $this->render('agent/token.html.twig', [
          'seat' => $made['seat'],
          'token' => $made['token'],
          'new' => TRUE,
        ]);
      }
    }
    return $this->render('agent/form.html.twig', ['values' => $values, 'roles' => Seat::ROLES]);
  }

  /**
   * One seat: its health, what it holds, what it did lately.
   */
  #[Route('/agents/{name}', name: 'cockpit_agent', methods: ['GET'])]
  public function show(string $name): Response {
    $seat = $this->seat($name);
    return $this->render('agent/show.html.twig', [
      'seat' => $seat,
      'holding' => $this->workbench->theirs($this->cockpit->seats->holding($seat)),
      'sessions' => $this->cockpit->sessions->entities($seat->projectId(), FALSE, $seat, NULL, 15),
      'runs' => array_values(array_filter($this->cockpit->runs->entities($seat->projectId(), NULL, NULL, 200), static fn ($run): bool => $run->seat?->id === $seat->id)),
      'activity' => $this->cockpit->tickets->activity($seat->projectId(), 40, $seat),
    ]);
  }

  /**
   * Gives a seat a new token, and shows it this once.
   */
  #[Route('/agents/{name}/token', name: 'cockpit_agent_token', methods: ['POST'])]
  #[IsGranted('ROLE_ADMIN')]
  public function token(Request $request, string $name): Response {
    $this->fromOurForm($request, 'seat-act');
    $seat = $this->seat($name);
    return $this->render('agent/token.html.twig', [
      'seat' => $seat,
      'token' => $this->cockpit->seats->rotate($seat->name),
      'new' => FALSE,
    ]);
  }

  /**
   * Ends a seat.
   */
  #[Route('/agents/{name}/revoke', name: 'cockpit_agent_revoke', methods: ['POST'])]
  #[IsGranted('ROLE_ADMIN')]
  public function revoke(Request $request, string $name): Response {
    $this->fromOurForm($request, 'seat-act');
    $this->attempt(fn () => $this->cockpit->seats->revoke($name), sprintf('The seat %s is ended: its token no longer works.', $name));
    return $this->redirectToRoute('cockpit_agents', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * A seat by its name, or the page's "not found".
   *
   * A seat the person is not shown is answered as one that is not there.
   */
  private function seat(string $name): Seat {
    $seat = $this->cockpit->seats->byName($name);
    if ($seat === NULL || !$this->workbench->sees($seat)) {
      throw new NotFoundHttpException(sprintf('No seat named %s.', $name));
    }
    return $seat;
  }

}
