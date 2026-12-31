<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\PageComponents;
use Droost\Cockpit\Mcp\Tools;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What is plugged in to this cockpit: its own parts and its extensions'.
 */
final class ExtensionController extends WebController {

  /**
   * The cockpit's events an extension can listen for.
   */
  public const EVENTS = [
    'TicketCreated',
    'TicketMoving',
    'TicketMoved',
    'TicketChanged',
    'TicketCommented',
    'RunEventReceived',
    'QuestionAsked',
    'QuestionAnswered',
    'KnowledgeAdded',
    'SpecSaved',
    'SeatReported',
    'SessionRequested',
    'SessionRequestAnswered',
    'SessionStuck',
    'SessionChanged',
  ];

  /**
   * Constructs the controller.
   *
   * @param \Droost\Cockpit\Cockpit $cockpit
   *   The cockpit.
   * @param \Droost\Cockpit\Web\Workbench $workbench
   *   Which project is being looked at.
   * @param \Droost\Cockpit\Mcp\Tools $tools
   *   The MCP tools.
   * @param \Symfony\Component\EventDispatcher\EventDispatcherInterface $dispatcher
   *   The event dispatcher.
   * @param iterable<object> $toolProviders
   *   Whoever gives tools.
   * @param iterable<object> $panels
   *   The dashboard's panels.
   * @param iterable<object> $ticketPanels
   *   The panels beside a ticket.
   * @param iterable<object> $checks
   *   The health checks.
   * @param iterable<object> $readiness
   *   What is looked at before a ticket starts.
   * @param iterable<object> $nav
   *   Whoever gives navigation links.
   * @param \Droost\Cockpit\Domain\PageComponents $components
   *   The components of a page, and the sources of a chart.
   */
  public function __construct(
    Cockpit $cockpit,
    Workbench $workbench,
    private readonly Tools $tools,
    #[Autowire(service: 'event_dispatcher')]
    private readonly EventDispatcherInterface $dispatcher,
    #[AutowireIterator('cockpit.tool_provider')]
    private readonly iterable $toolProviders,
    #[AutowireIterator('cockpit.dashboard_panel')]
    private readonly iterable $panels,
    #[AutowireIterator('cockpit.ticket_panel')]
    private readonly iterable $ticketPanels,
    #[AutowireIterator('cockpit.health_check')]
    private readonly iterable $checks,
    #[AutowireIterator('cockpit.readiness_check')]
    private readonly iterable $readiness,
    #[AutowireIterator('cockpit.nav_provider')]
    private readonly iterable $nav,
    private readonly PageComponents $components,
  ) {
    parent::__construct($cockpit, $workbench);
  }

  /**
   * The list.
   */
  #[Route('/extensions', name: 'cockpit_extensions', methods: ['GET'])]
  public function index(): Response {
    $listeners = [];
    foreach (self::EVENTS as $event) {
      $class = 'Droost\\Cockpit\\Event\\' . $event;
      $names = [];
      foreach ($this->dispatcher->getListeners($class) as $listener) {
        $names[] = self::listenerName($listener);
      }
      $listeners[$event] = $names;
    }
    return $this->render('extension/index.html.twig', [
      'points' => [
        'MCP tool providers' => self::classes($this->toolProviders),
        'Dashboard panels' => self::classes($this->panels),
        'Ticket panels' => self::classes($this->ticketPanels),
        'Agent health checks' => self::classes($this->checks),
        'Checks before a ticket starts' => self::classes($this->readiness),
        'Navigation link providers' => self::classes($this->nav),
        'Components of a page' => $this->pageComponents(),
        'Sources of a chart' => self::named($this->components->sources()),
      ],
      'tools' => $this->tools->catalog(),
      'listeners' => $listeners,
    ]);
  }

  /**
   * The classes of some services, each with whether it is the cockpit's own.
   *
   * @param iterable<object> $services
   *   The services.
   *
   * @return list<array{class: string, own: bool}>
   *   Each class.
   */
  private static function classes(iterable $services): array {
    $classes = [];
    foreach ($services as $service) {
      $classes[] = ['class' => $service::class, 'own' => str_starts_with($service::class, 'Droost\\Cockpit\\')];
    }
    return $classes;
  }

  /**
   * The components of a page: those used, then those that are not.
   *
   * A component is not used when another has its name: the cockpit's own
   * keeps a name an extension's also takes.
   *
   * @return list<array{class: string, own: bool, name: string, unused: bool}>
   *   Each component: its class, whether it is the cockpit's own, its name
   *   and whether no page is drawn by it.
   */
  private function pageComponents(): array {
    $listed = self::named($this->components->all());
    foreach ($this->components->unused() as $component) {
      $listed[] = [
        'class' => $component::class,
        'own' => PageComponents::own($component),
        'name' => $component->name(),
        'unused' => TRUE,
      ];
    }
    return $listed;
  }

  /**
   * Some parts that have names, each with its class and whether it is ours.
   *
   * @param array<string, object> $parts
   *   Name => part.
   *
   * @return list<array{class: string, own: bool, name: string, unused: bool}>
   *   Each part.
   */
  private static function named(array $parts): array {
    $listed = [];
    foreach ($parts as $name => $part) {
      $listed[] = ['class' => $part::class, 'own' => PageComponents::own($part), 'name' => $name, 'unused' => FALSE];
    }
    return $listed;
  }

  /**
   * What to call a listener.
   */
  private static function listenerName(mixed $listener): string {
    if (is_array($listener) && isset($listener[0], $listener[1]) && is_object($listener[0]) && is_string($listener[1])) {
      return $listener[0]::class . '::' . $listener[1];
    }
    return is_object($listener) ? $listener::class : 'a function';
  }

}
