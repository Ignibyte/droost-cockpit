<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Extension\PageComponentInterface;
use Droost\Cockpit\Extension\PageSourceInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Twig\Environment;

/**
 * The components a page may name, and the sources a chart may.
 *
 * A component is the code behind a named block of a page: a class, the
 * cockpit's or an extension's, in a folder with its template and its
 * stylesheet (Extension\PageComponentInterface). A page holds the name and
 * the attributes, and nothing of the code. The name is looked up here,
 * among the components there are, and nothing else is ever done with it.
 *
 * Of two components with one name, the cockpit's own is used; of two
 * extensions', the first found. The other is listed as not used.
 */
final class PageComponents {

  /**
   * What a component's place holds when there is nothing to show.
   *
   * The same line when the thing is not there and when this reader may not
   * see it, so the page tells a reader nothing of what they may not see.
   */
  public const NOTHING = '<p class="page-component page-component--nothing">There is nothing to show here.</p>' . "\n";

  /**
   * What a component's place holds when it failed while it drew.
   */
  public const FAILED = '<p class="page-component page-component--failed">This part of the page could not be drawn.</p>' . "\n";

  /**
   * A name a component or a source may have.
   */
  private const NAME = '/^[a-z][a-z0-9-]{0,39}$/';

  /**
   * The components that are used, by name, made when first asked for.
   *
   * @var array<string, \Droost\Cockpit\Extension\PageComponentInterface>|null
   */
  private ?array $used = NULL;

  /**
   * The components that are not used: a name taken, or not a name.
   *
   * @var list<\Droost\Cockpit\Extension\PageComponentInterface>
   */
  private array $unused = [];

  /**
   * The sources that are used, by name, made when first asked for.
   *
   * @var array<string, \Droost\Cockpit\Extension\PageSourceInterface>|null
   */
  private ?array $sources = NULL;

  /**
   * Constructs the list.
   *
   * @param iterable<\Droost\Cockpit\Extension\PageComponentInterface> $components
   *   Every component there is, the cockpit's and the extensions'.
   * @param iterable<\Droost\Cockpit\Extension\PageSourceInterface> $figures
   *   Every source there is.
   * @param \Closure(): mixed $twig
   *   What gives Twig, asked for only when a component is drawn: Twig's
   *   own extension draws a page through this list.
   * @param \Psr\Log\LoggerInterface $logger
   *   The cockpit's log.
   */
  public function __construct(
    #[AutowireIterator('cockpit.page_component')]
    private readonly iterable $components,
    #[AutowireIterator('cockpit.page_source')]
    private readonly iterable $figures,
    #[AutowireServiceClosure('twig')]
    private readonly \Closure $twig,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * The components a page may name, by name: the cockpit's first.
   *
   * @return array<string, \Droost\Cockpit\Extension\PageComponentInterface>
   *   Name => component.
   */
  public function all(): array {
    if ($this->used === NULL) {
      $own = [];
      $others = [];
      foreach ($this->components as $component) {
        if (self::own($component)) {
          $own[] = $component;
        }
        else {
          $others[] = $component;
        }
      }
      $used = [];
      $this->unused = [];
      foreach ([...$own, ...$others] as $component) {
        $name = $component->name();
        if (preg_match(self::NAME, $name) !== 1 || isset($used[$name])) {
          $this->unused[] = $component;
          continue;
        }
        $used[$name] = $component;
      }
      $this->used = $used;
    }
    return $this->used;
  }

  /**
   * The components no page is drawn by: each has a name another one took.
   *
   * @return list<\Droost\Cockpit\Extension\PageComponentInterface>
   *   The components.
   */
  public function unused(): array {
    $this->all();
    return $this->unused;
  }

  /**
   * The component of a name, or NULL when there is none.
   */
  public function component(string $name): ?PageComponentInterface {
    return $this->all()[$name] ?? NULL;
  }

  /**
   * The sources a chart may name, by name: the cockpit's first.
   *
   * @return array<string, \Droost\Cockpit\Extension\PageSourceInterface>
   *   Name => source.
   */
  public function sources(): array {
    if ($this->sources === NULL) {
      $own = [];
      $others = [];
      foreach ($this->figures as $source) {
        if (self::own($source)) {
          $own[] = $source;
        }
        else {
          $others[] = $source;
        }
      }
      $used = [];
      foreach ([...$own, ...$others] as $source) {
        $name = $source->name();
        if (preg_match(self::NAME, $name) === 1 && !isset($used[$name])) {
          $used[$name] = $source;
        }
      }
      $this->sources = $used;
    }
    return $this->sources;
  }

  /**
   * The source of a name, or NULL when there is none.
   *
   * The name is a key of the list and nothing more: whatever words a page
   * gave, they are compared with the names there are and never run.
   */
  public function source(string $name): ?PageSourceInterface {
    return $this->sources()[$name] ?? NULL;
  }

  /**
   * Whether a component or a source is the cockpit's own.
   */
  public static function own(object $part): bool {
    return str_starts_with($part::class, 'Droost\\Cockpit\\') && !str_starts_with($part::class, 'Droost\\Cockpit\\Tests\\');
  }

  /**
   * The attributes a block holds, or NULL when it holds no JSON object.
   *
   * @param string $inside
   *   What stands inside the block.
   *
   * @return array<array-key, mixed>|null
   *   The attributes; none for a block with nothing inside it.
   */
  public static function attributes(string $inside): ?array {
    if (trim($inside) === '') {
      return [];
    }
    try {
      $given = json_decode($inside, TRUE, 8, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      return NULL;
    }
    if (!is_array($given)) {
      return NULL;
    }
    // An object with nothing in it and a list with nothing in it are read
    // alike, so the words say which it was.
    return ($given === [] ? preg_match('/^\{\s*\}$/', trim($inside)) === 1 : !array_is_list($given)) ? $given : NULL;
  }

  /**
   * What a component takes, in words a refusal can end with.
   */
  public static function taken(PageComponentInterface $component): string {
    $parts = [];
    foreach ($component->takes() as $name => $what) {
      $parts[] = sprintf('"%s" (%s)', $name, rtrim($what, '.'));
    }
    return $parts === [] ? 'no attributes' : implode(', ', $parts);
  }

  /**
   * Draws a component, for one reader.
   *
   * @param string $name
   *   The component's name.
   * @param array<array-key, mixed> $attributes
   *   The attributes the page gave.
   * @param \Droost\Cockpit\Domain\ActorInterface|null $reader
   *   Who is reading.
   *
   * @return string|null
   *   What stands in the block's place: the component as its template
   *   draws it, the line that says there is nothing to show, or the line
   *   that says it could not be drawn. NULL when there is no such
   *   component, or the attributes are not ones it takes: the block is
   *   then shown as the code it is.
   */
  public function draw(string $name, array $attributes, ?ActorInterface $reader): ?string {
    $component = $this->component($name);
    if ($component === NULL) {
      return NULL;
    }
    try {
      $component->check($attributes);
    }
    catch (CockpitError) {
      return NULL;
    }
    try {
      $view = $component->view($attributes, $reader);
      if ($view === NULL) {
        return self::NOTHING;
      }
      $twig = ($this->twig)();
      if (!$twig instanceof Environment) {
        throw new \LogicException('Twig is not there to draw a component with.');
      }
      return $twig->render(self::template($name), $view + ['attributes' => $attributes, 'reader' => $reader]);
    }
    catch (\Throwable $failure) {
      $this->logger->error('The component {component} of a page failed while it drew: {failure}', [
        'component' => $name,
        'class' => $component::class,
        'failure' => $failure->getMessage(),
        'exception' => $failure,
      ]);
      return self::FAILED;
    }
  }

  /**
   * The name Twig knows a component's template by.
   */
  public static function template(string $name): string {
    return sprintf('@page_component/%s.html.twig', $name);
  }

  /**
   * A file of a component's folder, or NULL when the folder has none.
   *
   * @param string $name
   *   The component's name.
   * @param string $ending
   *   Which file: `html.twig` for its template, `css` for its stylesheet.
   */
  public function file(string $name, string $ending): ?string {
    $component = $this->component($name);
    $class = $component === NULL ? FALSE : (new \ReflectionClass($component))->getFileName();
    if ($class === FALSE || !in_array($ending, ['html.twig', 'css'], TRUE)) {
      return NULL;
    }
    $file = dirname($class) . '/' . $name . '.' . $ending;
    return is_file($file) ? $file : NULL;
  }

  /**
   * The styles of every component, an extension's included, as one sheet.
   */
  public function stylesheet(): string {
    $sheet = "/* The components of a page: each part is the stylesheet in a component's folder. */\n"
      . ".page-component--nothing, .page-component--failed { color: var(--ck-text-light); font-style: italic; }\n";
    foreach (array_keys($this->all()) as $name) {
      $file = $this->file($name, 'css');
      $styles = $file === NULL ? FALSE : file_get_contents($file);
      if ($styles !== FALSE && trim($styles) !== '') {
        $sheet .= sprintf("\n/* %s */\n%s\n", $name, trim($styles));
      }
    }
    return $sheet;
  }

  /**
   * What there is to name, for a seat that writes a page.
   *
   * @return array{components: list<array<string, mixed>>, sources: list<array<string, mixed>>}
   *   Every component (its name, what it draws, the attributes it takes,
   *   an example block, whether it is the cockpit's own) and every source
   *   (its name, what it gives, what it takes, whether it is the cockpit's).
   */
  public function catalog(): array {
    $components = [];
    foreach ($this->all() as $name => $component) {
      $components[] = [
        'name' => $name,
        'draws' => $component->draws(),
        'takes' => $component->takes() === [] ? new \stdClass() : $component->takes(),
        'example' => sprintf("```component %s\n%s\n```", $name, trim($component->example())),
        'own' => self::own($component),
      ];
    }
    $sources = [];
    foreach ($this->sources() as $name => $source) {
      $sources[] = [
        'name' => $name,
        'gives' => $source->gives(),
        'takes' => $source->takes() === [] ? new \stdClass() : $source->takes(),
        'own' => self::own($source),
      ];
    }
    return ['components' => $components, 'sources' => $sources];
  }

}
