<?php

/**
 * Coverage tests for PosCustomerLinkService's failure paths and edge cases.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\PosCustomerLinkService;
use OCA\Pipelinq\Tests\Unit\Support\SourceL10n;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Unreadable stores, unconfigured schemas, caps and the detach path.
 */
#[CoversClass(\OCA\Pipelinq\Service\PosCustomerLinkService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\CastingPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Service\PosContactSearch::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class PosCustomerLinkServiceCoverageTest extends TestCase {

	/**
	 * Object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * App-config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [
		'register' => 'reg',
		'contact_schema' => 'contact',
		'posTransaction_schema' => 'txn',
		'posTransactionLine_schema' => 'line',
	];

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over the current config.
	 *
	 * @return PosCustomerLinkService
	 */
	private function service(): PosCustomerLinkService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => ($this->config[$key] ?? $default)
		);

		return new PosCustomerLinkService(appConfig: $appConfig, logger: $this->logger, objectService: $this->objects, l10n: SourceL10n::for(test: $this));
	}//end service()

	/**
	 * Wrap a row as an entity.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntityInterface
	 */
	private static function entity(array $row): ObjectEntityInterface {
		$entity = new ObjectEntity();
		$entity->setUuid((string)($row['id'] ?? ''));
		$entity->setObject($row);

		return $entity;
	}//end entity()

	/**
	 * A failing search read is logged and gives no customers.
	 *
	 * @return void
	 */
	public function testAFailingSearchGivesNone(): void {
		$this->objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning')->with('Pipelinq: contact search failed', $this->arrayHasKey('exception'));

		$this->assertSame([], $this->service()->searchCustomers(query: 'jan'));
	}//end testAFailingSearchGivesNone()

	/**
	 * The search stops at the cap.
	 *
	 * @return void
	 */
	public function testSearchStopsAtTheCap(): void {
		$this->objects->method('findAll')->willReturn(
			[['id' => 'a', 'name' => 'Jan A'], ['id' => 'b', 'name' => 'Jan B'], ['id' => 'c', 'name' => 'Jan C']]
		);

		$found = $this->service()->searchCustomers(query: 'jan', limit: 2);

		$this->assertSame(['a', 'b'], array_column($found, 'id'));
	}//end testSearchStopsAtTheCap()

	/**
	 * Without a contact schema, a search is not found.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredContactSchemaIsNotFound(): void {
		unset($this->config['contact_schema']);

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('The contact register or schema is not configured.');
		$this->service()->searchCustomers(query: 'jan');
	}//end testAnUnconfiguredContactSchemaIsNotFound()

	/**
	 * Without a POS schema, history is not found.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredPosSchemaIsNotFound(): void {
		unset($this->config['posTransaction_schema']);

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('The POS register or schema is not configured.');
		$this->service()->getCustomerHistory(contactUuid: 'c1');
	}//end testAnUnconfiguredPosSchemaIsNotFound()

	/**
	 * A failing history read gives no history.
	 *
	 * @return void
	 */
	public function testAFailingHistoryReadGivesNone(): void {
		$this->objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: POS customer history fetch failed', $this->callback(static fn (array $c): bool => $c['customer'] === 'c1'));

		$this->assertSame([], $this->service()->getCustomerHistory(contactUuid: 'c1'));
	}//end testAFailingHistoryReadGivesNone()

	/**
	 * History takes the id and date from @self when the row has none, and counts 0 lines
	 * when the line read fails.
	 *
	 * @return void
	 */
	public function testHistoryFallsBackToSelfAndZeroLines(): void {
		$this->objects->method('findAll')->willReturnCallback(
			static function (array $config=[]): array {
				if ($config['filters']['schema'] === 'line') {
					throw new RuntimeException('lines down');
				}

				return [['@self' => ['id' => 't1', 'created' => '2026-05-20T10:00:00+00:00'], 'status' => 'confirmed', 'total' => 12.5]];
			}
		);

		$history = $this->service()->getCustomerHistory(contactUuid: 'c1', limit: 5);

		$this->assertCount(1, $history);
		$this->assertSame('t1', $history[0]['id']);
		$this->assertSame('2026-05-20T10:00:00+00:00', $history[0]['createdAt']);
		$this->assertSame(12.5, $history[0]['total']);
		$this->assertSame(0, $history[0]['itemCount']);
	}//end testHistoryFallsBackToSelfAndZeroLines()

	/**
	 * A history depth that is not positive falls back to the default.
	 *
	 * @return void
	 */
	public function testHistoryDepthFallsBackToTheDefault(): void {
		$this->config['customerHistoryDepth'] = '0';
		$this->assertSame(PosCustomerLinkService::DEFAULT_HISTORY_LIMIT, $this->service()->historyDepth());

		$this->config['customerHistoryDepth'] = '500';
		$this->assertSame(50, $this->service()->historyDepth());
	}//end testHistoryDepthFallsBackToTheDefault()

	/**
	 * Detaching clears the customer, the consent and the sync state on an open transaction.
	 *
	 * @return void
	 */
	public function testDetachClearsTheCustomer(): void {
		$this->objects->method('find')->willReturn(
			self::entity(['id' => 't1', 'status' => 'parked', 'customer' => 'c1', 'marketingConsent' => true, 'consentSyncStatus' => 'success'])
		);
		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $o): bool => $o['customer'] === null && $o['marketingConsent'] === false && $o['consentSyncStatus'] === '' && $o['status'] === 'parked'),
			$this->callback(static fn ($options): bool => $options->uuid === 't1' && $options->target->schema === 'txn')
		)->willReturnCallback(static fn (array $o): ObjectEntityInterface => self::entity($o));

		$saved = $this->service()->detachCustomer(transactionId: 't1');

		$this->assertNull($saved['customer']);
	}//end testDetachClearsTheCustomer()

	/**
	 * A transaction that cannot be read is not found.
	 *
	 * @return void
	 */
	public function testAnUnreadableTransactionIsNotFound(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('down'));

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('Transaction not found.');
		$this->service()->detachCustomer(transactionId: 't1');
	}//end testAnUnreadableTransactionIsNotFound()

	/**
	 * Consent sync: a contact without an id fails without a read.
	 *
	 * @return void
	 */
	public function testSyncConsentWithoutAnIdFails(): void {
		$this->objects->expects($this->never())->method('find');

		$this->assertSame('failed', $this->service()->syncConsent(contact: ['name' => 'x'], consent: true));
	}//end testSyncConsentWithoutAnIdFails()

	/**
	 * Consent sync: a failed write after a good re-read fails and is logged.
	 *
	 * @return void
	 */
	public function testSyncConsentWriteFailureFails(): void {
		$this->objects->method('find')->willReturn(self::entity(['id' => 'c1', 'name' => 'Jan', 'vatNumber' => 'NL1']));
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('warning')->with('Pipelinq: marketing-consent sync failed', $this->arrayHasKey('exception'));

		$this->assertSame('failed', $this->service()->syncConsent(contact: ['uuid' => 'c1'], consent: true));
	}//end testSyncConsentWriteFailureFails()
}//end class
