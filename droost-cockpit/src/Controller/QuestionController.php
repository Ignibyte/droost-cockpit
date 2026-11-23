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
      'recorded' => count($this->cockpit->answers->entities(NULL)),
    ]);
  }

  /**
   * The answers on record: what the cockpit gives when asked again.
   */
  #[Route('/questions/record', name: 'cockpit_question_record', methods: ['GET'])]
  public function record(Request $request): Response {
    $retired = $request->query->get('retired') === '1';
    return $this->render('question/record.html.twig', [
      'answers' => $this->cockpit->answers->entities(NULL, $retired),
      'retired' => $retired,
      'projects' => $this->cockpit->projects->all(),
      'current' => $this->workbench->project(),
    ]);
  }

  /**
   * Puts an answer on record by hand.
   */
  #[Route('/questions/record/add', name: 'cockpit_question_record_add', methods: ['POST'])]
  public function recordAdd(Request $request): Response {
    $this->fromOurForm($request, 'record');
    $this->attempt(function () use ($request): void {
      $project = $this->cockpit->projects->bySlug(self::field($request, 'project'));
      $this->cockpit->answers->save($project, self::field($request, 'question'), self::field($request, 'answer'), $this->person());
    }, 'On record. An agent\'s session that asks this in that project is answered with it.');
    return $this->redirectToRoute('cockpit_question_record', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Retires an answer on record.
   */
  #[Route('/questions/record/{id}/retire', name: 'cockpit_question_record_retire', methods: ['POST'], requirements: ['id' => '\d+'])]
  public function recordRetire(Request $request, int $id): Response {
    $this->fromOurForm($request, 'record');
    $this->attempt(fn () => $this->cockpit->answers->retire($id, $this->person()), 'Retired. That question comes to a person again.');
    return $this->redirectToRoute('cockpit_question_record', [], Response::HTTP_SEE_OTHER);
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
