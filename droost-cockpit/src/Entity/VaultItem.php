<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * One thing kept in a person's vault: a name, and its value sealed.
 *
 * The name and the dates are not encrypted, so the list is drawn without
 * the vault password: a name is no place for a secret. The value is sealed
 * to the vault's public key, with the name sealed in beside it.
 *
 * Removing one deletes its row. It is the one thing in the cockpit that is
 * not hidden and kept.
 */
#[ORM\Entity]
#[ORM\Table(name: 'vault_items')]
#[ORM\UniqueConstraint(name: 'vault_items_name', columns: ['vault_id', 'name'])]
class VaultItem {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * When it was added.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When it was last changed: when it was added, since none is edited.
   */
  #[ORM\Column]
  public \DateTimeImmutable $updatedAt;

  /**
   * Constructs an item.
   *
   * @param \Droost\Cockpit\Entity\Vault $vault
   *   The vault it is in. Deleting the vault deletes it.
   * @param string $name
   *   What the person calls it, on one line. Not encrypted.
   * @param string $sealed
   *   Its name and value, sealed to the vault's public key, in base64.
   */
  public function __construct(
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Vault $vault,
    #[ORM\Column(length: 120)]
    public string $name,
    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    public string $sealed,
  ) {
    $this->createdAt = Time::now();
    $this->updatedAt = $this->createdAt;
  }

}
