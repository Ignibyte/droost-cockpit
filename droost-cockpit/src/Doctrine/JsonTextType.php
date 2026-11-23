<?php

declare(strict_types=1);

namespace Droost\Cockpit\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;

/**
 * JSON kept as text.
 *
 * MySQL's own JSON type reorders an object's keys and MariaDB has none, so
 * the cockpit keeps JSON in a long text column on both: what a project sent
 * comes back as it was sent.
 */
final class JsonTextType extends JsonType {

  public const NAME = 'json_text';

  /**
   * {@inheritdoc}
   */
  // phpcs:ignore Drupal.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- The name is Doctrine's: this overrides Type::getSQLDeclaration().
  public function getSQLDeclaration(array $column, AbstractPlatform $platform): string {
    return $platform->getClobTypeDeclarationSQL(['length' => 4294967295] + $column);
  }

  /**
   * {@inheritdoc}
   */
  public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string {
    if ($value === NULL) {
      return NULL;
    }
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
  }

}
