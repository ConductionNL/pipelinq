<?php

/**
 * Unit tests for ContactImportService's create-or-update by contactsUid.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\ContactDataBuilder;
use OCA\Pipelinq\Service\ContactImportService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A re-import updates the object already carrying the addressbook UID; a
 * failed lookup or a lookup without a usable uuid creates.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContactImportService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ContactImportServiceTest extends TestCase {
	/**
	 * Build the service over a configured register and contact schema.
	 *
	 * @param ObjectServiceInterface $object The OpenRegister ObjectService mock.
	 *
	 * @return ContactImportService
	 */
	private function buildService(ObjectServiceInterface $object): ContactImportService {
		$config = ['register' => 'reg-1', 'contact_schema' => 'sch-contact'];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$builder = $this->createMock(ContactDataBuilder::class);
		$builder->expects($this->once())->method('buildContactImportData')
			->with(['FN' => 'Alice'], 'uid-1', 'client-1')
			->willReturn(['name' => 'Alice', 'contactsUid' => 'card-1']);

		return new ContactImportService($appConfig, $builder, objectService: $object, registerResolver: new RegisterResolverService(appConfig: $appConfig));
	}//end buildService()

	/**
	 * The stored entity the fake save answers with.
	 *
	 * @return ObjectEntity
	 */
	private function stored(): ObjectEntity {
		$created = new ObjectEntity();
		$created->setUuid('obj-1');
		$created->setObject(['name' => 'Alice']);

		return $created;
	}//end stored()

	/**
	 * A failed lookup creates a new contact rather than failing the import.
	 *
	 * @return void
	 */
	public function testAFailedLookupCreates(): void {
		$object = $this->createMock(ObjectServiceInterface::class);
		$object->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'reg-1', 'schema' => 'sch-contact', 'contactsUid' => 'card-1'], 'limit' => 1])
			->willThrowException(new RuntimeException('index down'));
		$object->expects($this->once())->method('saveObject')
			->with(
				['name' => 'Alice', 'contactsUid' => 'card-1'],
				$this->callback(static fn ($options): bool => $options->uuid === null && $options->target->schema === 'sch-contact')
			)
			->willReturn($this->stored());

		$result = $this->buildService($object)->importAsContact(['FN' => 'Alice'], 'uid-1', 'client-1');

		$this->assertSame('obj-1', $result['id']);
	}//end testAFailedLookupCreates()

	/**
	 * A row that is not an array is skipped and a serialisable entity's id is used.
	 *
	 * @return void
	 */
	public function testAnExistingEntityIsUpdatedPastUnusableRows(): void {
		$existing = new ObjectEntity();
		$existing->setUuid('existing-7');
		$existing->setObject(['name' => 'Alice']);

		$object = $this->createMock(ObjectServiceInterface::class);
		$object->method('findAll')->willReturn(['not-a-row', $existing]);
		$object->expects($this->once())->method('saveObject')
			->with(
				$this->anything(),
				$this->callback(static fn ($options): bool => $options->uuid === 'existing-7')
			)
			->willReturn($this->stored());

		$this->buildService($object)->importAsContact(['FN' => 'Alice'], 'uid-1', 'client-1');
	}//end testAnExistingEntityIsUpdatedPastUnusableRows()
}//end class
