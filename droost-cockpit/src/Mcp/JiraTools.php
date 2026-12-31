<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Jira;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Extension\ToolProviderInterface;

/**
 * The one tool of Jira: read a project's tickets from it, now.
 *
 * A manager's. It is there when the cockpit's environment names a Jira
 * account, and not otherwise: a cockpit no project of which can read Jira
 * has no tool of it. No tool says which account a project uses, and none
 * takes a site, a user or a token: an admin sets the account on the
 * project's Settings page or with `cockpit project:jira`.
 */
final class JiraTools implements ToolProviderInterface {

  public function __construct(private readonly Cockpit $cockpit) {}

  /**
   * Where these stand among the providers: with the cockpit's own.
   */
  public static function priority(): int {
    return 90;
  }

  /**
   * {@inheritdoc}
   */
  public function tools(): iterable {
    $c = $this->cockpit;
    if (!$c->jira->available()) {
      return;
    }
    yield new Tool(
      'jira_read',
      'Read tickets from Jira',
      'For a project whose tickets are read from Jira (project_get says so under `jira`): reads them now. With no `tickets` it asks Jira for the tickets updated since the last read, or for every ticket the first time and with `all`; with `tickets` it reads the ones named. Each is in the cockpit under its own key with its title, type, text and state as Jira has them, and the answer says how many were new, changed and unchanged. It only reads Jira: nothing is ever written there, and a ticket read from Jira is not edited here. When Jira cannot be read nothing is changed and the answer says why. Use it when the person asks for a ticket that is in Jira and not here yet, or says Jira changed.',
      [
        'project' => [
          'type' => 'string',
          'description' => 'The project\'s slug. Leave it out when your seat is bound to one project, or the cockpit has only one.',
        ],
        'tickets' => [
          'type' => 'array',
          'items' => ['type' => 'string'],
          'description' => sprintf('The tickets to read, by key, at most %d. Leave it out for the tickets updated since the last read.', Jira::MOST_KEYS),
        ],
        'all' => [
          'type' => 'boolean',
          'description' => 'Ask for every ticket of the Jira project, and not only those updated since the last read.',
        ],
      ],
      [],
      FALSE,
      TRUE,
      static fn (Args $a, Seat $s): array => $c->jira->read(
        $c->projects->entity($c->projectFor($s, $a->optionalString('project'))),
        $a->strings('tickets'),
        $a->bool('all'),
        $s,
      ),
      'jira_read is a manager\'s tool, and yours is an agent\'s seat: reading Jira is the person\'s to ask for. Read the ticket you were given (ticket_get), and say what you need in a comment on it.',
    );
  }

}
