<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Entity\SessionEntry;
use Droost\Cockpit\Entity\SessionRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * An agent's session: watching it, answering it, steering it.
 */
final class SessionController extends WebController {

  /**
   * One session: what it waits on, its journal, and what a person may do.
   */
  #[Route('/sessions/{id}', name: 'cockpit_session', methods: ['GET'], requirements: ['id' => '\d+'])]
  public function show(int $id): Response {
    $session = $this->found(fn () => $this->cockpit->sessions->entity($id));
    $this->workbench->remember($session->project);
    $requests = $this->cockpit->sessions->requests($session);
    return $this->render('session/show.html.twig', [
      'session' => $session,
      'open' => array_values(array_filter($requests, static fn (SessionRequest $r): bool => $r->status === 'open')),
      'answered' => array_values(array_filter($requests, static fn (SessionRequest $r): bool => $r->status !== 'open')),
      'journal' => array_reverse($this->cockpit->sessions->entries($session, SessionEntry::JOURNAL, 200)),
      'events' => array_reverse($this->cockpit->sessions->entries($session, SessionEntry::EVENT, 300)),
    ]);
  }

  /**
   * Answers a session's request, as the person signed in.
   */
  #[Route('/requests/{id}/answer', name: 'cockpit_request_answer', methods: ['POST'], requirements: ['id' => '\d+'])]
  public function answer(Request $request, int $id): Response {
    $this->fromOurForm($request, 'request');
    $asked = $this->found(fn () => $this->cockpit->sessions->requestEntity($id));
    if ($asked->kind === SessionRequest::QUESTION) {
      // For each question: the person's own words when they gave some, else
      // the option they chose (or the options, for one that takes several).
      $words = $request->request->all('words');
      $chosen = $request->request->all('answers');
      $answers = [];
      foreach (array_keys($asked->questions) as $i) {
        $own = trim(is_string($words[$i] ?? NULL) ? $words[$i] : '');
        $picked = $chosen[$i] ?? '';
        $answers[] = $own !== '' ? $own : (is_array($picked) ? implode(', ', array_filter($picked, is_string(...))) : (is_string($picked) ? $picked : ''));
      }
      $answer = ['answers' => $answers];
      $done = 'Answered. It goes to the agent as your answer.';
    }
    else {
      $answer = ['decision' => self::field($request, 'decision'), 'message' => self::field($request, 'message')];
      $done = $answer['decision'] === 'allow' ? 'Approved.' : 'Denied.';
    }
    $this->attempt(fn () => $this->cockpit->sessions->answer($id, $answer, $this->person()), $done);
    return $this->back($request, 'cockpit_questions');
  }

  /**
   * Asks something of a session: a message, a pause, a stop and the rest.
   */
  #[Route('/sessions/{id}/command', name: 'cockpit_session_command', methods: ['POST'], requirements: ['id' => '\d+'])]
  public function command(Request $request, int $id): Response {
    $this->fromOurForm($request, 'session');
    $type = self::field($request, 'type');
    $payload = [];
    foreach (['text', 'reason', 'mode', 'model'] as $name) {
      if ($request->request->has($name)) {
        $payload[$name] = self::field($request, $name);
      }
    }
    $said = [
      'message' => 'Sent. The agent reads it at its next turn.',
      'pause' => 'Pausing. When it says paused, the command to work in it by hand is on this page.',
      'resume' => 'Handing it back to the agent.',
      'stop' => 'Stopped.',
    ];
    $this->attempt(fn () => $this->cockpit->sessions->command($id, $type, $payload, $this->person()), $said[$type] ?? 'Asked of the session.');
    return $this->redirectToRoute('cockpit_session', ['id' => $id], Response::HTTP_SEE_OTHER);
  }

}
