<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Extensions;
use Droost\Cockpit\Domain\Operator;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit extension:on` command: turns an extension on for a project.
 */
#[AsCommand(name: 'cockpit:extension:on', description: 'Turn an extension that is for projects on for a project')]
final class ExtensionOnCommand extends CockpitCommand {

  public function __construct(private readonly Extensions $extensions) {}

  /**
   * Turns the extension on, as the operator.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The extension\'s name, as `cockpit extension:list` prints it.')]
    string $name,
    #[Argument('The project\'s slug.')]
    string $project,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($name, $project): int {
      $turned = $this->extensions->turnOn($name, $project, new Operator());
      $to->say(sprintf($turned['changed'] ? '%s is on for the project %s.' : '%s was on for the project %s already.', $turned['title'], $turned['project']->slug));
      return 0;
    });
  }

}
