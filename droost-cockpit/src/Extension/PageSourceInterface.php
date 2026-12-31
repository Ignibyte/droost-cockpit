<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Droost\Cockpit\Domain\ActorInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A source of a chart's figures: a named function, read when the page is.
 *
 * A chart of a page names a source in place of its figures. The name is
 * looked up among the sources there are, and nothing else is done with it:
 * the code is here, in a file, and never in a page. The cockpit's own are
 * these, and an extension adds one by having a class that implements this.
 */
#[AutoconfigureTag('cockpit.page_source')]
interface PageSourceInterface {

  /**
   * Its name, unique among the sources: lower case letters, digits, dashes.
   */
  public function name(): string;

  /**
   * What its figures are, in a sentence, for whoever writes a page.
   */
  public function gives(): string;

  /**
   * What it takes: the chart's attributes that are the source's.
   *
   * @return array<string, string>
   *   Attribute => what it is.
   */
  public function takes(): array;

  /**
   * Refuses what it cannot read figures from, when a page is saved.
   *
   * @param array<array-key, mixed> $given
   *   The chart's attributes that are not the chart's own.
   *
   * @throws \Droost\Cockpit\CockpitError
   *   With the reason alone.
   */
  public function check(array $given): void;

  /**
   * The figures as they are now, for this reader.
   *
   * @param array<array-key, mixed> $given
   *   What check() passed.
   * @param \Droost\Cockpit\Domain\ActorInterface|null $reader
   *   Who is reading, or NULL when nobody is known to be.
   *
   * @return array{labels: list<string>, series: list<array{name: string, values: list<int|float>}>}|null
   *   A chart's "labels" and "series", or NULL when there is nothing to
   *   show: this reader may not see the figures, or what they are of is
   *   not there.
   */
  public function figures(array $given, ?ActorInterface $reader): ?array;

}
