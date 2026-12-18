<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * What a page may hold, held to when it is written and when it is drawn.
 *
 * A page is content: Markdown (text, lists, links and tables) and charts,
 * each chart a fenced block marked `chart` that holds its figures. It is
 * drawn, and nothing in it runs. That is kept three times over:
 *
 * - check() refuses, before anything is saved, content in which the parser
 *   finds HTML of any kind, an image, a link to anything but an http, an
 *   https or a mailto address or one with no scheme, or a chart that cannot
 *   be drawn. What stands inside code is text, and is not refused.
 * - html() draws with the settings the cockpit's `md` filter has: HTML is
 *   shown as text and an unsafe link gets no address, so a row written past
 *   check() still draws nothing live. A chart is drawn by Chart, which
 *   escapes every word; a block whose figures do not read is shown as the
 *   code it is, and an image as the words that describe it.
 * - Every page of the cockpit is sent with a policy that runs only the
 *   cockpit's own scripts (Http\PageHeaders).
 *
 * A page that needs more than this is an extension, and a refusal says so.
 */
final class PageContent implements NodeRendererInterface {

  /**
   * The most charts one page has.
   */
  public const CHARTS = 20;

  /**
   * How a fenced block says it is a chart.
   */
  public const CHART = 'chart';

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
   * Refuses content a page may not hold, and says what was found.
   *
   * @param string $content
   *   The page's content, Markdown.
   *
   * @throws \Droost\Cockpit\CockpitError
   *   When it holds HTML, an image, a link that is not safe to follow or a
   *   chart that cannot be drawn.
   */
  public function check(string $content): void {
    $charts = 0;
    foreach ($this->converter()->convert($content)->getDocument()->iterator() as $node) {
      if ($node instanceof HtmlBlock || $node instanceof HtmlInline) {
        throw self::more('HTML: ' . self::quoted($node->getLiteral()));
      }
      if ($node instanceof Image) {
        throw self::more('an image: ' . self::quoted($node->getUrl()));
      }
      if ($node instanceof Link && !self::safe($node->getUrl())) {
        throw self::more(sprintf('a link to %s, and a link goes to an http, an https or a mailto address, or to one inside the cockpit', self::quoted($node->getUrl())));
      }
      if ($node instanceof FencedCode && self::isChart($node)) {
        $charts++;
        if ($charts > self::CHARTS) {
          throw CockpitError::invalid(sprintf('chart %d of the page is one too many: a page has at most %d charts. Nothing was saved.', $charts, self::CHARTS));
        }
        try {
          Chart::read($node->getLiteral());
        }
        catch (CockpitError $refused) {
          throw CockpitError::invalid(sprintf('chart %d of the page cannot be drawn: %s Nothing was saved.', $charts, $refused->getMessage()));
        }
      }
    }
  }

  /**
   * The content as HTML: Markdown drawn, HTML shown as text, charts drawn.
   */
  public function html(string $content): string {
    return (string) $this->converter()->convert($content);
  }

  /**
   * Draws a block marked `chart` as its chart, and an image as its words.
   *
   * Any other block, and a chart whose figures do not read, is left to the
   * parser's own renderer, which shows it as code. An image is refused
   * when a page is written; one in a row all the same is drawn as the
   * words that describe it, so the reader's browser asks for nothing.
   */
  public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?string {
    if ($node instanceof Image) {
      return $childRenderer->renderNodes($node->children());
    }
    if (!$node instanceof FencedCode || !self::isChart($node)) {
      return NULL;
    }
    try {
      return Chart::read($node->getLiteral())->html();
    }
    catch (CockpitError) {
      return NULL;
    }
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
   * Whether a fenced block is marked as a chart.
   */
  private static function isChart(FencedCode $block): bool {
    return ($block->getInfoWords()[0] ?? '') === self::CHART;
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
   * The converter: the `md` filter's settings, and charts drawn.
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
