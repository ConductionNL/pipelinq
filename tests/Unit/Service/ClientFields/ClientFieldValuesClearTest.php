<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\ClientFields
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\ClientFields;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\ClientFields\ClientFieldValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Emptying a deleted custom field on one client.
 *
 *
 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */
#[CoversClass(\OCA\Pipelinq\Service\ClientFields\ClientFieldValues::class)]
class ClientFieldValuesClearTest extends TestCase {

	/**
	 * A store that records what is saved, or fails.
	 *
	 * @param bool $fails Whether the save throws.
	 *
	 * @return object
	 */
	private function store(bool $fails = false): object {
		return new class($fails) {
			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			public function __construct(private readonly bool $fails) {
			}

			public function saveObject(array $object, ObjectSaveOptions $options): void {
				if ($this->fails === true) {
					throw new RuntimeException('locked');
				}

				$this->saved[] = ['object' => $object, 'options' => $options];
			}
		};
	}//end store()

	/**
	 * The field is emptied, the other fields stay, and the save names the client and its schema.
	 *
	 * @return void
	 */
	public function testTheFieldIsEmptiedOnTheClientAndTheRestStays(): void {
		$store = $this->store();

		$written = (new ClientFieldValues($this->createMock(LoggerInterface::class)))
			->clearOne($store, ['id' => 'c-1', 'name' => 'Acme', 'size' => 'large'], 'size');

		$this->assertTrue($written);
		$this->assertSame(['id' => 'c-1', 'name' => 'Acme', 'size' => null], $store->saved[0]['object']);
		$this->assertSame('c-1', $store->saved[0]['options']->uuid);
		$this->assertSame(['pipelinq', 'client'], [$store->saved[0]['options']->target->register, $store->saved[0]['options']->target->schema]);
	}//end testTheFieldIsEmptiedOnTheClientAndTheRestStays()

	/**
	 * A client that only carries its id in the metadata is still found.
	 *
	 * @return void
	 */
	public function testTheIdComesFromTheMetadataWhenTheRowHasNone(): void {
		$store = $this->store();

		(new ClientFieldValues($this->createMock(LoggerInterface::class)))
			->clearOne($store, ['@self' => ['id' => 'c-9'], 'size' => 'x'], 'size');

		$this->assertSame('c-9', $store->saved[0]['options']->uuid);
	}//end testTheIdComesFromTheMetadataWhenTheRowHasNone()

	/**
	 * A save that fails is logged with the client, and the client counts as not written.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndNotCounted(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with($this->stringContains('kept a deleted field'), ['id' => 'c-1', 'exception' => 'locked']);

		$written = (new ClientFieldValues($logger))->clearOne($this->store(fails: true), ['id' => 'c-1', 'size' => 'x'], 'size');

		$this->assertFalse($written);
	}//end testAFailingSaveIsLoggedAndNotCounted()
}//end class
