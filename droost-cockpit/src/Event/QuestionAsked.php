<?php

declare(strict_types=1);

namespace Droost\Cockpit\Event;

use Droost\Cockpit\Entity\Question;

/**
 * An agent asked its human something, and waits.
 */
final class QuestionAsked {

  public function __construct(public readonly Question $question) {}

}
