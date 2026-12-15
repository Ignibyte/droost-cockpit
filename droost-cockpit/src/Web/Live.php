<?php

declare(strict_types=1);

namespace Droost\Cockpit\Web;

use Doctrine\DBAL\Connection;
use Droost\Cockpit\Domain\Changes;
use Droost\Cockpit\Domain\Members;
use Droost\Cockpit\Domain\Unit;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Support\Json;
use Symfony\Component\HttpFoundation\ServerEvent;

/**
 * The pages' stream: it tells an open page that something it shows changed.
 *
 * A stream says `hello` first, so a page can tell a stream that reaches it
 * from one a proxy holds back. Then it looks at the changes once a second
 * and sends `changed`, with the topics and a cursor, whenever it finds
 * any; after its hold (twenty seconds) it ends, and the browser opens it
 * again from the last cursor. It never says what changed: the page fetches
 * its parts as it always has, where the permissions are.
 *
 * Who hears what is asked again before each `changed` event: a person
 * taken out of a project hears nothing more of it, even from a stream that
 * is already held. A held stream takes a PHP worker and a database
 * connection, so the cockpit holds at most so many at once
 * (COCKPIT_LIVE_STREAMS). A place is a named lock in the database, which
 * the server frees if the worker dies.
 */
final class Live {

  /**
   * Constructs the stream.
   *
   * @param \Droost\Cockpit\Domain\Unit $unit
   *   The unit of work.
   * @param \Droost\Cockpit\Domain\Changes $changes
   *   The changes.
   * @param \Droost\Cockpit\Domain\Members $members
   *   Who is in which project.
   * @param int $liveHold
   *   How long a stream is held, in seconds; 0 looks once.
   * @param float $liveWait
   *   How long it waits between two looks, in seconds.
   * @param int $liveStreams
   *   How many streams are held at once; 0 holds none.
   */
  public function __construct(
    private readonly Unit $unit,
    private readonly Changes $changes,
    private readonly Members $members,
    private readonly int $liveHold,
    private readonly float $liveWait,
    private readonly int $liveStreams,
  ) {}

  /**
   * How many streams are held at once.
   */
  public function limit(): int {
    return max(0, $this->liveStreams);
  }

  /**
   * The topics a page asked for that are topics, each once.
   *
   * @return list<string>
   *   The topics.
   */
  public static function topics(string $asked): array {
    $topics = [];
    foreach (explode(',', $asked) as $one) {
      $one = trim($one);
      if (Changes::isTopic($one) && !in_array($one, $topics, TRUE)) {
        $topics[] = $one;
      }
    }
    return array_slice($topics, 0, 20);
  }

  /**
   * The name of one place's lock.
   *
   * Named locks are the server's, so the database's name is in it: a test
   * database and the site's on one server do not share places.
   */
  public function place(int $number): string {
    return sprintf('cockpit.live.%s.%d', substr(hash('sha256', (string) $this->connection()->getDatabase()), 0, 16), $number);
  }

  /**
   * Takes a free place, or answers NULL when every place is held.
   *
   * @return int|null
   *   The place, to be freed with free().
   */
  public function take(): ?int {
    for ($number = 1; $number <= $this->limit(); $number++) {
      $taken = $this->connection()->fetchOne('SELECT GET_LOCK(?, 0)', [$this->place($number)]);
      if (is_numeric($taken) && (int) $taken === 1) {
        return $number;
      }
    }
    return NULL;
  }

  /**
   * Frees a place.
   */
  public function free(int $number): void {
    $this->connection()->fetchOne('SELECT RELEASE_LOCK(?)', [$this->place($number)]);
  }

  /**
   * A stream's events, from `hello` to the end of its hold.
   *
   * @param \Droost\Cockpit\Entity\User $person
   *   Who listens.
   * @param int|null $projectId
   *   The one project to tell of, or NULL for all of theirs.
   * @param list<string> $topics
   *   The topics to tell of.
   * @param int $cursor
   *   What the page has seen up to.
   * @param int|null $place
   *   The place the stream holds, freed when it ends.
   * @param callable|null $wait
   *   What it does between two looks; it sleeps unless told otherwise.
   *
   * @return \Generator<int, \Symfony\Component\HttpFoundation\ServerEvent>
   *   The events.
   */
  public function events(User $person, ?int $projectId, array $topics, int $cursor, ?int $place = NULL, ?callable $wait = NULL): \Generator {
    $wait ??= function (): void {
      usleep((int) round(max(0.0, $this->liveWait) * 1000000));
    };
    try {
      $cursor = min(max(0, $cursor), $this->changes->cursor());
      yield new ServerEvent('{}', 'hello', NULL, (string) $cursor);
      $until = microtime(TRUE) + max(0, $this->liveHold);
      while (TRUE) {
        if ($this->changes->cursor() !== $cursor) {
          [$projects, $unbound] = $this->hears($person, $projectId);
          $found = $this->changes->since($cursor, $projects, $unbound, $topics);
          $cursor = $found['cursor'];
          if ($found['topics'] !== []) {
            yield new ServerEvent(Json::encode(['topics' => $found['topics']]), 'changed', NULL, (string) $cursor);
          }
        }
        if (microtime(TRUE) >= $until) {
          break;
        }
        $wait();
      }
    }
    finally {
      if ($place !== NULL) {
        $this->free($place);
      }
    }
  }

  /**
   * Which projects a person hears of now, and whether seats of none too.
   *
   * The person is read again first, with the projects they are in: the
   * rule is theirs (mayUse), as on every page, and it holds from now.
   *
   * @return array{0: list<int>, 1: bool}
   *   The projects, and whether rows of no project are told.
   */
  private function hears(User $person, ?int $projectId): array {
    $this->unit->em->refresh($person);
    $mine = $this->members->ids($person);
    if ($projectId !== NULL) {
      return [in_array($projectId, $mine, TRUE) ? [$projectId] : [], FALSE];
    }
    return [$mine, $person->isAdmin()];
  }

  /**
   * The database connection.
   */
  private function connection(): Connection {
    return $this->unit->em->getConnection();
  }

}
