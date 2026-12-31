<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Extensions;
use Droost\Cockpit\Domain\PageComponents;
use Droost\Cockpit\Extension\Does;
use Droost\Cockpit\Mcp\Tools;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * What is plugged in to this cockpit: its own parts and its extensions'.
 *
 * It is also where an admin turns an extension that is for projects on and
 * off for each project.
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
   * @param \Droost\Cockpit\Domain\Extensions $extensions
   *   Which extensions are for projects, and which projects each is on for.
   * @param \Symfony\Component\Routing\RouterInterface $router
   *   The cockpit's addresses, for the controllers an extension has.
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
    private readonly Extensions $extensions,
    private readonly RouterInterface $router,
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
    $points = [
      'MCP tool providers' => self::classes($this->toolProviders),
      'Dashboard panels' => self::classes($this->panels),
      'Ticket panels' => self::classes($this->ticketPanels),
      'Agent health checks' => self::classes($this->checks),
      'Checks before a ticket starts' => self::classes($this->readiness),
      'Navigation link providers' => self::classes($this->nav),
      'Components of a page' => $this->pageComponents(),
      'Sources of a chart' => self::named($this->components->sources()),
    ];
    return $this->render('extension/index.html.twig', [
      'points' => $points,
      'tools' => $this->tools->catalog(),
      'listeners' => $listeners,
      'for_projects' => $this->forProjects($points, $listeners),
      'clashes' => $this->extensions->clashLines(),
    ]);
  }

  /**
   * Turns an extension that is for projects on for a project. An admin's.
   */
  #[Route('/extensions/on', name: 'cockpit_extension_on', methods: ['POST'])]
  #[Does(command: 'extension:on')]
  #[IsGranted('ROLE_ADMIN')]
  public function turnOn(Request $request): Response {
    $this->fromOurForm($request, 'extensions');
    $this->attempt(function () use ($request): void {
      $turned = $this->extensions->turnOn(self::field($request, 'name'), self::field($request, 'project'), $this->person());
      $this->addFlash('success', sprintf('%s is on for %s. Its links, pages, panels, checks and tools are there for it from the next click.', $turned['title'], $turned['project']->name));
    });
    return $this->redirectToRoute('cockpit_extensions', ['_fragment' => 'for-projects'], Response::HTTP_SEE_OTHER);
  }

  /**
   * Turns an extension that is for projects off for a project. An admin's.
   */
  #[Route('/extensions/off', name: 'cockpit_extension_off', methods: ['POST'])]
  #[Does(command: 'extension:off')]
  #[IsGranted('ROLE_ADMIN')]
  public function turnOff(Request $request): Response {
    $this->fromOurForm($request, 'extensions');
    $this->attempt(function () use ($request): void {
      $turned = $this->extensions->turnOff(self::field($request, 'name'), self::field($request, 'project'), $this->person());
      $this->addFlash('success', sprintf('%s is off for %s. Nothing of it is there for that project from the next click.', $turned['title'], $turned['project']->name));
    });
    return $this->redirectToRoute('cockpit_extensions', ['_fragment' => 'for-projects'], Response::HTTP_SEE_OTHER);
  }

  /**
   * The extensions that are for projects, as the page lists them.
   *
   * @param array<string, list<array{class: string, own: bool}>> $points
   *   The classes plugged in to each socket.
   * @param array<string, list<string>> $listeners
   *   Who listens for each event.
   *
   * @return list<array{name: string, title: string, classes: list<string>, choices: list<array{project: \Droost\Cockpit\Entity\Project, on: bool, changed_by: string, changed_at: \DateTimeImmutable|null}>}>
   *   Each extension with its classes, and each project the person may use
   *   with whether it is on there.
   */
  private function forProjects(array $points, array $listeners): array {
    // Every class the cockpit knows of: what is plugged in to a socket, who
    // listens, and the controller of each address.
    $known = [];
    foreach ($points as $classes) {
      foreach ($classes as $one) {
        $known[] = $one['class'];
      }
    }
    foreach ($listeners as $names) {
      foreach ($names as $name) {
        $known[] = explode('::', $name)[0];
      }
    }
    foreach ($this->router->getRouteCollection() as $route) {
      $controller = $route->getDefault('_controller');
      if (is_string($controller)) {
        $known[] = explode('::', $controller)[0];
      }
    }
    $person = $this->person();
    $listed = [];
    foreach ($this->extensions->declared() as $name => $extension) {
      $classes = [$extension['class']];
      foreach ($known as $class) {
        if ($this->extensions->of($class) === $extension) {
          $classes[] = $class;
        }
      }
      $classes = array_values(array_unique($classes));
      sort($classes);
      $listed[] = [
        'name' => $name,
        'title' => $extension['title'],
        'classes' => $classes,
        'choices' => $this->extensions->choices($name, $person),
      ];
    }
    return $listed;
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
