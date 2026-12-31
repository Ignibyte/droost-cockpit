<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Support\Json;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * What a page may hold, held to when it is written and when it is drawn.
 *
 * A page is content: Markdown (text, lists, links and tables) and
 * components. A component is a fenced block whose first line is `component`
 * and then a component's name, with its attributes as a JSON object inside
 * it; a block marked `chart` alone is the chart component, as it was before
 * there were others. The page holds the name and the attributes, and the
 * code that draws is in a file (PageComponents). The page is drawn, and
 * nothing in it runs. That is kept three times over:
 *
 * - check() refuses, before anything is saved, content in which the parser
 *   finds HTML of any kind, an image, a link to anything but an http, an
 *   https or a mailto address or one with no scheme, a block that names a
 *   component there is none of, or attributes the component cannot draw
 *   from. What stands inside any other code is text, and is not refused.
 * - html() draws with the settings the cockpit's `md` filter has: HTML is
 *   shown as text and an unsafe link gets no address, so a row written past
 *   check() still draws nothing live. A component is drawn by its own
 *   template, for whoever is reading; a block that names none there is, or
 *   whose attributes do not read, is shown as the code it is, and an image
 *   as the words that describe it.
 * - Every page of the cockpit is sent with a policy that runs only the
 *   cockpit's own scripts (Http\PageHeaders).
 *
 * A page that needs more than this is an extension, and a refusal says so.
 */
final class PageContent implements NodeRendererInterface {

  /**
   * The most components one page has, charts among them.
   */
  public const COMPONENTS = 20;

  /**
   * How a fenced block says it is a chart, and the chart component's name.
   */
  public const CHART = 'chart';

  /**
   * How a fenced block says it is a component: this word, then the name.
   */
  public const COMPONENT = 'component';

  /**
   * The schemes a link's address may have; one with none is allowed too.
   */
  public const SCHEMES = ['http', 'https', 'mailto'];

  /**
   * What every refusal of content ends with.
   */
  public const EXTENSION = 'A page that needs more (markup, script, an image, behaviour of its own) is an extension: docs/extending.md says how.';

  /**
   * The converter, made when first used.
   */
  private ?GithubFlavoredMarkdownConverter $converter = NULL;

  /**
   * Who is reading the page that is being drawn, while html() draws it.
   */
  private ?ActorInterface $reader = NULL;

  public function __construct(private readonly PageComponents $components) {}

  /**
   * Refuses content a page may not hold, and says what was found.
   *
   * @param string $content
   *   The page's content, Markdown.
   *
   * @throws \Droost\Cockpit\CockpitError
   *   When it holds HTML, an image, a link that is not safe to follow, a
   *   block that names a component there is none of, a component that
   *   cannot be drawn from what its block holds, or too many components.
   */
  public function check(string $content): void {
    $blocks = 0;
    $charts = 0;
    // The content is read and not drawn: a component draws when a page is
    // read, for its reader, and never when it is saved.
    $document = (new MarkdownParser($this->converter()->getEnvironment()))->parse($content);
    foreach ($document->iterator() as $node) {
      if ($node instanceof HtmlBlock || $node instanceof HtmlInline) {
        throw self::more('HTML: ' . self::quoted($node->getLiteral()));
      }
      if ($node instanceof Image) {
        throw self::more('an image: ' . self::quoted($node->getUrl()));
      }
      if ($node instanceof Link && !self::safe($node->getUrl())) {
        throw self::more(sprintf('a link to %s, and a link goes to an http, an https or a mailto address, or to one inside the cockpit', self::quoted($node->getUrl())));
      }
      $name = $node instanceof FencedCode ? self::named($node) : NULL;
      if (!$node instanceof FencedCode || $name === NULL) {
        continue;
      }
      $blocks++;
      if ($blocks > self::COMPONENTS) {
        throw CockpitError::invalid(sprintf('component block %d of the page is one too many: a page has at most %d components, charts among them. Nothing was saved.', $blocks, self::COMPONENTS));
      }
      $component = $this->components->component($name);
      if ($component === NULL) {
        throw CockpitError::invalid(sprintf(
          'component block %d of the page names %s, and there is no component of that name: the components are %s. Nothing was saved.',
          $blocks,
          Json::encode(mb_strlen($name) > 60 ? mb_substr($name, 0, 59) . '…' : $name),
          implode(', ', array_keys($this->components->all())),
        ));
      }
      // A chart is said by its number among the charts, in the words a
      // refused chart always had; any other by its number among the
      // page's component blocks, with what the component takes.
      $chart = $name === self::CHART;
      $charts += $chart ? 1 : 0;
      $attributes = PageComponents::attributes($node->getLiteral());
      try {
        if ($attributes === NULL) {
          throw CockpitError::invalid($chart ? Chart::NOT_JSON : 'its block does not hold a JSON object: the attributes are written as {"name": "value"}, or the block is left empty.');
        }
        $component->check($attributes);
      }
      catch (CockpitError $refused) {
        throw CockpitError::invalid($chart
          ? sprintf('chart %d of the page cannot be drawn: %s Nothing was saved.', $charts, $refused->getMessage())
          : sprintf('component block %d of the page, %s, cannot be drawn: %s It takes %s. Nothing was saved.', $blocks, Json::encode($name), $refused->getMessage(), PageComponents::taken($component)));
      }
    }
  }

  /**
   * The content as HTML: Markdown drawn, HTML shown as text, components drawn.
   *
   * @param string $content
   *   The page's content.
   * @param \Droost\Cockpit\Domain\ActorInterface|null $reader
   *   Who is reading: each component draws only what this reader may see.
   *   With nobody, a component that reads the cockpit shows nothing.
   */
  public function html(string $content, ?ActorInterface $reader = NULL): string {
    $before = $this->reader;
    $this->reader = $reader;
    try {
      return (string) $this->converter()->convert($content);
    }
    finally {
      $this->reader = $before;
    }
  }

  /**
   * Draws a component's block as the component, and an image as its words.
   *
   * Any other block, one that names a component there is none of, and one
   * whose attributes do not read, is left to the parser's own renderer,
   * which shows it as code. An image is refused when a page is written;
   * one in a row all the same is drawn as the words that describe it, so
   * the reader's browser asks for nothing.
   */
  public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?string {
    if ($node instanceof Image) {
      return $childRenderer->renderNodes($node->children());
    }
    $name = $node instanceof FencedCode ? self::named($node) : NULL;
    if (!$node instanceof FencedCode || $name === NULL) {
      return NULL;
    }
    $attributes = PageComponents::attributes($node->getLiteral());
    return $attributes === NULL ? NULL : $this->components->draw($name, $attributes, $this->reader);
  }

  /**
   * Whether a link's address is one a page may link to.
   *
   * The characters a browser drops from an address are dropped first, so a
   * scheme cannot be hidden behind one.
   */
  public static function safe(string $address): bool {
    $address = preg_replace('/[\x00-\x20\x7F]+/', '', $address) ?? '';
    if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $address, $found) !== 1) {
      return TRUE;
    }
    return in_array(strtolower($found[1]), self::SCHEMES, TRUE);
  }

  /**
   * The component a fenced block names, or NULL when it names none.
   *
   * A block marked `component` and a name names that one, and a block
   * marked `chart` the chart. `component` with no name after it names ''.
   */
  private static function named(FencedCode $block): ?string {
    $words = $block->getInfoWords();
    return match ($words[0] ?? '') {
      self::CHART => self::CHART,
      self::COMPONENT => $words[1] ?? '',
      default => NULL,
    };
  }

  /**
   * The refusal of content that asks for more than a page holds.
   */
  private static function more(string $found): CockpitError {
    return CockpitError::invalid(sprintf('a page holds text, tables and charts, and this one holds %s. Nothing was saved. %s', $found, self::EXTENSION));
  }

  /**
   * What was found, on one line and short enough to say.
   */
  private static function quoted(string $found): string {
    $line = preg_replace('/\s+/u', ' ', trim($found)) ?? '';
    return '"' . (mb_strlen($line) > 80 ? mb_substr($line, 0, 79) . '…' : $line) . '"';
  }

  /**
   * The converter: the `md` filter's settings, and components drawn.
   */
  private function converter(): GithubFlavoredMarkdownConverter {
    if ($this->converter === NULL) {
      $this->converter = new GithubFlavoredMarkdownConverter([
        'html_input' => 'escape',
        'allow_unsafe_links' => FALSE,
        'max_nesting_level' => 40,
      ]);
      $this->converter->getEnvironment()->addRenderer(FencedCode::class, $this, 10);
      $this->converter->getEnvironment()->addRenderer(Image::class, $this, 10);
    }
    return $this->converter;
  }

}
