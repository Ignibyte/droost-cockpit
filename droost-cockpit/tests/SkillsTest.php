<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Cli\ProjectSync;
use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\ClaudeFiles;
use Droost\Cockpit\Domain\DocumentEdits;
use Droost\Cockpit\Domain\Operator;
use Droost\Cockpit\Entity\DocumentEdit;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Mcp\Tools;
use Droost\Cockpit\Tests\Support\ClaudeProject;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A project's Skills page (TICKET-90).
 *
 * What an agent is told in the project (its AGENTS.md and CLAUDE.md, with a
 * person's edit of each kept by the cockpit and written into no checkout),
 * its hooks, and its skills and commands.
 */
final class SkillsTest extends CockpitTestCase {

  use Checkout;

  /**
   * The project `demo` with Chad in it, signed in.
   *
   * @param array<string, string> $documents
   *   The documents the project has sent, path => text.
   *
   * @return int
   *   The project's id.
   */
  private function scene(array $documents): int {
    $id = $this->project();
    foreach ($documents as $path => $text) {
      $this->cockpit->knowledge->putDocument($id, $path, $text);
    }
    $this->browser->loginUser($this->member());
    return $id;
  }

  /**
   * The project `demo`, as the cockpit holds it now.
   *
   * Read again each time: a request ends what the test held before it.
   */
  private function in(): Project {
    return $this->cockpit->projects->bySlug('demo');
  }

  /**
   * A person, as the cockpit holds them now.
   */
  private function who(string $username): User {
    return $this->cockpit->people->entity($username);
  }

  /**
   * The rule of edits.
   */
  private static function edits(): DocumentEdits {
    return self::service(DocumentEdits::class);
  }

  /**
   * The Skills page of `demo`.
   */
  private function skills(): Crawler {
    $crawler = $this->browser->request('GET', '/p/demo/skills');
    self::assertResponseIsSuccessful();
    return $crawler;
  }

  /**
   * What a file's box holds on the page that was last answered, as sent.
   *
   * Read from the page's own text and not from a parsed tree: a browser
   * drops one line break after the tag, and the page writes one there.
   */
  private function box(string $anchor): string {
    $html = (string) $this->browser->getResponse()->getContent();
    self::assertSame(1, preg_match('#<textarea[^>]* id="' . preg_quote($anchor, '#') . '-body"[^>]*>(.*?)</textarea>#s', $html, $m), 'the page has the box of ' . $anchor);
    self::assertStringStartsWith("\n", $m[1], 'a line break stands after the tag, for the browser to drop');
    return html_entity_decode(substr($m[1], 1), ENT_QUOTES | ENT_HTML5);
  }

  /**
   * Sends the form that saves an edit, as the page's form sends it.
   *
   * @param string $path
   *   The file.
   * @param string $body
   *   What was typed.
   * @param int|null $seen
   *   The newest edit the form was opened with; NULL for the page's own.
   */
  private function save(string $path, string $body, ?int $seen = NULL): void {
    $crawler = $this->skills();
    $form = $crawler->filter('form[action="/p/demo/skills/edit"]')->reduce(static fn (Crawler $form): bool => $form->filter('input[name=path]')->attr('value') === $path);
    $fields = [
      '_token' => (string) $crawler->filter('form[action="/p/demo/skills/edit"] input[name=_token]')->first()->attr('value'),
      'path' => $path,
      'body' => $body,
      'seen' => (string) ($seen ?? ($form->count() === 1 ? (int) $form->filter('input[name=seen]')->attr('value') : 0)),
    ];
    $this->browser->request('POST', '/p/demo/skills/edit', $fields);
  }

  /**
   * What a rule refuses with, as "status message".
   */
  private static function refusal(callable $work): string {
    try {
      $work();
    }
    catch (CockpitError $refused) {
      return $refused->status . ' ' . $refused->getMessage();
    }
    return 'not refused';
  }

  /**
   * The edits a file had, as "author state", the newest first.
   *
   * @return list<string>
   *   Each edit.
   */
  private function states(string $path): array {
    return array_map(static fn (DocumentEdit $edit): string => $edit->author . ' ' . $edit->state, self::edits()->of($this->in(), $path));
  }

  /**
   * Skills is where About was, and `/p/<project>` leads there (AC-1).
   */
  public function testSkillsIsWhereAboutWasAndTheProjectsAddressLeadsThere(): void {
    $this->scene(['AGENTS.md' => ClaudeProject::AGENTS]);
    $this->cockpit->projects->create('other', 'Other');

    $crawler = $this->skills();
    $bar = $crawler->filter('.projectbar .nav__link');
    $names = $bar->each(static fn (Crawler $link): string => trim($link->text()));
    self::assertSame(['Tickets', 'Queue', 'Runs', 'Specs', 'Knowledge', 'Skills', 'Settings'], $names);
    self::assertSame('/p/demo/skills', $bar->eq(5)->attr('href'));
    self::assertSame('page', $bar->eq(5)->attr('aria-current'), 'Skills is the current link on its page');
    self::assertCount(1, $bar->eq(5)->filter('svg.icon--skills'));
    self::assertSelectorTextContains('h1', 'Skills');

    $this->browser->request('GET', '/p/demo');
    self::assertResponseRedirects('/p/demo/skills', 301);

    // To a person who is not in the project, neither address is there.
    foreach (['/p/other', '/p/other/skills', '/p/nowhere', '/p/nowhere/skills'] as $path) {
      $this->browser->request('GET', $path);
      self::assertResponseStatusCodeSame(404, $path);
    }
  }

  /**
   * The two files, as the project last sent them, AGENTS.md first (AC-2).
   */
  public function testPageShowsTheFilesTheProjectSent(): void {
    $id = $this->scene([
      'CLAUDE.md' => ClaudeProject::CLAUDE,
      'AGENTS.md' => ClaudeProject::AGENTS,
      'docs/CLAUDE.md' => 'Nested.',
    ]);

    $crawler = $this->skills();
    self::assertSame(['AGENTS.md', 'CLAUDE.md'], $crawler->filter('#told [data-file]')->each(static fn (Crawler $file): string => (string) $file->attr('data-file')));
    self::assertSame(ClaudeProject::AGENTS, $this->box('file-agents-md'));
    self::assertSame(ClaudeProject::CLAUDE, $this->box('file-claude-md'));
    self::assertStringNotContainsString('Nested.', $crawler->filter('#told')->text(), 'only the two at the root');
    foreach (['#file-agents-md', '#file-claude-md'] as $card) {
      self::assertStringContainsString('as the project sent it', $crawler->filter($card . ' .card__actions')->text());
      self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d UTC$/', (string) $crawler->filter($card . ' .card__actions span[title]')->attr('title'));
      self::assertCount(1, $crawler->filter($card . ' form[action="/p/demo/skills/edit"]'));
    }

    // A project that sent one of them is shown that one.
    $this->cockpit->knowledge->pruneDocuments($id, ['CLAUDE.md']);
    $crawler = $this->skills();
    self::assertSame(['CLAUDE.md'], $crawler->filter('#told [data-file]')->each(static fn (Crawler $file): string => (string) $file->attr('data-file')));
    self::assertCount(0, $crawler->filter('#told-none'));

    // One that sent neither is told so, with the command, and has no form.
    $this->cockpit->knowledge->pruneDocuments($id, []);
    $crawler = $this->skills();
    self::assertCount(0, $crawler->filter('#told [data-file]'));
    self::assertStringContainsString('The project has sent no AGENTS.md and no CLAUDE.md.', $crawler->filter('#told-none')->text());
    self::assertStringContainsString('cockpit project:sync demo', $crawler->filter('#told-none')->text());
    self::assertCount(0, $crawler->filter('main form'), 'no form on the page');
    self::assertCount(0, $crawler->filter('main textarea'));
  }

  /**
   * The hooks of the project's settings, and nothing else of it (AC-4).
   */
  public function testHooksAreListedInTheFilesOrder(): void {
    $id = $this->scene(['AGENTS.md' => ClaudeProject::AGENTS, '.claude/settings.json' => ClaudeProject::settings()]);
    $rows = static fn (Crawler $page): array => $page->filter('#hooks [data-hook]')->each(
      static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text())),
    );

    $crawler = $this->skills();
    self::assertSame([
      ['PreToolUse', 'Bash', 'command', 'scripts/guard.sh'],
      ['PostToolUse', 'everything', 'prompt', 'Was the edit small?'],
      ['Stop', 'everything', 'command', 'scripts/done.sh'],
    ], $rows($crawler));
    $page = (string) $this->browser->getResponse()->getContent();
    foreach (['hidden-value', 'API_KEY_NAME', 'secret-thing', 'permissions'] as $other) {
      self::assertStringNotContainsString($other, $page, 'nothing else of the file is on the page');
    }
    self::assertCount(0, $crawler->filter('#hooks form, #hooks input, #hooks button, #hooks textarea'), 'the list has no form');

    // A file with no hooks lists none and is readable.
    $this->cockpit->knowledge->putDocument($id, ClaudeFiles::SETTINGS, '{"env": {"A": "b"}}');
    $crawler = $this->skills();
    self::assertSame([], $rows($crawler));
    self::assertStringContainsString('The file has no hooks.', $crawler->filter('#hooks')->text());

    // What is not JSON, or not laid out as hooks are, is unreadable: no
    // hook is listed, and the page still answers.
    $unreadable = [
      'not JSON' => '{"hooks": {"Stop": [',
      'a list' => '[1, 2]',
      'hooks that are a list' => '{"hooks": ["Stop"]}',
      'an event that is no list' => '{"hooks": {"Stop": {"hooks": []}}}',
      'a group with no hooks' => '{"hooks": {"Stop": [{"matcher": "Bash"}]}}',
      'a hook with no kind' => '{"hooks": {"PreToolUse": [{"hooks": [{"type": "command", "command": "ok.sh"}]}], "Stop": [{"hooks": [{"command": "x"}]}]}}',
    ];
    foreach ($unreadable as $what => $text) {
      $this->cockpit->knowledge->putDocument($id, ClaudeFiles::SETTINGS, $text);
      $crawler = $this->skills();
      self::assertSame([], $rows($crawler), $what);
      self::assertStringContainsString('.claude/settings.json is unreadable', $crawler->filter('#hooks [data-hooks="unreadable"]')->text(), $what);
      self::assertStringNotContainsString('ok.sh', $crawler->filter('#hooks')->text(), $what . ': no hook of it is listed');
    }

    // A project that sent no such file is told it sent none.
    $this->cockpit->knowledge->pruneDocuments($id, ['AGENTS.md']);
    $crawler = $this->skills();
    self::assertSame([], $rows($crawler));
    self::assertStringContainsString('The project has sent no .claude/settings.json.', $crawler->filter('#hooks')->text());
  }

  /**
   * The project's skills and commands, each a link to its document (AC-5).
   */
  public function testSkillsAndCommandsAreListedWithWhatTheySay(): void {
    $id = $this->scene(ClaudeProject::files() + [
      '.claude/skills/deploy/notes.md' => 'Beside a skill.',
      'docs/commands/x.md' => 'Elsewhere.',
    ]);
    $rows = static fn (Crawler $page, string $which): array => $page->filter($which)->each(static fn (Crawler $row): array => [
      trim($row->filter('td')->eq(0)->text()),
      trim($row->filter('td')->eq(1)->text()),
      (string) $row->filter('td a')->attr('href'),
    ]);

    $crawler = $this->skills();
    self::assertSame([
      ['deploy-site', 'Deploys the site to its test environment.', '/p/demo/documents/.claude/skills/deploy/SKILL.md'],
      ['empty', 'It has no description.', '/p/demo/documents/.claude/skills/empty/SKILL.md'],
      ['plain', 'Plain steps', '/p/demo/documents/.claude/skills/plain/SKILL.md'],
    ], $rows($crawler, '[data-skill]'));
    self::assertSame([
      ['/git:push', 'Push the branch and say where it went.', '/p/demo/documents/.claude/commands/git/push.md'],
      ['/review', 'Reviews a change before it is sent.', '/p/demo/documents/.claude/commands/review.md'],
    ], $rows($crawler, '[data-command]'));
    self::assertCount(0, $crawler->filter('#skills-and-commands form, #skills-and-commands input, #skills-and-commands button'), 'the list has no form');

    // Each link is the document as the project sent it.
    $this->browser->request('GET', '/p/demo/documents/.claude/commands/git/push.md');
    self::assertResponseIsSuccessful();
    self::assertSelectorTextContains('main', 'Push the branch and say where it went.');
    $this->browser->request('GET', '/p/demo/documents/.claude/skills/deploy/SKILL.md');
    self::assertResponseIsSuccessful();

    // A project with neither says so.
    $this->cockpit->knowledge->pruneDocuments($id, ['AGENTS.md']);
    $crawler = $this->skills();
    self::assertStringContainsString('The project has sent no skills.', $crawler->filter('#project-skills')->text());
    self::assertStringContainsString('The project has sent no commands.', $crawler->filter('#project-commands')->text());
  }

  /**
   * A person's edit is kept, shown as a diff, and is not the document (AC-6).
   */
  public function testPersonsEditIsKeptAndTheDocumentIsUnchanged(): void {
    $id = $this->scene(['AGENTS.md' => ClaudeProject::AGENTS, 'CLAUDE.md' => ClaudeProject::CLAUDE]);
    $edited = "# Demo\n\nBuild with great care.\nRun the tests.\nNever push to main.\n";

    // A browser sends each line of a box with a carriage return.
    $this->save('AGENTS.md', str_replace("\n", "\r\n", $edited));
    self::assertResponseRedirects('/p/demo/skills#file-agents-md');
    $crawler = $this->browser->followRedirect();

    $edit = self::edits()->waiting($this->in(), 'AGENTS.md');
    self::assertNotNull($edit);
    self::assertSame(
      [$edited, 'Chad', DocumentEdit::WAITING, hash('sha256', ClaudeProject::AGENTS)],
      [$edit->body, $edit->author, $edit->state, $edit->baseSha],
    );
    self::assertLessThan(60, abs(time() - $edit->savedAt->getTimestamp()));
    self::assertSame(1, $this->rows('document_edits'));

    $card = $crawler->filter('#file-agents-md');
    self::assertStringContainsString('An edit by Chad is not in the project yet.', $card->filter('[data-edit="waiting"]')->text());
    self::assertSame(['Build with great care.', 'Never push to main.'], $card->filter('.diff__line--add .diff__code')->each(static fn (Crawler $line): string => ltrim($line->text(), '+')));
    self::assertSame(['Build with care.'], $card->filter('.diff__line--del .diff__code')->each(static fn (Crawler $line): string => ltrim($line->text(), '-')));
    self::assertSame('cockpit project:edited demo AGENTS.md > AGENTS.md', trim($card->filter('[data-edit="command"]')->text()));
    self::assertSame('/p/demo/skills/edited/AGENTS.md', $card->filter('a[data-edit="download"]')->attr('href'));
    self::assertCount(0, $card->filter('[data-edit="moved"]'));
    self::assertSame($edited, $this->box('file-agents-md'), 'the box holds the edit');
    self::assertCount(0, $crawler->filter('#file-claude-md [data-edit]'), 'the other file has no edit');

    // The project's document is what the project sent: on its page under
    // Knowledge, for a seat's tool, and in a search.
    self::assertSame(ClaudeProject::AGENTS, $this->cockpit->knowledge->document($id, 'AGENTS.md')['body']);
    $this->browser->request('GET', '/p/demo/documents/AGENTS.md');
    self::assertSelectorTextContains('main', 'Build with care.');
    self::assertStringNotContainsString('Never push to main.', (string) $this->browser->getResponse()->getContent());
    $answer = self::service(Server::class)->handle([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'tools/call',
      'params' => ['name' => 'document_read', 'arguments' => ['project' => 'demo', 'path' => 'AGENTS.md']],
    ], $this->agent($id));
    $read = (string) json_encode($answer);
    self::assertStringContainsString('Build with care.', $read);
    self::assertStringNotContainsString('Never push to main', $read);
    self::assertSame([], $this->cockpit->knowledge->search('Never push', $id));
  }

  /**
   * Saving an edit writes nothing to the project's checkout (AC-7).
   */
  public function testSavingWritesNothingToCheckout(): void {
    $dir = $this->folder();
    ClaudeProject::make($dir, $this->folder());
    $listing = static function () use ($dir): array {
      $held = [];
      $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
      foreach ($files as $file) {
        self::assertInstanceOf(\SplFileInfo::class, $file);
        $held[$file->getPathname()] = $file->isFile() ? hash_file('sha256', $file->getPathname()) . ' ' . $file->getMTime() : 'folder';
      }
      ksort($held);
      return $held;
    };
    $was = $_ENV['COCKPIT_PROJECT_DIR'] ?? NULL;
    try {
      self::ensureKernelShutdown();
      $_ENV['COCKPIT_PROJECT_DIR'] = $_SERVER['COCKPIT_PROJECT_DIR'] = $dir;
      $this->browser = static::createClient();
      $this->browser->disableReboot();
      $this->cockpit = self::service(Cockpit::class);
      self::assertSame($dir, self::getContainer()->getParameter('cockpit.project_dir'), 'the cockpit is beside the checkout');
      $this->scene([]);
      self::service(ProjectSync::class)->documents('demo', $dir, new Streams(new BufferedOutput()));
      $before = $listing();
      $bytes = (string) file_get_contents($dir . '/AGENTS.md');

      $this->save('AGENTS.md', ClaudeProject::AGENTS . "A line the page added.\n");
      self::assertResponseRedirects('/p/demo/skills#file-agents-md');
      $this->skills();
      $this->browser->request('GET', '/p/demo/skills/edited/AGENTS.md');
      $this->browser->request('POST', '/p/demo/skills/withdraw', ['path' => 'AGENTS.md', '_token' => $this->formToken()]);
      self::assertResponseRedirects('/p/demo/skills#file-agents-md');

      self::assertSame([DocumentEdit::WITHDRAWN], array_map(static fn (DocumentEdit $edit): string => $edit->state, self::edits()->of($this->in(), 'AGENTS.md')));
      self::assertSame($bytes, file_get_contents($dir . '/AGENTS.md'), 'the file is byte for byte what it was');
      self::assertSame(ClaudeProject::AGENTS, $bytes);
      self::assertSame($before, $listing(), 'no file of the checkout was added, removed or written');
    }
    finally {
      unset($_ENV['COCKPIT_PROJECT_DIR'], $_SERVER['COCKPIT_PROJECT_DIR']);
      if ($was !== NULL) {
        $_ENV['COCKPIT_PROJECT_DIR'] = $_SERVER['COCKPIT_PROJECT_DIR'] = $was;
      }
      self::ensureKernelShutdown();
    }
  }

  /**
   * The token of the page's forms.
   */
  private function formToken(): string {
    return (string) $this->skills()->filter('form[action^="/p/demo/skills/"] input[name=_token]')->first()->attr('value');
  }

  /**
   * The page's link answers the edit's bytes as a file to download (AC-8).
   */
  public function testLinkAnswersTheEditsBytesAsFile(): void {
    $this->scene(['AGENTS.md' => ClaudeProject::AGENTS, 'CLAUDE.md' => ClaudeProject::CLAUDE]);
    // No line end at its end, a tab, and letters outside ASCII.
    $edited = "# Démo\n\n\tBuild with care — always.\n<b>&amp;</b>\nno line end";

    $this->browser->request('GET', '/p/demo/skills/edited/AGENTS.md');
    self::assertResponseStatusCodeSame(404, 'no edit waits yet');
    self::edits()->save($this->in(), 'AGENTS.md', $edited, $this->who('chad'));

    $this->browser->request('GET', '/p/demo/skills/edited/AGENTS.md');
    self::assertResponseIsSuccessful();
    $response = $this->browser->getResponse();
    self::assertSame($edited, $response->getContent());
    self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
    self::assertSame('attachment; filename=AGENTS.md', $response->headers->get('Content-Disposition'));
    self::assertSame($edited, self::edits()->text($this->in(), 'AGENTS.md'), 'the same bytes the command prints');

    // No edit of the other file, and no other file.
    foreach (['CLAUDE.md', 'README.md'] as $path) {
      $this->browser->request('GET', '/p/demo/skills/edited/' . $path);
      self::assertResponseStatusCodeSame(404, $path);
    }
    // To a person who is not in the project it is not there.
    $this->browser->loginUser($this->person('rae', 'Rae'));
    $this->browser->request('GET', '/p/demo/skills/edited/AGENTS.md');
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * An edit is in the project once the project sends its text (AC-9).
   */
  public function testEditIsInTheProjectOnceTheProjectSendsItsText(): void {
    $id = $this->scene(['AGENTS.md' => ClaudeProject::AGENTS]);
    $edited = ClaudeProject::AGENTS . "Never push to main.\n";
    self::edits()->save($this->in(), 'AGENTS.md', $edited, $this->who('chad'));

    // The project sends something else: the edit still waits, and its
    // lines are against the file as it is now.
    $moved = "# Demo\n\nBuild with care.\nRun every test.\n";
    $this->cockpit->knowledge->putDocument($id, 'AGENTS.md', $moved);
    $crawler = $this->skills();
    $card = $crawler->filter('#file-agents-md');
    self::assertSame(['Chad waiting'], $this->states('AGENTS.md'));
    self::assertStringContainsString('The project\'s file changed after the edit was written', $card->filter('[data-edit="moved"]')->text());
    self::assertSame(['Run every test.'], $card->filter('.diff__line--del .diff__code')->each(static fn (Crawler $line): string => ltrim($line->text(), '-')));
    self::assertSame(['Run the tests.', 'Never push to main.'], $card->filter('.diff__line--add .diff__code')->each(static fn (Crawler $line): string => ltrim($line->text(), '+')));

    // The text the edit was written against, sent again, changes nothing.
    $this->cockpit->knowledge->putDocument($id, 'AGENTS.md', ClaudeProject::AGENTS);
    self::assertSame(['Chad waiting'], $this->states('AGENTS.md'));
    self::assertCount(0, $this->skills()->filter('#file-agents-md [data-edit="moved"]'));

    // The project sends exactly the edit's text: it is in the project.
    self::assertTrue($this->cockpit->knowledge->putDocument($id, 'AGENTS.md', $edited));
    $crawler = $this->skills();
    $card = $crawler->filter('#file-agents-md');
    self::assertSame(['Chad landed'], $this->states('AGENTS.md'));
    self::assertNull(self::edits()->waiting($this->in(), 'AGENTS.md'), 'no edit waits');
    self::assertCount(0, $card->filter('[data-edit="waiting"]'));
    self::assertStringContainsString('The edit by Chad is in the project, since', $card->filter('[data-edit="landed"]')->text());
    self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d UTC$/', (string) $card->filter('[data-edit="landed"] span[title]')->attr('title'));
    self::assertSame($edited, $this->box('file-agents-md'));
    $this->browser->request('GET', '/p/demo/skills/edited/AGENTS.md');
    self::assertResponseStatusCodeSame(404);

    // Another file's text does not land it, nor another project's file.
    self::edits()->save($this->in(), 'AGENTS.md', $edited . "More.\n", $this->who('chad'), self::edits()->of($this->in(), 'AGENTS.md')[0]->id);
    $this->cockpit->knowledge->putDocument($id, 'CLAUDE.md', $edited . "More.\n");
    $this->cockpit->projects->create('other', 'Other');
    $this->cockpit->knowledge->putDocument($this->cockpit->projects->id('other'), 'AGENTS.md', $edited . "More.\n");
    self::assertSame(['Chad waiting', 'Chad landed'], $this->states('AGENTS.md'));
  }

  /**
   * A save is refused, keeps nothing and says why (AC-10).
   */
  public function testSaveIsRefusedAndKeepsNothing(): void {
    $this->scene([
      'AGENTS.md' => ClaudeProject::AGENTS,
      'README.md' => "# Read me\n",
      'docs/AGENTS.md' => 'Nested.',
    ]);
    $same = 'That is AGENTS.md as the project has it: there is nothing to keep.';
    $root = 'An edit is of AGENTS.md or CLAUDE.md at the project\'s root, not of ';
    $refused = [
      'unchanged' => ['AGENTS.md', ClaudeProject::AGENTS, $same],
      'unchanged, as a browser sends it' => ['AGENTS.md', str_replace("\n", "\r\n", ClaudeProject::AGENTS), $same],
      'over 1 MiB' => [
        'AGENTS.md',
        str_repeat('a', 1048577),
        'An edit of AGENTS.md is at most 1 MiB, and this one is over it.',
      ],
      'another file' => ['README.md', "# Read me\n\nMore.\n", $root . 'README.md.'],
      'a nested one' => ['docs/AGENTS.md', 'Other.', $root . 'docs/AGENTS.md.'],
      'a file not sent' => [
        'CLAUDE.md',
        'Words.',
        'The project has not sent CLAUDE.md: there is no file to edit. cockpit project:sync sends it.',
      ],
    ];
    foreach ($refused as $what => [$path, $body, $why]) {
      $before = $this->everything();
      $this->save($path, $body);
      self::assertGreaterThanOrEqual(400, $this->browser->getResponse()->getStatusCode(), $what);
      self::assertSame($why, trim($this->browser->getCrawler()->filter('.flash--error')->text()), $what);
      self::assertSame($before, $this->everything(), $what . ' kept nothing');
    }
    self::assertSame(0, $this->rows('document_edits'));
    // Exactly 1 MiB is kept.
    self::assertSame(1048576, strlen(self::edits()->save($this->in(), 'AGENTS.md', str_repeat('a', 1048576), $this->who('chad'))->body));
    self::edits()->withdraw($this->in(), 'AGENTS.md', $this->who('chad'));

    // Another edit saved after the form was opened: the save is refused,
    // names who saved it, and what was typed stays in the box.
    $opened = self::edits()->of($this->in(), 'AGENTS.md')[0]->id;
    $this->member('rae', 'Rae');
    self::edits()->save($this->in(), 'AGENTS.md', ClaudeProject::AGENTS . "Rae's line.\n", $this->who('rae'), $opened);
    $before = $this->everything();
    $typed = ClaudeProject::AGENTS . "Chad's line, typed meanwhile.\n";

    $this->save('AGENTS.md', $typed, $opened);

    self::assertResponseStatusCodeSame(409);
    $crawler = $this->browser->getCrawler();
    self::assertSame('Rae saved an edit of AGENTS.md after this form was opened. Theirs is shown below; what you typed is still in the box, and saving again replaces theirs.', trim($crawler->filter('.flash--error')->text()));
    self::assertSame($typed, $this->box('file-agents-md'), 'what was typed is left in the form');
    self::assertStringContainsString('An edit by Rae is not in the project yet.', $crawler->filter('#file-agents-md [data-edit="waiting"]')->text());
    self::assertSame($before, $this->everything(), 'the refused save kept nothing');
    self::assertSame('409 Rae saved an edit of AGENTS.md after this form was opened. Theirs is shown below; what you typed is still in the box, and saving again replaces theirs.', self::refusal(fn () => self::edits()->save($this->in(), 'AGENTS.md', $typed, $this->who('chad'), 0)));

    // Sent again from the form that now shows Rae's, it replaces that one.
    $seen = (int) $crawler->filter('#file-agents-md input[name=seen]')->attr('value');
    $this->save('AGENTS.md', $typed, $seen);
    self::assertResponseRedirects('/p/demo/skills#file-agents-md');
    self::assertSame(['Chad waiting', 'Rae replaced', 'Chad withdrawn'], $this->states('AGENTS.md'));

    // A form that is not the page's own is refused.
    $forged = ['path' => 'AGENTS.md', 'body' => 'Forged.', 'seen' => '0', '_token' => 'forged'];
    $this->browser->request('POST', '/p/demo/skills/edit', $forged);
    self::assertResponseStatusCodeSame(403);
    self::assertSame(3, $this->rows('document_edits'));
  }

  /**
   * Only a person writes or withdraws an edit (AC-11).
   */
  public function testOnlyPersonWritesOrWithdrawsEdit(): void {
    $id = $this->scene(['AGENTS.md' => ClaudeProject::AGENTS]);
    $told = '403 what an agent is told is a person\'s to change, on the project\'s Skills page: a seat does not write or withdraw an edit.';
    self::edits()->save($this->in(), 'AGENTS.md', ClaudeProject::AGENTS . "Chad's.\n", $this->who('chad'));
    $seats = [$this->agent($id), $this->manager('desk', $id), $this->manager('all')];
    $this->person('rae', 'Rae');
    $before = $this->everything();

    foreach ($seats as $seat) {
      self::assertFalse($seat->isPerson());
      self::assertSame($told, self::refusal(fn () => self::edits()->save($this->in(), 'AGENTS.md', 'An agent\'s own words.', $seat, 1)), $seat->name);
      self::assertSame($told, self::refusal(fn () => self::edits()->withdraw($this->in(), 'AGENTS.md', $seat)), $seat->name);
    }
    self::assertSame($before, $this->everything(), 'a seat changed nothing');

    // A person who is not in the project is told there is no such project.
    self::assertSame('404 no such project.', self::refusal(fn () => self::edits()->save($this->in(), 'AGENTS.md', 'From outside.', $this->who('rae'), 1)));
    self::assertSame('404 no such project.', self::refusal(fn () => self::edits()->withdraw($this->in(), 'AGENTS.md', $this->who('rae'))));
    self::assertSame($before, $this->everything());
    // The operator at the command line is a person, and has no command for it.
    self::assertTrue(new Operator()->isPerson());

    // No tool writes or withdraws one: none speaks of an edit of a file.
    $catalog = self::service(Tools::class)->catalog();
    self::assertGreaterThan(50, count($catalog));
    foreach ($catalog as $name => $tool) {
      self::assertDoesNotMatchRegularExpression('/document_edit|edited|skills_|withdraw/', $name);
      self::assertDoesNotMatchRegularExpression('/an edit of|withdraws? (an|the) edit|AGENTS\.md or CLAUDE\.md/i', $tool->description, $name);
    }
    self::assertSame(['document_read'], array_values(array_filter(array_keys($catalog), static fn (string $name): bool => str_starts_with($name, 'document'))));
  }

  /**
   * A person withdraws an edit, and the page lists a file's edits (AC-12).
   */
  public function testPersonWithdrawsEditAndThePageListsTheEdits(): void {
    $id = $this->scene(['AGENTS.md' => ClaudeProject::AGENTS, 'CLAUDE.md' => ClaudeProject::CLAUDE]);
    $this->member('rae', 'Rae');
    // One that a later one replaced, one in the project, one withdrawn.
    $first = self::edits()->save($this->in(), 'AGENTS.md', ClaudeProject::AGENTS . "One.\n", $this->who('chad'));
    $second = self::edits()->save($this->in(), 'AGENTS.md', ClaudeProject::AGENTS . "Two.\n", $this->who('rae'), $first->id);
    $this->cockpit->knowledge->putDocument($id, 'AGENTS.md', ClaudeProject::AGENTS . "Two.\n");
    $third = self::edits()->save($this->in(), 'AGENTS.md', ClaudeProject::AGENTS . "Three.\n", $this->who('chad'), $second->id);

    $this->browser->loginUser($this->who('rae'));
    $crawler = $this->skills();
    self::assertSame(ClaudeProject::AGENTS . "Three.\n", $this->box('file-agents-md'));
    $this->browser->submit($crawler->filter('#file-agents-md form[action="/p/demo/skills/withdraw"]')->form());
    self::assertResponseRedirects('/p/demo/skills#file-agents-md');
    $crawler = $this->browser->followRedirect();

    self::assertNull(self::edits()->waiting($this->in(), 'AGENTS.md'), 'no edit waits');
    $card = $crawler->filter('#file-agents-md');
    self::assertCount(0, $card->filter('[data-edit="waiting"]'));
    self::assertCount(0, $card->filter('.diff'));
    self::assertSame(ClaudeProject::AGENTS . "Two.\n", $this->box('file-agents-md'), 'the file is shown as the project sent it');
    $ago = ['/\s+/', '/, (just now|\d+ \w+ ago|in \d+ \w+)/'];
    $lines = $card->filter('[data-edits] li')->each(
      static fn (Crawler $line): string => (string) preg_replace($ago, [' ', ''], trim($line->text())),
    );
    self::assertSame([
      'Chad: withdrawn by Rae',
      'Rae: in the project since just now',
      'Chad: replaced by a later one',
    ], array_map(static fn (string $line): string => (string) preg_replace('/since .*$/', 'since just now', $line), $lines));
    self::assertSame(['withdrawn', 'landed', 'replaced'], $card->filter('[data-edits] li')->each(static fn (Crawler $line): string => (string) $line->attr('data-edit-state')));
    self::assertSame('Rae', $this->cockpit->unit->em->find(DocumentEdit::class, $third->id)?->endedBy);
    self::assertCount(0, $crawler->filter('#file-claude-md [data-edits]'), 'a file with no edit lists none');

    // A waiting one is listed as waiting, the newest first.
    self::edits()->save($this->in(), 'AGENTS.md', ClaudeProject::AGENTS . "Four.\n", $this->who('rae'), $third->id);
    self::assertSame(['waiting', 'withdrawn', 'landed', 'replaced'], $this->skills()->filter('#file-agents-md [data-edits] li')->each(static fn (Crawler $line): string => (string) $line->attr('data-edit-state')));
    self::assertStringContainsString('Rae', $this->skills()->filter('#file-agents-md [data-edits] li')->first()->text());

    // Withdrawing where none waits is refused, and changes nothing.
    $before = $this->everything();
    $this->browser->request('POST', '/p/demo/skills/withdraw', ['path' => 'CLAUDE.md', '_token' => $this->formToken()]);
    self::assertResponseRedirects('/p/demo/skills#file-claude-md');
    $this->browser->followRedirect();
    self::assertSelectorTextContains('.flash--error', 'No edit of CLAUDE.md waits.');
    self::assertSame($before, $this->everything());
  }

  /**
   * The page holds its three parts and nothing About held beside (AC-14).
   */
  public function testPageHoldsNothingElseAboutHeld(): void {
    $id = $this->scene(ClaudeProject::files() + ['droost/wiki/site.md' => '# The site wiki']);
    $this->cockpit->tickets->create($id, 'Fix the footer', 'bug');
    $this->agent($id, 'harbour-agent');
    $this->cockpit->projects->update('demo', [
      'facts' => ['drupal' => '11.4.13', 'house_rules' => ['HR1: New markup lives in an SDC component']],
    ]);
    $this->browser->loginUser($this->person('ada', 'Ada', TRUE));

    $crawler = $this->skills();
    self::assertSame(['told', 'hooks', 'skills-and-commands'], $crawler->filter('#skills > section')->each(static fn (Crawler $part): string => (string) $part->attr('id')));
    self::assertCount(3, $crawler->filter('#skills > *'), 'three parts and nothing else');
    $main = $crawler->filter('main');
    // The tickets counted by state, the documents, the seats, the facts.
    self::assertCount(0, $main->filter('a.stat, .stat'));
    self::assertCount(0, $main->filter('a[href*="/tickets"]'));
    self::assertStringNotContainsString('droost/wiki/site.md', $main->text());
    self::assertStringNotContainsString('Its own documents', $main->text());
    self::assertStringNotContainsString('harbour-agent', $main->text());
    self::assertCount(0, $main->filter('a[href^="/agents/"]'));
    self::assertStringNotContainsString('11.4.13', $main->text());
    self::assertStringNotContainsString('HR1', $main->text());
    // The forms that are on Settings now, and Remove….
    self::assertCount(0, $main->filter('#first-prompt, #members, #jira, #facts, #about, #remove, #limits'));
    self::assertCount(0, $main->filter('a[href$="/remove"]'));
    $actions = array_values(array_unique($main->filter('form')->each(static fn (Crawler $form): string => (string) $form->attr('action'))));
    self::assertSame(['/p/demo/skills/edit'], $actions, 'the only forms are the two files\'');
    self::assertSame(['body'], array_values(array_unique($main->filter('textarea, select, input:not([type=hidden])')->each(static fn (Crawler $field): string => (string) $field->attr('name')))));

    // The same things are on Settings.
    $settings = $this->browser->request('GET', '/p/demo/settings');
    self::assertCount(1, $settings->filter('#first-prompt form[action="/p/demo/settings/first-prompt"]'));
    self::assertStringContainsString('HR1: New markup lives in an SDC component', $settings->filter('#facts')->text());
    // The link to what an agent is told first, on the Queue page, and the
    // link to a project's people, on the People page, lead to Settings.
    $this->cockpit->members->add($this->in(), $this->person('pat', 'Pat'), new Operator());
    self::assertCount(1, $this->browser->request('GET', '/p/demo/queue')->filter('a[href="/p/demo/settings#first-prompt"]'));
    self::assertGreaterThan(0, $this->browser->request('GET', '/people')->filter('a[href="/p/demo/settings#members"]')->count());
    self::assertCount(0, $this->browser->getCrawler()->filter('a[href="/p/demo#members"]'));
  }

  /**
   * A project's skills and commands are read from what it said of itself.
   */
  public function testHooksSkillsAndCommandsAreReadFromTheText(): void {
    self::assertSame(['readable' => TRUE, 'hooks' => []], ClaudeFiles::hooks('{}'));
    self::assertSame(['readable' => TRUE, 'hooks' => []], ClaudeFiles::hooks('{"hooks": {}}'));
    self::assertSame(['readable' => FALSE, 'hooks' => []], ClaudeFiles::hooks(''));
    self::assertSame(['readable' => FALSE, 'hooks' => []], ClaudeFiles::hooks('"hooks"'));
    self::assertSame(['readable' => FALSE, 'hooks' => []], ClaudeFiles::hooks('{"hooks": {"Stop": [{"matcher": 7, "hooks": []}]}}'));
    $read = ClaudeFiles::hooks('{"hooks": {"Notification": [{"matcher": "", "hooks": [{"type": "http", "url": "https://example.test/hook"}, {"type": "agent"}]}]}}');
    self::assertSame([
      ['event' => 'Notification', 'matcher' => '', 'kind' => 'http', 'runs' => 'https://example.test/hook'],
      ['event' => 'Notification', 'matcher' => '', 'kind' => 'agent', 'runs' => ''],
    ], $read['hooks']);

    // A browser's line ends become the file's own, and a file's stay.
    self::assertSame("a\nb\n", DocumentEdits::typed("a\r\nb\r\n", "x\ny\n"));
    self::assertSame("a\r\nb\r\n", DocumentEdits::typed("a\r\nb\r\n", "x\r\ny\r\n"));
  }

}
