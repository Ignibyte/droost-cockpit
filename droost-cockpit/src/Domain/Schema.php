<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;

/**
 * The database's schema: whether it is this code's, and bringing it there.
 */
final class Schema {

  public function __construct(private readonly DependencyFactory $migrations) {}

  /**
   * The migrations this code has that the database has not run.
   *
   * @return list<string>
   *   Their names.
   */
  public function pending(): array {
    $this->migrations->getMetadataStorage()->ensureInitialized();
    $pending = [];
    foreach ($this->migrations->getMigrationStatusCalculator()->getNewMigrations()->getItems() as $migration) {
      $name = (string) $migration->getVersion();
      $pending[] = substr($name, (int) strrpos($name, '\\') + (str_contains($name, '\\') ? 1 : 0));
    }
    return $pending;
  }

  /**
   * Runs the migrations the database has not run.
   *
   * @return list<string>
   *   The names of the ones it ran.
   */
  public function migrate(): array {
    $pending = $this->pending();
    if ($pending === []) {
      return [];
    }
    $version = $this->migrations->getVersionAliasResolver()->resolveVersionAlias('latest');
    $plan = $this->migrations->getMigrationPlanCalculator()->getPlanUntilVersion($version);
    $this->migrations->getMigrator()->migrate($plan, new MigratorConfiguration()->setAllOrNothing(FALSE));
    return $pending;
  }

}
