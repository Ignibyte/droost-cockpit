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
 *
 * A question worded otherwise whose words are near to one on record is
 * offered that answer: the person sees both questions and gives it or not.
 * Near is found from the words by a rule a person can read (near()), and an
 * offer is never an answer.
 */
final class Answers {

  /**
   * The small words set aside when two questions' words are compared.
   *
   * None has an opposite and none says no: not, no, on, off, to and from
   * stay words.
   */
  public const SMALL = [
    'a', 'an', 'the', 'is', 'are', 'be', 'do', 'does', 'did', 'should',
    'would', 'could', 'can', 'will', 'shall', 'may', 'which', 'what', 'i',
    'we', 'you', 'it', 'me', 'us', 'my', 'our', 'your', 'this', 'that',
    'these', 'those', 'of', 'for', 'at', 'by',
  ];

  /**
   * Two near questions share at least this many words.
   */
  public const NEAR_LEAST = 2;

  /**
   * And at least this many of every four words either has.
   */
  public const NEAR_OF_FOUR = 3;

  public function __construct(private readonly Unit $unit) {}

  /**
   * The words of a question that count toward nearness, each once.
   *
   * In lower case, split at anything that is not a letter or a digit, with
   * the small words set aside.
   *
   * @return list<string>
   *   The words, in the order they first come.
   */
  public static function words(string $question): array {
    $all = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question), -1, PREG_SPLIT_NO_EMPTY);
    $words = [];
    foreach (is_array($all) ? $all : [] as $word) {
      if (!in_array($word, self::SMALL, TRUE) && !in_array($word, $words, TRUE)) {
        $words[] = $word;
      }
    }
    return $words;
  }

  /**
   * How many words two questions share, when they are near; else 0.
   *
   * Near: they share at least two words, and at least three of every four
   * words that either has.
   *
   * @param list<string> $one
   *   One question's words (words()).
   * @param list<string> $other
   *   The other's.
   */
  public static function near(array $one, array $other): int {
    $shared = count(array_intersect($one, $other));
    $all = count(array_unique(array_merge($one, $other)));
    return $shared >= self::NEAR_LEAST && $shared * 4 >= $all * self::NEAR_OF_FOUR ? $shared : 0;
  }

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
    $labels = self::labels($asked);
    if ($labels !== [] && !in_array(self::even($recorded->answer), $labels, TRUE)) {
      return NULL;
    }
    return $recorded;
  }

  /**
   * The answers on record to offer for each question of a request.
   *
   * For each question, the standing answer on record whose question is near
   * and that can be given: where the agent offers options it is one of
   * them. Of several, the one that shares the most words, and of equals the
   * latest recorded. Nothing is offered to a question that takes several
   * answers, or to one the workflow asked or one near to it.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param list<array<string, mixed>> $questions
   *   The questions as the agent asked them: question, options (label),
   *   multiSelect.
   *
   * @return list<\Droost\Cockpit\Domain\Offer|null>
   *   One for each question, in their order; NULL where none is offered.
   */
  public function offers(Project $project, array $questions): array {
    $offers = [];
    $standing = NULL;
    $workflows = NULL;
    foreach ($questions as $asked) {
      $words = is_string($asked['question'] ?? NULL) ? $asked['question'] : '';
      $mine = self::words($words);
      if (count($mine) < self::NEAR_LEAST || ($asked['multiSelect'] ?? FALSE) === TRUE) {
        $offers[] = NULL;
        continue;
      }
      // Read once for the request, not once for each question.
      $workflows ??= $this->workflows($project);
      $standing ??= array_map(static fn (RecordedAnswer $one): array => [$one, self::words($one->question)], $this->entities($project->id));
      if ($this->nearWorkflows($workflows, $words, $mine)) {
        $offers[] = NULL;
        continue;
      }
      $labels = self::labels($asked);
      $best = NULL;
      foreach ($standing as [$one, $theirs]) {
        $shared = self::near($mine, $theirs);
        if ($shared === 0 || ($labels !== [] && !in_array(self::even($one->answer), $labels, TRUE))) {
          continue;
        }
        if ($best === NULL || $shared > $best->shared || ($shared === $best->shared && $one->recordedAt > $best->recorded->recordedAt)) {
          $best = new Offer($one, array_values(array_diff($mine, $theirs)), array_values(array_diff($theirs, $mine)), $shared);
        }
      }
      $offers[] = $best;
    }
    return $offers;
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
    foreach ($this->workflows($project) as [$even]) {
      if ($even === $asked) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * The project's workflow questions, whole and by part.
   *
   * The workflow's question is written with a headline and detail; an agent
   * may ask any one of those parts.
   *
   * @return list<array{0: string, 1: list<string>}>
   *   Each: the words with case and spacing evened out, and words().
   */
  private function workflows(Project $project): array {
    $parts = [];
    foreach ($this->unit->em->getRepository(Question::class)->findBy(['project' => $project], ['id' => 'DESC'], 500) as $one) {
      foreach (array_merge([$one->question], explode("\n\n", $one->question)) as $part) {
        $parts[] = [self::even($part), self::words($part)];
      }
    }
    return $parts;
  }

  /**
   * Whether a question is one the workflow asked, or near to one.
   *
   * @param list<array{0: string, 1: list<string>}> $workflows
   *   The project's workflow questions (workflows()).
   * @param string $question
   *   The question.
   * @param list<string> $words
   *   Its words().
   */
  private function nearWorkflows(array $workflows, string $question, array $words): bool {
    $asked = self::even($question);
    foreach ($workflows as [$even, $theirs]) {
      if ($even === $asked || self::near($words, $theirs) > 0) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * The labels of a question's options, case and spacing evened out.
   *
   * @param array<string, mixed> $asked
   *   The question.
   *
   * @return list<string>
   *   The labels; none when it offers no options.
   */
  private static function labels(array $asked): array {
    $labels = [];
    foreach (is_array($asked['options'] ?? NULL) ? $asked['options'] : [] as $option) {
      if (is_array($option) && is_string($option['label'] ?? NULL)) {
        $labels[] = self::even($option['label']);
      }
    }
    return $labels;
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
      'offer_taken' => $recorded->offerTaken,
      'offer_turned_down' => $recorded->offerTurnedDown,
      'offer_taken_wrong' => $recorded->offerTakenWrong,
      'last_used_at' => Time::text($recorded->lastUsedAt),
      'retired_at' => Time::text($recorded->retiredAt),
    ];
  }

  /**
   * The answer on record that stands for a question's words, or NULL.
   */
  public function standing(Project $project, string $question): ?RecordedAnswer {
    return $this->unit->em->getRepository(RecordedAnswer::class)->findOneBy([
      'project' => $project,
      'questionKey' => self::key($question),
      'retiredAt' => NULL,
    ], ['id' => 'DESC']);
  }

}
