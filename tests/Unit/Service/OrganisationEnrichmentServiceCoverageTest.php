<?php

/**
 * Coverage tests for OrganisationEnrichmentService: the KvK-number lookup,
 * unreadable clients and clients without a name.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\KvkApiClient;
use OCA\Pipelinq\Service\OrganisationEnrichmentService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for OrganisationEnrichmentService.
 */
#[CoversClass(\OCA\Pipelinq\Service\OrganisationEnrichmentService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class OrganisationEnrichmentServiceCoverageTest extends TestCase {

	/**
	 * Build the service.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param KvkApiClient|null      $kvk     The KvK client.
	 * @param LoggerInterface|null   $logger  The logger.
	 *
	 * @return OrganisationEnrichmentService
	 */
	private function service(ObjectServiceInterface $objects, ?KvkApiClient $kvk = null, ?LoggerInterface $logger = null): OrganisationEnrichmentService {
		return new OrganisationEnrichmentService(
			$kvk ?? $this->createMock(KvkApiClient::class),
			$objects,
			$this->createConfiguredMock(IAppConfig::class, ['getValueString' => '5']),
			$logger ?? $this->createMock(LoggerInterface::class),
		);
	}//end service()

	/**
	 * An object service answering find() with the given data per id.
	 *
	 * @param array<string, mixed> $byId Data (or null) per client id.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objects(array $byId): ObjectServiceInterface {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id) use ($byId) {
				if (($byId[$id] ?? null) === null) {
					return null;
				}

				return $this->createConfiguredMock(ObjectEntityInterface::class, ['jsonSerialize' => $byId[$id]]);
			}
		);
		return $objects;
	}//end objects()

	/**
	 * A client with a KvK number is looked up by number; equal fields are not proposed.
	 *
	 * @return void
	 */
	public function testLooksUpByKvkNumber(): void {
		$kvk = $this->createMock(KvkApiClient::class);
		$kvk->expects($this->never())->method('searchByName');
		$kvk->expects($this->once())->method('companyByNumber')->with('00001008')->willReturn(
			[
				['kvkNummer' => '99999999', 'rechtsvorm' => 'Stichting'],
				['kvkNummer' => '00001008', 'rechtsvorm' => 'Besloten Vennootschap', 'adres' => ['plaats' => 'Breda']],
			]
		);
		$client = ['name' => 'De Molen', 'type' => 'organization', 'kvkNumber' => '00001008', 'place' => 'Breda'];

		$result = $this->service($this->objects(['c1' => $client]), $kvk)->propose(['c1']);

		$this->assertSame(
			[['clientId' => 'c1', 'name' => 'De Molen', 'field' => 'legalForm', 'current' => '', 'found' => 'bv', 'source' => 'KVK', 'differs' => false]],
			$result['proposals']
		);
		$this->assertSame([], $result['notFound']);
	}//end testLooksUpByKvkNumber()

	/**
	 * A KvK number the register does not hold reads as not found.
	 *
	 * @return void
	 */
	public function testUnknownKvkNumberIsNotFound(): void {
		$kvk = $this->createMock(KvkApiClient::class);
		$kvk->method('companyByNumber')->willReturn([['kvkNummer' => '1']]);
		$client = ['name' => 'De Molen', 'type' => 'organization', 'kvkNumber' => '2'];

		$this->assertSame(['De Molen'], $this->service($this->objects(['c1' => $client]), $kvk)->propose(['c1'])['notFound']);
	}//end testUnknownKvkNumberIsNotFound()

	/**
	 * A nameless organisation without a KvK number is not searched.
	 *
	 * @return void
	 */
	public function testNamelessClientIsNotSearched(): void {
		$kvk = $this->createMock(KvkApiClient::class);
		$kvk->expects($this->never())->method('searchByName');

		$result = $this->service($this->objects(['c1' => ['type' => 'organization']]), $kvk)->propose(['c1']);

		$this->assertSame(['proposals' => [], 'notFound' => ['']], $result);
	}//end testNamelessClientIsNotSearched()

	/**
	 * Empty ids, missing clients, failing reads and non-array data are skipped.
	 *
	 * @return void
	 */
	public function testUnreadableClientsAreSkipped(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id) {
				if ($id === 'boom') {
					throw new RuntimeException('denied');
				}

				if ($id === 'odd') {
					return $this->createConfiguredMock(ObjectEntityInterface::class, ['jsonSerialize' => 'text']);
				}

				return null;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('Pipelinq: client not read for enrichment', ['exception' => 'denied']);

		$result = $this->service($objects, null, $logger)->propose(['', 'boom', 'gone', 'odd']);

		$this->assertSame(['proposals' => [], 'notFound' => []], $result);
	}//end testUnreadableClientsAreSkipped()
}//end class
