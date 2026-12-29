<?php

/**
 * Coverage tests for TicketService guards and edge paths.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Mcp\McpAnswer;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unconfigured guards, failing reads, case-set blanks and unparseable instants.
 */
#[CoversClass(\OCA\Pipelinq\Service\TicketService::class)]
#[UsesClass(\OCA\Pipelinq\Mcp\McpAnswer::class)]
#[UsesClass(\OCA\Pipelinq\Service\TaskNameBackfillService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class TicketServiceCoverageTest extends TestCase {

	/**
	 * Build the service over the given config values.
	 *
	 * @param array<string,string>   $values  App-config values.
	 * @param ObjectServiceInterface $objects The object service.
	 * @param LoggerInterface|null   $logger  The logger.
	 *
	 * @return TicketService
	 */
	private function service(array $values, ObjectServiceInterface $objects, ?LoggerInterface $logger=null): TicketService {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => $values[$key] ?? $default
		);

		return new TicketService(
			appConfig: $config,
			logger: $logger ?? new NullLogger(),
			objectService: $objects,
			mcp: new McpAnswer(logger: new NullLogger()),
			registerResolver: new RegisterResolverService(appConfig: $config),
		);
	}//end service()

	/**
	 * Without a ticket schema the service warns, finds nothing and refuses to save.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaWarnsAndRefuses(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->atLeastOnce())->method('warning')
			->with($this->stringContains('"ticket_schema" is not configured'));

		$service = $this->service(['register' => 'reg-1'], $objects, $logger);

		self::assertSame('', $service->getSchemaId());
		self::assertSame([], $service->findByType(TicketService::TYPE_REQUEST));

		$this->expectException(RuntimeException::class);
		$service->save(TicketService::TYPE_REQUEST, ['title' => 'x']);
	}//end testUnconfiguredSchemaWarnsAndRefuses()

	/**
	 * A failing findAll is logged and answers no rows.
	 *
	 * @return void
	 */
	public function testFindByTypeSwallowsAFailingRead(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'TicketService.findByType failed',
			['ticketType' => TicketService::TYPE_REQUEST, 'exception' => 'db down']
		);

		$service = $this->service(['register' => 'reg-1', 'ticket_schema' => 'sch-t'], $objects, $logger);

		self::assertSame([], $service->findByType(TicketService::TYPE_REQUEST));
	}//end testFindByTypeSwallowsAFailingRead()

	/**
	 * A client that is not found leaves the new ticket's municipality unset.
	 *
	 * @return void
	 */
	public function testSaveWithUnknownClientKeepsPayload(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);
		$objects->expects($this->once())->method('saveObject')->with(
			$this->callback(
				static fn (array $object): bool => array_key_exists('municipality', $object) === false
					&& $object['client'] === 'c-404'
			)
		)->willReturn($this->createMock(originalClassName: ObjectEntityInterface::class));

		$service = $this->service(
			['register' => 'reg-1', 'ticket_schema' => 'sch-t', 'client_schema' => 'sch-c'],
			$objects
		);

		$service->save(TicketService::TYPE_REQUEST, ['client' => 'c-404', 'title' => 'x']);
	}//end testSaveWithUnknownClientKeepsPayload()

	/**
	 * Blank references in a case set are ignored, so the remaining ones are not duplicates.
	 *
	 * @return void
	 */
	public function testCaseSetIgnoresBlankReferences(): void {
		$service = $this->service([], $this->createMock(originalClassName: ObjectServiceInterface::class));

		$service->assertFacetFields(
			TicketService::TYPE_CONTACTMOMENT,
			['direction' => 'inbound', 'caseReferences' => ['', 'Z-1', '  ', 'Z-2'], 'primaryCaseReference' => 'Z-2']
		);

		$this->expectException(InvalidArgumentException::class);
		$service->assertFacetFields(
			TicketService::TYPE_CONTACTMOMENT,
			['direction' => 'inbound', 'caseReferences' => ['', 'Z-1', ' Z-1 ']]
		);
	}//end testCaseSetIgnoresBlankReferences()

	/**
	 * A date-time that does not parse is passed through for schema validation to reject.
	 *
	 * @return void
	 */
	public function testSanitizeLeavesUnparseableInstantsUntouched(): void {
		$service = $this->service([], $this->createMock(originalClassName: ObjectServiceInterface::class));

		$out = $service->sanitizeForSave(['occurredAt' => 'gisteren rond lunch', 'resolvedAt' => '2026-03-01 10:00:00+00:00']);

		self::assertSame('gisteren rond lunch', $out['occurredAt']);
		self::assertSame('2026-03-01T10:00:00+00:00', $out['resolvedAt']);
	}//end testSanitizeLeavesUnparseableInstantsUntouched()

	/**
	 * Without a transition engine every lifecycle tool answers not_configured.
	 *
	 * @return void
	 */
	public function testTransitionsWithoutEngineAreNotConfigured(): void {
		$service = $this->service([], $this->createMock(originalClassName: ObjectServiceInterface::class));

		self::assertSame('not_configured', $service->startTicket('t-1')['error']['code']);
		self::assertSame('not_configured', $service->closeTicket('t-1')['error']['code']);
	}//end testTransitionsWithoutEngineAreNotConfigured()
}//end class
