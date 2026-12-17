<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\DBAL\Types\Types;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\LoginLink;
use Droost\Cockpit\Entity\PersonLog;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Support\Time;

/**
 * One-time sign-in links: a link that signs one person in once.
 *
 * The operator makes one at the command line on the cockpit's host
 * (`cockpit user:login`), and nothing else does: this is not on Cockpit, so
 * no seat, tool, API route or extension holds it. Whoever can run a command
 * there can set anyone's password already, so a link gives the host nothing
 * new.
 *
 * A link's token is 32 random bytes. It is answered once, to be printed or
 * opened, and kept only as its SHA-256. It works once, within five minutes,
 * and making a new one for a person ends their earlier ones. Making and
 * using one are entries in the people's log, which never hold the token.
 */
final class LoginLinks {

  /**
   * How long a link works, in seconds.
   */
  public const SECONDS = 300;

  public function __construct(
    private readonly Unit $unit,
    private readonly People $people,
  ) {}

  /**
   * Makes a link for a person, and ends the ones they had.
   *
   * @param string $username
   *   The name the person signs in with.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who makes it: the operator at the command line, and no one else.
   * @param \DateTimeImmutable|null $now
   *   The moment; now when left out.
   *
   * @return string
   *   The link's token. It is answered this once and kept only as its hash.
   */
  public function make(string $username, ActorInterface $by, ?\DateTimeImmutable $now = NULL): string {
    if (!$by instanceof Operator) {
      throw CockpitError::forbidden('a one-time sign-in link is made at the command line on the cockpit\'s host, and nowhere else.');
    }
    $person = $this->people->entity($username);
    $now ??= Time::now();
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $hash = self::hash($token);
    $this->unit->atomic(function () use ($person, $hash, $by, $now): void {
      // Their earlier ones end here, and so does every one that ran out.
      $this->unit->em->getConnection()->executeStatement(
        'DELETE FROM login_links WHERE user_id = :person OR expires_at <= :now',
        ['person' => $person->id, 'now' => $now],
        ['now' => Types::DATETIME_IMMUTABLE],
      );
      $this->unit->em->persist(new LoginLink($person, $hash, $now, $now->modify(sprintf('+%d seconds', self::SECONDS))));
      $entry = new PersonLog(mb_substr($by->actorName(), 0, 190), PersonLog::LINK_MADE, $person->username);
      $entry->about = $person;
      $this->unit->em->persist($entry);
    });
    return $token;
  }

  /**
   * Uses a link up, and answers the person it signs in.
   *
   * The link is taken by one UPDATE that sets when it was used, only where
   * it was not used and has not run out. Of two requests at once the
   * database gives the row to one, and the other is answered nobody.
   *
   * @param string $token
   *   The token as the link carried it.
   * @param \DateTimeImmutable|null $now
   *   The moment; now when left out.
   *
   * @return \Droost\Cockpit\Entity\User|null
   *   The person, or NULL for a link that was used, has run out or was
   *   never made: the three are not told apart.
   */
  public function take(#[\SensitiveParameter] string $token, ?\DateTimeImmutable $now = NULL): ?User {
    $now ??= Time::now();
    $hash = self::hash($token);
    return $this->unit->atomic(function () use ($hash, $now): ?User {
      $won = $this->unit->em->getConnection()->executeStatement(
        'UPDATE login_links SET used_at = :now WHERE token_hash = :hash AND used_at IS NULL AND expires_at > :now',
        ['now' => $now, 'hash' => $hash],
        ['now' => Types::DATETIME_IMMUTABLE],
      );
      if ($won !== 1) {
        return NULL;
      }
      $link = $this->unit->em->getRepository(LoginLink::class)->findOneBy(['tokenHash' => $hash]);
      // The row was found by the database's own comparison, which may pass
      // over case or trailing spaces. This one is exact, and takes the same
      // time whatever differs.
      if ($link === NULL || !hash_equals($link->tokenHash, $hash)) {
        return NULL;
      }
      $this->unit->em->refresh($link);
      $person = $link->user;
      $entry = new PersonLog(mb_substr($person->actorName(), 0, 190), PersonLog::LINK_USED, $person->username);
      $entry->user = $person;
      $entry->about = $person;
      $this->unit->em->persist($entry);
      return $person;
    });
  }

  /**
   * A token as the cockpit keeps it: its SHA-256, in hexadecimal.
   */
  private static function hash(#[\SensitiveParameter] string $token): string {
    return hash('sha256', $token);
  }

}
