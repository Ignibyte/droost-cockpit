<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

/**
 * The `cockpit` script's command line, as Symfony's console takes it.
 *
 * A person types `cockpit setup my-site`. The console knows that command as
 * `cockpit:setup`, beside Symfony's own and Doctrine's.
 */
final class CommandLine {

  /**
   * The namespace the cockpit's commands are in.
   */
  private const PREFIX = 'cockpit:';

  /**
   * The console's options that take their value as the next argument.
   */
  private const TAKES_VALUE = ['-e', '--env'];

  /**
   * Turns `cockpit`'s arguments into the console's.
   *
   * The first argument that is not an option is the command, and gets the
   * cockpit's prefix. `help <name>` and `list` are the console's own, and
   * mean the cockpit's commands. With no command at all the cockpit's are
   * listed, unless the console's version is asked for.
   *
   * @param list<string> $arguments
   *   The arguments after the script's name.
   *
   * @return list<string>
   *   The arguments for `bin/console`.
   */
  public static function console(array $arguments): array {
    $at = self::command($arguments);
    $cockpit = rtrim(self::PREFIX, ':');
    if ($at === NULL) {
      if (array_intersect($arguments, ['--version', '-V']) !== []) {
        return $arguments;
      }
      return array_merge(['list', $cockpit], array_values(array_diff($arguments, ['--help', '-h'])));
    }
    $before = array_slice($arguments, 0, $at);
    $after = array_slice($arguments, $at + 1);
    $name = $arguments[$at];
    if ($name === 'list') {
      return array_merge($before, ['list'], self::command($after) === NULL ? [$cockpit] : [], $after);
    }
    if ($name === 'help') {
      $about = self::command($after);
      if ($about === NULL) {
        return array_merge($before, ['list', $cockpit], $after);
      }
      $after[$about] = self::named($after[$about]);
      return array_merge($before, ['help'], $after);
    }
    return array_merge($before, [self::named($name)], $after);
  }

  /**
   * A command's name as the console knows it.
   */
  private static function named(string $name): string {
    return str_starts_with($name, self::PREFIX) ? $name : self::PREFIX . $name;
  }

  /**
   * Where the command is among the arguments, or NULL when there is none.
   *
   * @param list<string> $arguments
   *   The arguments.
   */
  private static function command(array $arguments): ?int {
    $skip = FALSE;
    foreach ($arguments as $at => $argument) {
      if ($skip) {
        $skip = FALSE;
        continue;
      }
      if ($argument === '--') {
        return NULL;
      }
      if (str_starts_with($argument, '-')) {
        $skip = in_array($argument, self::TAKES_VALUE, TRUE);
        continue;
      }
      return $at;
    }
    return NULL;
  }

}
