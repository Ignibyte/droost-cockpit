<?php

declare(strict_types=1);

namespace Droost\Cockpit\Extension;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Says that an extension is for some projects, and not for every one.
 *
 * An extension has one class that implements this. Every class in that
 * class's namespace, and below it, is then part of the extension: its
 * navigation providers, panels, checks, tool providers and controllers.
 * The extension is off for every project until an admin turns it on for
 * one, on the Extensions page or with `cockpit extension:on`. For a project
 * it is off for, the cockpit does not ask those classes, answers the
 * extension's pages as not there and refuses its tools
 * (`Droost\Cockpit\Domain\Extensions` keeps the rule).
 *
 * An extension with no such class is there for every project.
 */
#[AutoconfigureTag('cockpit.for_projects')]
interface ForProjectsInterface {

  /**
   * The extension's name: lower-case letters, digits and dashes.
   *
   * It is what `cockpit extension:on` is given, and what a choice is kept
   * under. No two extensions have the same one.
   */
  public function name(): string;

  /**
   * What a person reads: the extension's title, on the pages and in refusals.
   */
  public function title(): string;

}
