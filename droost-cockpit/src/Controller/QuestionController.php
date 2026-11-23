<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What agents have asked a person, and the person's answers.
 */
final class QuestionController extends WebController {

  /**
   * The questions waiting, and the latest that were answered.
   */
  #[Route('/questions', name: 'cockpit_questions', methods: ['GET'])]
  public function index(): Response {
    $answered = $this->cockpit->runs->questionEntities(NULL, 'answered');
    return $this->render('question/index.html.twig', [
      'requests' => $this->cockpit->sessions->waiting(),
      'open' => $this->cockpit->runs->questionEntities(NULL, 'open'),
      'answered' => array_slice(array_reverse($answered), 0, 30),
    ]);
  }

  /**
   * Records the person's answer.
   */
  #[Route('/questions/{id}/answer', name: 'cockpit_question_answer', methods: ['POST'], requirements: ['id' => '\d+'])]
  public function answer(Request $request, int $id): Response {
    $this->fromOurForm($request, 'answer');
    $words = trim(self::field($request, 'words'));
    $answer = $words !== '' ? $words : self::field($request, 'option');
    $this->attempt(fn () => $this->cockpit->runs->answer($id, $answer, $this->person()), 'Answer recorded as yours. It waits for the project to take it.');
    return $this->back($request, 'cockpit_questions');
  }

}
