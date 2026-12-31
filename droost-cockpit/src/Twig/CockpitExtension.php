<?php

declare(strict_types=1);

namespace Droost\Cockpit\Twig;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\Domain\Changes;
use Droost\Cockpit\Domain\Diff;
use Droost\Cockpit\Domain\Extensions;
use Droost\Cockpit\Domain\Health;
use Droost\Cockpit\Domain\PageComponents;
use Droost\Cockpit\Domain\PageContent;
use Droost\Cockpit\Domain\Reading;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\Seat;
use Droost\Cockpit\Http\PageHeaders;
use Droost\Cockpit\Support\Json;
use Droost\Cockpit\Support\Time;
use Droost\Cockpit\Web\Check\LastSeenCheck;
use Droost\Cockpit\Web\Workbench;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * What the cockpit's templates can ask for.
 *
 * What is asked for across projects (cockpit_projects(), cockpit_project(),
 * cockpit_holding()) is kept to the projects the person signed in may use.
 */
final class CockpitExtension extends AbstractExtension {

  /**
   * The Markdown converter, made when first used.
   */
  private ?GithubFlavoredMarkdownConverter $markdown = NULL;

  /**
   * Constructs the extension.
   *
   * @param \Droost\Cockpit\Cockpit $cockpit
   *   The cockpit.
   * @param \Droost\Cockpit\Web\Workbench $workbench
   *   Which project is being looked at.
   * @param \Droost\Cockpit\Domain\Health $health
   *   How each agent is.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requests
   *   The request.
   * @param \Droost\Cockpit\Domain\Changes $changes
   *   The changes the pages' stream tells of.
   * @param \Symfony\Component\Routing\Generator\UrlGeneratorInterface $urls
   *   The cockpit's addresses.
   * @param iterable<\Droost\Cockpit\Extension\NavProviderInterface> $nav
   *   Whoever gives the navigation its links.
   * @param \Droost\Cockpit\Domain\Reading $reading
   *   What a question is about.
   * @param \Droost\Cockpit\Domain\PageContent $pageContent
   *   What draws a page a seat wrote.
   * @param \Droost\Cockpit\Domain\PageComponents $components
   *   The components of a page.
   * @param \Droost\Cockpit\Domain\Extensions $extensions
   *   Which projects an extension that is for projects is on for.
   */
  public function __construct(
    private readonly Cockpit $cockpit,
    private readonly Workbench $workbench,
    private readonly Health $health,
    private readonly RequestStack $requests,
    private readonly Changes $changes,
    private readonly UrlGeneratorInterface $urls,
    #[AutowireIterator('cockpit.nav_provider')]
    private readonly iterable $nav,
    private readonly Reading $reading,
    private readonly PageContent $pageContent,
    private readonly PageComponents $components,
    private readonly Extensions $extensions,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('cockpit_version', static fn (): string => Cockpit::VERSION),
      new TwigFunction('cockpit_project', $this->workbench->project(...)),
      new TwigFunction('cockpit_projects', $this->workbench->projects(...)),
      new TwigFunction('cockpit_nav', $this->nav(...)),
      new TwigFunction('cockpit_health', $this->health->of(...)),
      new TwigFunction('cockpit_holding', $this->holding(...)),
      new TwigFunction('cockpit_sees', $this->workbench->sees(...)),
      new TwigFunction('cockpit_event_line', $this->cockpit->runs->line(...)),
      new TwigFunction('cockpit_ticket_of', $this->cockpit->runs->ticketOf(...)),
      new TwigFunction('cockpit_about', $this->reading->about(...)),
      new TwigFunction('cockpit_stuck', $this->cockpit->sessions->stuck(...)),
      new TwigFunction('cockpit_recordable', $this->cockpit->sessions->recordable(...)),
      new TwigFunction('cockpit_offers', $this->cockpit->sessions->offers(...)),
      new TwigFunction('cockpit_diff_files', Diff::files(...)),
      new TwigFunction('cockpit_inline', PageHeaders::script(...), ['is_safe' => ['html']]),
      new TwigFunction('cockpit_live_url', $this->liveUrl(...)),
      new TwigFunction('cockpit_live_cursor', $this->changes->cursor(...)),
      // What the address of the components' stylesheet ends with: it
      // changes when the styles of any component do.
      new TwigFunction('cockpit_component_styles', fn (): string => substr(sha1($this->components->stylesheet()), 0, 12)),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getFilters(): array {
    return [
      new TwigFilter('md', $this->md(...), ['is_safe' => ['html']]),
      // A page's content: Markdown as `md` draws it, and its components,
      // each drawn for the person who is reading.
      new TwigFilter('page_content', fn (?string $content): string => $this->pageContent->html($content ?? '', $this->workbench->person()), ['is_safe' => ['html']]),
      new TwigFilter('ago', self::ago(...)),
      new TwigFilter('when', self::when(...)),
      new TwigFilter('pretty_json', static fn (mixed $value): string => Json::pretty($value === [] ? new \stdClass() : $value)),
      new TwigFilter('label', static fn (string $state): string => ucfirst(str_replace('_', ' ', $state))),
    ];
  }

  /**
   * The navigation's links, by section, each with whether it is the current.
   *
   * @return array<string, list<array{item: \Droost\Cockpit\Extension\NavItem, active: bool}>>
   *   Section => links.
   */
  public function nav(): array {
    $project = $this->workbench->project();
    $route = $this->requests->getMainRequest()?->attributes->get('_route');
    $route = is_string($route) ? $route : '';
    $items = [];
    foreach ($this->nav as $provider) {
      // An extension that is off for the project looked at is not asked.
      if (!$this->extensions->asked($provider, $project)) {
        continue;
      }
      foreach ($provider->items($project) as $item) {
        $items[] = $item;
      }
    }
    usort($items, static fn ($a, $b): int => $a->weight <=> $b->weight);
    $sections = [];
    foreach ($items as $item) {
      $active = $route === $item->route || ($item->match !== '' && str_starts_with($route, $item->match));
      $sections[$item->section][] = ['item' => $item, 'active' => $active];
    }
    // The first group, then the project's, then the rest as they came.
    $first = array_intersect_key($sections, ['' => TRUE]);
    $own = $project instanceof Project ? array_intersect_key($sections, [$project->name => TRUE]) : [];
    return $first + $own + $sections;
  }

  /**
   * The address of the pages' stream for this page.
   *
   * A page under /p/<project> listens to that project alone; any other to
   * every project of the person's.
   */
  public function liveUrl(): string {
    $project = $this->requests->getMainRequest()?->attributes->get('project');
    return $this->urls->generate('cockpit_live', is_string($project) && $project !== '' ? ['project' => $project] : []);
  }

  /**
   * The tickets a seat holds, in the projects the person may use.
   *
   * @return list<\Droost\Cockpit\Entity\Ticket>
   *   The tickets.
   */
  public function holding(Seat $seat): array {
    return $this->workbench->theirs($this->cockpit->seats->holding($seat));
  }

  /**
   * Markdown as HTML, with any HTML in it shown as text.
   *
   * What an agent or a project wrote is never trusted as markup.
   */
  public function md(?string $markdown): string {
    $this->markdown ??= new GithubFlavoredMarkdownConverter([
      'html_input' => 'escape',
      'allow_unsafe_links' => FALSE,
      'max_nesting_level' => 40,
    ]);
    return (string) $this->markdown->convert($markdown ?? '');
  }

  /**
   * How long ago a time was, in a few words; '' for no time.
   */
  public static function ago(\DateTimeInterface|string|null $time): string {
    $time = is_string($time) ? Time::parse($time) : $time;
    $seconds = Time::ago($time);
    return $seconds === NULL ? '' : ($seconds < 20 ? 'just now' : LastSeenCheck::words($seconds) . ' ago');
  }

  /**
   * A time as the pages write it, UTC; '' for no time.
   */
  public static function when(\DateTimeInterface|string|null $time): string {
    $time = is_string($time) ? Time::parse($time) : $time;
    return $time === NULL ? '' : \DateTimeImmutable::createFromInterface($time)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i') . ' UTC';
  }

}
