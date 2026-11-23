<?php

declare(strict_types=1);

namespace Droost\Cockpit\Mcp;

use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Support\Json;

/**
 * What the cockpit tells a model about itself, and the prompts it offers.
 *
 * The instructions go to the model when its host connects. A prompt is
 * something the person picks in their desktop app: a way of working the
 * cockpit that would otherwise be typed out each time.
 */
final class Prompts {

  /**
   * The server's instructions for the model in a seat.
   */
  public static function instructions(Seat $seat): string {
    $shared = <<<'TEXT'
      This is the Droost Cockpit: one place that holds the tickets, the runs, the specs and what is known for the projects droost works on. Several agents and people use it at once, and the people also watch it and decide things on its pages, so read before you act.

      A ticket is in one state: backlog (filed), ready (a person said build it), in_progress (a droost run has it), review (the run's gates passed and a person should look), done (a person accepted it). A run moves its own ticket to in_progress when it starts and to review when it completes. Nothing but a person's word moves a ticket to done.

      A spec says what is to be built (spec_list, spec_get). Anyone may write a revision (spec_save); a spec that changes is a draft until a person approves it, and work is built from the approved revision.

      Search what the cockpit knows (knowledge_search) before deciding how something is done in a project, and write down what you learn that the next seat would otherwise have to find again (knowledge_add). Never put a secret in a ticket, a comment, a spec or an entry.
      TEXT;
    $manager = <<<'TEXT'
      You sit in a manager's seat: you are the person's cockpit. Begin with cockpit_overview. You file and order tickets, move them on the person's word, hand them to agents' seats, read how runs are going, and bring the person the questions agents are waiting on. A question is the person's to answer: show it with its options and record what THEY say with question_answer; do not answer for them. They can also answer on the cockpit's Questions page themselves. Approving a spec (spec_mark) is theirs too: show it and ask. Before accepting a ticket as done, show the person what the run did (ticket_get, run_get, ticket_diff) and ask.
      TEXT;
    $agent = <<<'TEXT'
      You sit in an agent's seat in one project. Take work with ticket_mine or ticket_claim, then build it with droost in the project: `droost run --ticket=<id>`. droost relays the run's events here, and they move the ticket; your seat does not move tickets, set priorities or answer questions. When you need a decision, ask through droost: the run pauses and the question appears here for the person. The person may answer on the cockpit's pages: their answer then shows in question_list (status answered, by_person true). Pass their words to droost unchanged (`droost workflow:answer "<their words>"`). On a run the person leads, droost may still want the answer from the person in the session or at their terminal: then say so in a comment on the ticket and wait, and never put your own words in their place. Say what your seat is doing when it changes (seat_report), so the person sees it on the Agents page. Comment on the ticket with what the next reader needs.
      TEXT;
    return self::flat($shared) . "\n\n" . self::flat($seat->isManager() ? $manager : $agent);
  }

  /**
   * The prompts a seat is offered.
   *
   * @return list<array<string, mixed>>
   *   Each prompt's name, title, description and arguments.
   */
  public static function definitions(Seat $seat): array {
    $project = [
      'name' => 'project',
      'description' => 'The project\'s slug, when there is more than one.',
      'required' => FALSE,
    ];
    $prompts = [];
    foreach (self::catalog() as $name => $prompt) {
      if ($prompt['manager'] && !$seat->isManager()) {
        continue;
      }
      $prompts[] = [
        'name' => $name,
        'title' => $prompt['title'],
        'description' => $prompt['description'],
        'arguments' => [$project],
      ];
    }
    return $prompts;
  }

  /**
   * One prompt, filled in.
   *
   * @param string $name
   *   The prompt.
   * @param array<string, mixed> $arguments
   *   Its arguments.
   * @param \Droost\Cockpit\Entity\Seat $seat
   *   Who asks.
   *
   * @return array<string, mixed>
   *   A GetPromptResult.
   */
  public static function get(string $name, array $arguments, Seat $seat): array {
    $catalog = self::catalog();
    if (!isset($catalog[$name]) || ($catalog[$name]['manager'] && !$seat->isManager())) {
      throw new ProtocolError(sprintf('the cockpit has no prompt %s', $name), -32602);
    }
    $project = trim(Json::string($arguments, 'project'));
    $text = self::flat($catalog[$name]['text']) . ($project === '' ? '' : "\n\nThe project is " . $project . '.');
    return [
      'description' => $catalog[$name]['description'],
      'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $text]]],
    ];
  }

  /**
   * The prompts.
   *
   * @return array<string, array{title: string, description: string, manager: bool, text: string}>
   *   By name.
   */
  private static function catalog(): array {
    return [
      'standup' => [
        'title' => 'Where things stand',
        'description' => 'A short account of every project: what is running, what is waiting on me, what is ready for review.',
        'manager' => TRUE,
        'text' => <<<'TEXT'
          Call cockpit_overview and tell me where things stand, shortest first: questions waiting on me (show each with its options and the agent's recommendation), tickets in review that I should look at, runs under way and any gate that is failing in them, and what is ready with nobody on it. Then stop and ask what I want done. Do not move, assign or answer anything yet.
          TEXT,
      ],
      'triage' => [
        'title' => 'Triage the backlog',
        'description' => 'Go through the backlog with me and decide what is ready to build, in what order.',
        'manager' => TRUE,
        'text' => <<<'TEXT'
          List the backlog (ticket_list with status backlog) and read each ticket (ticket_get). For each one tell me in a line or two what it asks for and whether an agent could build it from its text as it stands: what is wanted, what done looks like, what is out of scope. Propose an order. Where a ticket is too thin to build, say what is missing and offer the wording. Wait for my word before you edit a ticket, set a priority or move anything to ready.
          TEXT,
      ],
      'review' => [
        'title' => 'Review finished work',
        'description' => 'Walk me through the tickets in review: what each run did and whether to accept it.',
        'manager' => TRUE,
        'text' => <<<'TEXT'
          List the tickets in review (ticket_list with status review). For each, read the ticket and its latest run (ticket_get, then run_get): tell me what was asked, how many attempts each phase took, which gates failed along the way and how they ended, how large the change is (ticket_diff), any follow-up the run filed, and any comment the agent left. Say plainly what the run's record does not show. Then ask me, ticket by ticket, whether to accept it (done) or send it back (in_progress) and with what note. Move nothing until I say.
          TEXT,
      ],
      'work_next' => [
        'title' => 'Work the next ticket',
        'description' => 'Take the next ready ticket and build it with droost.',
        'manager' => FALSE,
        'text' => <<<'TEXT'
          Call ticket_mine; if you hold nothing, call ticket_claim for the next ready ticket. Read it (ticket_get) and the spec it names, if it names one (spec_get: build from the approved revision, and when the latest is a draft say so and ask), and search what the cockpit knows about the project for anything that bears on it (knowledge_search). Then build it in the project with droost: `droost run --ticket=<id>`, and follow the run through its phases. When the run completes, comment on the ticket with what the reviewer should look at, and write down anything the next agent would otherwise have to rediscover (knowledge_add). If nothing is ready, say so and stop.
          TEXT,
      ],
    ];
  }

  /**
   * A heredoc's paragraphs, each on one line.
   */
  private static function flat(string $text): string {
    $paragraphs = [];
    foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $paragraph) {
      $paragraphs[] = trim((string) preg_replace('/\s+/', ' ', $paragraph));
    }
    return implode("\n\n", $paragraphs);
  }

}
