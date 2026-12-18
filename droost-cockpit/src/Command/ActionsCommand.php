<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Web\Actions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit actions` command: each page's action, and what does the same.
 *
 * It is the check a test runs on the cockpit's own routes, run here on
 * this cockpit's: an extension's routes are in it.
 */
#[AsCommand(name: 'cockpit:actions', description: 'Every action the pages offer and the tool or command that does the same; exits 1 when one has none')]
final class ActionsCommand extends CockpitCommand {

  public function __construct(private readonly Actions $actions) {}

  /**
   * Prints the actions and the exceptions; exits 1 when the check fails.
   */
  public function __invoke(OutputInterface $output): int {
    return $this->attempt($output, function (Streams $to): int {
      $look = $this->actions->look();
      foreach ($look['actions'] as $action) {
        $same = [];
        foreach ($action['tools'] as $tool) {
          $same[] = 'tool ' . $tool . (isset($action['off'][$tool]) ? ' (turned off: ' . $action['off'][$tool] . ')' : '');
        }
        foreach ($action['commands'] as $command) {
          $same[] = 'cockpit ' . $command;
        }
        if ($action['except'] !== '') {
          $same[] = 'excepted: ' . $action['except'];
        }
        if ($action['ticket'] !== '') {
          $same[] = 'waits on ' . $action['ticket'];
        }
        $to->say(sprintf('%-9s %-44s %s', $action['methods'] === [] ? 'ANY' : implode('|', $action['methods']), $action['path'], $same === [] ? 'NOTHING' : implode('; ', $same)));
      }
      $to->say('');
      foreach (Actions::EXCEPTIONS as $name => $reason) {
        $to->say(sprintf('%s: %s', $name, $reason));
      }
      foreach ($look['problems'] as $problem) {
        $to->complain($problem);
      }
      if ($look['problems'] !== []) {
        return 1;
      }
      $to->say('');
      $to->say(sprintf('%d actions, and each says what else does the same.', count($look['actions'])));
      return 0;
    });
  }

}
