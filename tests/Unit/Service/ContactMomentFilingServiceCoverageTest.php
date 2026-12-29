<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ContactMomentFilingService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for ContactMomentFilingService's read and write failure paths.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContactMomentFilingService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ContactMomentCases::class)]
class ContactMomentFilingServiceCoverageTest extends TestCase {

	/**
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * @var TicketService&MockObject
	 */
	private TicketService $tickets;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->tickets = $this->getMockBuilder(TicketService::class)
			->disableOriginalConstructor()
			->onlyMethods(['isConfigured', 'getObjectService', 'save'])
			->getMock();
		$this->tickets->method('isConfigured')->willReturn(true);
		$this->tickets->method('getObjectService')->willReturn($this->objects);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function service(): ContactMomentFilingService {
		return new ContactMomentFilingService(
			ticketService: $this->tickets,
			userSession: $this->createMock(IUserSession::class),
			logger: $this->logger,
		);
	}//end service()

	/**
	 * An entity whose jsonSerialize() answers the given value.
	 *
	 * @param mixed $data The serialised value.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(mixed $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	public function testFilingNeedsACase(): void {
		$this->objects->expects($this->never())->method('find');

		$this->assertSame(['status' => 400, 'error' => 'A case is required.'], $this->service()->fileOnAlsoCase('cm-1', '  '));
	}//end testFilingNeedsACase()

	public function testFilingAnUnreadableMomentIs404WhenFindThrows(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('debug')->with(
			'ContactMomentFilingService: could not read the contact moment',
			['uuid' => 'cm-1', 'exception' => 'gone']
		);
		$this->tickets->expects($this->never())->method('save');

		$this->assertSame(404, $this->service()->fileOnAlsoCase('cm-1', 'case-b')['status']);
	}//end testFilingAnUnreadableMomentIs404WhenFindThrows()

	public function testFilingIs404WhenTheMomentDoesNotSerialiseToAnArray(): void {
		$this->objects->method('find')->willReturn($this->entity('not-an-array'));

		$this->assertSame(404, $this->service()->fileOnAlsoCase('cm-1', 'case-b')['status']);
	}//end testFilingIs404WhenTheMomentDoesNotSerialiseToAnArray()

	public function testFilingIs500WhenTheSaveFails(): void {
		$this->objects->method('find')->willReturn($this->entity(['id' => 'cm-1', 'caseReferences' => ['case-a']]));
		$this->tickets->method('save')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')->with(
			'ContactMomentFilingService: the filing act could not be saved',
			['exception' => 'db down']
		);

		$this->assertSame(['status' => 500, 'error' => 'The filing could not be saved.'], $this->service()->fileOnAlsoCase('cm-1', 'case-b'));
	}//end testFilingIs500WhenTheSaveFails()

	public function testFilingAnswersTheWrittenMomentWhenTheSavedEntityDoesNotSerialise(): void {
		$this->objects->method('find')->willReturn($this->entity(['id' => 'cm-1', 'caseReferences' => ['case-a']]));
		$this->tickets->expects($this->once())->method('save')
			->with(TicketService::TYPE_CONTACTMOMENT, $this->anything(), 'cm-1')
			->willReturn($this->entity(null));

		$result = $this->service()->fileOnAlsoCase('cm-1', 'case-b');

		$this->assertSame(200, $result['status']);
		$this->assertSame(['case-a', 'case-b'], $result['contactMoment']['caseReferences']);
		$this->assertSame('', $result['contactMoment']['caseFilings'][0]['by']);
	}//end testFilingAnswersTheWrittenMomentWhenTheSavedEntityDoesNotSerialise()

	/**
	 * A blank contact moment id is not read at all: 404.
	 *
	 * @return void
	 */
	public function testFilingABlankMomentIdIs404WithoutARead(): void {
		$this->objects->expects($this->never())->method('find');
		$this->tickets->expects($this->never())->method('save');

		$this->assertSame(
			['status' => 404, 'error' => 'That contact moment could not be read.'],
			$this->service()->fileOnAlsoCase('   ', 'case-b')
		);
	}//end testFilingABlankMomentIdIs404WithoutARead()
}//end class
