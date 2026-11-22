<?php

declare(strict_types=1);

namespace Droost\Cockpit\Cli;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Config;
use Droost\Cockpit\Domain\Seat;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Support\Json;

/**
 * The `cockpit` command: what a person does to the cockpit from a terminal.
 *
 * Whoever can run it can reach the database, so it asks for no token. It
 * sets the cockpit up (migrate, projects, seats), brings a project's
 * tickets and documents in, and is the MCP server a desktop app starts over
 * stdio.
 */
final class Application {

  private const USAGE = <<<'TEXT'
    cockpit <command>

      status                               the cockpit, its schema, its projects
      migrate                              bring the database to this code's schema
      setup <slug> [--dir=…] [--env-file=…] [--name=…] [--droost=…]
                                           one project ready to use: the project, a manager's seat
                                           (desk), an agent's seat, its documents, and the agent's
                                           token written to the env file for droost to read

      project:add <slug> [--name=…] [--description=…] [--repo=…] [--prefix=TICKET]
      project:list
      project:sync <slug> <dir> [--droost=<its droost command>]
                                           keep the project's AGENTS.md, droost wiki and lever file,
                                           and with --droost its facts from `droost brief`
      ticket:import <slug> <dir>           bring in a folder of droost Markdown tickets (droost/tickets)
      ticket:list <slug> [--status=…]

      seat:add <name> --role=manager|agent [--project=<slug>] [--host=…]
                                           prints the seat's token, once
      seat:list
      seat:token <name>                    a new token for a seat; the old one stops working
      seat:revoke <name>

      mcp --seat=<name>                    the MCP server over stdio, for a desktop app to start
      connect <seat> [--url=…] [--token=…] what to paste into Claude Desktop, Claude Code and Codex
    TEXT;

  /**
   * Makes the application.
   *
   * @param \Closure(): \Droost\Cockpit\Cockpit $boot
   *   Makes the cockpit.
   * @param resource $out
   *   Where it writes.
   * @param resource $err
   *   Where it complains.
   * @param resource $in
   *   What it reads (the MCP server's messages).
   */
  public function __construct(
    private readonly \Closure $boot,
    private $out = STDOUT,
    private $err = STDERR,
    private $in = STDIN,
  ) {}

  /**
   * The cockpit, once made.
   */
  private ?Cockpit $made = NULL;

  /**
   * Runs a command line.
   *
   * @param list<string> $argv
   *   The arguments after the script's name.
   *
   * @return int
   *   0 when it did what was asked, 1 when it could not, 2 for a command
   *   line it does not understand.
   */
  public function run(array $argv): int {
    $command = array_shift($argv) ?? 'help';
    [$args, $options] = self::parse($argv);
    try {
      return $this->command($command, $args, $options);
    }
    catch (CockpitError $e) {
      fwrite($this->err, $e->getMessage() . "\n");
      return 1;
    }
    catch (\PDOException $e) {
      fwrite($this->err, 'the cockpit\'s database did not answer: ' . $e->getMessage() . "\n");
      return 1;
    }
  }

  /**
   * Runs one command.
   *
   * @param string $command
   *   Its name.
   * @param list<string> $args
   *   Its positional arguments.
   * @param array<string, string> $options
   *   Its `--name=value` options.
   */
  private function command(string $command, array $args, array $options): int {
    switch ($command) {
      case 'help':
      case '--help':
      case '-h':
        $this->say(self::USAGE);
        return 0;

      case 'migrate':
        $ran = $this->cockpit()->migrator()->migrate();
        $this->say($ran === [] ? 'The schema is current.' : 'Ran ' . implode(', ', $ran) . '.');
        return 0;

      case 'status':
        $cockpit = $this->cockpit();
        $pending = $cockpit->migrator()->pending();
        $this->say('Droost Cockpit ' . Config::VERSION);
        $this->say('schema: ' . ($pending === [] ? 'current' : 'behind (' . implode(', ', $pending) . '); run `cockpit migrate`'));
        if ($pending === []) {
          foreach ($cockpit->projects->list() as $project) {
            $this->say(sprintf('  %-24s %s', Json::string($project, 'slug'), self::counts(Json::record($project['tickets']))));
          }
          $this->say(sprintf('seats: %d', count($cockpit->seats->list())));
        }
        return $pending === [] ? 0 : 1;

      case 'project:add':
        $project = $this->cockpit()->projects->create(
          $args[0] ?? '',
          $options['name'] ?? '',
          $options['description'] ?? '',
          $options['repo'] ?? '',
          $options['prefix'] ?? 'TICKET',
        );
        $this->say(sprintf('Project %s added. Its tickets are %s-<n>.', Json::string($project, 'slug'), Json::string($project, 'ticket_prefix')));
        return 0;

      case 'project:list':
        foreach ($this->cockpit()->projects->list() as $project) {
          $this->say(sprintf('%-24s %-30s %s', Json::string($project, 'slug'), Json::string($project, 'name'), self::counts(Json::record($project['tickets']))));
        }
        return 0;

      case 'project:sync':
        return $this->sync($args[0] ?? '', $args[1] ?? '', $options['droost'] ?? '');

      case 'ticket:import':
        return $this->import($args[0] ?? '', $args[1] ?? '');

      case 'ticket:list':
        $cockpit = $this->cockpit();
        foreach ($cockpit->tickets->list($cockpit->projects->id($args[0] ?? ''), $options['status'] ?? NULL) as $ticket) {
          $this->say(sprintf('%-12s %-12s %-8s %s%s', Json::string($ticket, 'id'), Json::string($ticket, 'status'), Json::string($ticket, 'type'), Json::string($ticket, 'title'), is_string($ticket['assignee']) ? '  [' . $ticket['assignee'] . ']' : ''));
        }
        return 0;

      case 'seat:add':
        $cockpit = $this->cockpit();
        $project = isset($options['project']) ? $cockpit->projects->id($options['project']) : NULL;
        $made = $cockpit->seats->create($args[0] ?? '', $options['role'] ?? '', $project, $options['host'] ?? '');
        $this->say(sprintf('Seat %s (%s%s) added. Its token, shown this once:', $made['seat']->name, $made['seat']->role, isset($options['project']) ? ', ' . $options['project'] : ''));
        $this->say($made['token']);
        return 0;

      case 'seat:list':
        foreach ($this->cockpit()->seats->list() as $seat) {
          $this->say(sprintf(
            '%-24s %-8s %-18s %-16s last seen %s%s',
            Json::string($seat, 'name'),
            Json::string($seat, 'role'),
            is_string($seat['project']) ? $seat['project'] : '(every project)',
            Json::string($seat, 'host'),
            is_string($seat['last_seen_at']) ? $seat['last_seen_at'] : 'never',
            !is_array($seat['holding']) || $seat['holding'] === [] ? '' : '  holds ' . implode(', ', array_filter($seat['holding'], is_string(...))),
          ));
        }
        return 0;

      case 'seat:token':
        $token = $this->cockpit()->seats->rotate($args[0] ?? '');
        $this->say(sprintf('Seat %s has a new token, shown this once:', $args[0] ?? ''));
        $this->say($token);
        return 0;

      case 'setup':
        return $this->setup($args[0] ?? '', $options);

      case 'seat:revoke':
        $this->cockpit()->seats->revoke($args[0] ?? '');
        $this->say(sprintf('Seat %s revoked: its token no longer works.', $args[0] ?? ''));
        return 0;

      case 'mcp':
        return $this->mcp($options['seat'] ?? '');

      case 'connect':
        return $this->connect($args[0] ?? '', $options);
    }
    fwrite($this->err, sprintf("cockpit has no command \"%s\".\n\n%s\n", $command, self::USAGE));
    return 2;
  }

  /**
   * The MCP server over stdio: one JSON-RPC message a line, each way.
   *
   * Nothing but protocol messages goes to stdout; what goes wrong goes to
   * stderr, where a desktop app keeps its server logs.
   */
  private function mcp(string $seatName): int {
    $cockpit = $this->cockpit();
    $seat = $this->stdioSeat($cockpit, $seatName);
    if ($seat === NULL) {
      return 1;
    }
    $server = new Server($cockpit);
    while (($line = fgets($this->in)) !== FALSE) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      try {
        $message = json_decode($line, TRUE, 64, JSON_THROW_ON_ERROR);
      }
      catch (\JsonException) {
        $this->say(Json::encode(Server::failure(NULL, -32700, 'the line is not JSON')));
        continue;
      }
      $answers = [];
      foreach (is_array($message) && array_is_list($message) && $message !== [] ? $message : [$message] as $one) {
        $answer = $server->handle($one, $seat);
        if ($answer !== NULL) {
          $answers[] = $answer;
        }
      }
      if ($answers !== []) {
        $this->say(Json::encode(is_array($message) && array_is_list($message) ? $answers : $answers[0]));
      }
      $cockpit->seats->touch($seat);
    }
    return 0;
  }

  /**
   * The seat a stdio server sits in: the one named, or COCKPIT_TOKEN's.
   */
  private function stdioSeat(Cockpit $cockpit, string $name): ?Seat {
    $token = getenv('COCKPIT_TOKEN');
    if ($name === '' && is_string($token) && $token !== '') {
      $seat = $cockpit->seats->authenticate($token);
      if ($seat === NULL) {
        fwrite($this->err, "cockpit mcp: COCKPIT_TOKEN is not a seat's token.\n");
      }
      return $seat;
    }
    if ($name === '') {
      fwrite($this->err, "cockpit mcp: name the seat (--seat=<name>), or put its token in COCKPIT_TOKEN. Make one with `cockpit seat:add`.\n");
      return NULL;
    }
    $seat = $cockpit->seats->byName($name);
    if ($seat === NULL) {
      fwrite($this->err, sprintf("cockpit mcp: no seat named %s. Make it with `cockpit seat:add %s --role=manager`.\n", $name, $name));
    }
    return $seat;
  }

  /**
   * Makes one project ready to use, and can be run again.
   *
   * @param string $slug
   *   The project.
   * @param array<string, string> $options
   *   The options: `dir`, the project's directory, for its documents;
   *   `env-file`, where the agent seat's token is written as
   *   DROOST_COCKPIT_TOKEN; `name`.
   */
  private function setup(string $slug, array $options): int {
    $cockpit = $this->cockpit();
    $ran = $cockpit->migrator()->migrate();
    if ($ran !== []) {
      $this->say('Ran ' . implode(', ', $ran) . '.');
    }
    $slug = strtolower(trim($slug));
    $dir = rtrim($options['dir'] ?? '', '/');
    if ($cockpit->db->value('SELECT id FROM projects WHERE slug = ?', [$slug]) === NULL) {
      $cockpit->projects->create($slug, $options['name'] ?? '', '', $dir);
      $this->say(sprintf('Project %s added.', $slug));
    }
    $project = $cockpit->projects->id($slug);
    if ($cockpit->seats->byName('desk') === NULL) {
      $cockpit->seats->create('desk', Seat::MANAGER, NULL, 'desktop');
      $this->say('Seat desk added: the manager\'s seat, for your desktop app.');
    }
    $agent = $slug . '-agent';
    $envFile = $options['env-file'] ?? '';
    $token = NULL;
    if ($cockpit->seats->byName($agent) === NULL) {
      $token = $cockpit->seats->create($agent, Seat::AGENT, $project, 'droost')['token'];
      $this->say(sprintf('Seat %s added: the seat droost and the project\'s agents use.', $agent));
    }
    elseif ($envFile !== '' && !self::envHas($envFile, 'DROOST_COCKPIT_TOKEN')) {
      $token = $cockpit->seats->rotate($agent);
      $this->say(sprintf('Seat %s has a new token: the env file had none.', $agent));
    }
    if ($token !== NULL) {
      if ($envFile === '') {
        $this->say('Its token, shown this once (droost reads it from DROOST_COCKPIT_TOKEN):');
        $this->say($token);
      }
      else {
        self::envSet($envFile, 'DROOST_COCKPIT_TOKEN', $token);
        $this->say(sprintf('Its token is in %s as DROOST_COCKPIT_TOKEN. Keep that file out of version control.', $envFile));
      }
    }
    if ($dir !== '' && is_dir($dir)) {
      $this->sync($slug, $dir, $options['droost'] ?? '');
    }
    return 0;
  }

  /**
   * Whether an env file sets a variable.
   */
  private static function envHas(string $file, string $name): bool {
    return is_file($file) && preg_match('/^' . preg_quote($name, '/') . '=.+$/m', (string) file_get_contents($file)) === 1;
  }

  /**
   * Sets a variable in an env file, replacing the line that set it.
   */
  private static function envSet(string $file, string $name, string $value): void {
    if (is_link($file)) {
      throw CockpitError::invalid(sprintf('%s is a symlink: the token is not written through one.', $file));
    }
    $lines = is_file($file) ? preg_split('/\R/', rtrim((string) file_get_contents($file))) : [];
    $kept = array_values(array_filter($lines === FALSE ? [] : $lines, static fn (string $line): bool => $line !== '' && !str_starts_with($line, $name . '=')));
    $kept[] = $name . '=' . $value;
    if (file_put_contents($file, implode("\n", $kept) . "\n") === FALSE) {
      throw CockpitError::invalid(sprintf('could not write %s.', $file));
    }
    @chmod($file, 0600);
  }

  /**
   * Keeps a project's own account of itself: the files an agent reads.
   *
   * With the project's droost command, its brief (Drupal and PHP versions,
   * custom code, house rules) becomes the project's facts.
   */
  private function sync(string $slug, string $dir, string $droost = ''): int {
    $cockpit = $this->cockpit();
    $project = $cockpit->projects->id($slug);
    $dir = rtrim($dir, '/');
    if ($dir === '' || !is_dir($dir)) {
      throw CockpitError::invalid('project:sync needs the project\'s directory.');
    }
    $paths = [];
    foreach (['AGENTS.md', 'CLAUDE.md', 'README.md', 'droost/droost.yml', 'droost.yml'] as $file) {
      if (is_file($dir . '/' . $file)) {
        $paths[] = $file;
      }
    }
    foreach (['droost/wiki', 'droost/intake', 'docs'] as $folder) {
      if (!is_dir($dir . '/' . $folder)) {
        continue;
      }
      $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
      foreach ($files as $file) {
        if ($file instanceof \SplFileInfo && $file->isFile() && !$file->isLink() && in_array($file->getExtension(), [
          'md',
          'yml',
          'yaml',
          'txt',
        ], TRUE)) {
          $paths[] = substr($file->getPathname(), strlen($dir) + 1);
        }
      }
    }
    sort($paths);
    $changed = 0;
    $kept = [];
    foreach ($paths as $path) {
      $body = (string) file_get_contents($dir . '/' . $path);
      if (strlen($body) > 1048576 || !mb_check_encoding($body, 'UTF-8')) {
        fwrite($this->err, sprintf("skipped %s: over 1 MiB, or not UTF-8 text.\n", $path));
        continue;
      }
      $changed += $cockpit->knowledge->putDocument($project, $path, $body) ? 1 : 0;
      $kept[] = $path;
    }
    $removed = $cockpit->knowledge->pruneDocuments($project, $kept);
    $this->say(sprintf('%s: %d document(s), %d changed, %d removed.', $slug, count($kept), $changed, $removed));
    if ($droost !== '') {
      $this->brief($slug, $dir, $droost);
    }
    return 0;
  }

  /**
   * Reads `droost brief` in a project and keeps what it says as facts.
   *
   * A brief that cannot be read is said on stderr and changes nothing: the
   * documents are kept either way.
   */
  private function brief(string $slug, string $dir, string $droost): void {
    $process = proc_open([$droost, 'brief'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir);
    if (!is_resource($process)) {
      fwrite($this->err, sprintf("could not run %s brief.\n", $droost));
      return;
    }
    $output = (string) stream_get_contents($pipes[1]);
    proc_close($process);
    $data = Json::record(Json::object($output)['data'] ?? NULL);
    if ($data === []) {
      fwrite($this->err, sprintf("%s brief answered no facts.\n", $droost));
      return;
    }
    $facts = [];
    $known = [
      'drupal',
      'php',
      'docroot',
      'custom',
      'contrib_count',
      'enabled_count',
      'house_rules',
      'code_index',
      'wiki_pages',
    ];
    foreach ($known as $key) {
      if (array_key_exists($key, $data)) {
        $facts[$key] = $data[$key];
      }
    }
    $facts['facts_as_of'] = gmdate('Y-m-d\TH:i:s\Z');
    $this->cockpit()->projects->update($slug, ['facts' => $facts]);
    $this->say(sprintf('%s: facts from droost brief (Drupal %s, PHP %s).', $slug, Json::string($data, 'drupal', '?'), Json::string($data, 'php', '?')));
  }

  /**
   * Brings a folder of droost's Markdown tickets into the cockpit.
   *
   * Each keeps its number, state, type and text, and its other frontmatter
   * as extra. A ticket whose id the project already has is left alone, so
   * the import can be run again.
   */
  private function import(string $slug, string $dir): int {
    $cockpit = $this->cockpit();
    $project = $cockpit->projects->id($slug);
    $prefix = Json::string($cockpit->projects->get($slug), 'ticket_prefix');
    $dir = rtrim($dir, '/');
    if ($dir === '' || !is_dir($dir)) {
      throw CockpitError::invalid('ticket:import needs the folder of tickets, e.g. droost/tickets.');
    }
    $files = array_merge(glob($dir . '/open/*.md') ?: [], glob($dir . '/closed/*.md') ?: [], glob($dir . '/*.md') ?: []);
    $imported = 0;
    $skipped = 0;
    foreach ($files as $file) {
      $ticket = MarkdownTicket::read($file, $prefix);
      if ($ticket === NULL) {
        fwrite($this->err, sprintf("skipped %s: not a %s-<n> ticket with a title and a status.\n", basename($file), $prefix));
        $skipped++;
        continue;
      }
      if ($cockpit->tickets->find($project, $ticket['id']) !== NULL) {
        $skipped++;
        continue;
      }
      $now = gmdate('Y-m-d H:i:s');
      $cockpit->db->transaction(static function () use ($cockpit, $project, $ticket, $now): void {
        $id = $cockpit->db->insert('tickets', [
          'project_id' => $project,
          'number' => $ticket['number'],
          'ticket_key' => $ticket['id'],
          'title' => mb_substr($ticket['title'], 0, 255),
          'status' => $ticket['status'],
          'type' => $ticket['type'],
          'priority' => 0,
          'body' => $ticket['body'],
          'extra' => Json::encode($ticket['extra'] === [] ? new \stdClass() : $ticket['extra']),
          'created_at' => $now,
          'updated_at' => $now,
        ]);
        $cockpit->db->insert('ticket_log', [
          'ticket_id' => $id,
          'actor' => 'cockpit',
          'kind' => 'created',
          'to_status' => $ticket['status'],
          'body' => 'imported from ' . $ticket['file'],
          'at' => $now,
        ]);
        $cockpit->db->run('UPDATE projects SET next_number = GREATEST(next_number, ?) WHERE id = ?', [
          $ticket['number'] + 1,
          $project,
        ]);
      });
      $imported++;
    }
    $this->say(sprintf('%s: %d ticket(s) imported, %d left alone.', $slug, $imported, $skipped));
    return 0;
  }

  /**
   * Prints what a person pastes into each host to sit it in a seat.
   *
   * @param string $seatName
   *   The seat.
   * @param array<string, string> $options
   *   The options: `url`, the cockpit's origin as the host reaches it;
   *   `token`, the seat's, when the snippets should carry it; `container`,
   *   the docker container the stdio command runs in.
   */
  private function connect(string $seatName, array $options): int {
    $seat = $this->cockpit()->seats->byName($seatName);
    if ($seat === NULL) {
      throw CockpitError::notFound(sprintf('no seat named %s. Make it with `cockpit seat:add %s --role=manager`.', $seatName, $seatName));
    }
    $this->say(Connect::text($seat, $options['url'] ?? '', $options['token'] ?? '', $options['container'] ?? '', $this->cockpit()->config->root));
    return 0;
  }

  /**
   * The cockpit, made when a command first needs it.
   */
  private function cockpit(): Cockpit {
    return $this->made ??= ($this->boot)();
  }

  /**
   * Writes a line.
   */
  private function say(string $line): void {
    fwrite($this->out, $line . "\n");
    fflush($this->out);
  }

  /**
   * A command line's positional arguments and `--name=value` options.
   *
   * @param list<string> $argv
   *   The arguments.
   *
   * @return array{0: list<string>, 1: array<string, string>}
   *   Both.
   */
  private static function parse(array $argv): array {
    $args = [];
    $options = [];
    foreach ($argv as $arg) {
      if (preg_match('/^--([a-z][a-z0-9-]*)(?:=(.*))?$/s', $arg, $m) === 1) {
        $options[$m[1]] = $m[2] ?? '1';
      }
      else {
        $args[] = $arg;
      }
    }
    return [$args, $options];
  }

  /**
   * Ticket counts on one line.
   *
   * @param array<string, mixed> $counts
   *   State => count.
   */
  private static function counts(array $counts): string {
    $parts = [];
    foreach ($counts as $state => $count) {
      $parts[] = $state . ' ' . (is_int($count) ? $count : 0);
    }
    return implode(', ', $parts);
  }

}
