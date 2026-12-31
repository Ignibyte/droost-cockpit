<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Support\Json;

/**
 * A chart of a page: figures a seat gave, and the drawing made from them.
 *
 * A seat writes no drawing. It gives the figures, as JSON in a block of the
 * page's content marked `chart`:
 *
 * @code
 * {"type": "bar", "title": "Tickets closed", "unit": "tickets",
 *  "labels": ["Mon", "Tue"],
 *  "series": [{"name": "Bugs", "values": [3, 5]}]}
 * @endcode
 *
 * The cockpit reads them here and draws them: an SVG whose every element
 * is written by this class and whose every word is escaped, with the same
 * figures as a table under it for a reader who cannot see the drawing. The
 * drawing names no colour: a series is drawn in a class, and the
 * stylesheet gives the class one of the design system's colours, which
 * have a value for the light theme and one for the dark.
 */
final class Chart {

  /**
   * The kinds of chart the cockpit draws.
   */
  public const TYPES = ['bar', 'line'];

  /**
   * The most labels a chart has, and the most series.
   */
  public const LABELS = 60;
  public const SERIES = 6;

  /**
   * The most characters a title has; a label or a name; a unit.
   */
  public const TITLE = 120;
  public const WORDS = 60;
  public const UNIT = 20;

  /**
   * The largest figure, either side of nought.
   */
  private const LARGEST = 1.0e15;

  /**
   * The drawing's size, and where its plot stands in it.
   */
  private const WIDTH = 720;
  private const HEIGHT = 360;
  private const LEFT = 64;
  private const RIGHT = 16;
  private const TOP = 16;
  private const BOTTOM = 40;

  /**
   * Constructs a chart from figures that were checked.
   *
   * @param string $type
   *   One of TYPES.
   * @param string $title
   *   What the chart shows, one line.
   * @param list<string> $labels
   *   What each place along the chart is.
   * @param list<array{name: string, values: list<int|float>}> $series
   *   Each series: its name, and one figure for each label.
   * @param string $unit
   *   What a figure counts, or ''.
   */
  private function __construct(
    public readonly string $type,
    public readonly string $title,
    public readonly array $labels,
    public readonly array $series,
    public readonly string $unit,
  ) {}

  /**
   * What is said of a block that does not hold a chart's figures.
   */
  public const NOT_JSON = 'its figures are not JSON: an object with "type", "title", "labels" and "series".';

  /**
   * Reads a chart's figures, or refuses them and says why.
   *
   * @param string $figures
   *   The block's text: JSON.
   *
   * @throws \Droost\Cockpit\CockpitError
   *   With the reason alone, for whoever knows which chart it is.
   */
  public static function read(string $figures): self {
    try {
      $given = json_decode($figures, TRUE, 8, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      $given = NULL;
    }
    if (!is_array($given) || array_is_list($given)) {
      throw CockpitError::invalid(self::NOT_JSON);
    }
    return self::of($given);
  }

  /**
   * A chart of figures that were read from JSON, or a refusal that says why.
   *
   * @param array<array-key, mixed> $given
   *   The figures: "type", "title", "labels", "series" and "unit".
   *
   * @throws \Droost\Cockpit\CockpitError
   *   With the reason alone, for whoever knows which chart it is.
   */
  public static function of(array $given): self {
    foreach (array_keys($given) as $key) {
      if (!in_array($key, ['type', 'title', 'labels', 'series', 'unit'], TRUE)) {
        throw CockpitError::invalid(sprintf('it has %s, which a chart does not take: "type", "title", "labels", "series" and "unit" are all.', Json::encode((string) $key)));
      }
    }
    $type = $given['type'] ?? NULL;
    if (!is_string($type) || !in_array($type, self::TYPES, TRUE)) {
      throw CockpitError::invalid(sprintf('its "type" is %s, and the cockpit draws "bar" and "line". A page that needs another kind of chart is an extension: docs/extending.md says how.', Json::encode($type)));
    }
    $title = self::words($given['title'] ?? NULL, self::TITLE);
    if ($title === NULL || $title === '') {
      throw CockpitError::invalid(sprintf('it needs a "title", one line of at most %d characters.', self::TITLE));
    }
    $unit = self::words($given['unit'] ?? '', self::UNIT);
    if ($unit === NULL) {
      throw CockpitError::invalid(sprintf('its "unit" is a word or two of at most %d characters.', self::UNIT));
    }

    $labels = [];
    $names = $given['labels'] ?? NULL;
    if (!is_array($names) || !array_is_list($names) || $names === [] || count($names) > self::LABELS) {
      throw CockpitError::invalid(sprintf('it needs "labels": a list of 1 to %d.', self::LABELS));
    }
    foreach ($names as $name) {
      $label = self::words($name, self::WORDS);
      if ($label === NULL || $label === '') {
        throw CockpitError::invalid(sprintf('each of its "labels" is a word or a number, of at most %d characters.', self::WORDS));
      }
      $labels[] = $label;
    }

    $series = [];
    $lines = $given['series'] ?? NULL;
    if (!is_array($lines) || !array_is_list($lines) || $lines === [] || count($lines) > self::SERIES) {
      throw CockpitError::invalid(sprintf('it needs "series": a list of 1 to %d, each a "name" and its "values".', self::SERIES));
    }
    foreach ($lines as $at => $line) {
      $name = is_array($line) ? self::words($line['name'] ?? NULL, self::WORDS) : NULL;
      if (!is_array($line) || $name === NULL || $name === '' || array_diff(array_keys($line), ['name', 'values']) !== []) {
        throw CockpitError::invalid(sprintf('series %d is not a "name" of at most %d characters and its "values", and nothing else.', $at + 1, self::WORDS));
      }
      $values = $line['values'] ?? NULL;
      if (!is_array($values) || !array_is_list($values) || count($values) !== count($labels)) {
        throw CockpitError::invalid(sprintf('the series %s has %d values for %d labels: it needs one number for each label.', Json::encode($name), is_array($values) ? count($values) : 0, count($labels)));
      }
      $kept = [];
      foreach ($values as $value) {
        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || abs($value) > self::LARGEST) {
          throw CockpitError::invalid(sprintf('the series %s holds %s, which is not a number the cockpit draws: every figure is a number.', Json::encode($name), self::shown($value)));
        }
        $kept[] = $value;
      }
      $series[] = ['name' => $name, 'values' => $kept];
    }
    return new self($type, $title, $labels, $series, $unit);
  }

  /**
   * The chart as the page shows it: its title, the drawing, the figures.
   *
   * @return string
   *   HTML, every word of the chart's escaped.
   */
  public function html(): string {
    $key = '';
    foreach ($this->series as $at => $line) {
      $key .= sprintf('<li><span class="chart__swatch chart__s%d" aria-hidden="true"></span>%s</li>', $at + 1, self::e($line['name']));
    }
    return sprintf(
      '<figure class="chart chart--%s"><figcaption class="chart__title">%s</figcaption>%s<ul class="chart__key">%s</ul>%s</figure>',
      $this->type,
      self::e($this->title),
      $this->svg(),
      $key,
      $this->table(),
    ) . "\n";
  }

  /**
   * The figures as a table: a row for each label, a column for each series.
   */
  public function table(): string {
    $head = '<td></td>';
    foreach ($this->series as $line) {
      $head .= '<th scope="col">' . self::e($line['name']) . '</th>';
    }
    $rows = '';
    foreach ($this->labels as $at => $label) {
      $rows .= '<tr><th scope="row">' . self::e($label) . '</th>';
      foreach ($this->series as $line) {
        $rows .= '<td class="chart__figure">' . self::number($line['values'][$at]) . '</td>';
      }
      $rows .= '</tr>';
    }
    $caption = 'The figures' . ($this->unit === '' ? '' : ', in ' . $this->unit);
    return sprintf('<table class="chart__figures"><caption>%s</caption><thead><tr>%s</tr></thead><tbody>%s</tbody></table>', self::e($caption), $head, $rows);
  }

  /**
   * The drawing: an SVG with no script, no style and no colour of its own.
   */
  public function svg(): string {
    $width = self::WIDTH - self::LEFT - self::RIGHT;
    $height = self::HEIGHT - self::TOP - self::BOTTOM;
    [$low, $high, $step] = $this->scale();
    $y = static fn (int|float $value): float => self::TOP + $height - ($value - $low) / ($high - $low) * $height;
    $count = count($this->labels);
    $band = $width / $count;

    $drawn = '';
    // The lines across, each with its figure at the left.
    $ticks = (int) round(($high - $low) / $step);
    for ($tick = 0; $tick <= $ticks; $tick++) {
      $value = $low + $tick * $step;
      $at = self::at($y($value));
      $drawn .= sprintf('<line class="%s" x1="%d" y1="%s" x2="%d" y2="%s"/>', abs($value) < $step / 1000 ? 'chart__axis' : 'chart__grid', self::LEFT, $at, self::WIDTH - self::RIGHT, $at);
      $drawn .= sprintf('<text class="chart__tick" x="%d" y="%s" dy="4" text-anchor="end">%s</text>', self::LEFT - 8, $at, self::number(abs($value) < $step / 1000 ? 0 : $value));
    }
    // The labels along the foot: every one while they fit, then every nth.
    $every = (int) ceil($count / 12);
    foreach ($this->labels as $at => $label) {
      if ($at % $every === 0) {
        $short = mb_strlen($label) > 14 ? mb_substr($label, 0, 13) . '…' : $label;
        $drawn .= sprintf('<text class="chart__label" x="%s" y="%d" text-anchor="middle">%s</text>', self::at(self::LEFT + ($at + 0.5) * $band), self::TOP + $height + 20, self::e($short));
      }
    }

    foreach ($this->series as $number => $line) {
      $class = 'chart__s' . ($number + 1);
      if ($this->type === 'bar') {
        $bar = $band * 0.8 / count($this->series);
        foreach ($line['values'] as $at => $value) {
          $from = min($y($value), $y(0));
          $drawn .= sprintf(
            '<rect class="chart__bar %s" x="%s" y="%s" width="%s" height="%s"><title>%s</title></rect>',
            $class,
            self::at(self::LEFT + $at * $band + $band * 0.1 + $number * $bar),
            self::at($from),
            self::at(max($bar - 1, 1)),
            self::at(abs($y($value) - $y(0))),
            self::e($this->said($line, $at)),
          );
        }
        continue;
      }
      $points = [];
      $dots = '';
      foreach ($line['values'] as $at => $value) {
        $x = self::at(self::LEFT + ($at + 0.5) * $band);
        $points[] = $x . ',' . self::at($y($value));
        $dots .= sprintf('<circle class="chart__dot %s" cx="%s" cy="%s" r="3.5"><title>%s</title></circle>', $class, $x, self::at($y($value)), self::e($this->said($line, $at)));
      }
      $drawn .= sprintf('<polyline class="chart__line %s" points="%s"/>', $class, implode(' ', $points)) . $dots;
    }

    $label = sprintf('%s: a %s chart of %d series over %d labels. Its figures are in the table under it.', $this->title, $this->type, count($this->series), $count);
    return sprintf(
      '<svg class="chart__drawing" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" role="img" aria-label="%s" focusable="false">%s</svg>',
      self::WIDTH,
      self::HEIGHT,
      self::e($label),
      $drawn,
    );
  }

  /**
   * Where the chart's scale begins and ends, and the step between its lines.
   *
   * Nought is always on it, and its ends are whole steps.
   *
   * @return array{0: float, 1: float, 2: float}
   *   The lowest line, the highest, and the step.
   */
  private function scale(): array {
    $low = 0.0;
    $high = 0.0;
    foreach ($this->series as $line) {
      foreach ($line['values'] as $value) {
        $low = min($low, (float) $value);
        $high = max($high, (float) $value);
      }
    }
    if ($high - $low <= 0.0) {
      $high = 1.0;
    }
    $rough = ($high - $low) / 4;
    $size = 10 ** floor(log10($rough));
    $part = $rough / $size;
    $step = match (TRUE) {
      $part <= 1.0 => 1.0,
      $part <= 2.0 => 2.0,
      $part <= 2.5 => 2.5,
      $part <= 5.0 => 5.0,
      default => 10.0,
    } * $size;
    return [floor($low / $step) * $step, ceil($high / $step) * $step, $step];
  }

  /**
   * One figure in words, for the note a pointer shows over it.
   *
   * @param array{name: string, values: list<int|float>} $line
   *   The series.
   * @param int $at
   *   Which label.
   */
  private function said(array $line, int $at): string {
    return sprintf('%s, %s: %s%s', $line['name'], $this->labels[$at] ?? '', self::number($line['values'][$at] ?? 0), $this->unit === '' ? '' : ' ' . $this->unit);
  }

  /**
   * A figure as it is written: whole, or with up to four places.
   */
  public static function number(int|float $value): string {
    if (is_int($value) || floor($value) === $value) {
      return number_format((float) $value, 0, '.', ',');
    }
    return rtrim(rtrim(number_format($value, 4, '.', ','), '0'), '.');
  }

  /**
   * A place in the drawing, to two places.
   */
  private static function at(float $place): string {
    $text = rtrim(rtrim(number_format($place, 2, '.', ''), '0'), '.');
    return $text === '' || $text === '-0' ? '0' : $text;
  }

  /**
   * Words of a chart on one line, or NULL when they are not such words.
   *
   * A number is taken as its digits: a label is often a year.
   */
  private static function words(mixed $value, int $most): ?string {
    if (is_int($value) || is_float($value)) {
      $value = (string) $value;
    }
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
      return NULL;
    }
    $line = preg_replace('/\s+/u', ' ', trim($value)) ?? '';
    return mb_strlen($line) > $most ? NULL : $line;
  }

  /**
   * What was given where a number belongs, short enough to say.
   */
  private static function shown(mixed $value): string {
    if (is_float($value) && !is_finite($value)) {
      return 'a number too large';
    }
    $text = Json::encode($value);
    return mb_strlen($text) > 40 ? mb_substr($text, 0, 39) . '…' : $text;
  }

  /**
   * Words as text in HTML.
   */
  private static function e(string $words): string {
    return htmlspecialchars($words, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }

}
