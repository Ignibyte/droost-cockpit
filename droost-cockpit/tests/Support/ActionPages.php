<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests\Support;

use Droost\Cockpit\Extension\Does;

/**
 * Stand-ins for a page's actions, each declaring something else.
 *
 * None has a route: ActionsTest gives each one, and reads what the check
 * says of it.
 */
final class ActionPages {

  /**
   * Says nothing of what else does the same.
   */
  public function silent(): void {}

  /**
   * Declares, and names nothing.
   */
  #[Does]
  public function hollow(): void {}

  /**
   * Names a tool the cockpit does not have.
   */
  #[Does(tool: ['ticket_move', 'ticket_teleport'])]
  public function noSuchTool(): void {}

  /**
   * Names a command the cockpit does not have.
   */
  #[Does(command: 'ticket:teleport')]
  public function noSuchCommand(): void {}

  /**
   * Names an exception that is not in the list.
   */
  #[Does(except: 'whim')]
  public function noSuchException(): void {}

  /**
   * Names a ticket by words that are no ticket's id.
   */
  #[Does(ticket: 'later')]
  public function noSuchTicket(): void {}

  /**
   * Waits on a ticket nobody filed.
   */
  #[Does(ticket: 'TICKET-999999')]
  public function unfiled(): void {}

  /**
   * A GET that acts, and says so.
   */
  #[Does(except: 'browser')]
  public function acts(): void {}

  /**
   * Names a tool and a command the cockpit has.
   */
  #[Does(tool: 'ticket_move', command: 'seat:add')]
  public function covered(): void {}

}
