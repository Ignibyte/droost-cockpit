<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\EnvFile;
use Droost\Cockpit\Cli\ProjectSync;
use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Cli\Users;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Schema;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Seat;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit setup` command: one project ready to use.
 *
 * The schema, the project, a manager's seat (desk), an agent's seat, its
 * documents, the agent's token written to the env file for droost to read,
 * and, when nobody can sign in to the pages yet, a person who can. It makes
 * only what is missing, so it can be run again.
 */
#[AsCommand(name: 'cockpit:setup', description: 'One project ready to use: the project, its seats, its documents and the agent\'s token')]
final class SetupCommand extends CockpitCommand {

  /**
   * The variable droost reads the agent seat's token from.
   */
  private const TOKEN = 'DROOST_COCKPIT_TOKEN';

  public function __construct(
    private readonly Schema $schema,
    private readonly Projects $projects,
    private readonly Seats $seats,
    private readonly ProjectSync $sync,
    private readonly Users $users,
  ) {}

  /**
   * Makes what is missing, and says only what it made.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The project.')]
    string $slug,
    #[Option('The project\'s directory, for its documents.')]
    string $dir = '',
    #[Option('Where the agent seat\'s token is written, as DROOST_COCKPIT_TOKEN.')]
    string $envFile = '',
    #[Option('The project\'s name as a person reads it.')]
    string $name = '',
    #[Option('The project\'s droost command, whose brief becomes its facts.')]
    string $droost = '',
  ): int {
    return $this->attempt($output, function (Streams $to) use ($slug, $dir, $envFile, $name, $droost): int {
      $ran = $this->schema->migrate();
      if ($ran !== []) {
        $to->say('Ran ' . implode(', ', $ran) . '.');
      }
      $slug = strtolower(trim($slug));
      $dir = rtrim($dir, '/');
      if ($this->projects->find($slug) === NULL) {
        $this->projects->create($slug, $name, '', $dir);
        $to->say(sprintf('Project %s added.', $slug));
      }
      $project = $this->projects->id($slug);
      if ($this->seats->byName('desk') === NULL) {
        $this->seats->create('desk', Seat::MANAGER, NULL, 'desktop');
        $to->say('Seat desk added: the manager\'s seat, for your desktop app.');
      }
      $agent = $slug . '-agent';
      $token = NULL;
      if ($this->seats->byName($agent) === NULL) {
        $token = $this->seats->create($agent, Seat::AGENT, $project, 'droost')['token'];
        $to->say(sprintf('Seat %s added: the seat droost and the project\'s agents use.', $agent));
      }
      elseif ($envFile !== '' && !EnvFile::has($envFile, self::TOKEN)) {
        $token = $this->seats->rotate($agent);
        $to->say(sprintf('Seat %s has a new token: the env file had none.', $agent));
      }
      if ($token !== NULL && $envFile === '') {
        $to->say('Its token, shown this once (droost reads it from DROOST_COCKPIT_TOKEN):');
        $to->say($token);
      }
      elseif ($token !== NULL) {
        EnvFile::set($envFile, self::TOKEN, $token);
        $to->say(sprintf('Its token is in %s as DROOST_COCKPIT_TOKEN. Keep that file out of version control.', $envFile));
      }
      if ($dir !== '' && is_dir($dir)) {
        $this->sync->documents($slug, $dir, $to);
        if ($droost !== '') {
          $this->sync->brief($slug, $dir, $droost, $to);
        }
      }
      if ($this->users->none()) {
        // A cockpit nobody can sign in to gets its first person. The
        // password is made here and kept only as its hash.
        $password = bin2hex(random_bytes(12));
        $this->users->add('admin', $password, '', TRUE);
        $to->say('Sign in to the cockpit\'s pages as admin with this password, shown this once:');
        $to->say($password);
      }
      return 0;
    });
  }

}
