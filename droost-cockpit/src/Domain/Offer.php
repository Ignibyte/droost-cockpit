<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\Entity\RecordedAnswer;

/**
 * An answer on record offered to a person for a question near to its own.
 *
 * The cockpit never gives it by itself: a person sees the question on
 * record, its answer, who recorded it and the words in which the two
 * questions differ, and gives it or not.
 */
final class Offer {

  /**
   * Constructs the offer.
   *
   * @param \Droost\Cockpit\Entity\RecordedAnswer $recorded
   *   The answer on record offered.
   * @param list<string> $onlyAsked
   *   The words the asked question has that the one on record lacks.
   * @param list<string> $onlyOnRecord
   *   The words the question on record has that the asked one lacks.
   * @param int $shared
   *   How many words the two share.
   */
  public function __construct(
    public readonly RecordedAnswer $recorded,
    public readonly array $onlyAsked,
    public readonly array $onlyOnRecord,
    public readonly int $shared,
  ) {}

  /**
   * Whether the two questions differ only in small words and punctuation.
   */
  public function sameWords(): bool {
    return $this->onlyAsked === [] && $this->onlyOnRecord === [];
  }

  /**
   * The offer as the cockpit's APIs give it.
   *
   * @return array<string, mixed>
   *   The offer.
   */
  public function shape(): array {
    return [
      'record' => $this->recorded->id,
      'answer' => $this->recorded->answer,
      'question' => $this->recorded->question,
      'recorded_by' => $this->recorded->recordedBy,
      'only_asked' => $this->onlyAsked,
      'only_on_record' => $this->onlyOnRecord,
    ];
  }

}
