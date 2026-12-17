<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Droost\Cockpit\Cli\Browser;
use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\LoginLinks;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\People;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The `cockpit user:login` command: a link that signs a person in once.
 *
 * As `drush uli` does for Drupal. Whoever can run it can set the person's
 * password already, so it gives the host nothing new: it saves typing a
 * password, and lets an agent that drives a browser for a person open the
 * cockpit as them without holding their password. The link works once,
 * within five minutes, and is the only thing that ever shows its token.
 */
#[AsCommand(name: 'cockpit:user:login', description: 'A link that signs a person in once, within five minutes')]
final class UserLoginCommand extends CockpitCommand {

  public function __construct(
    private readonly LoginLinks $links,
    private readonly People $people,
    private readonly UrlGeneratorInterface $urls,
    private readonly Browser $browser,
  ) {}

  /**
   * Makes the link, and prints it or opens it.
   */
  public function __invoke(
    OutputInterface $output,
    #[Argument('The name they sign in with.')]
    string $username,
    #[Option('The cockpit\'s origin as the browser reaches it; by default, the address it is configured with.')]
    string $url = '',
    #[Option('Open the link in this machine\'s browser, and print no token.')]
    bool $open = FALSE,
  ): int {
    return $this->attempt($output, function (Streams $to) use ($username, $url, $open): int {
      // No link is made for a person the cockpit lacks, nor one that
      // nothing here could open.
      $person = $this->people->entity($username);
      if ($open && $this->browser->program() === NULL) {
        throw CockpitError::invalid('nothing here opens a link in a browser (open, xdg-open, or the program COCKPIT_BROWSER names). Run it without --open and open the link it prints.');
      }
      $token = $this->links->make($person->username, new Operator());
      $link = $url !== ''
        ? rtrim($url, '/') . $this->urls->generate('cockpit_login_once', ['token' => $token])
        : $this->urls->generate('cockpit_login_once', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
      $minutes = intdiv(LoginLinks::SECONDS, 60);
      if (!$open) {
        $to->say($link);
        $to->say(sprintf('It signs %s in once, within %d minutes.', $person->username, $minutes));
        return 0;
      }
      if (!$this->browser->open($link)) {
        $to->complain(sprintf('the browser did not open. The link made for %s was not shown, and runs out in %d minutes.', $person->username, $minutes));
        return 1;
      }
      $to->say(sprintf('Opened a one-time sign-in link for %s in the browser. It works once, within %d minutes.', $person->username, $minutes));
      return 0;
    });
  }

}
