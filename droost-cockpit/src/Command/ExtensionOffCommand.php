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
 * The `cockpit extension:off` command: turns an extension off for a project.
 */
#[AsCommand(name: 'cockpit:extension:off', description: 'Turn an extension that is for projects off for a project')]
final class ExtensionOffCommand extends CockpitCommand {

  public function __construct(private readonly Extensions $extensions) {}

  /**
   * Turns the extension off, as the operator.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The extension\'s name, as `cockpit extension:list` prints it.')]
    string $name,
    #[Argument('The project\'s slug.')]
    string $project,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($name, $project): int {
      $turned = $this->extensions->turnOff($name, $project, new Operator());
      $to->say(sprintf($turned['changed'] ? '%s is off for the project %s.' : '%s was off for the project %s already.', $turned['title'], $turned['project']->slug));
      return 0;
    });
  }

}
