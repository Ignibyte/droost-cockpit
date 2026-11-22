<?php

declare(strict_types=1);

namespace Droost\Cockpit\Tests;

use Droost\Cockpit\Http\WorkItemsApi;
use PHPUnit\Framework\TestCase;

/**
 * The contract document and the routes the cockpit serves agree.
 *
 * Needs no database, so it also runs where the sibling checkout is: on the
 * host, outside the container.
 */
final class ContractDocumentTest extends TestCase {

  /**
   * The contract's four routes are this API's first four, word for word.
   */
  public function testTheContractsRoutesAreServed(): void {
    $document = (string) file_get_contents(dirname(__DIR__) . '/docs/cockpit-provider-api.md');
    preg_match_all('/^\| (GET|POST) \| `([^`]+)` \|/m', $document, $rows, PREG_SET_ORDER);
    $documented = array_map(static fn (array $row): array => [$row[1], $row[2]], $rows);

    self::assertCount(4, $documented, 'the contract documents four routes');
    self::assertSame($documented, array_slice(WorkItemsApi::ROUTES, 0, 4));
  }

  /**
   * The copy of the contract here is droost/workflow's, when that is beside.
   */
  public function testTheContractIsDroostWorkflowsOwn(): void {
    $theirs = dirname(__DIR__, 2) . '/droost_workflow/docs/cockpit-provider-api.md';
    if (!is_file($theirs)) {
      self::markTestSkipped('droost_workflow is not checked out beside this project.');
    }
    self::assertFileEquals($theirs, dirname(__DIR__) . '/docs/cockpit-provider-api.md');
  }

}
