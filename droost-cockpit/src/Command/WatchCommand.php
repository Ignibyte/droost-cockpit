<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Sessions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit watch` command: looks for a session that went silent.
 *
 * A session whose supervisor stopped cannot say so itself. The cockpit's
 * container runs this every minute; it marks each such session, and tells
 * whoever listens for `SessionStuck`.
 */
#[AsCommand(name: 'cockpit:watch', description: 'Looks over the open sessions for one whose supervisor went silent')]
final class WatchCommand extends CockpitCommand {

  public function __construct(private readonly Sessions $sessions) {}

  /**
   * Says how many sessions were newly found silent.
   */
  public function __invoke(OutputInterface $output): int {
    return $this->attempt($output, function (Streams $to): int {
      $noticed = $this->sessions->lookForSilence();
      $to->say($noticed === 0 ? 'no session went silent.' : sprintf('%d session%s went silent.', $noticed, $noticed === 1 ? '' : 's'));
      return 0;
    });
  }

}
