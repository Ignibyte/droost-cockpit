<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * One unit of work: what is kept together, and the events it sends after.
 *
 * The cockpit's services do their writing inside atomic(). Nested calls
 * join the outer one. An event raised inside is sent only once the
 * outermost unit is kept, so a listener never acts on a change that was
 * then undone.
 *
 * A service checks before it changes anything, so that a refusal (a
 * CockpitError) leaves the entities in memory as the database has them.
 */
final class Unit {

  /**
   * How deep the open unit is nested.
   */
  private int $depth = 0;

  /**
   * The events waiting for the unit to be kept.
   *
   * @var list<object>
   */
  private array $waiting = [];

  public function __construct(
    public readonly EntityManagerInterface $em,
    private readonly EventDispatcherInterface $dispatcher,
  ) {}

  /**
   * Runs work inside a transaction, undoing it when it throws.
   *
   * @param callable(): T $work
   *   The work.
   *
   * @return T
   *   What the work answers.
   *
   * @template T
   */
  public function atomic(callable $work): mixed {
    $connection = $this->em->getConnection();
    $connection->beginTransaction();
    $this->depth++;
    try {
      $result = $work();
      $this->em->flush();
      $connection->commit();
    }
    catch (\Throwable $e) {
      $this->depth--;
      if ($this->depth === 0) {
        $this->waiting = [];
      }
      if ($connection->isTransactionActive()) {
        $connection->rollBack();
      }
      throw $e;
    }
    $this->depth--;
    if ($this->depth === 0) {
      $waiting = $this->waiting;
      $this->waiting = [];
      foreach ($waiting as $event) {
        $this->dispatcher->dispatch($event);
      }
    }
    return $result;
  }

  /**
   * Sends an event once the open unit is kept, or now when none is open.
   */
  public function raise(object $event): void {
    if ($this->depth > 0) {
      $this->waiting[] = $event;
      return;
    }
    $this->dispatcher->dispatch($event);
  }

  /**
   * Sends an event now and answers it, for one a listener may answer.
   *
   * @param T $event
   *   The event.
   *
   * @return T
   *   The event, as the listeners left it.
   *
   * @template T of object
   */
  public function ask(object $event): object {
    $this->dispatcher->dispatch($event);
    return $event;
  }

}
