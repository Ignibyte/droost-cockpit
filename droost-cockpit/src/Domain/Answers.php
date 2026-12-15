<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Question;
use Droost\Cockpit\Entity\RecordedAnswer;
use Droost\Cockpit\Support\Time;

/**
 * Answers on record: what a person said once, given again when asked again.
 *
 * An agent's session often asks what a person has answered before: which
 * branch, which theme, where a thing lives. A person who answers may put the
 * answer on record, and the cockpit then gives it to the same question in
 * the same project, and says it did.
 *
 * Three things are never answered this way. A question the workflow asks
 * (a hold, a sign-off, an approval of an operator step) is a person's each
 * time. So is a step that needs approval. And a question worded otherwise
 * is another question: the words are compared, never guessed at.
 */
final class Answers {

  public function __construct(private readonly Unit $unit) {}

  /**
   * A question's words with their case and spacing evened out.
   */
  public static function even(string $question): string {
    return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $question)));
  }

  /**
   * The key two askings of one question share.
   */
  public static function key(string $question): string {
    return hash('sha256', self::even($question));
  }

  /**
   * Puts an answer on record, or changes the one that is.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project it holds for.
   * @param string $question
   *   The question, as it is asked.
   * @param string $answer
   *   The answer.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who records it. A manager's.
   *
   * @return \Droost\Cockpit\Entity\RecordedAnswer
   *   The answer on record.
   */
  public function save(Project $project, string $question, string $answer, ActorInterface $by): RecordedAnswer {
    $this->check($project, $question, $answer, $by);
    $question = trim($question);
    $answer = trim($answer);
    $recorded = $this->standing($project, $question) ?? new RecordedAnswer($project, self::key($question), $question);
    $recorded->question = $question;
    $recorded->answer = $answer;
    $recorded->recordedBy = mb_substr($by->actorName(), 0, 190);
    $recorded->byPerson = $by->isPerson();
    $recorded->recordedAt = Time::now();
    $this->unit->atomic(fn () => $this->unit->em->persist($recorded));
    return $recorded;
  }

  /**
   * Refuses an answer that cannot go on record; changes nothing.
   *
   * For whoever has more to do than record it, and must know first.
   */
  public function check(Project $project, string $question, string $answer, ActorInterface $by): void {
    if (!$by->isManager() || !$by->mayUse($project->id)) {
      throw CockpitError::forbidden('an answer on record is a person\'s: an agent\'s seat does not record one.');
    }
    if (self::even($question) === '' || trim($answer) === '') {
      throw CockpitError::invalid('an answer on record needs its question and its answer.');
    }
    if (mb_strlen(trim($question)) > 8000 || mb_strlen(trim($answer)) > 8000) {
      throw CockpitError::invalid('a question and its answer are 8000 characters each at most.');
    }
    if ($this->isWorkflows($project, $question)) {
      throw CockpitError::conflict('that is a question the workflow asks: a hold, a sign-off or an approval is a person\'s each time, and is not answered from the record.');
    }
  }

  /**
   * Retires an answer on record: it is kept, and no longer given.
   */
  public function retire(int $id, ActorInterface $by): RecordedAnswer {
    $recorded = $this->entity($id);
    if (!$by->isManager() || !$by->mayUse($recorded->project->id)) {
      throw CockpitError::forbidden('retiring an answer on record is a manager\'s.');
    }
    if ($recorded->retiredAt === NULL) {
      $recorded->retiredAt = Time::now();
      $recorded->retiredBy = mb_substr($by->actorName(), 0, 190);
      $this->unit->atomic(static fn () => NULL);
    }
    return $recorded;
  }

  /**
   * The answer on record for a question as an agent asks it, or NULL.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param array<string, mixed> $asked
   *   The question: question, options (label), multiSelect.
   */
  public function match(Project $project, array $asked): ?RecordedAnswer {
    $words = is_string($asked['question'] ?? NULL) ? $asked['question'] : '';
    if (self::even($words) === '' || ($asked['multiSelect'] ?? FALSE) === TRUE) {
      return NULL;
    }
    $recorded = $this->standing($project, $words);
    if ($recorded === NULL || $this->isWorkflows($project, $words)) {
      return NULL;
    }
    // Where the agent offers options, the answer on record has to be one of
    // them: a list that changed is another question.
    $labels = [];
    foreach (is_array($asked['options'] ?? NULL) ? $asked['options'] : [] as $option) {
      if (is_array($option) && is_string($option['label'] ?? NULL)) {
        $labels[] = self::even($option['label']);
      }
    }
    if ($labels !== [] && !in_array(self::even($recorded->answer), $labels, TRUE)) {
      return NULL;
    }
    return $recorded;
  }

  /**
   * Whether a question is one the project's workflow has asked a person.
   *
   * The workflow's questions reach the cockpit with a run's events. One of
   * those is a decision for a person each time it is asked.
   */
  public function isWorkflows(Project $project, string $question): bool {
    $asked = self::even($question);
    if ($asked === '') {
      return FALSE;
    }
    $known = $this->unit->em->getRepository(Question::class)->findBy(['project' => $project], ['id' => 'DESC'], 500);
    foreach ($known as $one) {
      if (self::even($one->question) === $asked) {
        return TRUE;
      }
      // The workflow's question is written with a headline and detail; an
      // agent may ask any one of those parts.
      foreach (explode("\n\n", $one->question) as $part) {
        if (self::even($part) === $asked) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * Answers on record, the latest first.
   *
   * @param int|list<int>|null $projectId
   *   One project, or some (none finds nothing), or NULL for every project.
   * @param bool $retired
   *   Whether to give the retired ones too.
   *
   * @return list<\Droost\Cockpit\Entity\RecordedAnswer>
   *   The answers.
   */
  public function entities(int|array|null $projectId, bool $retired = FALSE): array {
    if ($projectId === []) {
      return [];
    }
    $query = $this->unit->em->createQueryBuilder()
      ->select('a', 'p')
      ->from(RecordedAnswer::class, 'a')
      ->join('a.project', 'p')
      ->where('p.removedAt IS NULL')
      ->orderBy('a.id', 'DESC')
      ->setMaxResults(500);
    if ($projectId !== NULL) {
      $query->andWhere('a.project IN (:projects)')->setParameter('projects', (array) $projectId);
    }
    if (!$retired) {
      $query->andWhere('a.retiredAt IS NULL');
    }
    return $query->getQuery()->getResult();
  }

  /**
   * An answer on record, or the cockpit's "no such answer".
   *
   * One of a removed project is not found.
   */
  public function entity(int $id): RecordedAnswer {
    $recorded = $this->unit->em->find(RecordedAnswer::class, $id);
    if ($recorded === NULL || $recorded->project->removedAt !== NULL) {
      throw CockpitError::notFound(sprintf('no answer on record %d.', $id));
    }
    return $recorded;
  }

  /**
   * An answer on record as the cockpit's APIs give it.
   *
   * @return array<string, mixed>
   *   The answer.
   */
  public function shape(RecordedAnswer $recorded): array {
    return [
      'id' => $recorded->id,
      'project' => $recorded->project->slug,
      'question' => $recorded->question,
      'answer' => $recorded->answer,
      'recorded_by' => $recorded->recordedBy,
      'by_person' => $recorded->byPerson,
      'recorded_at' => Time::text($recorded->recordedAt),
      'uses' => $recorded->uses,
      'overruled' => $recorded->overruled,
      'last_used_at' => Time::text($recorded->lastUsedAt),
      'retired_at' => Time::text($recorded->retiredAt),
    ];
  }

  /**
   * The answer on record that stands for a question's words, or NULL.
   */
  private function standing(Project $project, string $question): ?RecordedAnswer {
    return $this->unit->em->getRepository(RecordedAnswer::class)->findOneBy([
      'project' => $project,
      'questionKey' => self::key($question),
      'retiredAt' => NULL,
    ], ['id' => 'DESC']);
  }

}
