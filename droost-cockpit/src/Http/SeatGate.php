<?php

declare(strict_types=1);

namespace Droost\Cockpit\Http;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Connectors;
use Droost\Cockpit\Domain\Projects;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Seat;
use Symfony\Component\HttpFoundation\Request;

/**
 * Who a request to the cockpit's APIs is from, by its bearer token.
 *
 * A seat's own token opens every API. An access token an app was given when
 * a person let it in opens /mcp only (mcp()), and the work-items API never
 * asks for one.
 */
final class SeatGate {

  public function __construct(
    private readonly Seats $seats,
    private readonly Projects $projects,
    private readonly Connectors $connectors,
  ) {}

  /**
   * The seat a request's token belongs to, or the cockpit's 401.
   */
  public function seat(Request $request): Seat {
    $seat = $this->seats->authenticate(self::token($request));
    if ($seat === NULL) {
      throw CockpitError::unauthorised();
    }
    return $seat;
  }

  /**
   * The seat a request to /mcp is from: by a seat's token or an app's.
   */
  public function mcp(Request $request): Seat {
    $token = self::token($request);
    $seat = $this->seats->authenticate($token) ?? $this->connectors->seat($token);
    if ($seat === NULL) {
      throw CockpitError::unauthorised();
    }
    return $seat;
  }

  /**
   * The bearer token a request carries, or ''.
   */
  private static function token(Request $request): string {
    $header = $request->headers->get('Authorization') ?? '';
    return preg_match('/^Bearer\s+(\S+)\s*$/i', $header, $m) === 1 ? $m[1] : '';
  }

  /**
   * The project a seat's request is for, or the cockpit's 403.
   *
   * A seat bound to a project means that one. A manager bound to none names
   * one in the X-Cockpit-Project header.
   */
  public function project(Seat $seat, Request $request, string $doing): int {
    if ($seat->project !== NULL) {
      return $seat->project->id;
    }
    $slug = $request->headers->get('X-Cockpit-Project') ?? '';
    if ($slug === '') {
      throw CockpitError::forbidden(sprintf('this seat may not %s: it is bound to no project (name one in X-Cockpit-Project)', $doing));
    }
    $id = $this->projects->id($slug);
    if (!$seat->mayUse($id)) {
      throw CockpitError::forbidden(sprintf('this seat may not %s', $doing));
    }
    return $id;
  }

}
