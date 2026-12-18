<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Tests\Support\ClientDocuments;
use Droost\Cockpit\Tests\Support\Demo;

/**
 * The two findings of a code scan, each held: one fixed, one a false alarm.
 *
 * A form may name the page to go back to (`_back`), and the cockpit goes
 * there only when it is a path of its own. And the ticket form, which the
 * scan took for a way to make the cockpit ask for an address, asks for
 * none.
 */
final class BackTest extends CockpitTestCase {

  /**
   * Another site, named outright.
   */
  private const ELSEWHERE = [
    '//evil.example',
    '//evil.example/path',
    '/\\evil.example',
    '\\\\evil.example',
    'https://evil.example',
    'http://evil.example',
    'evil.example/path',
    'javascript:alert(1)',
  ];

  /**
   * A path with a control character, which a browser may take out.
   */
  private const CONTROL = [
    "/\t/evil.example",
    "/\n/evil.example",
    "/\r/evil.example",
    "/\r\n/evil.example",
    "/\0/evil.example",
    "/\v/evil.example",
    "/\x7f/evil.example",
    "/todo\t",
    "/todo?all=1\n",
    "/\x1f",
  ];

  /**
   * The same characters, a slash and a backslash, written with a percent.
   */
  private const ENCODED = [
    '/%2f%2fevil.example',
    '/%2F/evil.example',
    '/%5cevil.example',
    '/%5Cevil.example',
    '/%09/evil.example',
    '/%0a/evil.example',
    '/%0D/evil.example',
    '/%00',
    '/%7f',
    '/%7F',
    '/todo?to=%2f%2fevil.example',
  ];

  /**
   * A to-do's "Cross off" form, which ends in back(): its path and token.
   *
   * @return array{string, string}
   *   The form's address and its token, for a member who is signed in.
   */
  private function form(): array {
    $project = $this->project();
    $rae = $this->member('rae', 'Rae');
    $id = self::whole($this->cockpit->todos->add($project, 'Renew it', '', '', [], $this->agent($project))['id']);
    $this->browser->loginUser($rae);
    $token = (string) $this->browser->request('GET', '/todo')->filter('#todo-' . $id . ' form input[name=_token]')->attr('value');
    self::assertNotSame('', $token);
    return ['/todo/' . $id . '/done', $token];
  }

  /**
   * Where the form's answer goes for a `_back`.
   */
  private function goes(string $path, string $token, string $back): string {
    $this->browser->request('POST', $path, ['_token' => $token, '_back' => $back]);
    self::assertResponseStatusCodeSame(303, 'for ' . json_encode($back));
    return (string) $this->browser->getResponse()->headers->get('Location');
  }

  /**
   * A `_back` that names another site outright goes to the named route.
   */
  public function testAnotherSiteIsNeverWhereFormGoesBackTo(): void {
    [$path, $token] = $this->form();

    foreach (self::ELSEWHERE as $back) {
      self::assertSame('/todo', $this->goes($path, $token, $back), 'for ' . json_encode($back));
    }
  }

  /**
   * A path with a control character goes to the named route.
   *
   * A browser takes a tab and a newline out of an address before it reads
   * it, so `/<tab>/host` is `//host` there: another site.
   */
  public function testPathWithControlCharacterGoesToTheNamedRoute(): void {
    [$path, $token] = $this->form();

    foreach (self::CONTROL as $back) {
      self::assertSame('/todo', $this->goes($path, $token, $back), 'for ' . json_encode($back));
    }
  }

  /**
   * A slash, a backslash or a control character with a percent sign, too.
   */
  public function testPathWithEncodedSlashOrControlCharacterGoesToTheNamedRoute(): void {
    [$path, $token] = $this->form();

    foreach (self::ENCODED as $back) {
      self::assertSame('/todo', $this->goes($path, $token, $back), 'for ' . json_encode($back));
    }
  }

  /**
   * Whatever is sent, the answer's address is a path of the cockpit.
   */
  public function testAnswerIsAlwaysPathOfTheCockpit(): void {
    [$path, $token] = $this->form();
    $sent = [...self::ELSEWHERE, ...self::CONTROL, ...self::ENCODED];

    foreach ($sent as $back) {
      $to = $this->goes($path, $token, $back);
      self::assertMatchesRegularExpression('#^/(?![/\\\\])[^\x00-\x1f\x7f]*$#', $to, 'for ' . json_encode($back));
    }
    // With no `_back` at all.
    $this->browser->request('POST', $path, ['_token' => $token]);
    self::assertResponseRedirects('/todo');
  }

  /**
   * A plain path of the cockpit is where the form goes back to.
   */
  public function testPlainPathOfTheCockpitIsWhereTheFormGoesBackTo(): void {
    [$path, $token] = $this->form();

    foreach (['/todo?all=1', '/questions', '/', '/p/demo/tickets/TICKET-1?tab=diff#log', '/todo?q=a%20b&x=50%25'] as $back) {
      self::assertSame($back, $this->goes($path, $token, $back));
    }
  }

  /**
   * The ticket form asks no address for anything, whatever it is given.
   */
  public function testTicketFormMakesNoOutgoingRequest(): void {
    $demo = Demo::fill($this->cockpit);
    $this->browser->loginUser($demo['person']);
    $documents = self::service(ClientDocuments::class);
    $address = 'http://169.254.169.254/latest/meta-data/';
    $new = '/p/harbour/tickets/new';

    $form = $this->browser->request('GET', $new . '?spec=' . rawurlencode($address));
    self::assertResponseIsSuccessful();
    self::assertCount(1, $form->filter('select#spec'));
    self::assertCount(0, $form->filter('select#spec option[selected]'), 'an address chooses no spec');
    $token = (string) $form->filter('form input[name=_token]')->attr('value');

    // An address as the spec: no such spec, and nothing is filed.
    $before = $this->everything();
    $fields = [
      '_token' => $token,
      'title' => $address,
      'type' => 'bug',
      'body' => $address,
      'priority' => '0',
      'spec' => $address,
      'waits_on' => $address,
    ];
    $refused = $this->browser->request('POST', $new . '?spec=' . rawurlencode($address), $fields);
    self::assertResponseIsSuccessful();
    self::assertStringContainsString('No spec ' . $address, $refused->filter('body')->text());
    self::assertSame($before, $this->everything());

    // With no spec the ticket is filed, and the address is only its words.
    $tickets = $this->rows('tickets');
    $this->browser->request('POST', $new, ['spec' => '', 'waits_on' => ''] + $fields);
    self::assertSame($tickets + 1, $this->rows('tickets'));

    self::assertSame([], $documents->asked, 'the ticket form asked the network for something');
  }

  /**
   * Only Connectors and Jira can ask the network; the ticket form cannot.
   *
   * Jira asks the site its account names in the cockpit's environment, and
   * nothing a form, a tool or a command gives it.
   */
  public function testOnlyConnectorsNamesAnHttpClient(): void {
    $src = dirname(__DIR__) . '/src';
    $names = [];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
      if ($file instanceof \SplFileInfo && $file->getExtension() === 'php' && preg_match('/HttpClient|curl_|fsockopen|stream_socket_client/', (string) file_get_contents($file->getPathname())) === 1) {
        $names[] = substr($file->getPathname(), strlen($src) + 1);
      }
    }
    sort($names);
    self::assertSame(['Domain/Connectors.php', 'Domain/Jira.php'], $names);

    foreach (['Controller/TicketController.php', 'Domain/Tickets.php', 'Domain/Specs.php'] as $file) {
      self::assertDoesNotMatchRegularExpression('/Connectors|HttpClient/', (string) file_get_contents($src . '/' . $file), $file);
    }
  }

}
