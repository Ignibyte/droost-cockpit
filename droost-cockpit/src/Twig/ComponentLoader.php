<?php

declare(strict_types=1);

namespace Droost\Cockpit\Twig;

use Droost\Cockpit\Domain\PageComponents;
use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * Finds a page component's template in the component's own folder.
 *
 * A component is a folder that holds its class, its template and its
 * stylesheet, wherever the class is: in the cockpit or in an extension.
 * Twig is given no path for it. It asks here for
 * `@page_component/<name>.html.twig`, and is answered with the file
 * `<name>.html.twig` beside the class of the component of that name.
 */
final class ComponentLoader implements LoaderInterface {

  public function __construct(private readonly PageComponents $components) {}

  /**
   * {@inheritdoc}
   */
  public function getSourceContext(string $name): Source {
    $file = $this->found($name);
    $code = file_get_contents($file);
    if ($code === FALSE) {
      throw new LoaderError(sprintf('The template of a page component, "%s", cannot be read.', $name));
    }
    return new Source($code, $name, $file);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheKey(string $name): string {
    return $this->found($name);
  }

  /**
   * {@inheritdoc}
   */
  public function isFresh(string $name, int $time): bool {
    return (int) filemtime($this->found($name)) <= $time;
  }

  /**
   * {@inheritdoc}
   */
  public function exists(string $name): bool {
    return $this->file($name) !== NULL;
  }

  /**
   * The file of a template's name, or Twig's "not found".
   */
  private function found(string $name): string {
    return $this->file($name) ?? throw new LoaderError(sprintf('There is no template "%s": a page component\'s template is the file <name>.html.twig in its folder.', $name));
  }

  /**
   * The file of a template's name, or NULL when the name is not one of these.
   */
  private function file(string $name): ?string {
    if (preg_match('#^@page_component/([a-z][a-z0-9-]*)\.html\.twig$#', $name, $found) !== 1) {
      return NULL;
    }
    return $this->components->file($found[1], 'html.twig');
  }

}
