<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\Entity\Document;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * A project's Claude hooks, skills and commands, read from what it sent.
 *
 * The cockpit has a project's `.claude/settings.json`, each skill's
 * `SKILL.md` and each command under `.claude/commands/` as documents, as
 * `cockpit project:sync` sent them. This reads them for the Skills page and
 * changes nothing: a hook, a skill and a command are the project's files.
 */
final class ClaudeFiles {

  /**
   * The project's settings, where its hooks are.
   */
  public const SETTINGS = '.claude/settings.json';

  /**
   * The hooks in a project's settings, in the file's order.
   *
   * @param string $json
   *   The text of `.claude/settings.json`.
   *
   * @return array{readable: bool, hooks: list<array{event: string, matcher: string, kind: string, runs: string}>}
   *   Whether the file could be read, and each hook: the event it fires on,
   *   what it matches ('' for everything), its kind, and its command, its
   *   prompt or its address. A file that is not JSON, or whose hooks are not
   *   laid out as hooks are, is not readable and lists none.
   */
  public static function hooks(string $json): array {
    $unreadable = ['readable' => FALSE, 'hooks' => []];
    try {
      $settings = json_decode($json, TRUE, 64, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      return $unreadable;
    }
    if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) {
      return $unreadable;
    }
    $events = $settings['hooks'] ?? [];
    if (!is_array($events) || ($events !== [] && array_is_list($events))) {
      return $unreadable;
    }
    $hooks = [];
    foreach ($events as $event => $groups) {
      if (!is_array($groups) || !array_is_list($groups)) {
        return $unreadable;
      }
      foreach ($groups as $group) {
        if (!is_array($group) || !is_array($group['hooks'] ?? NULL) || !array_is_list($group['hooks'])) {
          return $unreadable;
        }
        $matcher = $group['matcher'] ?? '';
        if (!is_string($matcher)) {
          return $unreadable;
        }
        foreach ($group['hooks'] as $hook) {
          if (!is_array($hook) || !is_string($hook['type'] ?? NULL) || $hook['type'] === '') {
            return $unreadable;
          }
          $runs = '';
          foreach (['command', 'prompt', 'url'] as $key) {
            if (is_string($hook[$key] ?? NULL)) {
              $runs = $hook[$key];
              break;
            }
          }
          $hooks[] = [
            'event' => (string) $event,
            'matcher' => in_array($matcher, ['', '*'], TRUE) ? '' : $matcher,
            'kind' => $hook['type'],
            'runs' => $runs,
          ];
        }
      }
    }
    return ['readable' => TRUE, 'hooks' => $hooks];
  }

  /**
   * The project's skills among its documents, by name.
   *
   * @param list<\Droost\Cockpit\Entity\Document> $documents
   *   The documents the project sent.
   *
   * @return list<array{name: string, description: string, path: string}>
   *   Each `.claude/skills/<name>/SKILL.md`: the name it gives itself, or
   *   its folder's; its description, or its first line of text, or ''.
   */
  public static function skills(array $documents): array {
    $skills = [];
    foreach ($documents as $document) {
      if (preg_match('#^\.claude/skills/([^/]+)/SKILL\.md$#', $document->path, $m) !== 1) {
        continue;
      }
      $said = self::said($document);
      $skills[] = [
        'name' => $said['name'] !== '' ? $said['name'] : $m[1],
        'description' => $said['description'],
        'path' => $document->path,
      ];
    }
    usort($skills, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
    return $skills;
  }

  /**
   * The project's commands among its documents, by name.
   *
   * @param list<\Droost\Cockpit\Entity\Document> $documents
   *   The documents the project sent.
   *
   * @return list<array{name: string, description: string, path: string}>
   *   Each `.md` file under `.claude/commands/`: `/<name>`, or
   *   `/<folder>:<name>` for one in a subfolder; its description, or its
   *   first line of text, or ''.
   */
  public static function commands(array $documents): array {
    $commands = [];
    foreach ($documents as $document) {
      if (preg_match('#^\.claude/commands/(.+)\.md$#', $document->path, $m) !== 1) {
        continue;
      }
      $commands[] = [
        'name' => '/' . str_replace('/', ':', $m[1]),
        'description' => self::said($document)['description'],
        'path' => $document->path,
      ];
    }
    usort($commands, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
    return $commands;
  }

  /**
   * What a skill or a command says of itself in its first lines.
   *
   * @return array{name: string, description: string}
   *   The name and the description between its first two lines of three
   *   dashes; with no description there, its first line of text, without a
   *   heading's marks; '' for what it does not say.
   */
  private static function said(Document $document): array {
    $text = $document->body;
    $front = [];
    if (preg_match('/\A---[ \t]*\r?\n(.*?)\r?\n---[ \t]*(?:\r?\n|\z)(.*)\z/s', $text, $m) === 1) {
      $text = $m[2];
      try {
        $read = Yaml::parse($m[1]);
      }
      catch (ParseException) {
        $read = NULL;
      }
      $front = is_array($read) ? $read : [];
    }
    $word = static fn (mixed $value): string => is_scalar($value) ? trim((string) preg_replace('/\s+/', ' ', (string) $value)) : '';
    $description = $word($front['description'] ?? NULL);
    if ($description === '') {
      foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
        $line = trim(ltrim(trim($line), '#'));
        if ($line !== '') {
          $description = $line;
          break;
        }
      }
    }
    return ['name' => $word($front['name'] ?? NULL), 'description' => mb_substr($description, 0, 400)];
  }

}
