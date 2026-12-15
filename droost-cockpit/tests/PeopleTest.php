<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cli\Users;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\User;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Passwords on a page: a person changes their own, an admin resets one.
 */
final class PeopleTest extends CockpitTestCase {

  /**
   * The passwords this run of the tests made, by what each is called.
   *
   * @var array<string, string>
   */
  private static array $secrets = [];

  /**
   * A person changes their password on their own page, reached by their name.
   */
  public function testPersonChangesTheirOwnPassword(): void {
    $pat = $this->someone('pat', 'Pat Lee', self::secret('first'));
    $this->signIn('pat', self::secret('first'));

    $crawler = $this->browser->request('GET', '/');
    $name = $crawler->filter('.topbar .user-menu a')->first();
    self::assertSame('Pat Lee', trim($name->text()));
    $this->browser->click($name->link());
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('h1', 'Your account');

    $this->browser->submitForm('Change the password', [
      'current' => self::secret('first'),
      'new' => self::secret('second'),
      'again' => self::secret('second'),
    ]);
    self::assertResponseRedirects('/account');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--success', 'Your password is changed');
    self::assertTrue($this->opens($pat, self::secret('second')));
    self::assertFalse($this->opens($pat, self::secret('first')));
    self::assertSame(1, $this->rows('person_log'));

    // From then on the new one signs them in, and the old one does not.
    $this->browser->getCookieJar()->clear();
    $this->signIn('pat', self::secret('first'), FALSE);
    $this->browser->request('GET', '/');
    self::assertResponseRedirects('/login');
    $this->signIn('pat', self::secret('second'));
    $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
  }

  /**
   * A change is refused with its reason, and then nothing has changed.
   */
  public function testChangeIsRefusedAndSaysWhy(): void {
    $pat = $this->someone('pat', 'Pat Lee', self::secret('first'));
    $this->signIn('pat', self::secret('first'));
    $had = self::secret('first');
    $wanted = self::secret('second');
    $brief = self::secret('brief', 5);
    $refused = [
      'That is not the password you have.' => [self::secret('guess'), $wanted, $wanted],
      'The two new passwords are not the same.' => [$had, $wanted, self::secret('third')],
      'A password is at least 8 characters.' => [$had, $brief, $brief],
    ];
    foreach ($refused as $why => [$current, $new, $again]) {
      $this->browser->request('GET', '/account');
      $this->browser->submitForm('Change the password', ['current' => $current, 'new' => $new, 'again' => $again]);
      self::assertResponseRedirects('/account');
      $this->browser->followRedirect();
      self::assertSelectorTextContains('.flash--error', $why);
      self::assertSelectorNotExists('.flash--success');
      self::assertTrue($this->opens($pat, self::secret('first')), 'the password they had still signs them in after: ' . $why);
      self::assertFalse($this->opens($pat, $new));
      self::assertSame(0, $this->rows('person_log'), 'nothing is logged after: ' . $why);
    }
    // They are still signed in, and the password they had opens a new one.
    $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    $this->browser->getCookieJar()->clear();
    $this->signIn('pat', self::secret('first'));
  }

  /**
   * The browser that changed the password stays in; any other is signed out.
   */
  public function testChangingSignsOutTheirOtherBrowsers(): void {
    $this->someone('pat', 'Pat Lee', self::secret('first'));
    $this->signIn('pat', self::secret('first'));
    $other = $this->leaveBrowser();
    $this->signIn('pat', self::secret('first'));
    $here = $this->leaveBrowser();

    // Both browsers are signed in before the change.
    $this->enterBrowser($other);
    $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    $this->enterBrowser($here);
    $this->browser->request('GET', '/account');
    self::assertResponseIsSuccessful();

    $this->browser->submitForm('Change the password', [
      'current' => self::secret('first'),
      'new' => self::secret('second'),
      'again' => self::secret('second'),
    ]);
    self::assertResponseRedirects('/account');
    $this->browser->followRedirect();
    self::assertResponseIsSuccessful();
    $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.user-menu', 'Pat Lee');

    $this->enterBrowser($other);
    $this->browser->request('GET', '/');
    self::assertResponseRedirects('/login');
  }

  /**
   * An admin sees everyone who can sign in, and nobody else has the link.
   */
  public function testAdminListsEveryoneWhoSignsIn(): void {
    $chad = $this->someone('chad', 'Chad', self::secret('first'), TRUE);
    $pat = $this->someone('pat', 'Pat Lee', self::secret('second'));
    $pat->lastLoginAt = new \DateTimeImmutable('2026-11-30 09:15:00', new \DateTimeZone('UTC'));
    $this->cockpit->unit->em->flush();
    $this->browser->loginUser($chad);

    $crawler = $this->browser->request('GET', '/');
    $link = $crawler->filter('.topbar .nav__link')->reduce(static fn ($a): bool => trim($a->text()) === 'People');
    self::assertCount(1, $link);
    $crawler = $this->browser->click($link->link());
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('h1', 'People');

    $rows = $crawler->filter('#people tbody tr')->each(static fn ($row): array => $row->filter('td')->each(static fn ($cell): string => (string) preg_replace('/\s+/', ' ', trim($cell->text()))));
    // Their name, the name they sign in with, whether they are an admin,
    // the projects they are in, when they last signed in, and the button.
    self::assertSame([
      ['Chad signs in as chad admin', 'every project', 'never', 'Your account'],
      ['Pat Lee signs in as pat', 'none yet', $rows[1][2] ?? '', 'Reset password'],
    ], $rows);
    self::assertNotSame('never', $rows[1][2]);
    self::assertSame('2026-11-30 09:15 UTC', $crawler->filter('#people tbody tr')->eq(1)->filter('td')->eq(2)->attr('title'));

    // Someone who is not an admin has no such link.
    $this->browser->loginUser($pat);
    $crawler = $this->browser->request('GET', '/');
    self::assertResponseIsSuccessful();
    self::assertNotContains('People', $crawler->filter('.topbar .nav__label')->each(static fn ($label): string => $label->text()));
  }

  /**
   * An admin resets a password: the cockpit makes it and shows it once.
   */
  public function testAdminResetsPasswordAndItIsShownOnce(): void {
    $chad = $this->someone('chad', 'Chad', self::secret('first'), TRUE);
    $pat = $this->someone('pat', 'Pat Lee', self::secret('second'));
    $this->browser->loginUser($chad);

    $crawler = $this->browser->request('GET', '/people');
    $button = $crawler->filter('form[action="/people/pat/password"] button');
    self::assertStringContainsString('Pat Lee (pat)', (string) $button->attr('data-confirm'), 'the question names the person');
    $crawler = $this->browser->submit($button->form());
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.flash--notice', 'shown this once');
    $password = $crawler->filter('#password')->text();
    self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $password);
    self::assertSelectorExists('button[data-copy="#password"]');

    self::assertTrue($this->opens($pat, $password), 'the password the cockpit made is theirs');
    self::assertFalse($this->opens($pat, self::secret('second')), 'the one they had is not');
    $this->browser->getCookieJar()->clear();
    $this->signIn('pat', $password);
    $this->browser->getCookieJar()->clear();
    $this->signIn('pat', self::secret('second'), FALSE);

    // No page asked for afterwards shows it.
    $this->browser->getCookieJar()->clear();
    $this->browser->loginUser($chad);
    foreach (['/people', '/activity?log=people', '/activity', '/account', '/'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseIsSuccessful();
      self::assertStringNotContainsString($password, (string) $this->browser->getResponse()->getContent(), $path . ' does not show the password');
    }
    // The database holds only its hash.
    $connection = $this->cockpit->unit->em->getConnection();
    $kept = $connection->fetchOne("SELECT password FROM users WHERE username = 'pat'");
    self::assertIsString($kept);
    self::assertNotSame('', $kept);
    self::assertNotSame($password, $kept);
    self::assertTrue(password_verify($password, $kept));
    foreach (['users', 'person_log'] as $table) {
      self::assertStringNotContainsString($password, (string) json_encode($connection->fetchAllAssociative('SELECT * FROM ' . $table)), $table . ' does not hold the password');
    }
  }

  /**
   * A person whose password was reset is signed out wherever they were.
   */
  public function testResetSignsThePersonOut(): void {
    $chad = $this->someone('chad', 'Chad', self::secret('first'), TRUE);
    $this->someone('pat', 'Pat Lee', self::secret('second'));
    $this->signIn('pat', self::secret('second'));
    $laptop = $this->leaveBrowser();
    $this->signIn('pat', self::secret('second'));
    $phone = $this->leaveBrowser();
    foreach ([$laptop, $phone] as $browser) {
      $this->enterBrowser($browser);
      $this->browser->request('GET', '/');
      self::assertResponseIsSuccessful();
    }

    $this->enterBrowser([]);
    $this->browser->loginUser($chad);
    $this->browser->request('POST', '/people/pat/password', ['_token' => $this->formToken('/people')]);
    self::assertResponseIsSuccessful();
    // The admin who reset it is still signed in.
    $this->browser->request('GET', '/people');
    self::assertResponseIsSuccessful();

    foreach ([$laptop, $phone] as $browser) {
      $this->enterBrowser($browser);
      $this->browser->request('GET', '/');
      self::assertResponseRedirects('/login');
    }
  }

  /**
   * Someone who is not an admin gets a 403, and no password changes.
   */
  public function testOnlyAnAdminSeesPeopleOrResets(): void {
    $pat = $this->someone('pat', 'Pat Lee', self::secret('second'));
    $guest = $this->someone('guest', 'Guest', self::secret('first'));
    $before = $pat->password;
    $this->browser->loginUser($guest);

    $this->browser->request('GET', '/people');
    self::assertResponseStatusCodeSame(403);

    // The form's token is a good one of their own session, so what refuses
    // them is that they are not an admin.
    $this->browser->request('GET', '/account');
    $session = $this->browser->getRequest()->getSession();
    $session->set('_csrf/people', self::secret('token'));
    $session->save();
    $this->browser->request('POST', '/people/pat/password', ['_token' => self::secret('token')]);
    self::assertResponseStatusCodeSame(403);

    self::assertSame($before, $this->cockpit->unit->em->getConnection()->fetchOne("SELECT password FROM users WHERE username = 'pat'"));
    self::assertTrue($this->opens($pat, self::secret('second')));
    self::assertSame(0, $this->rows('person_log'));

    // The rule is the cockpit's own, whatever asks.
    try {
      $this->cockpit->people->reset('pat', $guest);
      self::fail('someone who is not an admin reset a password');
    }
    catch (CockpitError $refused) {
      self::assertSame(403, $refused->status);
    }
    self::assertTrue($this->opens($pat, self::secret('second')));
  }

  /**
   * An admin's own password is changed on their account page, not reset.
   */
  public function testAdminDoesNotResetTheirOwn(): void {
    $chad = $this->someone('chad', 'Chad', self::secret('first'), TRUE);
    $this->someone('pat', 'Pat Lee', self::secret('second'));
    $this->browser->loginUser($chad);

    $crawler = $this->browser->request('GET', '/people');
    self::assertCount(0, $crawler->filter('form[action="/people/chad/password"]'), 'their own row has no button');
    $token = $this->formToken('/people');

    $this->browser->request('POST', '/people/chad/password', ['_token' => $token]);
    self::assertResponseRedirects('/people');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', 'Your own password is changed on your account page, which asks for the one you have.');
    self::assertTrue($this->opens($chad, self::secret('first')));
    self::assertSame(0, $this->rows('person_log'));

    $this->browser->request('POST', '/people/nobody/password', ['_token' => $token]);
    self::assertResponseStatusCodeSame(404);
    self::assertSame(0, $this->rows('person_log'));

    // A form that is not the page's own is refused before anything else.
    $this->browser->request('POST', '/people/pat/password', ['_token' => self::secret('other token')]);
    self::assertResponseStatusCodeSame(403);
    self::assertSame(0, $this->rows('person_log'));
  }

  /**
   * Each change and each reset is an entry everyone signed in can read.
   */
  public function testPasswordChangesAreInThePeopleLog(): void {
    $chad = $this->someone('chad', 'Chad', self::secret('first'), TRUE);
    $pat = $this->someone('pat', 'Pat Lee', self::secret('second'));
    $lee = $this->someone('lee', 'Lee', self::secret('old'));

    $this->browser->loginUser($pat);
    $this->browser->request('GET', '/account');
    $this->browser->submitForm('Change the password', [
      'current' => self::secret('second'),
      'new' => self::secret('new'),
      'again' => self::secret('new'),
    ]);
    self::assertResponseRedirects('/account');
    $this->browser->loginUser($chad);
    $crawler = $this->browser->request('POST', '/people/lee/password', ['_token' => $this->formToken('/people')]);
    self::assertResponseIsSuccessful();
    $made = $crawler->filter('#password')->text();

    // Lee is not an admin, and reads what was done to their own sign-in.
    $this->browser->getCookieJar()->clear();
    $this->signIn('lee', $made);
    $crawler = $this->browser->request('GET', '/activity');
    $tab = $crawler->filter('.tabs__tab')->reduce(static fn ($a): bool => trim($a->text()) === 'People');
    self::assertCount(1, $tab);
    $crawler = $this->browser->click($tab->link());
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('.tabs__tab.is-active', 'People');
    self::assertSelectorNotExists('#project');

    $entries = $crawler->filter('#activity .timeline__item')->each(static fn ($entry): array => [
      (string) preg_replace('/\s+/', ' ', trim($entry->filter('.timeline__actor')->text())),
      (string) preg_replace('/\s+/', ' ', trim($entry->filter('.timeline__body')->text())),
    ]);
    self::assertSame([
      ['Chad (person)', 'reset the password of lee'],
      ['Pat Lee (person)', 'changed their own password · signs in as pat'],
    ], $entries);
    foreach ($crawler->filter('#activity .timeline__time')->each(static fn ($time): string => (string) $time->attr('title')) as $when) {
      self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d UTC$/', $when);
    }

    // Neither the page nor the log's rows hold a password or a hash.
    $connection = $this->cockpit->unit->em->getConnection();
    $rows = (string) json_encode($connection->fetchAllAssociative('SELECT * FROM person_log'));
    $page = (string) $this->browser->getResponse()->getContent();
    $secrets = [self::secret('second'), self::secret('new'), self::secret('old'), $made];
    foreach ($connection->fetchFirstColumn('SELECT password FROM users') as $hash) {
      $secrets[] = self::words($hash);
    }
    foreach ($secrets as $secret) {
      self::assertStringNotContainsString($secret, $page);
      self::assertStringNotContainsString($secret, $rows);
      self::assertStringNotContainsString(trim((string) json_encode($secret), '"'), $rows);
    }
    self::assertSame(2, $this->rows('person_log'));
    $kept = $connection->fetchAllAssociative('SELECT actor, kind, about_name, user_id, about_id FROM person_log ORDER BY id');
    self::assertSame([
      ['actor' => 'Pat Lee', 'kind' => 'changed', 'about_name' => 'pat', 'user_id' => $pat->id, 'about_id' => $pat->id],
      ['actor' => 'Chad', 'kind' => 'reset', 'about_name' => 'lee', 'user_id' => $chad->id, 'about_id' => $lee->id],
    ], $kept);
  }

  /**
   * A password set at the command line is in the same log, as the operator's.
   */
  public function testCommandLinePasswordIsInTheSameLog(): void {
    $chad = $this->someone('chad', 'Chad', self::secret('first'), TRUE);
    $this->cockpit->people->set('chad', self::secret('second'), new Operator());

    $this->browser->loginUser($chad);
    $crawler = $this->browser->request('GET', '/activity?log=people');
    self::assertResponseIsSuccessful();
    self::assertSame('operator', trim($crawler->filter('#activity .timeline__actor')->text()));
    self::assertStringContainsString('set the password of chad at the command line', (string) preg_replace('/\s+/', ' ', $crawler->filter('#activity .timeline__body')->text()));
  }

  /**
   * A password made when the tests run: the same one each time for a name.
   *
   * No password is written in this file.
   */
  private static function secret(string $called, int $length = 16): string {
    return self::$secrets[$called] ??= substr(bin2hex(random_bytes(16)), 0, $length);
  }

  /**
   * A person with a password, added as the command adds one.
   */
  private function someone(string $username, string $name, string $password, bool $admin = FALSE): User {
    return self::service(Users::class)->add($username, $password, $name, $admin);
  }

  /**
   * Whether a password is the one a person signs in with.
   */
  private function opens(User $person, string $password): bool {
    // Read again: the browser's requests leave the test's entities behind.
    $now = $this->cockpit->people->entity($person->username);
    $this->cockpit->unit->em->refresh($now);
    return self::service(UserPasswordHasherInterface::class)->isPasswordValid($now, $password);
  }

  /**
   * Signs in through the sign-in page, or tries to.
   */
  private function signIn(string $username, string $password, bool $expected = TRUE): void {
    $this->browser->request('GET', '/login');
    $this->browser->submitForm('Sign in', ['_username' => $username, '_password' => $password]);
    self::assertResponseRedirects($expected ? '/' : '/login');
  }

  /**
   * Takes the browser's cookies away, as if another browser were opened.
   *
   * @return list<\Symfony\Component\BrowserKit\Cookie>
   *   The cookies of the browser that was left, to come back to it.
   */
  private function leaveBrowser(): array {
    $cookies = array_values($this->browser->getCookieJar()->all());
    self::assertNotSame([], $cookies);
    $this->browser->getCookieJar()->clear();
    return $cookies;
  }

  /**
   * Goes back to a browser that was left, by its cookies.
   *
   * @param list<\Symfony\Component\BrowserKit\Cookie> $cookies
   *   What leaveBrowser() answered; none for a browser never used.
   */
  private function enterBrowser(array $cookies): void {
    $jar = $this->browser->getCookieJar();
    $jar->clear();
    foreach ($cookies as $cookie) {
      $jar->set(new Cookie($cookie->getName(), $cookie->getValue(), NULL, $cookie->getPath(), $cookie->getDomain()));
    }
  }

  /**
   * The token of the first form on a page.
   */
  private function formToken(string $path): string {
    return (string) $this->browser->request('GET', $path)->filter('main form input[name=_token]')->first()->attr('value');
  }

}
