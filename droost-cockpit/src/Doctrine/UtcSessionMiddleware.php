<?php

declare(strict_types=1);

namespace Droost\Cockpit\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Puts every database session in UTC, whatever the server's zone is.
 */
final class UtcSessionMiddleware implements Middleware {

  /**
   * {@inheritdoc}
   */
  public function wrap(Driver $driver): Driver {
    return new class($driver) extends AbstractDriverMiddleware {

      /**
       * {@inheritdoc}
       */
      public function connect(
        #[\SensitiveParameter]
        array $params,
      ): Connection {
        $connection = parent::connect($params);
        $connection->exec("SET time_zone = '+00:00'");
        return $connection;
      }

    };
  }

}
