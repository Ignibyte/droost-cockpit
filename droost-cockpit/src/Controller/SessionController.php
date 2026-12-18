<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Entity\SessionEntry;
use Droost\Cockpit\Entity\SessionRequest;
use Droost\Cockpit\Extension\Does;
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
    $this->within($session->project, sprintf('No session %d.', $id));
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
  #[Does(tool: 'request_answer', except: 'answering')]
  public function answer(Request $request, int $id): Response {
    $asked = $this->found(fn () => $this->cockpit->sessions->requestEntity($id));
    $this->within($asked->session->project, sprintf('No request %d.', $id));
    $this->fromOurForm($request, 'request');
    if ($asked->kind === SessionRequest::QUESTION && self::field($request, 'give') === 'record') {
      // The answers on record offered for it, as they stand now.
      $remember = self::field($request, 'remember') === '1';
      $this->attempt(
        fn () => $this->cockpit->sessions->giveOffered($id, $remember, $this->person()),
        $remember
          ? 'Answered with the answer on record, and put on record for these words too.'
          : 'Answered with the answer on record. It goes to the agent as your answer.',
      );
      return $this->back($request, 'cockpit_questions');
    }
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
      $remember = self::field($request, 'remember') === '1';
      $answer = ['answers' => $answers, 'remember' => $remember];
      $done = $remember
        ? 'Answered, and put on record: the same question in this project is answered with it from now on.'
        : 'Answered. It goes to the agent as your answer.';
    }
    else {
      $answer = ['decision' => self::field($request, 'decision'), 'message' => self::field($request, 'message')];
      $done = $answer['decision'] === 'allow' ? 'Approved.' : 'Denied.';
    }
    $this->attempt(fn () => $this->cockpit->sessions->answer($id, $answer, $this->person()), $done);
    return $this->back($request, 'cockpit_questions');
  }

  /**
   * Says the record's answer to a request, or an offered answer, was wrong.
   */
  #[Route('/requests/{id}/overrule', name: 'cockpit_request_overrule', methods: ['POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'request_overrule')]
  public function overrule(Request $request, int $id): Response {
    $asked = $this->found(fn () => $this->cockpit->sessions->requestEntity($id));
    $this->within($asked->session->project, sprintf('No request %d.', $id));
    $this->fromOurForm($request, 'request');
    $right = trim(self::field($request, 'right'));
    $this->attempt(
      fn () => $this->cockpit->sessions->overrule($id, $right, self::field($request, 'record') === '1', $this->person()),
      ($asked->fromRecord !== [] ? 'Overruled. That answer is off the record' : 'Overruled. The answer on record is counted as wrong for these words') . ($asked->session->isOpen() ? ', and the agent is told.' : '.'),
    );
    return $this->redirectToRoute('cockpit_session', ['id' => $asked->session->id], Response::HTTP_SEE_OTHER);
  }

  /**
   * Asks something of a session: a message, a pause, a stop and the rest.
   */
  #[Route('/sessions/{id}/command', name: 'cockpit_session_command', methods: ['POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'session_command')]
  public function command(Request $request, int $id): Response {
    $session = $this->found(fn () => $this->cockpit->sessions->entity($id));
    $this->within($session->project, sprintf('No session %d.', $id));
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
