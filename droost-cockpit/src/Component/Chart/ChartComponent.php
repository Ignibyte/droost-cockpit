<?php

declare(strict_types=1);

namespace Droost\Cockpit\Component\Chart;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\ActorInterface;
use Droost\Cockpit\Domain\Chart;
use Droost\Cockpit\Domain\PageComponents;
use Droost\Cockpit\Extension\PageComponentInterface;
use Droost\Cockpit\Support\Json;

/**
 * The chart of a page: drawn from figures the page gives, or from a source.
 *
 * A block marked `chart` alone is this component, as it was before a page
 * had components, and so is one marked `component chart`. Its figures are
 * the page's ("labels" and "series"), or a source's: the page names the
 * source, and the figures are read from it each time the page is. The
 * drawing is Domain\Chart's either way.
 */
final class ChartComponent implements PageComponentInterface {

  /**
   * The attributes that are the chart's own; any other is its source's.
   */
  private const OWN = ['type', 'title', 'unit', 'source'];

  /**
   * Figures that stand in for a source's while the rest is checked.
   */
  private const STAND_IN = ['labels' => ['-'], 'series' => [['name' => '-', 'values' => [0]]]];

  public function __construct(private readonly PageComponents $components) {}

  /**
   * {@inheritdoc}
   */
  public function name(): string {
    return 'chart';
  }

  /**
   * {@inheritdoc}
   */
  public function draws(): string {
    return 'A bar or a line chart, with its figures as a table under it. The figures are the page\'s own ("labels" and "series"), or are read from a source each time the page is read ("source", and what that source takes).';
  }

  /**
   * {@inheritdoc}
   */
  public function takes(): array {
    return [
      'type' => '"bar" or "line"; needed',
      'title' => 'what the chart shows, one line of at most 120 characters; needed',
      'unit' => 'what a figure counts, a word or two',
      'labels' => 'a list of 1 to 60 words or numbers; needed unless a source is named',
      'series' => 'a list of 1 to 6, each a "name" and its "values", one number for each label; needed unless a source is named',
      'source' => 'the name of a source, in place of "labels" and "series": the figures are then read when the page is, for whoever reads it. Any other attribute is the source\'s',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function example(): string {
    return '{"type": "bar", "title": "Tickets closed", "unit": "tickets", "labels": ["Mon", "Tue"], "series": [{"name": "Bugs", "values": [3, 5]}]}';
  }

  /**
   * {@inheritdoc}
   */
  public function check(array $attributes): void {
    if (!array_key_exists('source', $attributes)) {
      Chart::of($attributes);
      return;
    }
    foreach (['labels', 'series'] as $figures) {
      if (array_key_exists($figures, $attributes)) {
        throw CockpitError::invalid(sprintf('it names a "source" and also gives "%s": a chart is drawn from a source or from figures of its own, and not from both.', $figures));
      }
    }
    $name = $attributes['source'];
    $source = is_string($name) ? $this->components->source($name) : NULL;
    if ($source === NULL) {
      $short = is_string($name) && mb_strlen($name) > 60 ? mb_substr($name, 0, 59) . '…' : $name;
      throw CockpitError::invalid(sprintf('its "source" is %s, and there is no source of that name: a source is a name, and the sources are %s.', Json::encode($short), implode(', ', array_keys($this->components->sources()))));
    }
    // The chart's own words are held to as any chart's are.
    Chart::of(array_intersect_key($attributes, array_flip(['type', 'title', 'unit'])) + self::STAND_IN);
    try {
      $source->check(array_diff_key($attributes, array_flip(self::OWN)));
    }
    catch (CockpitError $refused) {
      $takes = [];
      foreach ($source->takes() as $attribute => $what) {
        $takes[] = sprintf('"%s" (%s)', $attribute, rtrim($what, '.'));
      }
      throw CockpitError::invalid(sprintf('%s The source %s takes %s.', $refused->getMessage(), $source->name(), $takes === [] ? 'nothing' : implode(', ', $takes)));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function view(array $attributes, ?ActorInterface $reader): ?array {
    if (!array_key_exists('source', $attributes)) {
      return ['drawing' => Chart::of($attributes)->html()];
    }
    $name = $attributes['source'];
    $source = is_string($name) ? $this->components->source($name) : NULL;
    $figures = $source?->figures(array_diff_key($attributes, array_flip(self::OWN)), $reader);
    if ($figures === NULL) {
      return NULL;
    }
    $own = array_intersect_key($attributes, array_flip(['type', 'title', 'unit']));
    return ['drawing' => Chart::of($own + ['labels' => $figures['labels'], 'series' => $figures['series']])->html()];
  }

}
