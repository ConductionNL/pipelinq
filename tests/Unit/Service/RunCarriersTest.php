<?php

/**
 * The override, demo run, webhook delivery and letter run carriers keep their values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec: none, no behaviour change (tests only).
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Controller\LetterRun;
use OCA\Pipelinq\Service\Demo\DemoRunScope;
use OCA\Pipelinq\Service\Demo\DemoRunTarget;
use OCA\Pipelinq\Service\Forecast\CategoryOverride;
use OCA\Pipelinq\Service\Provider\InboundWebhookDelivery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\Forecast\CategoryOverride::class)]
#[CoversClass(\OCA\Pipelinq\Service\Demo\DemoRunScope::class)]
#[CoversClass(\OCA\Pipelinq\Service\Demo\DemoRunTarget::class)]
#[CoversClass(\OCA\Pipelinq\Service\Provider\InboundWebhookDelivery::class)]
#[CoversClass(\OCA\Pipelinq\Controller\LetterRun::class)]
class RunCarriersTest extends TestCase {

	/**
	 * A category override keeps the category and an optional row.
	 *
	 * @return void
	 */
	public function testCategoryOverrideKeepsCategoryAndRow(): void {
		$with    = new CategoryOverride(category: 'commit', row: ['id' => 'r1']);
		$without = new CategoryOverride(category: 'pipeline', row: null);

		$this->assertSame(expected: 'commit', actual: $with->category);
		$this->assertSame(expected: ['id' => 'r1'], actual: $with->row);
		$this->assertNull(actual: $without->row);
	}

	/**
	 * A category override cannot be rewritten.
	 *
	 * @return void
	 */
	public function testCategoryOverrideCannotBeRewritten(): void {
		$override = new CategoryOverride(category: 'commit', row: null);

		$this->expectException(exception: Error::class);
		$override->category = 'other';
	}

	/**
	 * A demo run target carries the scope it was given.
	 *
	 * @return void
	 */
	public function testDemoRunTargetCarriesItsScope(): void {
		$scope  = new DemoRunScope(uuids: ['u1', 'u2'], runSchema: 'demo-run');
		$target = new DemoRunTarget(journeyId: 'j-1', scope: $scope);

		$this->assertSame(expected: ['u1', 'u2'], actual: $target->scope->uuids);
		$this->assertSame(expected: 'demo-run', actual: $target->scope->runSchema);
		$this->assertSame(expected: 'j-1', actual: $target->journeyId);
	}

	/**
	 * A demo run scope cannot be rewritten.
	 *
	 * @return void
	 */
	public function testDemoRunScopeCannotBeRewritten(): void {
		$scope = new DemoRunScope(uuids: [], runSchema: 's');

		$this->expectException(exception: Error::class);
		$scope->runSchema = 't';
	}

	/**
	 * A webhook delivery keeps the raw body, signature and provider.
	 *
	 * @return void
	 */
	public function testWebhookDeliveryKeepsBodySignatureAndProvider(): void {
		$delivery = new InboundWebhookDelivery(rawBody: '{"a":1}', signature: 'sig', providerId: 'p-1');

		$this->assertSame(expected: '{"a":1}', actual: $delivery->rawBody);
		$this->assertSame(expected: 'sig', actual: $delivery->signature);
		$this->assertSame(expected: 'p-1', actual: $delivery->providerId);
	}

	/**
	 * A webhook delivery cannot be rewritten.
	 *
	 * @return void
	 */
	public function testWebhookDeliveryCannotBeRewritten(): void {
		$delivery = new InboundWebhookDelivery(rawBody: 'b', signature: 's', providerId: 'p');

		$this->expectException(exception: Error::class);
		$delivery->signature = 'forged';
	}

	/**
	 * A letter run starts empty and fills its mutable parts.
	 *
	 * @return void
	 */
	public function testLetterRunStartsEmptyAndCanBeFilled(): void {
		$run = new LetterRun(clientId: 'c-1', templateId: 't-1');

		$this->assertSame(expected: 'c-1', actual: $run->clientId);
		$this->assertSame(expected: 't-1', actual: $run->templateId);
		$this->assertSame(expected: [], actual: $run->records);
		$this->assertSame(expected: [], actual: $run->template);
		$this->assertSame(expected: '', actual: $run->filename);

		$run->filename = 'letter.pdf';
		$this->assertSame(expected: 'letter.pdf', actual: $run->filename);
	}

	/**
	 * A letter run keeps its client and template ids fixed.
	 *
	 * @return void
	 */
	public function testLetterRunIdsCannotBeRewritten(): void {
		$run = new LetterRun(clientId: 'c-1', templateId: 't-1');

		$this->expectException(exception: Error::class);
		$run->clientId = 'c-2';
	}
}
