<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Entity\Question;

/**
 * A question was answered: in the cockpit, or in the project.
 *
 * `actor` is who answered in the cockpit; NULL when the project reported
 * an answer given in its own terminal.
 */
final class QuestionAnswered {

  public function __construct(
    public readonly Question $question,
    public readonly ?ActorInterface $actor,
  ) {}

}
