<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\PersonLog;
use Droost\Cockpit\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * The people who sign in, and their passwords.
 *
 * A password is kept only as its hash. Each one that is changed, reset or
 * set is an entry in the people's log, which says who did it and to whom
 * and never holds the password. The same log holds who was let into a
 * project and taken out of one (Members).
 */
final class People {

  /**
   * The fewest characters a password has.
   */
  public const MIN_PASSWORD = 8;

  /**
   * The most bytes of a password Symfony's hashers take.
   */
  private const MAX_PASSWORD = 4096;

  public function __construct(
    private readonly Unit $unit,
    private readonly UserPasswordHasherInterface $hasher,
  ) {}

  /**
   * A person changes their own password, having given the one they have.
   *
   * @param \Droost\Cockpit\Entity\User $person
   *   The person signed in.
   * @param string $current
   *   The password they have.
   * @param string $new
   *   The one they want.
   * @param string $again
   *   The one they want, typed a second time.
   */
  public function change(User $person, string $current, string $new, string $again): void {
    if (!$this->hasher->isPasswordValid($person, $current)) {
      throw CockpitError::forbidden('that is not the password you have.');
    }
    if ($new !== $again) {
      throw CockpitError::invalid('the two new passwords are not the same.');
    }
    self::check($new);
    $this->keep($person, $new, PersonLog::CHANGED, $person);
  }

  /**
   * An admin gives someone else a new password, which the cockpit makes.
   *
   * @param string $username
   *   The name the person signs in with.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   The admin.
   *
   * @return string
   *   The new password. It is answered this once and kept only as its hash.
   */
  public function reset(string $username, ActorInterface $by): string {
    if ($by instanceof User && !$by->isAdmin()) {
      throw CockpitError::forbidden('only an admin resets a password.');
    }
    $person = $this->entity($username);
    if ($by instanceof User && $by->id === $person->id) {
      throw CockpitError::conflict('your own password is changed on your account page, which asks for the one you have.');
    }
    $password = bin2hex(random_bytes(12));
    $this->keep($person, $password, PersonLog::RESET, $by);
    return $password;
  }

  /**
   * Sets a person's password to one that was given, as the command does.
   *
   * @param string $username
   *   The name the person signs in with.
   * @param string $password
   *   Their new password.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who sets it.
   */
  public function set(string $username, string $password, ActorInterface $by): void {
    $person = $this->entity($username);
    self::check($password);
    $this->keep($person, $password, PersonLog::SET, $by);
  }

  /**
   * Refuses a password that is too short or too long to keep.
   */
  public static function check(string $password): void {
    if (mb_strlen($password) < self::MIN_PASSWORD || strlen($password) > self::MAX_PASSWORD) {
      throw CockpitError::invalid(sprintf('a password is at least %d characters.', self::MIN_PASSWORD));
    }
  }

  /**
   * A person by the name they sign in with, or NULL.
   */
  public function find(string $username): ?User {
    return $this->unit->em->getRepository(User::class)->findOneBy(['username' => trim($username)]);
  }

  /**
   * A person by the name they sign in with, or the cockpit's "no user".
   */
  public function entity(string $username): User {
    $person = $this->find($username);
    if ($person === NULL) {
      throw CockpitError::notFound(sprintf('no user named %s.', trim($username)));
    }
    return $person;
  }

  /**
   * Everyone, by the name they sign in with.
   *
   * @return list<\Droost\Cockpit\Entity\User>
   *   The people.
   */
  public function all(): array {
    return $this->unit->em->getRepository(User::class)->findBy([], ['username' => 'ASC']);
  }

  /**
   * The latest things that happened to people, newest first.
   *
   * @param int $limit
   *   At most this many.
   * @param list<int>|null $projects
   *   The projects of whoever reads: the entries of no project and of these
   *   are given, since an entry of a project names it. NULL for every entry.
   *
   * @return list<\Droost\Cockpit\Entity\PersonLog>
   *   The entries.
   */
  public function activity(int $limit = 50, ?array $projects = NULL): array {
    // An entry about a removed project is kept and given to no one.
    $query = $this->unit->em->createQueryBuilder()
      ->select('l')
      ->from(PersonLog::class, 'l')
      ->leftJoin('l.project', 'p')
      ->where('p.removedAt IS NULL')
      ->orderBy('l.id', 'DESC')
      ->setMaxResults(max(1, min(500, $limit)));
    if ($projects === []) {
      $query->andWhere('l.project IS NULL');
    }
    elseif ($projects !== NULL) {
      $query->andWhere('l.project IS NULL OR l.project IN (:projects)')->setParameter('projects', $projects);
    }
    return $query->getQuery()->getResult();
  }

  /**
   * Keeps a new password as its hash, and writes the log's entry with it.
   *
   * The person's other sign-ins end by themselves: each was opened with the
   * hash they had, and Symfony signs a session out once that differs.
   */
  private function keep(User $person, string $password, string $kind, ActorInterface $by): void {
    $hash = $this->hasher->hashPassword($person, $password);
    $this->unit->atomic(function () use ($person, $hash, $kind, $by): void {
      $person->password = $hash;
      $entry = new PersonLog(mb_substr($by->actorName(), 0, 190), $kind, $person->username);
      $entry->user = $by instanceof User ? $by : NULL;
      $entry->about = $person;
      $this->unit->em->persist($entry);
    });
  }

}
