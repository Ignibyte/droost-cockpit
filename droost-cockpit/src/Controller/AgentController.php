<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\Ticket;
use Droost\Cockpit\Extension\Does;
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
   * The seats the person is shown, and below them one of the four logs.
   *
   * The address chooses the log and its project (log, project). It never
   * chooses the seats: those are the ones the person is shown.
   */
  #[Route('/agents', name: 'cockpit_agents', methods: ['GET'])]
  public function index(Request $request): Response {
    $asked = $request->query->get('log');
    $log = in_array($asked, ['runs', 'people', 'removed'], TRUE) ? $asked : 'tickets';
    // A project that is not the person's is read as none named, and none
    // named means theirs. The People log is not kept to one project.
    $slug = strtolower(trim((string) $request->query->get('project')));
    $mine = $this->workbench->projects();
    $project = NULL;
    foreach ($log === 'people' ? [] : $mine as $one) {
      $project = $one->slug === $slug ? $one : $project;
    }
    $of = $project === NULL ? $this->workbench->ids() : [$project->id];
    return $this->render('agent/index.html.twig', [
      'seats' => $this->workbench->seats(),
      'in' => $project,
      'log' => $log,
      'entries' => $log === 'tickets' ? $this->cockpit->tickets->activity($of, 150) : [],
      'events' => $log === 'runs' ? $this->cockpit->runs->latestEvents($of, 150) : [],
      'people' => $log === 'people' ? $this->cockpit->people->activity(150, $of) : [],
      'removals' => $log === 'removed' ? $this->cockpit->removals->latest($this->person(), $this->workbench->ids(), $project?->id, 150) : [],
    ]);
  }

  /**
   * Makes a seat, and shows its token this once.
   */
  #[Route('/agents/new', name: 'cockpit_agent_new', methods: ['GET', 'POST'], priority: 10)]
  #[Does(command: 'seat:add')]
  #[IsGranted('ROLE_ADMIN')]
  public function new(Request $request): Response {
    $values = [
      'name' => '',
      'role' => Seat::AGENT,
      'project' => $this->workbench->project()->slug ?? '',
      'host' => '',
      'agent' => Seat::CLAUDE_CODE,
    ];
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'seat');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $made = NULL;
      $this->attempt(function () use ($values, &$made): void {
        $project = trim($values['project']) === '' ? NULL : $this->cockpit->projects->id($values['project']);
        $made = $this->cockpit->seats->create($values['name'], $values['role'], $project, $values['host'], $values['agent']);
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
   * Changes which agent a seat's supervisor starts.
   */
  #[Route('/agents/{name}/agent', name: 'cockpit_agent_agent', methods: ['POST'])]
  #[Does(command: 'seat:agent')]
  #[IsGranted('ROLE_ADMIN')]
  public function agent(Request $request, string $name): Response {
    $this->fromOurForm($request, 'seat-agent');
    $seat = $this->seat($name);
    $agent = self::field($request, 'agent');
    $this->attempt(
      fn () => $this->cockpit->seats->setAgent($seat->name, $agent, $this->person()),
      sprintf('The seat %s\'s supervisor starts %s from its next ticket.', $seat->name, $agent === Seat::CODEX ? 'Codex' : 'Claude Code'),
    );
    return $this->redirectToRoute('cockpit_agent', ['name' => $seat->name], Response::HTTP_SEE_OTHER);
  }

  /**
   * Sets what one session of a seat may cost, or takes the limit away.
   */
  #[Route('/agents/{name}/limit', name: 'cockpit_agent_limit', methods: ['POST'])]
  #[Does(command: 'seat:limit')]
  #[IsGranted('ROLE_ADMIN')]
  public function limit(Request $request, string $name): Response {
    $this->fromOurForm($request, 'seat-limit');
    $seat = $this->seat($name);
    $amount = self::amount(self::field($request, 'session_budget_usd'));
    $this->attempt(function () use ($seat, $amount): void {
      $this->cockpit->seats->setSessionBudget($seat->name, $amount, $this->person());
      $this->addFlash('success', Seats::budgetLine($seat));
    });
    return $this->redirectToRoute('cockpit_agent', ['name' => $seat->name], Response::HTTP_SEE_OTHER);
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
  #[Does(command: 'seat:token')]
  #[IsGranted('ROLE_ADMIN')]
  public function token(Request $request, string $name): Response {
    $this->fromOurForm($request, 'seat-act');
    $seat = $this->seat($name);
    $token = NULL;
    // A person's seat has no token to give: the refusal is said on its page.
    if (!$this->attempt(function () use ($seat, &$token): void {
      $token = $this->cockpit->seats->rotate($seat->name);
    }) || !is_string($token)) {
      return $this->redirectToRoute('cockpit_agent', ['name' => $seat->name], Response::HTTP_SEE_OTHER);
    }
    return $this->render('agent/token.html.twig', [
      'seat' => $seat,
      'token' => $token,
      'new' => FALSE,
    ]);
  }

  /**
   * Removes a seat: a page that asks once more, and the form on it.
   */
  #[Route('/agents/{name}/remove', name: 'cockpit_agent_remove', methods: ['GET', 'POST'])]
  #[Does(command: 'seat:revoke')]
  #[IsGranted('ROLE_ADMIN')]
  public function remove(Request $request, string $name): Response {
    $seat = $this->seat($name);
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'remove');
      $removed = $this->attempt(
        fn () => $this->cockpit->seats->revoke($seat->name, $this->person(), self::field($request, 'reason')),
        sprintf('The seat %s is removed: its token no longer works, and its name is free.', $seat->name),
      );
      return $removed
        ? $this->redirectToRoute('cockpit_agents', [], Response::HTTP_SEE_OTHER)
        : $this->redirectToRoute('cockpit_agent', ['name' => $seat->name], Response::HTTP_SEE_OTHER);
    }
    $goes = [
      'Its token stops working at once, and a program sitting in it is told so at its next request.',
      'It leaves the list of agents and every tool\'s list of seats. Its page answers "not found".',
    ];
    $held = array_map(static fn (Ticket $ticket): string => $ticket->key, $this->cockpit->seats->holding($seat));
    if ($held !== []) {
      $goes[] = sprintf('It lets go of %s: each is held by no one, and its log says so under your name.', implode(', ', $held));
    }
    return $this->askToRemove(sprintf('Remove the seat %s?', $seat->name), [
      'Seat' => $seat->name,
      'Role' => $seat->role,
      'Project' => $seat->project === NULL ? 'every project' : $seat->project->name,
    ], $goes, [
      'Its sessions, its runs and the log lines it wrote are kept, under its name.',
      sprintf('Its name, %s, is free for a new seat.', $seat->name),
    ], [
      ['Agents', $this->generateUrl('cockpit_agents')],
      [$seat->name, $this->generateUrl('cockpit_agent', ['name' => $seat->name])],
    ]);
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
