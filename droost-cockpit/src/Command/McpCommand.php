<?php

declare(strict_types=1);

namespace Droost\Cockpit\Command;

use Doctrine\DBAL\Exception as DatabaseError;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Droost\Cockpit\Cli\Streams;
use Droost\Cockpit\Domain\Seats;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Mcp\Server;
use Droost\Cockpit\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The `cockpit mcp` command: the MCP server over stdio.
 *
 * For a desktop app to start. One JSON-RPC message a line, each way.
 * Nothing but protocol messages goes to stdout; what goes wrong goes to
 * stderr, where a desktop app keeps its server logs.
 *
 * The app starts it once and leaves it running, so nothing read for one
 * message is served for the next: each is answered from the database as it
 * then stands, by the seat as it then is. A seat that was ended ends its
 * server.
 */
#[AsCommand(name: 'cockpit:mcp', description: 'The MCP server over stdio, for a desktop app to start')]
final class McpCommand extends CockpitCommand {

  public function __construct(
    private readonly Seats $seats,
    private readonly Server $server,
    private readonly EntityManagerInterface $em,
    private readonly ManagerRegistry $doctrine,
  ) {}

  /**
   * Answers the messages on stdin until it closes.
   */
  public function __invoke(
    InputInterface $input,
    OutputInterface $output,
    #[Option('The seat the server sits in; without it, the seat COCKPIT_TOKEN is the token of.')]
    string $seat = '',
  ): int {
    return $this->attempt($output, function (Streams $to) use ($input, $seat): int {
      $id = $this->stdioSeat($seat, $to)?->id;
      if ($id === NULL) {
        return 1;
      }
      $stream = ($input instanceof StreamableInputInterface ? $input->getStream() : NULL) ?? STDIN;
      // Whatever PHP itself has to say is not a protocol message either.
      $shown = ini_set('display_errors', 'stderr');
      try {
        return $this->serve($stream, $id, $to);
      }
      finally {
        if (is_string($shown)) {
          ini_set('display_errors', $shown);
        }
      }
    });
  }

  /**
   * Answers each line of a stream until it ends, or the seat does.
   *
   * @param resource $stream
   *   Where the messages come from.
   * @param int $id
   *   The seat's id.
   * @param \Droost\Cockpit\Cli\Streams $to
   *   Where the answers go.
   *
   * @return int
   *   0 when the stream ended, 1 when the seat was ended first.
   */
  private function serve($stream, int $id, Streams $to): int {
    while (($line = fgets($stream)) !== FALSE) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      $seat = $this->seatNow($id);
      if ($seat === NULL) {
        $to->complain('cockpit mcp: the seat was ended, and its server with it.');
        return 1;
      }
      try {
        $message = json_decode($line, TRUE, 64, JSON_THROW_ON_ERROR);
      }
      catch (\JsonException) {
        $to->send(Json::encode(Server::failure(NULL, -32700, 'the line is not JSON')));
        continue;
      }
      $batch = is_array($message) && array_is_list($message) && $message !== [];
      $answers = [];
      foreach ($batch ? $message : [$message] as $one) {
        $answer = $this->server->handle($one, $seat);
        if ($answer !== NULL) {
          $answers[] = $answer;
        }
      }
      if ($answers !== []) {
        $to->send(Json::encode($batch ? $answers : $answers[0]));
      }
    }
    return 0;
  }

  /**
   * The seat as the database has it now, noted as seen; NULL once ended.
   *
   * Everything the entity manager read before is let go of first. A
   * connection the database dropped while the server sat idle is opened
   * again, once.
   */
  private function seatNow(int $id): ?Seat {
    try {
      return $this->fresh($id);
    }
    catch (DatabaseError) {
      $this->em->getConnection()->close();
      return $this->fresh($id);
    }
  }

  /**
   * Lets go of what was read, and reads the seat again.
   */
  private function fresh(int $id): ?Seat {
    if (!$this->em->isOpen()) {
      // A write that failed closed the entity manager for good: the next
      // message gets a new one.
      $this->doctrine->resetManager();
    }
    $this->em->clear();
    $seat = $this->em->find(Seat::class, $id);
    if ($seat === NULL || $seat->revokedAt !== NULL) {
      return NULL;
    }
    $this->seats->touch($seat);
    return $seat;
  }

  /**
   * The seat a stdio server sits in: the one named, or COCKPIT_TOKEN's.
   */
  private function stdioSeat(string $name, Streams $to): ?Seat {
    $token = getenv('COCKPIT_TOKEN');
    if ($name === '' && is_string($token) && $token !== '') {
      $seat = $this->seats->authenticate($token);
      if ($seat === NULL) {
        $to->complain('cockpit mcp: COCKPIT_TOKEN is not a seat\'s token.');
      }
      return $seat;
    }
    if ($name === '') {
      $to->complain('cockpit mcp: name the seat (--seat=<name>), or put its token in COCKPIT_TOKEN. Make one with `cockpit seat:add`.');
      return NULL;
    }
    $seat = $this->seats->byName($name);
    if ($seat === NULL) {
      $to->complain(sprintf('cockpit mcp: no seat named %s. Make it with `cockpit seat:add %s --role=manager`.', $name, $name));
    }
    return $seat;
  }

}
