<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Connection;
use Droost\Cockpit\Entity\PersonLog;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Support\Time;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The apps a person lets in: the cockpit as its own authorization server.
 *
 * An app is known by its client document, read from its client address when
 * a person signs in, and only from a host COCKPIT_CONNECTOR_HOSTS names. A
 * person's yes makes a connection under a manager's seat of theirs for that
 * app, and a code. The code is good once and for a minute; it is traded for
 * an access token, good for an hour, and a refresh token, replaced each
 * time it is used and good for 30 days after. Each is 64 hex digits from
 * random_bytes(), handed out once and kept only as its sha256. A code or a
 * refresh token that comes back a second time ends its connection.
 */
final class Connectors {

  /**
   * How long a code may be used for, in seconds.
   */
  public const CODE_SECONDS = 60;

  /**
   * How long an access token opens /mcp, in seconds.
   */
  public const ACCESS_SECONDS = 3600;

  /**
   * How long a refresh token is good after its last use, in seconds.
   */
  public const REFRESH_SECONDS = 30 * 86400;

  /**
   * The most bytes of a client document the cockpit reads.
   */
  public const MAX_DOCUMENT = 65536;

  /**
   * The setting that names the hosts whose apps are let in.
   */
  public const SETTING = 'COCKPIT_CONNECTOR_HOSTS';

  /**
   * A loopback address's scheme, host and port, whose port may change.
   */
  private const LOOPBACK = '#^(http://(?:localhost|127\.0\.0\.1|\[::1\]))(?::\d+)?(?=[/?\#]|$)#i';

  /**
   * Constructs the service.
   *
   * @param \Droost\Cockpit\Domain\Unit $unit
   *   The unit of work.
   * @param \Symfony\Contracts\HttpClient\HttpClientInterface $http
   *   What reads a client document; it refuses a private address.
   * @param string $connectorHosts
   *   COCKPIT_CONNECTOR_HOSTS: the hosts an app's client address may name,
   *   separated by spaces or commas. Empty lets no app in.
   */
  public function __construct(
    private readonly Unit $unit,
    #[Autowire(service: 'cockpit.connector_http')]
    private readonly HttpClientInterface $http,
    private readonly string $connectorHosts,
  ) {}

  /**
   * The hosts whose apps are let in, in lower case.
   *
   * @return list<string>
   *   The hosts.
   */
  public function hosts(): array {
    $hosts = preg_split('/[\s,]+/', strtolower(trim($this->connectorHosts)), -1, PREG_SPLIT_NO_EMPTY);
    return array_values(array_unique($hosts === FALSE ? [] : $hosts));
  }

  /**
   * Whether an app from a host is let in.
   */
  public function lets(string $host): bool {
    return $host !== '' && in_array(strtolower($host), $this->hosts(), TRUE);
  }

  /**
   * Judges an authorization request, as the page that asks receives it.
   *
   * What cannot be trusted is refused with a CockpitError, whose line the
   * page shows, and the browser is sent nowhere. What can be trusted and is
   * wrong otherwise is answered with `error`, which goes back to the app.
   *
   * @param array<string, mixed> $query
   *   The request's parameters.
   * @param string $resource
   *   The cockpit's own MCP address, <origin>/mcp.
   *
   * @return array{app: array{client_id: string, client_name: string, redirect_uri: string, host: string, redirect_host: string, redirect_origin: string, loopback: bool}, state: string|null, challenge: string, error: string|null}
   *   The app, the app's state and challenge, and the error to send back to
   *   it, or NULL when the person is to be asked.
   */
  public function authorization(array $query, string $resource): array {
    $text = static fn (string $key): string => is_string($query[$key] ?? NULL) ? $query[$key] : '';
    $app = $this->app($text('client_id'), $text('redirect_uri'));
    $state = is_string($query['state'] ?? NULL) ? $query['state'] : NULL;
    $challenge = $text('code_challenge');
    $error = NULL;
    if ($text('response_type') !== 'code') {
      $error = 'unsupported_response_type';
    }
    elseif ($text('code_challenge_method') !== 'S256' || preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) !== 1) {
      $error = 'invalid_request';
    }
    elseif (array_key_exists('resource', $query) && $query['resource'] !== $resource) {
      $error = 'invalid_target';
    }
    return ['app' => $app, 'state' => $state, 'challenge' => $challenge, 'error' => $error];
  }

  /**
   * Reads and checks the app a request names, or refuses it in a sentence.
   *
   * @param string $clientId
   *   The app's client address.
   * @param string $redirectUri
   *   Where the person's answer is to go back to.
   *
   * @return array{client_id: string, client_name: string, redirect_uri: string, host: string, redirect_host: string, redirect_origin: string, loopback: bool}
   *   What the page that asks names, and what is kept of it.
   */
  public function app(string $clientId, string $redirectUri): array {
    $parts = parse_url($clientId);
    $host = is_array($parts) && is_string($parts['host'] ?? NULL) ? strtolower($parts['host']) : '';
    $path = is_array($parts) && is_string($parts['path'] ?? NULL) ? $parts['path'] : '';
    if (
      strlen($clientId) > 255 || !is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || $host === ''
      || $path === '' || $path === '/' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
      || preg_match('#/\.\.?(/|$)#', $path) === 1
    ) {
      throw CockpitError::invalid('the app\'s client address (client_id) is not an https address with a path, so the cockpit cannot tell which app it is.');
    }
    if (!$this->lets($host)) {
      throw CockpitError::forbidden($this->hosts() === []
        ? sprintf('no app is let in to this cockpit: %s names no host, so the app at %s is refused.', self::SETTING, $host)
        : sprintf('the app at %s is not let in to this cockpit: its host is not in %s, which names %s.', $host, self::SETTING, implode(', ', $this->hosts())));
    }
    if ($redirectUri === '' || strlen($redirectUri) > 255) {
      throw CockpitError::invalid('the request names no address to send the answer back to (redirect_uri).');
    }
    $document = $this->document($clientId);
    if (!self::named($document['redirect_uris'], $redirectUri)) {
      throw CockpitError::invalid(sprintf('the address the answer would go back to, %s, is not one the client document of %s names, so it is not sent there.', $redirectUri, $host));
    }
    $back = parse_url($redirectUri);
    $back = is_array($back) ? $back : [];
    $redirectHost = strtolower($back['host'] ?? '');
    $scheme = strtolower($back['scheme'] ?? '');
    if ($redirectHost === '' || !in_array($scheme, ['http', 'https'], TRUE)) {
      throw CockpitError::invalid(sprintf('the address the answer would go back to, %s, is not an http or https address.', $redirectUri));
    }
    $port = isset($back['port']) ? ':' . $back['port'] : '';
    return [
      'client_id' => $clientId,
      'client_name' => $document['client_name'],
      'redirect_uri' => $redirectUri,
      'host' => $host,
      'redirect_host' => $redirectHost,
      'redirect_origin' => $scheme . '://' . $redirectHost . $port,
      'loopback' => preg_match(self::LOOPBACK, $redirectUri) === 1,
    ];
  }

  /**
   * The person says yes: their seat for the app, a connection, and a code.
   *
   * @param \Droost\Cockpit\Entity\User $person
   *   The person signed in.
   * @param array{client_id: string, client_name: string, redirect_uri: string, host: string} $app
   *   The app, as app() answered it.
   * @param string $challenge
   *   The app's PKCE challenge.
   *
   * @return string
   *   The code, which is handed out this once.
   */
  public function allow(User $person, array $app, string $challenge): string {
    $person = $this->unit->em->find(User::class, $person->id) ?? throw CockpitError::notFound('no such person.');
    return $this->unit->atomic(function () use ($person, $app, $challenge): string {
      $seat = $this->seatFor($person, $app);
      $code = self::secret();
      $connection = new Connection($seat, $person, $app['client_id'], mb_substr($app['client_name'], 0, 190), $app['redirect_uri'], $challenge);
      $connection->codeHash = hash('sha256', $code);
      $connection->codeExpiresAt = Time::now()->modify('+' . self::CODE_SECONDS . ' seconds');
      $this->unit->em->persist($connection);
      $this->log(PersonLog::CONNECTED, $connection, $person);
      return $code;
    });
  }

  /**
   * Trades a code for the connection's first tokens.
   *
   * @param string $code
   *   The code.
   * @param string $clientId
   *   The client address it is sent with.
   * @param string $redirectUri
   *   The redirect address it is sent with.
   * @param string $verifier
   *   The PKCE verifier.
   *
   * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string}
   *   The tokens, as the token endpoint answers them.
   */
  public function redeem(string $code, string $clientId, string $redirectUri, string $verifier): array {
    $outcome = $this->unit->atomic(function () use ($code, $clientId, $redirectUri, $verifier): array|OAuthError {
      $connection = $this->locked('code_hash', $code);
      if ($connection === NULL || $connection->endedAt !== NULL || $connection->seat->revokedAt !== NULL) {
        return OAuthError::grant('the cockpit gave no such code, or its connection was ended.');
      }
      if ($connection->codeUsedAt !== NULL) {
        // One of the two who hold it should not: the cockpit cannot tell
        // which, so neither keeps it.
        $this->close($connection);
        return OAuthError::grant('that code was used already, so its connection is ended: sign in again.');
      }
      if ($connection->codeExpiresAt === NULL || $connection->codeExpiresAt <= Time::now()) {
        return OAuthError::grant('that code is older than a minute: sign in again.');
      }
      if (!hash_equals($connection->clientId, $clientId) || !hash_equals($connection->redirectUri, $redirectUri)) {
        return OAuthError::grant('that code was given to another client_id or redirect_uri.');
      }
      $computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, TRUE)), '+/', '-_'), '=');
      if (preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) !== 1 || !hash_equals($connection->codeChallenge, $computed)) {
        return OAuthError::grant('the code_verifier does not match the code_challenge.');
      }
      $connection->codeUsedAt = Time::now();
      return $this->issue($connection);
    });
    if ($outcome instanceof OAuthError) {
      throw $outcome;
    }
    return $outcome;
  }

  /**
   * Trades a refresh token for new tokens; the ones it had stop working.
   *
   * @param string $token
   *   The refresh token.
   * @param string $clientId
   *   The client address it is sent with.
   *
   * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string}
   *   The tokens, as the token endpoint answers them.
   */
  public function refresh(string $token, string $clientId): array {
    $outcome = $this->unit->atomic(function () use ($token, $clientId): array|OAuthError {
      $connection = $this->locked('refresh_hash', $token);
      if ($connection === NULL) {
        $spent = $this->locked('spent_refresh_hash', $token);
        if ($spent !== NULL && $spent->endedAt === NULL) {
          $this->close($spent);
          return OAuthError::grant('that refresh token was used already, so its connection is ended: sign in again.');
        }
        return OAuthError::grant('the cockpit gave no such refresh token, or its connection was ended.');
      }
      if ($connection->endedAt !== NULL || $connection->seat->revokedAt !== NULL) {
        return OAuthError::grant('that connection was ended: sign in again.');
      }
      if (!hash_equals($connection->clientId, $clientId)) {
        return OAuthError::grant('that refresh token was given to another client_id.');
      }
      if ($connection->refreshExpiresAt === NULL || $connection->refreshExpiresAt <= Time::now()) {
        return OAuthError::grant('that refresh token was not used for 30 days: sign in again.');
      }
      $connection->spentRefreshHash = $connection->refreshHash;
      return $this->issue($connection);
    });
    if ($outcome instanceof OAuthError) {
      throw $outcome;
    }
    return $outcome;
  }

  /**
   * The seat an access token opens, noting that it was used; NULL for none.
   *
   * Asked only for /mcp, after no seat's own token matched.
   */
  public function seat(string $token): ?Seat {
    if (preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
      return NULL;
    }
    $hash = hash('sha256', $token);
    $connection = $this->unit->em->getRepository(Connection::class)->findOneBy(['accessHash' => $hash]);
    $now = Time::now();
    if (
      $connection === NULL || $connection->accessHash === NULL || !hash_equals($connection->accessHash, $hash)
      || $connection->endedAt !== NULL || $connection->accessExpiresAt === NULL || $connection->accessExpiresAt <= $now
      || $connection->seat->revokedAt !== NULL
    ) {
      return NULL;
    }
    $connection->lastUsedAt = $now;
    $connection->seat->lastSeenAt = $now;
    $this->unit->em->flush();
    return $connection->seat;
  }

  /**
   * A person's connections that work, the latest first.
   *
   * One whose code was never traded, or whose refresh token has lapsed,
   * works no more and is not given.
   *
   * @return list<\Droost\Cockpit\Entity\Connection>
   *   The connections.
   */
  public function of(User $person): array {
    return $this->unit->em->createQuery('SELECT c, s FROM ' . Connection::class . ' c JOIN c.seat s WHERE c.user = :person AND c.endedAt IS NULL AND c.codeUsedAt IS NOT NULL AND c.refreshExpiresAt > :now AND s.revokedAt IS NULL ORDER BY c.id DESC')
      ->setParameter('person', $person->id)
      ->setParameter('now', Time::now())
      ->getResult();
  }

  /**
   * A person ends one of their connections: none of its tokens works then.
   *
   * @param int $id
   *   The connection.
   * @param \Droost\Cockpit\Entity\User $by
   *   The person; a connection that is not theirs is not there.
   */
  public function end(int $id, User $by): void {
    $connection = $this->unit->em->find(Connection::class, $id);
    if ($connection === NULL || $connection->user->id !== $by->id || $connection->endedAt !== NULL) {
      throw CockpitError::notFound(sprintf('no connection %d.', $id));
    }
    $this->unit->atomic(function () use ($connection, $by): void {
      $this->close($connection);
      $this->log(PersonLog::DISCONNECTED, $connection, $by);
    });
  }

  /**
   * The address the person's answer is sent back to, with its parameters.
   *
   * @param string $redirectUri
   *   The app's redirect address.
   * @param array<string, string|null> $parameters
   *   What it is told; a NULL is left out.
   */
  public static function back(string $redirectUri, array $parameters): string {
    $query = http_build_query(array_filter($parameters, static fn (?string $value): bool => $value !== NULL), '', '&', PHP_QUERY_RFC3986);
    return $redirectUri . (str_contains($redirectUri, '?') ? '&' : '?') . $query;
  }

  /**
   * The app's client document, read and checked.
   *
   * @return array{client_name: string, redirect_uris: list<string>}
   *   What the cockpit uses of it.
   */
  private function document(string $clientId): array {
    $host = (string) parse_url($clientId, PHP_URL_HOST);
    $refuse = static fn (string $why): CockpitError => CockpitError::invalid(sprintf('the client document at %s cannot be trusted: %s.', $clientId, $why));
    try {
      $response = $this->http->request('GET', $clientId, [
        'max_redirects' => 0,
        'timeout' => 5,
        'max_duration' => 5,
        'headers' => ['Accept' => 'application/json'],
      ]);
      $status = $response->getStatusCode();
      if ($status >= 300 && $status < 400) {
        throw $refuse(sprintf('%s answered %d, a redirect, which is not followed', $host, $status));
      }
      if ($status !== 200) {
        throw $refuse(sprintf('%s answered %d, not 200', $host, $status));
      }
      $body = '';
      foreach ($this->http->stream($response) as $chunk) {
        $body .= $chunk->getContent();
        if (strlen($body) > self::MAX_DOCUMENT) {
          $response->cancel();
          throw $refuse('it is larger than 64 KiB');
        }
      }
    }
    catch (TransportExceptionInterface) {
      throw $refuse(sprintf('%s did not answer, or is not on the public internet', $host));
    }
    try {
      $document = json_decode($body, TRUE, 16, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      throw $refuse('it is not JSON');
    }
    if (!is_array($document) || array_is_list($document)) {
      throw $refuse('it is not a JSON object');
    }
    foreach (['client_id', 'client_name', 'redirect_uris'] as $field) {
      if (!isset($document[$field])) {
        throw $refuse(sprintf('it has no %s', $field));
      }
    }
    if ($document['client_id'] !== $clientId) {
      throw $refuse(sprintf('the client_id it gives is %s, not the address it was read from', is_string($document['client_id']) ? $document['client_id'] : 'not an address'));
    }
    $name = is_string($document['client_name']) ? trim($document['client_name']) : '';
    if ($name === '') {
      throw $refuse('its client_name is not a name');
    }
    $uris = $document['redirect_uris'];
    if (!is_array($uris) || !array_is_list($uris) || $uris === [] || array_filter($uris, is_string(...)) !== $uris) {
      throw $refuse('its redirect_uris is not a list of addresses');
    }
    /** @var list<string> $uris */
    return ['client_name' => $name, 'redirect_uris' => $uris];
  }

  /**
   * Whether a redirect address is one a document names.
   *
   * Letter for letter, except that a loopback address's port is not
   * compared: an app on the person's machine listens on a port that
   * changes each time.
   *
   * @param list<string> $named
   *   The document's redirect_uris.
   * @param string $given
   *   The request's redirect_uri.
   */
  private static function named(array $named, string $given): bool {
    $portless = static fn (string $uri): string => (string) preg_replace(self::LOOPBACK, '$1', $uri);
    foreach ($named as $uri) {
      if ($uri === $given) {
        return TRUE;
      }
      if (preg_match(self::LOOPBACK, $given) === 1 && preg_match(self::LOOPBACK, $uri) === 1 && $portless($uri) === $portless($given)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * The person's seat for an app, made the first time they let it in.
   *
   * @param \Droost\Cockpit\Entity\User $person
   *   The person.
   * @param array{client_id: string, client_name: string, host: string} $app
   *   The app.
   */
  private function seatFor(User $person, array $app): Seat {
    $theirs = $this->unit->em->getRepository(Seat::class)->findBy(['owner' => $person, 'live' => TRUE], ['id' => 'ASC']);
    foreach ($theirs as $seat) {
      if ($seat->revokedAt === NULL && ($seat->about['client_id'] ?? NULL) === $app['client_id']) {
        return $seat;
      }
    }
    // The name they sign in with, as a seat's name may hold it, then a word
    // for the app, and a number while the name is taken.
    $who = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $person->username), '-._');
    $word = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($app['client_name'])), '-');
    $word = $word !== '' ? $word : trim((string) preg_replace('/[^a-z0-9]+/', '-', explode('.', $app['host'])[0]), '-');
    $base = substr($who !== '' ? $who : 'person', 0, 50) . '-' . substr($word !== '' ? $word : 'app', 0, 40);
    $name = $base;
    for ($n = 2; $this->unit->em->getRepository(Seat::class)->findOneBy(['name' => $name, 'live' => TRUE]) !== NULL; $n++) {
      $name = $base . '-' . $n;
    }
    // The column is never empty; no token is made from these bytes, and none
    // opens the seat.
    $seat = new Seat($name, Seat::MANAGER, NULL, mb_substr($app['host'], 0, 40), hash('sha256', random_bytes(32)));
    $seat->owner = $person;
    $seat->about = ['client_id' => $app['client_id'], 'client_name' => mb_substr($app['client_name'], 0, 190)];
    $this->unit->em->persist($seat);
    return $seat;
  }

  /**
   * Gives a connection new tokens; those it had stop working.
   *
   * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string}
   *   The tokens, as the token endpoint answers them.
   */
  private function issue(Connection $connection): array {
    $access = self::secret();
    $refresh = self::secret();
    $now = Time::now();
    $connection->accessHash = hash('sha256', $access);
    $connection->accessExpiresAt = $now->modify('+' . self::ACCESS_SECONDS . ' seconds');
    $connection->refreshHash = hash('sha256', $refresh);
    $connection->refreshExpiresAt = $now->modify('+' . self::REFRESH_SECONDS . ' seconds');
    return [
      'access_token' => $access,
      'token_type' => 'Bearer',
      'expires_in' => self::ACCESS_SECONDS,
      'refresh_token' => $refresh,
    ];
  }

  /**
   * Ends a connection: its tokens are forgotten.
   */
  private function close(Connection $connection): void {
    $connection->endedAt = Time::now();
    $connection->accessHash = NULL;
    $connection->refreshHash = NULL;
  }

  /**
   * The connection a secret's hash names, held for this unit; or NULL.
   *
   * @param string $column
   *   The column: code_hash, refresh_hash or spent_refresh_hash.
   * @param string $secret
   *   The code or the token, as it was sent.
   */
  private function locked(string $column, string $secret): ?Connection {
    if (preg_match('/^[0-9a-f]{64}$/', $secret) !== 1) {
      return NULL;
    }
    // Two requests with one code or one refresh token wait for each other,
    // so the second sees what the first did.
    $id = $this->unit->em->getConnection()->fetchOne('SELECT id FROM connections WHERE ' . $column . ' = ? FOR UPDATE', [hash('sha256', $secret)]);
    if (!is_numeric($id)) {
      return NULL;
    }
    $connection = $this->unit->em->find(Connection::class, (int) $id);
    if ($connection !== NULL) {
      $this->unit->em->refresh($connection);
    }
    return $connection;
  }

  /**
   * Writes the people's log's entry for a connection; it holds no secret.
   */
  private function log(string $kind, Connection $connection, User $by): void {
    $entry = new PersonLog(mb_substr($by->actorName(), 0, 190), $kind, $connection->user->username, sprintf('“%s” from %s, in the seat %s', $connection->clientName, $connection->host(), $connection->seat->name));
    $entry->user = $by;
    $entry->about = $connection->user;
    $this->unit->em->persist($entry);
  }

  /**
   * A new secret: 64 hex digits.
   */
  private static function secret(): string {
    return bin2hex(random_bytes(32));
  }

}
