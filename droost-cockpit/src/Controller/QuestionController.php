<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Extension\Does;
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
    // Of the person's projects, as every list across projects is.
    $mine = $this->workbench->ids();
    $answered = $this->cockpit->runs->questionEntities($mine, 'answered');
    return $this->render('question/index.html.twig', [
      'requests' => $this->cockpit->sessions->waiting($mine),
      'open' => $this->cockpit->runs->questionEntities($mine, 'open'),
      'answered' => array_slice(array_reverse($answered), 0, 30),
      'recorded' => count($this->cockpit->answers->entities($mine)),
    ]);
  }

  /**
   * The answers on record: what the cockpit gives when asked again.
   */
  #[Route('/questions/record', name: 'cockpit_question_record', methods: ['GET'])]
  public function record(Request $request): Response {
    $retired = $request->query->get('retired') === '1';
    return $this->render('question/record.html.twig', [
      'answers' => $this->cockpit->answers->entities($this->workbench->ids(), $retired),
      'retired' => $retired,
      'projects' => $this->workbench->projects(),
      'current' => $this->workbench->project(),
    ]);
  }

  /**
   * Puts an answer on record by hand.
   */
  #[Route('/questions/record/add', name: 'cockpit_question_record_add', methods: ['POST'])]
  #[Does(tool: 'record_save')]
  public function recordAdd(Request $request): Response {
    $project = $this->theirs(self::field($request, 'project'));
    $this->fromOurForm($request, 'record');
    $this->attempt(
      fn () => $this->cockpit->answers->save($project, self::field($request, 'question'), self::field($request, 'answer'), $this->person()),
      'On record. An agent\'s session that asks this in that project is answered with it.',
    );
    return $this->redirectToRoute('cockpit_question_record', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Retires an answer on record.
   */
  #[Route('/questions/record/{id}/retire', name: 'cockpit_question_record_retire', methods: ['POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'record_save')]
  public function recordRetire(Request $request, int $id): Response {
    $recorded = $this->found(fn () => $this->cockpit->answers->entity($id));
    $this->within($recorded->project, sprintf('No answer on record %d.', $id));
    $this->fromOurForm($request, 'record');
    $this->attempt(fn () => $this->cockpit->answers->retire($id, $this->person()), 'Retired. That question comes to a person again.');
    return $this->redirectToRoute('cockpit_question_record', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Records the person's answer.
   */
  #[Route('/questions/{id}/answer', name: 'cockpit_question_answer', methods: ['POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'question_answer', except: 'answering')]
  public function answer(Request $request, int $id): Response {
    $question = $this->found(fn () => $this->cockpit->runs->questionEntity($id));
    $this->within($question->project, sprintf('No question %d.', $id));
    $this->fromOurForm($request, 'answer');
    $words = trim(self::field($request, 'words'));
    $answer = $words !== '' ? $words : self::field($request, 'option');
    $this->attempt(fn () => $this->cockpit->runs->answer($id, $answer, $this->person()), 'Answer recorded as yours. It waits for the project to take it.');
    return $this->back($request, 'cockpit_questions');
  }

}
