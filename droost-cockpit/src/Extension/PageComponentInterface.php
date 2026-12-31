<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\Domain\ActorInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One component of a page: the code behind a named block of its Markdown.
 *
 * A page names a component in a fenced block whose first line is
 * `component` and then the component's name, with its attributes as a JSON
 * object inside the block. When the page is read, the component's view()
 * is asked for what stands there, and its template draws it.
 *
 * A component is one folder: this class, a Twig template named after the
 * component (`<name>.html.twig`) and, when it has styles, a stylesheet
 * (`<name>.css`), which the cockpit serves in the one stylesheet of every
 * component. The cockpit's own are these (src/Component/), and an
 * extension adds one by having such a folder: Symfony finds the class.
 *
 * A component is shared by every page, and it draws only: it takes no
 * input from the reader. It is handed who is reading, and draws only what
 * that reader may see.
 */
#[AutoconfigureTag('cockpit.page_component')]
interface PageComponentInterface {

  /**
   * Its name, unique among the components: lower case letters, digits, dashes.
   *
   * The cockpit's own component keeps a name an extension's also takes.
   */
  public function name(): string;

  /**
   * What it draws, in a sentence, for whoever writes a page.
   */
  public function draws(): string;

  /**
   * The attributes it takes.
   *
   * @return array<string, string>
   *   Attribute => what it is, and whether it is needed.
   */
  public function takes(): array;

  /**
   * An example of its attributes, as they are written inside the block: JSON.
   */
  public function example(): string;

  /**
   * Refuses attributes it cannot draw from, when a page is saved.
   *
   * It asks nothing of who is reading and reads nothing a reader may not
   * see: a save is refused for what the block says, never for what is so.
   *
   * @param array<array-key, mixed> $attributes
   *   The attributes the page gave: the block's JSON object.
   *
   * @throws \Droost\Cockpit\CockpitError
   *   With the reason alone ("it needs …"): the cockpit says which block
   *   it is and what the component takes.
   */
  public function check(array $attributes): void;

  /**
   * What its template is drawn with, when the page is read.
   *
   * @param array<array-key, mixed> $attributes
   *   The attributes the page gave, which check() passed.
   * @param \Droost\Cockpit\Domain\ActorInterface|null $reader
   *   Who is reading, or NULL when nobody is known to be.
   *
   * @return array<string, mixed>|null
   *   The template's variables, beside `attributes` and `reader`, which it
   *   is always given. NULL when there is nothing to show: the thing is not
   *   there, or this reader may not see it. The page then holds one line
   *   that says so, the same line for both.
   */
  public function view(array $attributes, ?ActorInterface $reader): ?array;

}
