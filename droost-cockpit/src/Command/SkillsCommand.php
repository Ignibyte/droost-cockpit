<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Mcp\Prompts;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The `cockpit skills` command: the skills for the person's own agent.
 *
 * A skill is a manager's prompt as a SKILL.md, for a desktop app that loads
 * skills by itself when what the person says fits one. The cockpit never
 * writes into a desktop app's own folders: it lists the skills, prints one,
 * or writes them where the person says.
 */
#[AsCommand(name: 'cockpit:skills', description: 'The skills for the person\'s own agent: where things stand, keep watch, triage, review')]
final class SkillsCommand extends CockpitCommand {

  public function __construct(
    #[Autowire('%kernel.project_dir%')]
    private readonly string $root,
  ) {}

  /**
   * Lists the skills, prints one, or writes them all into a folder.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('One skill, to print its SKILL.md.')]
    string $skill = '',
    #[Option('A folder to write every skill into, each in a folder of its own.')]
    string $write = '',
  ): int {
    return $this->attempt($output, function (Streams $to) use ($skill, $write): int {
      $skills = Prompts::skills();
      if ($write !== '') {
        foreach ($skills as $folder => $text) {
          $into = rtrim($write, '/') . '/' . $folder;
          if (!is_dir($into) && !mkdir($into, 0755, TRUE) && !is_dir($into)) {
            throw CockpitError::invalid(sprintf('%s could not be made.', $into));
          }
          if (file_put_contents($into . '/SKILL.md', $text) === FALSE) {
            throw CockpitError::invalid(sprintf('%s/SKILL.md could not be written.', $into));
          }
          $to->say($into . '/SKILL.md');
        }
        return 0;
      }
      if ($skill !== '') {
        if (!isset($skills[$skill])) {
          throw CockpitError::notFound(sprintf('no skill named %s. There are: %s.', $skill, implode(', ', array_keys($skills))));
        }
        $to->say(rtrim($skills[$skill]));
        return 0;
      }
      $to->say(sprintf('The cockpit\'s skills are in %s/skills, a folder each:', $this->root));
      foreach ($skills as $folder => $text) {
        preg_match('/^description: (.*)$/m', $text, $found);
        $said = json_decode($found[1] ?? '""');
        $to->say(sprintf('  %s: %s', $folder, is_string($said) ? $said : ''));
      }
      $to->say('');
      $to->say('Copy the folders to where your desktop app reads skills (Claude Code: ~/.claude/skills; Codex:');
      $to->say('~/.codex/skills; Claude Desktop: add each folder under Settings, Capabilities, Skills).');
      $to->say('Without them the same four are the MCP server\'s prompts, and its instructions say to keep watch.');
      return 0;
    });
  }

}
