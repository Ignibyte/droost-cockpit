<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Support;

use Symfony\Component\Filesystem\Filesystem;

/**
 * A project's folder with what an agent is told and its Claude files.
 *
 * AGENTS.md and CLAUDE.md at its root; `.claude/settings.json` with three
 * hooks and settings that are no hooks; three skills and two commands, one
 * in a subfolder; and what `cockpit project:sync` is to leave: a person's
 * own settings, other files under `.claude`, and a skill, a command and a
 * folder of commands that are links to somewhere outside the project.
 */
final class ClaudeProject {

  public const AGENTS = "# Demo\n\nBuild with care.\nRun the tests.\n";

  public const CLAUDE = "@AGENTS.md\n";

  /**
   * What a sync of the folder keeps, by path.
   */
  public const KEPT = [
    '.claude/commands/git/push.md',
    '.claude/commands/review.md',
    '.claude/settings.json',
    '.claude/skills/deploy/SKILL.md',
    '.claude/skills/empty/SKILL.md',
    '.claude/skills/plain/SKILL.md',
    'AGENTS.md',
    'CLAUDE.md',
  ];

  /**
   * The project's settings: three hooks, and what is no hook.
   */
  public static function settings(): string {
    return (string) json_encode([
      'permissions' => ['allow' => ['Bash(secret-thing:*)']],
      'env' => ['API_KEY_NAME' => 'hidden-value'],
      'hooks' => [
        'PreToolUse' => [
          ['matcher' => 'Bash', 'hooks' => [['type' => 'command', 'command' => 'scripts/guard.sh']]],
        ],
        'PostToolUse' => [
          ['matcher' => '*', 'hooks' => [['type' => 'prompt', 'prompt' => 'Was the edit small?']]],
        ],
        'Stop' => [
          ['hooks' => [['type' => 'command', 'command' => 'scripts/done.sh']]],
        ],
      ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
  }

  /**
   * The files a sync keeps, by path, with their text.
   *
   * @return array<string, string>
   *   Path => text.
   */
  public static function files(): array {
    return [
      'AGENTS.md' => self::AGENTS,
      'CLAUDE.md' => self::CLAUDE,
      '.claude/settings.json' => self::settings(),
      '.claude/skills/deploy/SKILL.md' => "---\nname: deploy-site\ndescription: Deploys the site to its test environment.\n---\n\n# Deploy\n\nSteps.\n",
      '.claude/skills/plain/SKILL.md' => "# Plain steps\n\nNo first lines between dashes here.\n",
      '.claude/skills/empty/SKILL.md' => "\n",
      '.claude/commands/review.md' => "---\ndescription: Reviews a change before it is sent.\n---\n\nRead the diff.\n",
      '.claude/commands/git/push.md' => "Push the branch and say where it went.\n\nMore.\n",
    ];
  }

  /**
   * Writes the project into a folder, and what a sync leaves beside it.
   *
   * @param string $dir
   *   An empty folder: the project.
   * @param string $outside
   *   Another empty folder, which the project's links lead to.
   */
  public static function make(string $dir, string $outside): void {
    $files = new Filesystem();
    foreach (self::files() as $path => $text) {
      $files->dumpFile($dir . '/' . $path, $text);
    }
    // What is not kept: a person's own settings, and other files.
    $files->dumpFile($dir . '/.claude/settings.local.json', '{"env": {"MINE": "a-persons-own"}}');
    $files->dumpFile($dir . '/.claude/skills/deploy/notes.md', "Beside a skill.\n");
    $files->dumpFile($dir . '/.claude/skills/loose.md', "No skill's folder.\n");
    $files->dumpFile($dir . '/.claude/commands/notes.txt', "Not a command.\n");
    $files->dumpFile($dir . '/.claude/agents/helper.md', "An agent's file.\n");
    // What is reached through a link.
    $files->dumpFile($outside . '/skill/SKILL.md', "---\ndescription: From outside.\n---\n");
    $files->dumpFile($outside . '/commands/far.md', "From outside.\n");
    $files->dumpFile($outside . '/one.md', "From outside.\n");
    $files->symlink($outside . '/skill', $dir . '/.claude/skills/linked');
    $files->symlink($outside . '/commands', $dir . '/.claude/commands/out');
    $files->symlink($outside . '/one.md', $dir . '/.claude/commands/linked.md');
  }

}
