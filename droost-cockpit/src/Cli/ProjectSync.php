<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Knowledge;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Support\Json;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessError;
use Symfony\Component\Process\Process;

/**
 * Keeps a project's own account of itself: its documents and its facts.
 *
 * The documents are the files an agent reads in the project (AGENTS.md,
 * droost's wiki, its lever file) and its Claude hooks, skills and commands.
 * The facts are what `droost brief` says of
 * it: its Drupal and PHP versions, its custom code, its house rules.
 */
final class ProjectSync {

  /**
   * The files at a project's root that are kept.
   */
  private const FILES = ['AGENTS.md', 'CLAUDE.md', 'README.md', 'droost/droost.yml', 'droost.yml'];

  /**
   * The project's Claude settings, where its hooks are.
   */
  private const SETTINGS = '.claude/settings.json';

  /**
   * The folders whose text files are kept, however deep.
   */
  private const FOLDERS = ['droost/wiki', 'droost/intake', 'docs'];

  /**
   * The extensions of a text file.
   */
  private const EXTENSIONS = ['md', 'yml', 'yaml', 'txt'];

  /**
   * The most bytes of one document: 1 MiB.
   */
  private const MAX_BYTES = 1048576;

  /**
   * The facts of a brief the cockpit keeps.
   */
  private const FACTS = [
    'drupal',
    'php',
    'docroot',
    'custom',
    'contrib_count',
    'enabled_count',
    'house_rules',
    'code_index',
    'wiki_pages',
  ];

  /**
   * How long `droost brief` may take, in seconds.
   */
  private const BRIEF_SECONDS = 120;

  public function __construct(
    private readonly Projects $projects,
    private readonly Knowledge $knowledge,
  ) {}

  /**
   * Keeps the documents in a project's directory, and drops the ones gone.
   *
   * @param string $slug
   *   The project.
   * @param string $dir
   *   Its directory.
   * @param \Droost\Cockpit\Cli\Streams $to
   *   Where to say what was kept.
   */
  public function documents(string $slug, string $dir, Streams $to): void {
    $project = $this->projects->id($slug);
    $dir = rtrim($dir, '/');
    if ($dir === '' || !is_dir($dir)) {
      throw CockpitError::invalid('project:sync needs the project\'s directory.');
    }
    $paths = [];
    foreach (self::FILES as $file) {
      if (is_file($dir . '/' . $file)) {
        $paths[] = $file;
      }
    }
    foreach ($this->claude($dir) as $file) {
      $paths[] = $file;
    }
    foreach (self::FOLDERS as $folder) {
      if (!is_dir($dir . '/' . $folder)) {
        continue;
      }
      $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
      foreach ($files as $file) {
        if ($file instanceof \SplFileInfo && $file->isFile() && !$file->isLink() && in_array($file->getExtension(), self::EXTENSIONS, TRUE)) {
          $paths[] = substr($file->getPathname(), strlen($dir) + 1);
        }
      }
    }
    sort($paths);
    $changed = 0;
    $kept = [];
    foreach ($paths as $path) {
      $body = (string) file_get_contents($dir . '/' . $path);
      if (strlen($body) > self::MAX_BYTES || !mb_check_encoding($body, 'UTF-8')) {
        $to->complain(sprintf('skipped %s: over 1 MiB, or not UTF-8 text.', $path));
        continue;
      }
      $changed += $this->knowledge->putDocument($project, $path, $body) ? 1 : 0;
      $kept[] = $path;
    }
    $removed = $this->knowledge->pruneDocuments($project, $kept);
    $to->say(sprintf('%s: %d document(s), %d changed, %d removed.', $slug, count($kept), $changed, $removed));
  }

  /**
   * The project's Claude files that are kept: its hooks, skills and commands.
   *
   * `.claude/settings.json`, each `.claude/skills/<name>/SKILL.md` and each
   * `.md` file under `.claude/commands/`, however deep. Nothing else under
   * `.claude` is kept (`settings.local.json` is a person's own), and nothing
   * reached through a symlink: a link may lead out of the project.
   *
   * @param string $dir
   *   The project's directory.
   *
   * @return list<string>
   *   Their paths inside the project.
   */
  private function claude(string $dir): array {
    $real = static fn (string $path): bool => !is_link($dir . '/' . $path);
    if (!$real('.claude') || !is_dir($dir . '/.claude')) {
      return [];
    }
    $paths = [];
    if ($real(self::SETTINGS) && is_file($dir . '/' . self::SETTINGS)) {
      $paths[] = self::SETTINGS;
    }
    if ($real('.claude/skills') && is_dir($dir . '/.claude/skills')) {
      foreach (scandir($dir . '/.claude/skills') ?: [] as $name) {
        $skill = '.claude/skills/' . $name;
        if ($name !== '.' && $name !== '..' && $real($skill) && $real($skill . '/SKILL.md') && is_file($dir . '/' . $skill . '/SKILL.md')) {
          $paths[] = $skill . '/SKILL.md';
        }
      }
    }
    if ($real('.claude/commands') && is_dir($dir . '/.claude/commands')) {
      // The iterator does not go into a folder that is a link.
      $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir . '/.claude/commands', \FilesystemIterator::SKIP_DOTS));
      foreach ($files as $file) {
        if ($file instanceof \SplFileInfo && !$file->isLink() && $file->isFile() && $file->getExtension() === 'md') {
          $paths[] = substr($file->getPathname(), strlen($dir) + 1);
        }
      }
    }
    return $paths;
  }

  /**
   * Runs `droost brief` in a project and keeps what it says as facts.
   *
   * A brief that cannot be read is said on stderr and changes nothing.
   *
   * @param string $slug
   *   The project.
   * @param string $dir
   *   Its directory, where droost runs.
   * @param string $droost
   *   Its droost command.
   * @param \Droost\Cockpit\Cli\Streams $to
   *   Where to say what was kept.
   */
  public function brief(string $slug, string $dir, string $droost, Streams $to): void {
    try {
      $process = new Process([$droost, 'brief'], rtrim($dir, '/'), NULL, NULL, self::BRIEF_SECONDS);
      $process->run();
    }
    catch (ProcessError) {
      $to->complain(sprintf('could not run %s brief.', $droost));
      return;
    }
    // What a shell answers for a command it cannot find or may not run.
    if (in_array($process->getExitCode(), [126, 127], TRUE)) {
      $to->complain(sprintf('could not run %s brief.', $droost));
      return;
    }
    if (!$this->facts($slug, $process->getOutput(), $to)) {
      $to->complain(sprintf('%s brief answered no facts.', $droost));
    }
  }

  /**
   * Keeps the facts in what `droost brief` printed.
   *
   * @param string $slug
   *   The project.
   * @param string $printed
   *   What droost printed: JSON with a `data` object.
   * @param \Droost\Cockpit\Cli\Streams $to
   *   Where to say what was kept.
   *
   * @return bool
   *   Whether there were facts to keep; FALSE changes nothing.
   */
  public function facts(string $slug, string $printed, Streams $to): bool {
    $data = Json::record(Json::object($printed)['data'] ?? NULL);
    if ($data === []) {
      return FALSE;
    }
    $facts = [];
    foreach (self::FACTS as $key) {
      if (array_key_exists($key, $data)) {
        $facts[$key] = $data[$key];
      }
    }
    $facts['facts_as_of'] = gmdate('Y-m-d\TH:i:s\Z');
    $this->projects->update($slug, ['facts' => $facts]);
    $to->say(sprintf('%s: facts from droost brief (Drupal %s, PHP %s).', $slug, Json::string($data, 'drupal', '?'), Json::string($data, 'php', '?')));
    return TRUE;
  }

}
