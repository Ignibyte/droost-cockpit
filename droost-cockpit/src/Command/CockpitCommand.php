<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Doctrine\DBAL\Exception as DatabaseError;
use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\CockpitError;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

/**
 * One of the `cockpit` commands: what a person does to it from a terminal.
 *
 * Whoever can run one can reach the database, so none asks for a token.
 * What the cockpit refuses is one line on stderr and exit 1: a refusal is
 * an answer, and not an error for Symfony to lay out.
 */
abstract class CockpitCommand {

  /**
   * Runs a command's work, and answers its exit code.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command's output.
   * @param \Closure(\Droost\Cockpit\Cli\Streams): int $work
   *   The work: it says what it did and answers the exit code.
   *
   * @return int
   *   0 when it did what was asked, 1 when it could not.
   */
  protected function attempt(OutputInterface $output, \Closure $work): int {
    $to = new Streams($output);
    try {
      return $work($to);
    }
    catch (CockpitError $e) {
      $to->complain($e->getMessage());
      return 1;
    }
    catch (DatabaseError $e) {
      $to->complain('the cockpit\'s database did not answer: ' . $e->getMessage());
      return 1;
    }
  }

  /**
   * Asks for a password at the terminal, without showing it.
   *
   * The question is on stderr. With nobody to ask (no terminal, or
   * `--no-interaction`) it is refused, with how to give one.
   */
  protected static function askPassword(InputInterface $input, OutputInterface $output): string {
    if (!$input->isInteractive()) {
      throw CockpitError::invalid('give the password (--password=…), or run this at a terminal to be asked for it.');
    }
    $question = new Question('Password: ');
    $question->setHidden(TRUE);
    $question->setHiddenFallback(TRUE);
    $answer = new QuestionHelper()->ask($input, $output, $question);
    return is_string($answer) ? $answer : '';
  }

  /**
   * Ticket counts on one line.
   *
   * @param array<string, mixed> $counts
   *   State => count.
   */
  protected static function counts(array $counts): string {
    $parts = [];
    foreach ($counts as $state => $count) {
      $parts[] = $state . ' ' . (is_int($count) ? $count : 0);
    }
    return implode(', ', $parts);
  }

}
