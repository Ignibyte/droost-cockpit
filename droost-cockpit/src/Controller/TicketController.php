<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Checkout;
use Droost\Cockpit\Domain\Extensions;
use Droost\Cockpit\Domain\Jira;
use Droost\Cockpit\Domain\Reading;
use Droost\Cockpit\Domain\Tickets;
use Droost\Cockpit\Extension\Does;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A project's tickets: the board, one ticket, and what a person does to it.
 */
#[Route('/p/{project}/tickets')]
final class TicketController extends WebController {

  /**
   * Constructs the controller.
   *
   * @param \Droost\Cockpit\Cockpit $cockpit
   *   The cockpit.
   * @param \Droost\Cockpit\Web\Workbench $workbench
   *   Which project is being looked at.
   * @param iterable<\Droost\Cockpit\Extension\TicketPanelInterface> $panels
   *   The panels beside a ticket.
   * @param \Droost\Cockpit\Domain\Checkout $checkout
   *   The project's checkout, when the cockpit has one to read.
   * @param \Droost\Cockpit\Domain\Reading $reading
   *   The questions open on a ticket.
   * @param \Droost\Cockpit\Domain\Extensions $extensions
   *   Which projects an extension that is for projects is on for.
   */
  public function __construct(
    Cockpit $cockpit,
    Workbench $workbench,
    #[AutowireIterator('cockpit.ticket_panel')]
    private readonly iterable $panels,
    private readonly Checkout $checkout,
    private readonly Reading $reading,
    private readonly Extensions $extensions,
  ) {
    parent::__construct($cockpit, $workbench);
  }

  /**
   * The list, or the board when the address says so.
   */
  #[Route('', name: 'cockpit_tickets', methods: ['GET'])]
  public function index(Request $request, string $project): Response {
    $in = $this->project($project);
    $view = $request->query->get('view') === 'board' ? 'board' : 'list';
    $text = trim((string) $request->query->get('q'));
    $assignee = trim((string) $request->query->get('assignee'));
    $tickets = $this->found(fn () => $this->cockpit->tickets->entities($in->id, NULL, $assignee === '' ? NULL : $assignee, $text === '' ? NULL : $text, 1000));
    $columns = array_fill_keys(Tickets::STATES, []);
    foreach ($tickets as $ticket) {
      $columns[$ticket->status][] = $ticket;
    }
    return $this->render('ticket/index.html.twig', [
      'project' => $in,
      'view' => $view,
      'q' => $text,
      'assignee' => $assignee,
      'tickets' => $tickets,
      'columns' => $columns,
      'seats' => $this->cockpit->seats->all($in->id),
      'jira' => $in->readsJira() ? $this->cockpit->jira->about($in) : NULL,
    ]);
  }

  /**
   * Reads the project's tickets from Jira, now.
   *
   * Not found for a project that does not read Jira: it has no such page.
   */
  #[Route('/jira-read', name: 'cockpit_tickets_jira_read', methods: ['POST'], priority: 10)]
  #[Does(tool: 'jira_read', command: 'jira:read')]
  public function jiraRead(Request $request, string $project): Response {
    $in = $this->project($project);
    if (!$in->readsJira()) {
      throw new NotFoundHttpException(sprintf('%s does not read its tickets from Jira.', $in->name));
    }
    $this->fromOurForm($request, 'jira-read');
    $read = NULL;
    if ($this->attempt(function () use ($in, &$read): void {
      $read = $this->cockpit->jira->read($in, [], FALSE, $this->person());
    })) {
      $this->addFlash('success', Jira::line($read ?? []));
    }
    return $this->redirectToRoute('cockpit_tickets', ['project' => $in->slug], Response::HTTP_SEE_OTHER);
  }

  /**
   * Files a ticket.
   */
  #[Route('/new', name: 'cockpit_ticket_new', methods: ['GET', 'POST'], priority: 10)]
  #[Does(tool: 'ticket_create')]
  public function new(Request $request, string $project): Response {
    $in = $this->project($project);
    if ($in->readsJira()) {
      // A ticket is filed in Jira: the page says the rule's own line.
      $this->addFlash('error', ucfirst(Tickets::filedInJira($in)));
      return $this->redirectToRoute('cockpit_tickets', ['project' => $in->slug], Response::HTTP_SEE_OTHER);
    }
    $values = [
      'title' => '',
      'type' => 'feature',
      'body' => '',
      'priority' => '0',
      'spec' => (string) $request->query->get('spec'),
      'waits_on' => '',
    ];
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'ticket');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $key = NULL;
      $filed = $this->attempt(function () use ($in, $values, &$key): void {
        $spec = trim($values['spec']) === '' ? NULL : $this->cockpit->specs->entity($in->id, $values['spec']);
        $ticket = $this->cockpit->tickets->create($in->id, $values['title'], $values['type'], $values['body'], $this->person(), (int) $values['priority']);
        $key = is_string($ticket['id']) ? $ticket['id'] : '';
        if ($spec !== NULL) {
          $this->cockpit->tickets->linkSpec($in->id, $key, $spec, $this->person());
        }
        if (self::keys($values['waits_on']) !== []) {
          $this->cockpit->tickets->update($in->id, $key, ['waits_on' => self::keys($values['waits_on'])], $this->person());
        }
      });
      if ($filed && is_string($key)) {
        $this->addFlash('success', sprintf('%s filed, in backlog.', $key));
        return $this->redirectToRoute('cockpit_ticket', ['project' => $in->slug, 'key' => $key], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('ticket/form.html.twig', [
      'project' => $in,
      'ticket' => NULL,
      'values' => $values,
      'specs' => $this->cockpit->specs->entities($in->id),
    ]);
  }

  /**
   * One ticket.
   */
  #[Route('/{key}', name: 'cockpit_ticket', methods: ['GET'])]
  public function show(Request $request, string $project, string $key): Response {
    $in = $this->project($project);
    $ticket = $this->found(fn () => $this->cockpit->tickets->entity($in->id, $key));
    $panels = [];
    foreach ($this->panels as $panel) {
      // An extension that is off for the ticket's project is not asked.
      if ($this->extensions->asked($panel, $ticket->project)) {
        $panels[] = $panel;
      }
    }
    usort($panels, static fn ($a, $b): int => $a->weight() <=> $b->weight());
    $beside = [];
    foreach ($panels as $panel) {
      $html = $panel->render($ticket);
      if ($html !== NULL) {
        $beside[] = $html;
      }
    }
    $tab = $request->query->get('tab');
    return $this->render('ticket/show.html.twig', [
      'project' => $in,
      'ticket' => $ticket,
      'tab' => in_array($tab, ['diff', 'history'], TRUE) ? $tab : 'ticket',
      'moves' => Tickets::movesOf($ticket),
      'log' => $this->cockpit->tickets->logs($ticket),
      'diff' => $this->cockpit->tickets->diff($ticket),
      'seats' => array_values(array_filter($this->cockpit->seats->all($in->id), static fn ($seat): bool => $seat->project !== NULL)),
      'panels' => $beside,
      'checkout' => $this->checkout->there(),
      // What is open on this ticket, in this project: its sessions' and
      // its runs'. The page is only opened by someone in the project.
      'requests' => $this->reading->requests($ticket),
      'questions' => $this->reading->questions($ticket),
    ]);
  }

  /**
   * Changes a ticket's words.
   */
  #[Route('/{key}/edit', name: 'cockpit_ticket_edit', methods: ['GET', 'POST'])]
  #[Does(tool: 'ticket_update')]
  public function edit(Request $request, string $project, string $key): Response {
    $in = $this->project($project);
    $ticket = $this->found(fn () => $this->cockpit->tickets->entity($in->id, $key));
    if ($ticket->fromJira()) {
      // Its words are Jira's: the page says the rule's own line.
      $this->addFlash('error', ucfirst(Tickets::editedInJira($ticket)));
      return $this->redirectToRoute('cockpit_ticket', ['project' => $in->slug, 'key' => $ticket->key], Response::HTTP_SEE_OTHER);
    }
    $values = [
      'title' => $ticket->title,
      'type' => $ticket->type,
      'body' => $ticket->body,
      'priority' => (string) $ticket->priority,
      'spec' => $ticket->spec === NULL ? '' : $ticket->spec->slug,
      'waits_on' => implode(', ', $ticket->waitsOn),
    ];
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'ticket');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $saved = $this->attempt(function () use ($in, $ticket, $values): void {
        $spec = trim($values['spec']) === '' ? NULL : $this->cockpit->specs->entity($in->id, $values['spec']);
        $this->cockpit->tickets->update($in->id, $ticket->key, [
          'title' => $values['title'],
          'type' => $values['type'],
          'body' => $values['body'],
          'priority' => (int) $values['priority'],
          'waits_on' => self::keys($values['waits_on']),
        ], $this->person());
        if ($spec?->id !== $ticket->spec?->id) {
          $this->cockpit->tickets->linkSpec($in->id, $ticket->key, $spec, $this->person());
        }
      }, sprintf('%s saved.', $ticket->key));
      if ($saved) {
        return $this->redirectToRoute('cockpit_ticket', ['project' => $in->slug, 'key' => $ticket->key], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('ticket/form.html.twig', [
      'project' => $in,
      'ticket' => $ticket,
      'values' => $values,
      'specs' => $this->cockpit->specs->entities($in->id),
    ]);
  }

  /**
   * Moves a ticket, on the person's word.
   */
  #[Route('/{key}/move', name: 'cockpit_ticket_move', methods: ['POST'])]
  #[Does(tool: 'ticket_move', except: 'deciding')]
  public function move(Request $request, string $project, string $key): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'ticket-act');
    $to = self::field($request, 'to');
    $this->attempt(
      fn () => $this->cockpit->tickets->move($in->id, $key, $to, $this->person(), self::field($request, 'reason')),
      sprintf('%s is now %s.', $key, str_replace('_', ' ', $to)),
    );
    return $this->back($request, 'cockpit_ticket', ['project' => $in->slug, 'key' => $key]);
  }

  /**
   * Hands a ticket to a seat, or takes it back.
   */
  #[Route('/{key}/assign', name: 'cockpit_ticket_assign', methods: ['POST'])]
  #[Does(tool: 'ticket_assign')]
  public function assign(Request $request, string $project, string $key): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'ticket-act');
    $name = trim(self::field($request, 'seat'));
    $this->attempt(function () use ($in, $key, $name): void {
      $seat = $name === '' ? NULL : $this->cockpit->seats->byName($name);
      if ($name !== '' && $seat === NULL) {
        throw CockpitError::notFound(sprintf('no seat named %s.', $name));
      }
      $this->cockpit->tickets->assign($in->id, $key, $seat, $this->person());
    }, $name === '' ? sprintf('%s is held by no one.', $key) : sprintf('%s handed to %s.', $key, $name));
    return $this->back($request, 'cockpit_ticket', ['project' => $in->slug, 'key' => $key]);
  }

  /**
   * Comments on a ticket.
   */
  #[Route('/{key}/comment', name: 'cockpit_ticket_comment', methods: ['POST'])]
  #[Does(tool: 'ticket_comment')]
  public function comment(Request $request, string $project, string $key): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'ticket-act');
    $this->attempt(fn () => $this->cockpit->tickets->comment($in->id, $key, self::field($request, 'text'), $this->person()));
    return $this->back($request, 'cockpit_ticket', ['project' => $in->slug, 'key' => $key]);
  }

  /**
   * Removes a ticket: a page that asks once more, and the form on it.
   */
  #[Route('/{key}/remove', name: 'cockpit_ticket_remove', methods: ['GET', 'POST'])]
  #[Does(except: 'removing')]
  public function remove(Request $request, string $project, string $key): Response {
    $in = $this->project($project);
    $ticket = $this->found(fn () => $this->cockpit->tickets->entity($in->id, $key));
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'remove');
      $removed = $this->attempt(
        fn () => $this->cockpit->tickets->remove($in->id, $ticket->key, $this->person(), self::field($request, 'reason')),
        sprintf('%s is removed. The Removed log on the Agents page says so.', $ticket->key),
      );
      return $removed
        ? $this->redirectToRoute('cockpit_tickets', ['project' => $in->slug], Response::HTTP_SEE_OTHER)
        : $this->redirectToRoute('cockpit_ticket', ['project' => $in->slug, 'key' => $ticket->key], Response::HTTP_SEE_OTHER);
    }
    $goes = ['It leaves the board, the list, the queue, the activity on the Agents page and the Dashboard, and every tool\'s and program\'s answer. Its page answers "not found".'];
    if ($ticket->assignee !== NULL) {
      $goes[] = sprintf('%s lets go of it.', $ticket->assignee->name);
    }
    return $this->askToRemove(sprintf('Remove %s?', $ticket->key), [
      'Ticket' => $ticket->key . ' ' . $ticket->title,
      'Project' => $in->name,
      'State' => str_replace('_', ' ', $ticket->status),
    ], $goes, [
      'Its log, its diff, its runs and its sessions are kept. Its runs and sessions stay on their own pages.',
      sprintf('Its id, %s, is never given to another ticket.', $ticket->key),
      'Nothing is erased: whoever runs the cockpit can put it back.',
    ], [
      [$in->name, $this->generateUrl('cockpit_project', ['project' => $in->slug])],
      ['Tickets', $this->generateUrl('cockpit_tickets', ['project' => $in->slug])],
      [$ticket->key, $this->generateUrl('cockpit_ticket', ['project' => $in->slug, 'key' => $ticket->key])],
    ]);
  }

  /**
   * Reads the ticket's diff from the project's checkout, now.
   */
  #[Route('/{key}/diff', name: 'cockpit_ticket_diff_read', methods: ['POST'])]
  #[Does(tool: 'ticket_diff_read', command: 'ticket:diff')]
  public function readDiff(Request $request, string $project, string $key): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'ticket-act');
    $base = trim(self::field($request, 'base', 'HEAD')) ?: 'HEAD';
    $this->attempt(function () use ($in, $key, $base): void {
      $read = $this->checkout->diff($base);
      $this->cockpit->tickets->putDiff($in->id, $key, $read['diff'], $base, $read['head'], $this->person());
    }, sprintf('Read the checkout against %s.', $base));
    return $this->redirectToRoute('cockpit_ticket', ['project' => $in->slug, 'key' => $key, 'tab' => 'diff'], Response::HTTP_SEE_OTHER);
  }

  /**
   * The ticket ids a person typed, apart: by commas or spaces.
   *
   * @return list<string>
   *   The ids.
   */
  private static function keys(string $typed): array {
    $keys = preg_split('/[\s,]+/', trim($typed), -1, PREG_SPLIT_NO_EMPTY);
    return $keys === FALSE ? [] : $keys;
  }

}
