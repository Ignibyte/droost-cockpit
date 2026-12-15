<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cli\Users;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Domain\Sessions;
use Droost\Cockpit\Entity\Connection;
use Droost\Cockpit\Entity\PersonLog;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Mcp\Tools;
use Droost\Cockpit\Tests\Support\ClientDocuments;
use Droost\Cockpit\Tests\Support\Demo;
use Symfony\Component\HttpFoundation\Request;

/**
 * Claude's custom connectors: an app signs in as a person, over OAuth.
 *
 * Each test plays the app, step by step, as the specification's own flow
 * has it. The apps' client documents come from a stand-in for the HTTP
 * client (ClientDocuments), so no test needs the network.
 */
final class ConnectorTest extends CockpitTestCase {

  /**
   * The cockpit's address as the tests' browser names it.
   */
  private const ORIGIN = 'http://localhost';

  /**
   * The stand-in that serves the apps' client documents.
   */
  private function documents(): ClientDocuments {
    return self::service(ClientDocuments::class);
  }

  /**
   * A PKCE verifier and its challenge, made now.
   *
   * @return array{0: string, 1: string}
   *   The verifier and the challenge.
   */
  private static function pkce(): array {
    $verifier = bin2hex(random_bytes(32));
    return [$verifier, rtrim(strtr(base64_encode(hash('sha256', $verifier, TRUE)), '+/', '-_'), '=')];
  }

  /**
   * A value that is no token the cockpit gave: 64 hex digits, made now.
   */
  private static function stranger(): string {
    return bin2hex(random_bytes(32));
  }

  /**
   * An authorization request's parameters, as an app sends them.
   *
   * @param string $challenge
   *   The PKCE challenge.
   * @param array<string, string|null> $over
   *   Parameters to change; a NULL leaves one out.
   *
   * @return array<string, string>
   *   The parameters.
   */
  private static function query(string $challenge, array $over = []): array {
    $query = array_merge([
      'response_type' => 'code',
      'client_id' => ClientDocuments::CLAUDE,
      'redirect_uri' => ClientDocuments::CALLBACK,
      'code_challenge' => $challenge,
      'code_challenge_method' => 'S256',
      'state' => 'st-' . bin2hex(random_bytes(6)),
      'resource' => self::ORIGIN . '/mcp',
      'scope' => '',
    ], $over);
    return array_filter($query, static fn (?string $value): bool => $value !== NULL);
  }

  /**
   * Opens the authorization endpoint in the browser.
   *
   * @param array<string, string> $query
   *   The request's parameters.
   */
  private function authorize(array $query): void {
    $this->browser->request('GET', '/oauth/authorize?' . http_build_query($query));
  }

  /**
   * Where the browser was sent, as its address and its parameters.
   *
   * @return array{0: string, 1: array<string, string>}
   *   The address without its query, and the query's parameters.
   */
  private function sentTo(): array {
    $location = (string) $this->browser->getResponse()->headers->get('Location');
    self::assertNotSame('', $location, 'the browser is sent on');
    $query = (string) parse_url($location, PHP_URL_QUERY);
    parse_str($query, $parameters);
    $given = [];
    foreach ($parameters as $key => $value) {
      $given[(string) $key] = is_string($value) ? $value : '';
    }
    return [substr($location, 0, strlen($location) - strlen($query) - ($query === '' ? 0 : 1)), $given];
  }

  /**
   * A person lets an app in through the page: the code and what goes with it.
   *
   * @param \Droost\Cockpit\Entity\User $person
   *   The person, signed in for this.
   * @param string $client
   *   The app's client address.
   * @param string $redirect
   *   Its redirect address.
   *
   * @return array{code: string, verifier: string, state: string, client: string, redirect: string}
   *   The code, the verifier, the state, and the app's two addresses.
   */
  private function letIn(User $person, string $client = ClientDocuments::CLAUDE, string $redirect = ClientDocuments::CALLBACK): array {
    [$verifier, $challenge] = self::pkce();
    $query = self::query($challenge, ['client_id' => $client, 'redirect_uri' => $redirect]);
    $this->browser->loginUser($person);
    $this->authorize($query);
    self::assertResponseIsSuccessful('the page that asks');
    $this->browser->submitForm('Let it in');
    [$to, $given] = $this->sentTo();
    self::assertSame($redirect, $to);
    self::assertSame($query['state'], $given['state'] ?? NULL);
    self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $given['code'] ?? '');
    return [
      'code' => $given['code'] ?? '',
      'verifier' => $verifier,
      'state' => $query['state'],
      'client' => $client,
      'redirect' => $redirect,
    ];
  }

  /**
   * A person lets an app in and the app trades its code: its tokens.
   *
   * @return array{access_token: string, refresh_token: string, client: string}
   *   The two tokens, and the app's client address.
   */
  private function connected(User $person, string $client = ClientDocuments::CLAUDE, string $redirect = ClientDocuments::CALLBACK): array {
    $given = $this->letIn($person, $client, $redirect);
    $answer = $this->redeem($given);
    self::assertSame(200, $answer->status, $answer->body);
    $tokens = self::body($answer);
    return [
      'access_token' => self::words($tokens['access_token']),
      'refresh_token' => self::words($tokens['refresh_token']),
      'client' => $client,
    ];
  }

  /**
   * Sends the token endpoint a code, as the app does.
   *
   * @param array{code: string, verifier: string, client: string, redirect: string} $given
   *   What letIn() answered.
   * @param array<string, string> $over
   *   Fields to change.
   */
  private function redeem(array $given, array $over = []): Answer {
    return $this->form(array_merge([
      'grant_type' => 'authorization_code',
      'code' => $given['code'],
      'client_id' => $given['client'],
      'redirect_uri' => $given['redirect'],
      'code_verifier' => $given['verifier'],
      'resource' => self::ORIGIN . '/mcp',
    ], $over));
  }

  /**
   * Sends the token endpoint a refresh token, as the app does.
   *
   * @param string $token
   *   The refresh token.
   * @param string $client
   *   The client address.
   */
  private function renew(string $token, string $client = ClientDocuments::CLAUDE): Answer {
    return $this->form([
      'grant_type' => 'refresh_token',
      'refresh_token' => $token,
      'client_id' => $client,
      'resource' => self::ORIGIN . '/mcp',
    ]);
  }

  /**
   * Posts a form to the token endpoint, as a program would.
   *
   * @param array<string, string> $fields
   *   The form's fields.
   */
  private function form(array $fields): Answer {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $request = Request::create(self::ORIGIN . '/oauth/token', 'POST', $fields);
    self::assertSame('application/x-www-form-urlencoded', $request->headers->get('Content-Type'));
    $response = $kernel->handle($request);
    return new Answer($response->getStatusCode(), ['Cache-Control' => (string) $response->headers->get('Cache-Control')], (string) $response->getContent());
  }

  /**
   * The token endpoint's refusal: its status, its error, and no token.
   *
   * @return array{0: int, 1: mixed, 2: bool}
   *   The status, the error, and whether a token was given.
   */
  private static function refusal(Answer $answer): array {
    $body = self::body($answer);
    return [$answer->status, $body['error'] ?? NULL, isset($body['access_token']) || isset($body['refresh_token'])];
  }

  /**
   * Sends /mcp one message with a bearer token.
   *
   * @param string $token
   *   The token.
   * @param string $method
   *   The method.
   * @param array<string, mixed> $params
   *   Its parameters.
   */
  private function mcp(string $token, string $method, array $params = []): Answer {
    return $this->request('POST', '/mcp', $token, [
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => $method,
      'params' => $params,
    ]);
  }

  /**
   * Calls a tool through /mcp: whether it was refused, and its text.
   *
   * @param string $token
   *   The token.
   * @param string $tool
   *   The tool.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   *
   * @return array{0: bool, 1: string}
   *   Whether it was refused, and what it said.
   */
  private function tool(string $token, string $tool, array $arguments = []): array {
    $answer = $this->mcp($token, 'tools/call', ['name' => $tool, 'arguments' => $arguments]);
    self::assertSame(200, $answer->status, $answer->body);
    $result = self::dig(self::body($answer), 'result');
    return [self::dig($result, 'isError') === TRUE, self::words(self::dig($result, 'content', 0, 'text'))];
  }

  /**
   * The names of the tools /mcp lists for a token.
   *
   * @return list<string>
   *   The names.
   */
  private function tools(string $token): array {
    $answer = $this->mcp($token, 'tools/list');
    self::assertSame(200, $answer->status, $answer->body);
    $tools = self::dig(self::body($answer), 'result', 'tools');
    self::assertIsArray($tools);
    return array_map(static fn (mixed $tool): string => self::words(self::dig($tool, 'name')), array_values($tools));
  }

  /**
   * The seats that belong to a person.
   *
   * @return list<\Droost\Cockpit\Entity\Seat>
   *   The seats.
   */
  private function seatsOf(User $person): array {
    return $this->cockpit->unit->em->getRepository(Seat::class)->findBy(['owner' => $person->id], ['id' => 'ASC']);
  }

  /**
   * Moves a time of every connection back, as no test waits.
   *
   * @param string $column
   *   The column: code_expires_at, access_expires_at or refresh_expires_at.
   * @param int $seconds
   *   How far back.
   */
  private function earlier(string $column, int $seconds): void {
    $this->cockpit->unit->em->getConnection()->executeStatement(sprintf('UPDATE connections SET %1$s = %1$s - INTERVAL %2$d SECOND', $column, $seconds));
    foreach ($this->cockpit->unit->em->getRepository(Connection::class)->findAll() as $connection) {
      $this->cockpit->unit->em->refresh($connection);
    }
  }

  /**
   * The /mcp 401 says where to sign in; the two documents say how.
   */
  public function testMcpSaysWhereToSignIn(): void {
    $ping = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];
    foreach ([self::ORIGIN, 'https://cockpit.example'] as $origin) {
      foreach (['', self::stranger()] as $token) {
        $refused = $this->request('POST', $origin . '/mcp', $token, $ping);
        self::assertSame(401, $refused->status);
        self::assertSame(sprintf('Bearer resource_metadata="%s/.well-known/oauth-protected-resource/mcp"', $origin), $refused->headers['WWW-Authenticate'] ?? NULL);
      }
      foreach (['/.well-known/oauth-protected-resource/mcp', '/.well-known/oauth-protected-resource'] as $path) {
        $answer = $this->request('GET', $origin . $path);
        self::assertSame(200, $answer->status, $path);
        $document = self::body($answer);
        self::assertSame($origin . '/mcp', $document['resource'] ?? NULL);
        self::assertSame([$origin], $document['authorization_servers'] ?? NULL);
      }
      $answer = $this->request('GET', $origin . '/.well-known/oauth-authorization-server');
      self::assertSame(200, $answer->status);
      $server = self::body($answer);
      self::assertSame($origin, $server['issuer'] ?? NULL);
      self::assertStringStartsWith($origin . '/', self::words($server['authorization_endpoint'] ?? NULL));
      self::assertStringStartsWith($origin . '/', self::words($server['token_endpoint'] ?? NULL));
      self::assertSame(['code'], $server['response_types_supported'] ?? NULL);
      self::assertSame(['authorization_code', 'refresh_token'], $server['grant_types_supported'] ?? NULL);
      self::assertSame(['S256'], $server['code_challenge_methods_supported'] ?? NULL);
      self::assertSame(['none'], $server['token_endpoint_auth_methods_supported'] ?? NULL);
      self::assertTrue($server['client_id_metadata_document_supported'] ?? NULL);
      self::assertTrue($server['authorization_response_iss_parameter_supported'] ?? NULL);
      self::assertArrayNotHasKey('registration_endpoint', $server);
    }
  }

  /**
   * A seat's bearer token works as it did, and so does the Origin rule.
   */
  public function testSeatsTokensWorkAsBefore(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'Paint the fence', 'chore', '', new Operator());
    $manager = $this->token('desk', Seat::MANAGER, NULL);
    $agent = $this->token('agent', Seat::AGENT, $project);
    $desk = $this->cockpit->seats->byName('desk');
    self::assertNotNull($desk);

    $expected = array_map(static fn (array $tool): string => self::words($tool['name']), self::service(Tools::class)->definitions($desk));
    self::assertSame($expected, $this->tools($manager));
    self::assertContains('ticket_move', $expected);
    [$refused, $text] = $this->tool($manager, 'ticket_list');
    self::assertFalse($refused);
    self::assertStringContainsString('Paint the fence', $text);
    [$refused, $text] = $this->tool($agent, 'ticket_move', ['ticket' => 'TICKET-1', 'to' => 'ready']);
    self::assertTrue($refused);
    self::assertStringStartsWith('ticket_move is a manager\'s tool, and yours is an agent\'s seat.', $text);

    self::assertSame(200, $this->request('GET', '/work-items/v1/seat', $agent)->status);
    $unknown = $this->request('GET', '/work-items/v1/seat', self::stranger());
    self::assertSame([401, 'Bearer'], [$unknown->status, $unknown->headers['WWW-Authenticate'] ?? NULL]);

    $ping = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];
    $host = ['host' => 'my-site.ddev.site:8787'];
    self::assertSame(403, $this->request('POST', '/mcp', $manager, $ping, $host + ['origin' => 'https://evil.example'])->status);
    foreach (['https://claude.ai', 'https://claude.com'] as $origin) {
      self::assertSame(200, $this->request('POST', '/mcp', $manager, $ping, $host + ['origin' => $origin])->status, $origin);
      $plain = $this->request('POST', '/mcp', '', $ping, $host);
      $from = $this->request('POST', '/mcp', '', $ping, $host + ['origin' => $origin]);
      self::assertSame([$plain->status, $plain->headers['WWW-Authenticate'] ?? NULL, $plain->body], [
        $from->status,
        $from->headers['WWW-Authenticate'] ?? NULL,
        $from->body,
      ]);
    }
  }

  /**
   * A stranger signs in first; the page then asks, and no says no.
   */
  public function testPageAsksAfterSignInAndNoMakesNothing(): void {
    $this->project();
    $password = bin2hex(random_bytes(8));
    $rae = self::service(Users::class)->add('rae', $password, 'Rae');
    $this->cockpit->members->add($this->cockpit->projects->bySlug('demo'), $rae, new Operator());
    $endpoint = self::words(self::body($this->request('GET', '/.well-known/oauth-authorization-server'))['authorization_endpoint'] ?? NULL);
    $seats = $this->rows('seats');
    $people = $this->rows('person_log');

    [, $challenge] = self::pkce();
    $query = self::query($challenge, [
      'client_id' => ClientDocuments::CLAUDE_CODE,
      'redirect_uri' => 'http://localhost:3118/callback',
    ]);
    $this->browser->request('GET', $endpoint . '?' . http_build_query($query));
    self::assertResponseRedirects(self::ORIGIN . '/login');
    $this->browser->followRedirect();
    $this->browser->submitForm('Sign in', ['_username' => 'rae', '_password' => $password]);
    // Back to the request, its parameters as they were (in another order).
    [$back, $kept] = $this->sentTo();
    self::assertSame($endpoint, $back);
    ksort($kept);
    ksort($query);
    self::assertSame($query, $kept);
    $this->browser->followRedirect();
    self::assertResponseIsSuccessful();

    $page = (string) $this->browser->getResponse()->getContent();
    $crawler = $this->browser->getCrawler();
    self::assertSame('Let claude.ai in?', $crawler->filter('h1.page-title')->text());
    $named = $crawler->filter('#authorize .meta dd')->each(static fn ($dd): string => $dd->text());
    self::assertSame([
      'from claude.ai, at https://claude.ai/oauth/claude-code-client-metadata',
      '“Claude Code” (its own word, which the cockpit has not checked)',
      'localhost',
      'Rae (rae)',
    ], $named);
    $text = $crawler->filter('#authorize')->text();
    self::assertStringContainsString('Any program running here could be listening there', $text);
    self::assertStringContainsString('What a manager\'s seat of yours may, in the projects you are in', $text);
    self::assertStringContainsString('It may not add a project', $text);
    // The page's form may go on to the app, and to nowhere else but here.
    self::assertStringContainsString("form-action 'self' http://localhost:3118;", (string) $this->browser->getResponse()->headers->get('Content-Security-Policy'));
    self::assertStringNotContainsString('name="code"', $page);
    self::assertSame([$seats, 0, $people], [$this->rows('seats'), $this->rows('connections'), $this->rows('person_log')], 'nothing is made until they say yes');

    $this->browser->submitForm('Do not let it in');
    [$to, $given] = $this->sentTo();
    self::assertSame('http://localhost:3118/callback', $to);
    self::assertSame(['error' => 'access_denied', 'state' => $query['state'], 'iss' => self::ORIGIN], $given);
    self::assertSame([$seats, 0, $people], [$this->rows('seats'), $this->rows('connections'), $this->rows('person_log')], 'no makes nothing');
  }

  /**
   * Yes sends a code back; the code is traded for tokens that open /mcp.
   */
  public function testYesGivesCodeWhoseTokensOpenMcp(): void {
    $project = $this->project();
    $this->cockpit->tickets->create($project, 'Paint the fence', 'chore', '', new Operator());
    $rae = $this->member('rae', 'Rae');
    [$verifier, $challenge] = self::pkce();
    $query = self::query($challenge);
    $this->browser->loginUser($rae);
    $this->authorize($query);
    $this->browser->submitForm('Let it in');
    [$to, $given] = $this->sentTo();
    self::assertSame(ClientDocuments::CALLBACK, $to);
    self::assertSame(['code', 'state', 'iss'], array_keys($given));
    self::assertSame([$query['state'], self::ORIGIN], [$given['state'], $given['iss']]);

    $answer = $this->redeem([
      'code' => $given['code'],
      'verifier' => $verifier,
      'client' => ClientDocuments::CLAUDE,
      'redirect' => ClientDocuments::CALLBACK,
    ]);
    self::assertSame(200, $answer->status, $answer->body);
    self::assertStringContainsString('no-store', $answer->headers['Cache-Control'] ?? '');
    $tokens = self::body($answer);
    self::assertSame(['access_token', 'token_type', 'expires_in', 'refresh_token'], array_keys($tokens));
    self::assertSame(['Bearer', 3600], [$tokens['token_type'], $tokens['expires_in']]);
    $access = self::words($tokens['access_token']);
    self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $access);

    $seat = $this->seatsOf($rae)[0];
    $expected = array_map(static fn (array $tool): string => self::words($tool['name']), self::service(Tools::class)->definitions($seat));
    self::assertSame($expected, $this->tools($access));
    self::assertContains('ticket_move', $expected);
    [$refused, $text] = $this->tool($access, 'ticket_list');
    self::assertFalse($refused, $text);
    self::assertStringContainsString('Paint the fence', $text);
  }

  /**
   * A request the cockpit cannot trust is refused on its page.
   *
   * One that it can trust and is wrong otherwise is sent back to the app
   * with an error.
   */
  public function testUntrustedRequestIsRefusedOnThePage(): void {
    $this->project();
    $rae = $this->member('rae', 'Rae');
    $this->browser->loginUser($rae);
    [, $challenge] = self::pkce();
    $documents = $this->documents();
    $short = (string) json_encode(['client_id' => 'https://claude.ai/oauth/short', 'client_name' => 'Short']);
    $documents->put('https://claude.ai/oauth/moved', '', 302, ['location' => 'https://claude.ai/oauth/elsewhere']);
    $documents->put('https://claude.ai/oauth/prose', 'A client, in words.', 200, ['content-type' => 'text/plain']);
    $documents->put('https://claude.ai/oauth/short', $short);
    $documents->put('https://claude.ai/oauth/nameless', (string) json_encode([
      'client_id' => 'https://claude.ai/oauth/nameless',
      'redirect_uris' => [ClientDocuments::CALLBACK],
    ]));
    $documents->put('https://claude.ai/oauth/idless', (string) json_encode([
      'client_name' => 'Idless',
      'redirect_uris' => [ClientDocuments::CALLBACK],
    ]));
    $documents->put('https://claude.ai/oauth/other', (string) json_encode([
      'client_id' => 'https://claude.ai/oauth/another',
      'client_name' => 'Other',
      'redirect_uris' => [ClientDocuments::CALLBACK],
    ]));
    $refusals = [
      'http://claude.ai/oauth/test-connector-metadata' => 'is not an https address with a path',
      'https://claude.ai' => 'is not an https address with a path',
      'https://claude.ai/' => 'is not an https address with a path',
      'https://evil.example/oauth/client' => 'The app at evil.example is not let in to this cockpit: its host is not in COCKPIT_CONNECTOR_HOSTS, which names claude.ai, claude.com.',
      'https://claude.ai/oauth/missing' => 'claude.ai answered 404, not 200',
      'https://claude.ai/oauth/moved' => 'claude.ai answered 302, a redirect, which is not followed',
      'https://claude.ai/oauth/prose' => 'it is not JSON',
      'https://claude.ai/oauth/short' => 'it has no redirect_uris',
      'https://claude.ai/oauth/nameless' => 'it has no client_name',
      'https://claude.ai/oauth/idless' => 'it has no client_id',
      'https://claude.ai/oauth/other' => 'the client_id it gives is https://claude.ai/oauth/another, not the address it was read from',
    ];
    $redirects = [
      [ClientDocuments::CLAUDE, ClientDocuments::CALLBACK . '/'],
      [ClientDocuments::CLAUDE, 'https://claude.ai/api/mcp/auth_callback?next=elsewhere'],
      [ClientDocuments::CLAUDE, 'https://evil.example/api/mcp/auth_callback'],
      [ClientDocuments::CLAUDE_CODE, 'http://localhost:3118/other'],
      [ClientDocuments::CLAUDE_CODE, 'http://localhost.evil.example:3118/callback'],
    ];
    foreach ($redirects as [$client, $redirect]) {
      $refusals[] = [$client, $redirect];
    }
    $before = $this->everything();
    foreach ($refusals as $client => $why) {
      [$client, $redirect, $why] = is_array($why) ? [
        $why[0],
        $why[1],
        'is not one the client document of claude.ai names',
      ] : [(string) $client, ClientDocuments::CALLBACK, $why];
      $this->authorize(self::query($challenge, ['client_id' => $client, 'redirect_uri' => $redirect]));
      $response = $this->browser->getResponse();
      self::assertSame(400, $response->getStatusCode(), $client . ' ' . $redirect);
      self::assertNull($response->headers->get('Location'), 'the browser is sent nowhere');
      self::assertStringContainsString($why, $this->browser->getCrawler()->filter('#refused')->text(), $client);
    }
    self::assertNotContains('https://evil.example/oauth/client', $documents->asked, 'the cockpit reads from no other host');
    self::assertSame($before, $this->everything(), 'nothing was made');

    // A loopback address's port is not compared; the rest of it is.
    foreach (['http://localhost:3118/callback', 'http://127.0.0.1:49152/callback', 'http://localhost/callback'] as $redirect) {
      $this->authorize(self::query($challenge, [
        'client_id' => ClientDocuments::CLAUDE_CODE,
        'redirect_uri' => $redirect,
      ]));
      self::assertResponseIsSuccessful($redirect);
    }

    // Trusted, and wrong otherwise: sent back with an error and no code.
    $wrong = [
      'unsupported_response_type' => ['response_type' => 'token'],
      'invalid_request' => ['code_challenge' => NULL],
      'invalid_target' => ['resource' => 'https://elsewhere.example/mcp'],
    ];
    $wrong[] = ['code_challenge_method' => 'plain'];
    $wrong[] = ['code_challenge_method' => NULL];
    foreach ($wrong as $error => $over) {
      $query = self::query($challenge, $over);
      $this->authorize($query);
      [$to, $given] = $this->sentTo();
      self::assertSame(ClientDocuments::CALLBACK, $to);
      self::assertSame([
        'error' => is_int($error) ? 'invalid_request' : $error,
        'state' => $query['state'],
        'iss' => self::ORIGIN,
      ], $given);
    }
    self::assertSame(0, $this->rows('connections'));
    self::assertSame([], $this->seatsOf($rae));
  }

  /**
   * The token endpoint refuses a code it cannot take.
   *
   * A code used twice ends what its first use gave.
   */
  public function testTokenEndpointRefusesBadCodes(): void {
    $this->project();
    $rae = $this->member('rae', 'Rae');
    $given = $this->letIn($rae);

    $wrong = [
      ['code' => self::stranger()],
      ['client_id' => ClientDocuments::CLAUDE_CODE],
      ['redirect_uri' => 'http://localhost/callback'],
      ['code_verifier' => self::pkce()[0]],
    ];
    foreach ($wrong as $over) {
      self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->redeem($given, $over)), (string) json_encode(array_keys($over)));
    }
    self::assertSame([400, 'unsupported_grant_type', FALSE], self::refusal($this->redeem($given, ['grant_type' => 'password'])));
    self::assertSame([400, 'invalid_target', FALSE], self::refusal($this->redeem($given, ['resource' => 'https://elsewhere.example/mcp'])));

    $first = $this->redeem($given);
    self::assertSame(200, $first->status, 'the refusals did not spend the code');
    $tokens = self::body($first);
    $access = self::words($tokens['access_token']);
    $refresh = self::words($tokens['refresh_token']);
    self::assertSame(200, $this->mcp($access, 'ping')->status);

    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->redeem($given)), 'a code is good once');
    self::assertSame(401, $this->mcp($access, 'ping')->status, 'what its first use gave stops working');
    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->renew($refresh)));

    // A code older than a minute.
    $late = $this->letIn($rae);
    $this->earlier('code_expires_at', 61);
    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->redeem($late)));
  }

  /**
   * An access token lasts an hour; a refresh token is replaced each time.
   *
   * A refresh token used twice ends its connection.
   */
  public function testAccessLastsAnHourAndRefreshIsReplaced(): void {
    $this->project();
    $rae = $this->member('rae', 'Rae');
    $first = $this->connected($rae);
    self::assertSame(200, $this->mcp($first['access_token'], 'ping')->status);

    $this->earlier('access_expires_at', 3601);
    $lapsed = $this->mcp($first['access_token'], 'ping');
    $unknown = $this->mcp(self::stranger(), 'ping');
    self::assertSame([401, $unknown->headers['WWW-Authenticate'] ?? NULL, $unknown->body], [
      $lapsed->status,
      $lapsed->headers['WWW-Authenticate'] ?? NULL,
      $lapsed->body,
    ]);

    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->renew(self::stranger())));
    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->renew($first['refresh_token'], ClientDocuments::CLAUDE_CODE)));

    $renewed = $this->renew($first['refresh_token']);
    self::assertSame(200, $renewed->status, $renewed->body);
    self::assertStringContainsString('no-store', $renewed->headers['Cache-Control'] ?? '');
    $second = self::body($renewed);
    self::assertSame(['Bearer', 3600], [$second['token_type'] ?? NULL, $second['expires_in'] ?? NULL]);
    $access = self::words($second['access_token']);
    $refresh = self::words($second['refresh_token']);
    self::assertNotSame($first['access_token'], $access);
    self::assertNotSame($first['refresh_token'], $refresh);
    self::assertSame(200, $this->mcp($access, 'ping')->status);
    self::assertSame(401, $this->mcp($first['access_token'], 'ping')->status);

    // The old refresh token a second time: refused, and the connection ends.
    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->renew($first['refresh_token'])));
    self::assertSame(401, $this->mcp($access, 'ping')->status);
    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->renew($refresh)));

    // A refresh token not used for 30 days.
    $idle = $this->connected($rae);
    $this->earlier('refresh_expires_at', 30 * 86400 + 1);
    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->renew($idle['refresh_token'])));
  }

  /**
   * Yes makes a manager's seat that is the person's, and no token opens it.
   */
  public function testYesMakesPersonsOwnSeat(): void {
    $this->project();
    $rae = $this->member('rae', 'Rae');
    $tokens = $this->connected($rae);
    $seats = $this->seatsOf($rae);
    self::assertCount(1, $seats);
    $seat = $seats[0];
    self::assertSame([Seat::MANAGER, NULL, $rae->id, 'claude.ai', 'rae-claude'], [
      $seat->role,
      $seat->project,
      $seat->owner?->id,
      $seat->host,
      $seat->name,
    ]);

    $this->connected($rae);
    self::assertCount(1, $this->seatsOf($rae), 'the same person and app use the one seat');
    self::assertSame(2, $this->rows('connections'));
    $this->connected($rae, ClientDocuments::CLAUDE_CODE, 'http://127.0.0.1:50211/callback');
    self::assertSame(['rae-claude', 'rae-claude-code'], array_map(static fn (Seat $one): string => $one->name, $this->seatsOf($rae)));

    // A name a seat's may not hold is made one.
    $kit = $this->member('kit@example.test', 'Kit');
    $this->connected($kit);
    self::assertSame(['kit-example.test-claude'], array_map(static fn (Seat $one): string => $one->name, $this->seatsOf($kit)));

    // No seat's token opens it, and none is given to it.
    self::assertNull($this->cockpit->seats->authenticate($tokens['access_token']));
    self::assertSame(401, $this->request('GET', '/work-items/v1/seat', $tokens['access_token'])->status);
    $hash = $seat->tokenHash;
    try {
      $this->cockpit->seats->rotate('rae-claude');
      self::fail('a person\'s seat is given no token');
    }
    catch (CockpitError $refused) {
      self::assertSame('the seat rae-claude is signed in to by an app rae let in, and has no token of its own: the app signs in again instead.', $refused->getMessage());
    }
    $chad = $this->person('chad', 'Chad', TRUE);
    $this->browser->loginUser($chad);
    $this->browser->request('GET', '/agents/rae-claude');
    $this->browser->submitForm('New token');
    self::assertResponseRedirects('/agents/rae-claude');
    $this->browser->followRedirect();
    self::assertStringContainsString('The seat rae-claude is signed in to by an app rae let in', $this->browser->getCrawler()->filter('.flash--error')->text());
    self::assertSame($hash, $this->cockpit->unit->em->getRepository(Seat::class)->findOneBy(['name' => 'rae-claude'])?->tokenHash);
  }

  /**
   * The connector reaches what its person reaches, from the next request.
   */
  public function testConnectorReachesWhatItsPersonReaches(): void {
    $demo = Demo::fill($this->cockpit);
    $second = Demo::second($this->cockpit, $demo['person']);
    $rae = $this->member('rae', 'Rae', 'harbour');
    $access = $this->connected($rae)['access_token'];

    $said = '';
    $reads = [
      ['cockpit_overview', []],
      ['cockpit_check', []],
      ['seat_list', []],
      ['ticket_list', []],
      ['ticket_list', ['project' => 'harbour']],
      ['session_list', []],
      ['request_list', []],
      ['question_list', ['status' => 'all']],
      ['record_list', []],
      ['knowledge_search', ['query' => 'kiosk']],
      ['knowledge_search', ['query' => 'mooring']],
      ['knowledge_search', []],
      ['project_get', []],
    ];
    foreach ($reads as [$tool, $arguments]) {
      [$refused, $text] = $this->tool($access, $tool, $arguments);
      self::assertFalse($refused, $tool . ': ' . $text);
      $said .= strtolower($text);
    }
    $said .= strtolower($this->mcp($access, 'resources/list')->body);
    self::assertStringContainsString('harbour', $said);
    foreach (Demo::SECOND_WORDS as $word) {
      self::assertStringNotContainsString($word, $said, sprintf('"%s" is of the second project', $word));
    }
    // The seats it is shown are its project's: a manager bound to no
    // project is not among them, as a person who is no admin is not shown
    // one on a page either.
    [, $seats] = $this->tool($access, 'seat_list');
    $listed = self::dig(json_decode($seats, TRUE), 'seats');
    self::assertIsArray($listed);
    $names = array_column($listed, 'name');
    self::assertSame(['laptop-runner', 'site-agent'], $names);

    // Named, the other project reads as one the cockpit does not have.
    foreach (['ticket_get' => ['ticket' => $second['ticket']], 'ticket_list' => [], 'spec_list' => []] as $tool => $arguments) {
      self::assertSame([TRUE, 'no project quayside.'], $this->tool($access, $tool, $arguments + ['project' => 'quayside']), $tool);
      self::assertSame([TRUE, 'no project nowhere.'], $this->tool($access, $tool, $arguments + ['project' => 'nowhere']), $tool);
    }
    $read = static fn (string $slug): array => ['uri' => 'cockpit://' . $slug . '/' . $second['document']];
    $theirs = self::body($this->mcp($access, 'resources/read', $read('quayside')));
    $none = self::body($this->mcp($access, 'resources/read', $read('nowhere')));
    self::assertSame(-32002, self::dig($theirs, 'error', 'code'));
    self::assertSame(str_replace('nowhere', 'quayside', self::words(self::dig($none, 'error', 'message'))), self::dig($theirs, 'error', 'message'));

    // Taken out of harbour and let into quayside: so is the connector, at
    // its next request.
    $operator = new Operator();
    // Read again: each request to the kernel leaves the entities it read.
    $rae = $this->cockpit->people->entity('rae');
    $this->cockpit->members->remove($this->cockpit->projects->bySlug('harbour'), $rae, $operator);
    self::assertSame([TRUE, 'no project harbour.'], $this->tool($access, 'ticket_list', ['project' => 'harbour']));
    [, $overview] = $this->tool($access, 'cockpit_overview');
    self::assertSame([], self::dig(json_decode($overview, TRUE), 'projects'));
    $this->cockpit->members->add($this->cockpit->projects->bySlug('quayside'), $this->cockpit->people->entity('rae'), $operator);
    [$refused, $text] = $this->tool($access, 'ticket_list');
    self::assertFalse($refused, $text);
    self::assertStringContainsString('MOOR-', $text);

    // Only an admin's connector adds a project.
    self::assertSame([TRUE, 'an admin adds a project, and rae, whose app this seat is, is no admin.'], $this->tool($access, 'project_create', ['slug' => 'pier']));
    self::assertNull($this->cockpit->projects->find('pier'));
    $admin = $this->connected($this->cockpit->people->entity('chad'))['access_token'];
    [$refused, $text] = $this->tool($admin, 'project_create', ['slug' => 'pier']);
    self::assertFalse($refused, $text);
    self::assertNotNull($this->cockpit->projects->find('pier'));
  }

  /**
   * What the connector does is its seat's deed; its token opens /mcp only.
   */
  public function testConnectorsDeedsAreItsSeats(): void {
    $demo = Demo::fill($this->cockpit);
    $second = Demo::second($this->cockpit, $demo['person']);
    $kit = $this->member('kit', 'Kit', 'quayside');
    $access = $this->connected($kit)['access_token'];
    $seat = $this->seatsOf($kit)[0];

    [$refused, $text] = $this->tool($access, 'ticket_move', [
      'project' => 'quayside',
      'ticket' => 'MOOR-2',
      'to' => 'backlog',
    ]);
    self::assertFalse($refused, $text);
    $history = $this->cockpit->tickets->history($second['project'], 'MOOR-2');
    self::assertSame([$seat->name, 'moved'], self::pick(end($history), 'actor', 'kind'));

    [$refused, $text] = $this->tool($access, 'question_answer', [
      'question' => $second['question'],
      'answer' => 'Laminate them.',
    ]);
    self::assertFalse($refused, $text);
    self::assertSame([$seat->name, FALSE], self::pick(json_decode($text, TRUE), 'answered_by', 'by_person'));

    [$refused, $text] = $this->tool($access, 'request_answer', [
      'request' => $second['request'],
      'answers' => ['Leave the till'],
    ]);
    self::assertFalse($refused, $text);
    self::assertSame([$seat->name, FALSE], self::pick(json_decode($text, TRUE), 'answered_by', 'by_person'));

    [$refused, $text] = $this->tool($access, 'spec_save', [
      'project' => 'quayside',
      'spec' => $second['spec'],
      'body' => 'Passes are laminated.',
      'note' => 'Laminated',
    ]);
    self::assertFalse($refused, $text);
    $revisions = self::dig($this->cockpit->specs->get($second['project'], $second['spec']), 'revisions');
    self::assertIsArray($revisions);
    self::assertSame([$seat->name, FALSE], self::pick($revisions[0], 'author', 'by_person'), 'the latest revision');

    // Where only a person answers, the connector does not, as no seat does.
    $later = $this->cockpit->sessions->request($second['seat'], $second['session'], [
      'kind' => 'approval',
      'tool' => 'Bash',
      'summary' => 'restock',
    ]);
    $strict = new Sessions($this->cockpit->unit, $this->cockpit->answers, TRUE, 20);
    try {
      // Read again: each request to the kernel leaves the entities it read.
      $strict->answer(self::whole($later['id']), ['decision' => 'allow'], $this->seatsOf($kit)[0]);
      self::fail('a person\'s seat does not answer where only a person does');
    }
    catch (CockpitError $refused) {
      self::assertSame([403, 'here only a person signed in answers a session\'s request'], [
        $refused->status,
        substr($refused->getMessage(), 0, 56),
      ]);
    }

    foreach (['/work-items/v1/seat', '/work-items/v1/items'] as $path) {
      self::assertSame(401, $this->request('GET', $path, $access, NULL, ['x-cockpit-project' => 'quayside'])->status, $path);
    }
  }

  /**
   * The person sees their connections and ends one.
   *
   * Ending the seat ends them all; each is in the people's log, and no page
   * holds a secret.
   */
  public function testPersonSeesAndEndsConnections(): void {
    $this->project();
    $rae = $this->member('rae', 'Rae');
    $hosted = $this->connected($rae);
    $code = $this->connected($rae, ClientDocuments::CLAUDE_CODE, 'http://localhost:3118/callback');
    $this->mcp($code['access_token'], 'ping');
    $secrets = [$hosted['access_token'], $hosted['refresh_token'], $code['access_token'], $code['refresh_token']];
    $spare = $this->letIn($rae);
    $secrets[] = $spare['code'];
    $this->redeem($spare);

    $this->browser->loginUser($rae);
    $crawler = $this->browser->request('GET', '/account');
    $rows = $crawler->filter('#connections tbody tr');
    self::assertCount(3, $rows);
    $listed = $rows->each(static fn ($row): string => $row->text());
    self::assertStringContainsString('claude.ai calls itself “Claude Code”', $listed[1]);
    self::assertStringContainsString('rae-claude-code', $listed[1]);
    self::assertStringContainsString('just now', $listed[1]);
    self::assertStringContainsString('rae-claude', $listed[0]);
    self::assertStringContainsString('never', $listed[0], 'one not yet used says so');

    $ids = array_map(static fn (Connection $one): int => $one->id, $this->cockpit->connectors->of($rae));
    $end = $crawler->filter(sprintf('form[action="/account/connections/%d/end"]', $ids[1]));
    // The button asks once more before the form is sent.
    self::assertStringStartsWith('End this connection of claude.ai?', (string) $end->filter('button')->attr('data-confirm'));
    $this->browser->submit($end->form());
    self::assertResponseRedirects('/account');
    self::assertSame(401, $this->mcp($code['access_token'], 'ping')->status);
    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->renew($code['refresh_token'], ClientDocuments::CLAUDE_CODE)));
    self::assertSame(200, $this->mcp($hosted['access_token'], 'ping')->status, 'the others go on');
    self::assertCount(2, $this->browser->request('GET', '/account')->filter('#connections tbody tr'));

    // Another person's is not there for them, and is not ended.
    $kit = $this->member('kit', 'Kit');
    $this->browser->loginUser($kit);
    $token = $this->browser->request('GET', '/account')->filter('#account input[name="_token"]')->attr('value');
    $this->browser->request('POST', sprintf('/account/connections/%d/end', $ids[2]), ['_token' => $token]);
    self::assertResponseStatusCodeSame(404);
    self::assertSame(200, $this->mcp($hosted['access_token'], 'ping')->status);

    // Ending the seat on its page ends every connection of it.
    $this->browser->loginUser($this->person('chad', 'Chad', TRUE));
    $this->browser->request('GET', '/agents/rae-claude/remove');
    $this->browser->submitForm('Remove it');
    self::assertSame(401, $this->mcp($hosted['access_token'], 'ping')->status);
    self::assertSame([400, 'invalid_grant', FALSE], self::refusal($this->renew($hosted['refresh_token'])));
    self::assertSame([], $this->cockpit->connectors->of($rae));

    // The people's log has each yes and the end, with who and which app.
    $entries = $this->cockpit->unit->em->getRepository(PersonLog::class)->findBy(['aboutName' => 'rae'], ['id' => 'ASC']);
    $kinds = array_map(static fn (PersonLog $one): string => $one->kind, $entries);
    self::assertSame([
      PersonLog::LET_IN,
      PersonLog::CONNECTED,
      PersonLog::CONNECTED,
      PersonLog::CONNECTED,
      PersonLog::DISCONNECTED,
    ], $kinds);
    self::assertSame(['Rae', '“Claude Code” from claude.ai, in the seat rae-claude-code'], [
      $entries[4]->actor,
      $entries[4]->body,
    ]);
    $this->browser->loginUser($rae);
    $activity = $this->browser->request('GET', '/activity?log=people')->filter('#activity')->text();
    self::assertStringContainsString('Rae (person) let an app in: “Claude” from claude.ai, in the seat rae-claude', $activity);
    self::assertStringContainsString('Rae (person) ended a connection: “Claude Code” from claude.ai, in the seat rae-claude-code', $activity);

    // No entry, no page and no row holds a token or a code.
    $pages = $activity . $this->browser->request('GET', '/account')->html();
    $this->browser->loginUser($this->cockpit->people->entity('chad'));
    $pages .= $this->browser->request('GET', '/agents/rae-claude-code')->html();
    $connection = $this->cockpit->unit->em->getConnection();
    $rows = (string) json_encode([
      $connection->fetchAllAssociative('SELECT * FROM person_log'),
      $connection->fetchAllAssociative('SELECT * FROM connections'),
      $connection->fetchAllAssociative('SELECT * FROM seats'),
    ]);
    foreach ($secrets as $secret) {
      self::assertStringNotContainsString($secret, $pages);
      self::assertStringNotContainsString($secret, $rows);
    }
  }

}
