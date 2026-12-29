<?php

/**
 * Pipelinq BillingBatchPayloadTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BillingBatchPayload;
use OCA\Pipelinq\Service\ClientBillingPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The intake request body and the deterministic batch id.
 *
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\BillingBatchPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\ClientBillingPeriod::class)]
class BillingBatchPayloadTest extends TestCase {

	/**
	 * The client and period the tests batch.
	 *
	 * @return ClientBillingPeriod
	 */
	private function period(): ClientBillingPeriod {
		return new ClientBillingPeriod(clientId: 'c-1', periodStart: '2026-12-01', periodEnd: '2026-12-31');
	}//end period()

	/**
	 * The batch id is the RFC 4122 UUIDv5 of the client, period and sorted entry ids.
	 *
	 * @return void
	 */
	public function testTheBatchIdIsTheUuidV5OfTheSelection(): void {
		$entries = [['id' => 'e-1'], ['id' => 'e-2']];

		// Expected from an independent implementation: uuid.uuid5(NAMESPACE_URL, 'pipelinq:billing-batch:c-1:2026-12-01:2026-12-31:e-1,e-2').
		$batchId = (new BillingBatchPayload())->batchId(period: $this->period(), entries: $entries);
		self::assertSame(expected: '2f0661e0-303a-5921-9c6d-94faf31b9e88', actual: $batchId);
	}//end testTheBatchIdIsTheUuidV5OfTheSelection()

	/**
	 * The same selection in another order gives the same id, and another selection another id.
	 *
	 * @return void
	 */
	public function testTheBatchIdIgnoresOrderAndChangesWithTheSelection(): void {
		$payload = new BillingBatchPayload();
		$forward = $payload->batchId(period: $this->period(), entries: [['id' => 'e-1'], ['id' => 'e-2']]);

		$reversed = $payload->batchId(period: $this->period(), entries: [['id' => 'e-2'], ['id' => 'e-1']]);
		$smaller  = $payload->batchId(period: $this->period(), entries: [['id' => 'e-1']]);
		self::assertSame(expected: $forward, actual: $reversed);
		self::assertNotSame(expected: $forward, actual: $smaller);
	}//end testTheBatchIdIgnoresOrderAndChangesWithTheSelection()

	/**
	 * The body carries the period, the model and the entries as minutes, with an empty project as null.
	 *
	 * @return void
	 */
	public function testTheBodyCarriesThePeriodAndTheEntries(): void {
		$entries = [
			['id' => 'e-1', 'date' => '2026-12-03', 'hours' => 1.5, 'description' => 'Workshop', 'project' => 'p-1'],
			['id' => 'e-2', 'date' => '2026-12-04', 'hours' => 0.25, 'title' => 'Call', 'project' => ''],
		];

		$body = (new BillingBatchPayload())->body(period: $this->period(), entries: $entries, currency: 'USD');

		self::assertSame(expected: 'USD', actual: $body['currency']);
		self::assertSame(expected: 't_and_m', actual: $body['billingModel']);
		self::assertSame(expected: ['start' => '2026-12-01', 'end' => '2026-12-31'], actual: $body['period']);
		self::assertSame(expected: [], actual: $body['expenses']);
		self::assertSame(expected: [
				[
					'externalId' => 'e-1', 'date' => '2026-12-03', 'minutes' => 90, 'description' => 'Workshop',
					'hourlyRate' => null, 'rateRef' => null, 'projectRef' => 'p-1',
				],
				[
					'externalId' => 'e-2', 'date' => '2026-12-04', 'minutes' => 15, 'description' => 'Call',
					'hourlyRate' => null, 'rateRef' => null, 'projectRef' => null,
				],
			], actual: $body['entries']);
	}//end testTheBodyCarriesThePeriodAndTheEntries()
}//end class
