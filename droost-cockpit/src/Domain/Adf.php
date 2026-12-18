<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\Support\Json;

/**
 * Jira's document format, turned into the Markdown a ticket's text is.
 *
 * Jira Cloud answers a description as a tree of nodes (the Atlassian
 * Document Format). What the cockpit draws is Markdown, with HTML escaped,
 * so this writes headings, paragraphs, lists, quotes, code, rules, tables,
 * links and marks as Markdown, and what it has no word for as its text. A
 * picture or a file is named and not fetched: nothing here asks Jira for
 * more.
 */
final class Adf {

  /**
   * How deep a tree is read; what is deeper is left out.
   */
  private const DEEPEST = 40;

  /**
   * The nodes that are blocks, and not text within one.
   */
  private const BLOCKS = [
    'paragraph',
    'heading',
    'bulletList',
    'orderedList',
    'taskList',
    'codeBlock',
    'blockquote',
    'panel',
    'rule',
    'table',
    'mediaSingle',
    'mediaGroup',
    'expand',
    'nestedExpand',
  ];

  /**
   * A description as Markdown.
   *
   * @param mixed $document
   *   What Jira answered as the description: a document, or nothing. Text
   *   as it is, for a Jira that answers text.
   */
  public static function markdown(mixed $document): string {
    if (is_string($document)) {
      return trim($document);
    }
    if (!is_array($document)) {
      return '';
    }
    return trim(self::blocks(self::children($document), 0));
  }

  /**
   * Blocks, one after another with an empty line between.
   *
   * @param list<array<string, mixed>> $nodes
   *   The nodes.
   * @param int $depth
   *   How deep in the tree they are.
   */
  private static function blocks(array $nodes, int $depth): string {
    $parts = [];
    foreach ($nodes as $node) {
      $block = rtrim(self::block($node, $depth));
      if ($block !== '') {
        $parts[] = $block;
      }
    }
    return implode("\n\n", $parts);
  }

  /**
   * One block.
   *
   * @param array<string, mixed> $node
   *   The node.
   * @param int $depth
   *   How deep in the tree it is.
   */
  private static function block(array $node, int $depth): string {
    if ($depth > self::DEEPEST) {
      return '';
    }
    $type = Json::string($node, 'type');
    $attrs = Json::record($node['attrs'] ?? NULL);
    $children = self::children($node);
    switch ($type) {
      case 'paragraph':
        return self::inline($children);

      case 'heading':
        $level = is_int($attrs['level'] ?? NULL) ? max(1, min(6, $attrs['level'])) : 1;
        return str_repeat('#', $level) . ' ' . str_replace("\n", ' ', self::inline($children));

      case 'bulletList':
      case 'orderedList':
      case 'taskList':
        $items = [];
        $number = is_int($attrs['order'] ?? NULL) ? max(0, $attrs['order']) : 1;
        foreach ($children as $child) {
          $mark = $type === 'orderedList' ? ($number++) . '. ' : '- ';
          if ($type === 'taskList') {
            $mark .= Json::string(Json::record($child['attrs'] ?? NULL), 'state') === 'DONE' ? '[x] ' : '[ ] ';
          }
          $text = Json::string($child, 'type') === 'taskItem'
            ? self::inline(self::children($child))
            : self::blocks(self::children($child), $depth + 1);
          $items[] = $mark . self::indent($text, str_repeat(' ', strlen($mark)));
        }
        return implode("\n", $items);

      case 'codeBlock':
        $language = preg_replace('/[^A-Za-z0-9_+-]/', '', Json::string($attrs, 'language')) ?? '';
        $code = self::plain($children);
        $fence = str_repeat('`', max(3, self::longestRun($code) + 1));
        return $fence . $language . "\n" . $code . "\n" . $fence;

      case 'blockquote':
      case 'panel':
        return self::indent(self::blocks($children, $depth + 1), '> ', TRUE);

      case 'rule':
        return '---';

      case 'table':
        return self::table($children, $depth);

      case 'mediaSingle':
      case 'mediaGroup':
      case 'media':
        return '*(a file attached in Jira)*';

      case 'expand':
      case 'nestedExpand':
        $title = self::escape(Json::string($attrs, 'title'));
        return trim(($title === '' ? '' : '**' . $title . "**\n\n") . self::blocks($children, $depth + 1));

      default:
        // A block the cockpit has no word for is read for what it holds.
        if ($children === []) {
          return self::inline([$node]);
        }
        return self::holdsBlocks($children) ? self::blocks($children, $depth + 1) : self::inline($children);
    }
  }

  /**
   * Text within a block, with its marks.
   *
   * @param list<array<string, mixed>> $nodes
   *   The nodes.
   */
  private static function inline(array $nodes): string {
    $text = '';
    foreach ($nodes as $node) {
      $attrs = Json::record($node['attrs'] ?? NULL);
      switch (Json::string($node, 'type')) {
        case 'text':
          $text .= self::marked(Json::string($node, 'text'), $node['marks'] ?? NULL);
          break;

        case 'hardBreak':
          $text .= "  \n";
          break;

        case 'mention':
        case 'emoji':
        case 'status':
          $text .= self::escape(Json::string($attrs, 'text', Json::string($attrs, 'shortName')));
          break;

        case 'date':
          $stamp = Json::string($attrs, 'timestamp');
          $text .= ctype_digit($stamp) ? gmdate('Y-m-d', intdiv((int) $stamp, 1000)) : '';
          break;

        case 'inlineCard':
        case 'blockCard':
        case 'embedCard':
          $url = Json::string($attrs, 'url');
          $text .= self::link($url, self::escape($url));
          break;

        case 'media':
        case 'mediaInline':
          $text .= '*(a file attached in Jira)*';
          break;

        default:
          $text .= self::inline(self::children($node));
      }
    }
    return $text;
  }

  /**
   * A run of text with its marks: strong, em, code, strike, link.
   */
  private static function marked(string $text, mixed $marks): string {
    if ($text === '') {
      return '';
    }
    $kinds = [];
    $href = '';
    foreach (is_array($marks) ? $marks : [] as $mark) {
      $mark = Json::record($mark);
      $kinds[] = Json::string($mark, 'type');
      if (Json::string($mark, 'type') === 'link') {
        $href = Json::string(Json::record($mark['attrs'] ?? NULL), 'href');
      }
    }
    if (in_array('code', $kinds, TRUE)) {
      $fence = str_repeat('`', self::longestRun($text) + 1);
      $out = $fence . (str_starts_with($text, '`') ? ' ' : '') . str_replace("\n", ' ', $text) . (str_ends_with($text, '`') ? ' ' : '') . $fence;
    }
    else {
      // The spaces at its ends stay outside the marks, or they are not
      // read as marks.
      preg_match('/\A(\s*)(.*?)(\s*)\z/su', $text, $m);
      $out = self::escape($m[2] ?? $text);
      if ($out !== '') {
        if (in_array('strong', $kinds, TRUE)) {
          $out = '**' . $out . '**';
        }
        if (in_array('em', $kinds, TRUE)) {
          $out = '*' . $out . '*';
        }
        if (in_array('strike', $kinds, TRUE)) {
          $out = '~~' . $out . '~~';
        }
      }
      $out = ($m[1] ?? '') . $out . ($m[3] ?? '');
    }
    return $href === '' ? $out : self::link($href, $out);
  }

  /**
   * A link, when its address is one a page may draw; else its words.
   */
  private static function link(string $url, string $words): string {
    $url = trim($url);
    if ($words === '' || preg_match('#\A(?:https?://|mailto:)[^\s<>()]+\z#i', $url) !== 1) {
      return $words;
    }
    return '[' . $words . '](' . $url . ')';
  }

  /**
   * A table, as Markdown's: its first row the heading.
   *
   * @param list<array<string, mixed>> $rows
   *   The rows.
   * @param int $depth
   *   How deep in the tree the table is.
   */
  private static function table(array $rows, int $depth): string {
    $lines = [];
    $width = 0;
    foreach ($rows as $row) {
      $cells = [];
      foreach (self::children($row) as $cell) {
        $text = self::blocks(self::children($cell), $depth + 1);
        $cells[] = str_replace(['|', "\n"], ['\\|', ' '], $text);
      }
      $width = max($width, count($cells));
      $lines[] = $cells;
    }
    if ($width === 0) {
      return '';
    }
    $out = [];
    foreach ($lines as $n => $cells) {
      $out[] = '| ' . implode(' | ', array_pad($cells, $width, '')) . ' |';
      if ($n === 0) {
        $out[] = '|' . str_repeat(' --- |', $width);
      }
    }
    return implode("\n", $out);
  }

  /**
   * The text some nodes hold, with no marks: what a code block is.
   *
   * @param list<array<string, mixed>> $nodes
   *   The nodes.
   */
  private static function plain(array $nodes): string {
    $text = '';
    foreach ($nodes as $node) {
      $text .= Json::string($node, 'type') === 'hardBreak' ? "\n" : Json::string($node, 'text') . self::plain(self::children($node));
    }
    return $text;
  }

  /**
   * A node's children, each a node.
   *
   * @param array<array-key, mixed> $node
   *   The node.
   *
   * @return list<array<string, mixed>>
   *   Its children.
   */
  private static function children(array $node): array {
    $children = [];
    foreach (is_array($node['content'] ?? NULL) ? $node['content'] : [] as $child) {
      if (is_array($child)) {
        $children[] = Json::record($child);
      }
    }
    return $children;
  }

  /**
   * Whether some nodes are blocks, and not text within one.
   *
   * @param list<array<string, mixed>> $nodes
   *   The nodes.
   */
  private static function holdsBlocks(array $nodes): bool {
    foreach ($nodes as $node) {
      if (in_array(Json::string($node, 'type'), self::BLOCKS, TRUE)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Text with every line after the first set in, or every line.
   */
  private static function indent(string $text, string $with, bool $first = FALSE): string {
    $lines = explode("\n", $text);
    foreach ($lines as $n => $line) {
      if ($n > 0 || $first) {
        $lines[$n] = rtrim($with . $line);
      }
    }
    return implode("\n", $lines);
  }

  /**
   * Text that Markdown reads as text: its marks are escaped.
   */
  private static function escape(string $text): string {
    $text = preg_replace('/([\\\\`*_\[\]<>|~])/', '\\\\$1', $text) ?? $text;
    // What would begin a heading, a list or a quote at the start of a line.
    $text = preg_replace('/^(\s*)([#+-])(?=\s|$)/m', '$1\\\\$2', $text) ?? $text;
    return preg_replace('/^(\s*\d+)([.)])(?=\s|$)/m', '$1\\\\$2', $text) ?? $text;
  }

  /**
   * How many backticks the longest run of them in a text has.
   */
  private static function longestRun(string $text): int {
    preg_match_all('/`+/', $text, $runs);
    return $runs[0] === [] ? 0 : max(array_map(strlen(...), $runs[0]));
  }

}
