<?php

/**
 * Unit tests for SurveyTicketReader.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener\Support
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/customer-satisfaction/spec.md#requirement-automated-invitation-dispatch-on-interaction-completion
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener\Support;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Listener\Support\SurveyTicketReader;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reads a ticket and its contact for the survey dispatch.
 */
class SurveyTicketReaderTest extends TestCase {
	/**
	 * A reader over the given find() result, with the register configured as $register.
	 *
	 * @param ObjectEntity|RuntimeException|null $found    What find() returns or throws.
	 * @param string                             $register The configured register.
	 * @param int                                $warnings How many warnings are expected.
	 *
	 * @return SurveyTicketReader The reader.
	 */
	private function reader(ObjectEntity|RuntimeException|null $found, string $register = 'reg-1', int $warnings = 0): SurveyTicketReader {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => $register,
				'contact_schema' => 'sch-contact',
				default => $default,
			}
		);

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$find = $objects->method('find');
		if ($found instanceof RuntimeException) {
			$find->willThrowException(exception: $found);
		} else {
			$find->willReturn(value: $found);
		}

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->exactly(count: $warnings))->method('warning');

		return new SurveyTicketReader(objectService: $objects, appConfig: $config, logger: $logger);
	}//end reader()

	/**
	 * An entity holding the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('p-1');
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * A found object's data is returned.
	 *
	 * @return void
	 */
	public function testReadReturnsTheData(): void {
		$data = $this->reader(found: $this->entity(data: ['status' => 'closed']))->read(uuid: 't-1', schema: 'sch-ticket');
		$this->assertSame(expected: 'closed', actual: ($data['status'] ?? null));
	}//end testReadReturnsTheData()

	/**
	 * Without a configured register nothing is read.
	 *
	 * @return void
	 */
	public function testReadWithoutRegisterIsNull(): void {
		$data = $this->reader(found: $this->entity(data: ['status' => 'closed']), register: '')->read(uuid: 't-1', schema: 'sch-ticket');
		$this->assertNull(actual: $data);
	}//end testReadWithoutRegisterIsNull()

	/**
	 * A failed read is logged and returns null.
	 *
	 * @return void
	 */
	public function testFailedReadIsLoggedAndNull(): void {
		$data = $this->reader(found: new RuntimeException(message: 'gone'), warnings: 1)->read(uuid: 't-1', schema: 'sch-ticket');
		$this->assertNull(actual: $data);
	}//end testFailedReadIsLoggedAndNull()

	/**
	 * A ticket without a contact yields only its client.
	 *
	 * @return void
	 */
	public function testContactWithoutUuidIsTheClient(): void {
		$contact = $this->reader(found: null)->contactFor(ticket: ['client' => 'c-1']);
		$this->assertSame(expected: ['client' => 'c-1'], actual: $contact);
	}//end testContactWithoutUuidIsTheClient()

	/**
	 * A readable contact is merged with the client and its id.
	 *
	 * @return void
	 */
	public function testReadableContactIsMerged(): void {
		$contact = $this->reader(found: $this->entity(data: ['email' => 'ann@example.org']))
			->contactFor(ticket: ['client' => 'c-1', 'contact' => 'p-1']);
		$this->assertSame(expected: ['client' => 'c-1', 'id' => 'p-1', 'email' => 'ann@example.org'], actual: $contact);
	}//end testReadableContactIsMerged()
}//end class
