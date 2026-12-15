<?php

declare(strict_types=1);

namespace Droost\Cockpit\Entity;

use Doctrine\ORM\Mapping as ORM;
use Droost\Cockpit\Support\Time;

/**
 * One app a person let in, on one device: its code and its tokens.
 *
 * Made when the person says yes on the page that asks. It belongs to the
 * manager's seat of that person and that app, which the app's access token
 * opens. A code, an access token and a refresh token are each 64 hex digits
 * from random_bytes(), handed out once and kept here only as their sha256.
 */
#[ORM\Entity]
#[ORM\Table(name: 'connections')]
#[ORM\Index(name: 'connections_user', columns: ['user_id', 'ended_at'])]
class Connection {

  /**
   * The row's id.
   */
  #[ORM\Id]
  #[ORM\GeneratedValue]
  #[ORM\Column]
  public int $id;

  /**
   * The sha256 of the code the person's yes gave.
   *
   * Kept after the code is used, so a second use is known as one.
   */
  #[ORM\Column(length: 64, unique: TRUE, nullable: TRUE, options: ['fixed' => TRUE])]
  public ?string $codeHash = NULL;

  /**
   * Until when the code may be used: a minute after the yes.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $codeExpiresAt = NULL;

  /**
   * When the code was used; it is good once.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $codeUsedAt = NULL;

  /**
   * The sha256 of the access token in use.
   */
  #[ORM\Column(length: 64, unique: TRUE, nullable: TRUE, options: ['fixed' => TRUE])]
  public ?string $accessHash = NULL;

  /**
   * Until when the access token opens /mcp: an hour after it was given.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $accessExpiresAt = NULL;

  /**
   * The sha256 of the refresh token in use.
   */
  #[ORM\Column(length: 64, unique: TRUE, nullable: TRUE, options: ['fixed' => TRUE])]
  public ?string $refreshHash = NULL;

  /**
   * The sha256 of the refresh token it replaced, to know a second use.
   */
  #[ORM\Column(length: 64, unique: TRUE, nullable: TRUE, options: ['fixed' => TRUE])]
  public ?string $spentRefreshHash = NULL;

  /**
   * Until when the refresh token may be used: 30 days after its last use.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $refreshExpiresAt = NULL;

  /**
   * When the person said yes.
   */
  #[ORM\Column]
  public \DateTimeImmutable $createdAt;

  /**
   * When the app last opened /mcp with it.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $lastUsedAt = NULL;

  /**
   * When it was ended; none of its tokens works from then.
   */
  #[ORM\Column(nullable: TRUE)]
  public ?\DateTimeImmutable $endedAt = NULL;

  public function __construct(
    /**
     * The person's seat for this app.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public Seat $seat,
    /**
     * The person who let the app in.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: FALSE, onDelete: 'CASCADE')]
    public User $user,
    /**
     * The app's client address: where its client document is.
     */
    #[ORM\Column(length: 255)]
    public string $clientId,
    /**
     * The name the app gives itself in that document: its own word.
     */
    #[ORM\Column(length: 190)]
    public string $clientName,
    /**
     * Where the person's answer was sent back to.
     */
    #[ORM\Column(length: 255)]
    public string $redirectUri,
    /**
     * The PKCE challenge the app sent: the SHA-256 of its verifier.
     */
    #[ORM\Column(length: 128)]
    public string $codeChallenge,
  ) {
    $this->createdAt = Time::now();
  }

  /**
   * The host of the app's client address.
   */
  public function host(): string {
    $host = parse_url($this->clientId, PHP_URL_HOST);
    return is_string($host) ? $host : '';
  }

}
