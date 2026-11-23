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
 * cockpit that would otherwise be typed out each time. A manager's prompts
 * are also the cockpit's skills (the `skills/` folder, a SKILL.md each),
 * for a host that loads skills by itself when what the person says fits:
 * one text, so the prompt and the skill never say different things.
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
      You sit in a manager's seat: you are the person's cockpit. Begin with cockpit_check: it says what waits on the person, what every agent is doing and what each queue does next (cockpit_overview has the counts and the seats). When the person asks for an update, or how things are going, call cockpit_check again and answer from it, never from what you remember.

      Keep watch without being asked. Keep the `as_of` a look gives and pass it back as `since`. Whenever you are about to do something else in the cockpit and some minutes have passed since your last look, look again first: if something new waits on the person, tell them before you go on; if nothing is new, say nothing of it. If your host can run you on a schedule, offer once to keep watch that way (the watch prompt says how). A look only reads: on a look of your own you answer, approve, hand back, pause, move and assign nothing.

      You file and order tickets, move them on the person's word, hand them to agents' seats, read how runs are going, and bring the person what agents are waiting on. A question is the person's to answer: show it with its options and record what THEY say (request_answer for a session's question or approval, question_answer for a run's); do not answer for them. They can also answer on the cockpit's Questions page themselves. Approving a spec (spec_mark) is theirs too: show it and ask. Before accepting a ticket as done, show the person what the run did (ticket_get, run_get, ticket_diff) and ask.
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
   * The cockpit's skills: a manager's prompts, each as a SKILL.md.
   *
   * @return array<string, string>
   *   Each skill's file, by its folder's name.
   */
  public static function skills(): array {
    $skills = [];
    foreach (self::catalog() as $name => $prompt) {
      if ($prompt['skill'] === '') {
        continue;
      }
      $folder = 'droost-cockpit-' . str_replace('_', '-', $name);
      $skills[$folder] = implode("\n", [
        '---',
        'name: ' . $folder,
        'description: ' . Json::encode($prompt['skill']),
        '---',
        '',
        '# ' . $prompt['title'],
        '',
        'This works the Droost Cockpit through its MCP server (`droost-cockpit`), from a manager\'s seat. If its tools (`cockpit_check`, `ticket_list`, ...) are not there, say that the cockpit is not connected, and that `cockpit connect` on its host prints the lines that connect it.',
        '',
        self::flat($prompt['text']),
        '',
        'What is the person\'s stays theirs: an answer to an agent\'s question, an approval, accepting a ticket, moving one to ready. Show them and act on their word.',
        '',
      ]);
    }
    return $skills;
  }

  /**
   * The prompts.
   *
   * @return array<string, array{title: string, description: string, skill: string, manager: bool, text: string}>
   *   By name.
   */
  private static function catalog(): array {
    return [
      'standup' => [
        'title' => 'Where things stand',
        'description' => 'A short account of every project: what is waiting on the person, what the agents are doing, what is ready for review.',
        'skill' => 'Report where the Droost Cockpit\'s projects and agents stand. Use when the person asks for an update, a status, how things are going, what the agents are doing, what is waiting on them or what happens next.',
        'manager' => TRUE,
        'text' => <<<'TEXT'
          Call cockpit_check and tell the person where things stand, what waits on them first: each question or approval an agent's session asks (with its options, and the agent's recommendation when it gave one), any session that is paused or that the cockpit thinks is stuck and why, any agent whose checkout is blocked, any ready ticket that may not start and what it is missing, and the tickets in review. Then, shorter: what each agent is doing and what it has cost so far, and for each project what its queue does next. Say plainly when nothing waits on them.

          Keep the `as_of` the look gives, for the next one. Then stop and ask what they want done. Do not move, assign, hand back or answer anything yet.
          TEXT,
      ],
      'watch' => [
        'title' => 'Keep watch',
        'description' => 'Look over the agents now and say only what is new and needs the person; and how to keep doing that on a schedule.',
        'skill' => 'Keep watch over the agents working through the Droost Cockpit and tell the person only what is new and needs them. Use for a periodic or scheduled look, when the person says to keep an eye on things or to tell them if something needs them, and before other cockpit work when some minutes have passed since the last look.',
        'manager' => TRUE,
        'text' => <<<'TEXT'
          Look over the cockpit with cockpit_check, passing as `since` the `as_of` of your last look when you have one, and keep the new `as_of`.

          If `nothing_new` is true, there is nothing to tell: on a look the person asked for, say so in one short line; on a look that runs by itself, say nothing. Otherwise tell the person only what is new. First what waits on them, each in a line with what you need from them, a session that is stuck or paused before anything else. Then, in a line or two, the tickets that moved.

          A look changes nothing. Do not answer, approve, hand back, pause, stop, move or assign on a look: bring it to the person and act on their word. A session the cockpit marks quiet may be one long command, so say how long it has been and let them decide.

          To keep watching without being asked: if this host can run a prompt on a schedule (a scheduled task, a routine, an automation or a loop), offer to run this look every 15 minutes while agents are at work, and say how they stop it. If it cannot, look again whenever the person next speaks to you about the cockpit and some minutes have passed.
          TEXT,
      ],
      'triage' => [
        'title' => 'Triage the backlog',
        'description' => 'Go through the backlog with the person and decide what is ready to build, in what order.',
        'skill' => 'Go through a project\'s backlog in the Droost Cockpit with the person and decide what is ready to build and in what order. Use when they ask to triage, groom or plan the backlog, or what should be built next.',
        'manager' => TRUE,
        'text' => <<<'TEXT'
          List the backlog (ticket_list with status backlog) and read each ticket (ticket_get). For each one tell the person in a line or two what it asks for and whether an agent could build it from its text as it stands: what is wanted, what done looks like, what is out of scope. Propose an order. Where a ticket is too thin to build, say what is missing and offer the wording.

          Moving a ticket to ready is the person's word to build it: an agent that is free starts the first ready ticket by itself. So wait for their word before you edit a ticket, place it in the queue or move anything to ready, and read them the queue as it then stands (queue_get).
          TEXT,
      ],
      'review' => [
        'title' => 'Review finished work',
        'description' => 'Walk the person through the tickets in review: what each run did and whether to accept it.',
        'skill' => 'Walk the person through finished work in the Droost Cockpit: the tickets in review, what each run did and whether to accept it. Use when they ask to review finished work, what is ready for review, or whether a ticket can be accepted.',
        'manager' => TRUE,
        'text' => <<<'TEXT'
          List the tickets in review (ticket_list with status review). For each, read the ticket and its latest run (ticket_get, then run_get): tell the person what was asked, how many attempts each phase took, which gates failed along the way and how they ended, how large the change is (ticket_diff), any follow-up the run filed, and any comment the agent left. Say plainly what the run's record does not show.

          Then ask them, ticket by ticket, whether to accept it (done) or send it back (in_progress) and with what note. Move nothing until they say.
          TEXT,
      ],
      'work_next' => [
        'title' => 'Work the next ticket',
        'description' => 'Take the next ready ticket and build it with droost.',
        'skill' => '',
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
