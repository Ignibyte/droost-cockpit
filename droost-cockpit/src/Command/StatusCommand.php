<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Schema;
use Droost\Cockpit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit status` command: the cockpit, its schema, its projects.
 */
#[AsCommand(name: 'cockpit:status', description: 'The cockpit, its schema, its projects')]
final class StatusCommand extends CockpitCommand {

  public function __construct(
    private readonly Cockpit $cockpit,
    private readonly Schema $schema,
  ) {}

  /**
   * Says how the cockpit stands; exits 1 when its schema is behind.
   */
  public function __invoke(OutputInterface $output): int {
    return $this->attempt($output, function (Streams $to): int {
      $pending = $this->schema->pending();
      $to->say('Droost Cockpit ' . Cockpit::VERSION);
      $to->say('schema: ' . ($pending === [] ? 'current' : 'behind (' . implode(', ', $pending) . '); run `cockpit migrate`'));
      if ($pending !== []) {
        return 1;
      }
      foreach ($this->cockpit->projects->list() as $project) {
        $to->say(sprintf('  %-24s %s', Json::string($project, 'slug'), self::counts(Json::record($project['tickets']))));
      }
      $to->say(sprintf('seats: %d', count($this->cockpit->seats->list())));
      return 0;
    });
  }

}
