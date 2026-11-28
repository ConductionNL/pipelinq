<?php

/**
 * OpenRegister's company leaves, called in process.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\Integration\Providers\CompanySearch;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearchFactoryInterface;
use OCA\OpenRegister\Service\Integration\Providers\KvkLookupInterface;
use OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesSearchInterface;
use OCA\Pipelinq\Service\CompanyRegistryLeaf;
use OCA\Pipelinq\Service\KvkApiClient;
use OCA\Pipelinq\Service\KvkResultMapper;
use OCA\Pipelinq\Service\OpenCorporatesApiClient;
use OCA\Pipelinq\Service\OpenCorporatesResultMapper;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Found live: the KvK and OpenCorporates lookups reached OpenRegister's leaves
 * over a loopback HTTP call without a session (401) and always came back empty.
 *
 * @spec openspec/changes/specify-capability-rows/tasks.md#task-7.1
 */
class CompanyRegistryLeafTest extends TestCase {
	/**
	 * Searches the leaves were asked, as [leaf, search or number].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $asked = [];

	/**
	 * A leaf over answers per call.
	 *
	 * @param array<string,mixed>|RuntimeException $kvk            What the KvK leaf answers.
	 * @param array<string,mixed>|RuntimeException $openCorporates What the OpenCorporates leaf answers.
	 *
	 * @return CompanyRegistryLeaf
	 */
	private function leaf(array|RuntimeException $kvk = ['results' => []], array|RuntimeException $openCorporates = ['results' => []]): CompanyRegistryLeaf {
		$answer = static function (array|RuntimeException $answer): array {
			if ($answer instanceof RuntimeException) {
				throw $answer;
			}

			return $answer;
		};

		$kvkLeaf = $this->createMock(originalClassName: KvkLookupInterface::class);
		$kvkLeaf->method('searchCompanies')->willReturnCallback(
			function (CompanySearch $search) use ($kvk, $answer): array {
				$this->asked[] = ['kvk', $search];
				return $answer($kvk);
			}
		);
		$kvkLeaf->method('lookupByKvkNumber')->willReturnCallback(
			function (string $number) use ($kvk, $answer): array {
				$this->asked[] = ['kvk-company', $number];
				return $answer($kvk);
			}
		);

		$ocLeaf = $this->createMock(originalClassName: OpenCorporatesSearchInterface::class);
		$ocLeaf->method('searchCompanies')->willReturnCallback(
			function (CompanySearch $search) use ($openCorporates, $answer): array {
				$this->asked[] = ['opencorporates', $search];
				return $answer($openCorporates);
			}
		);

		$searches = $this->createMock(originalClassName: CompanySearchFactoryInterface::class);
		$searches->method('search')->willReturnCallback(
			static fn (string $query, int $limit, int $page): CompanySearch => new CompanySearch(query: $query, limit: $limit, page: $page)
		);

		return new CompanyRegistryLeaf(
			kvk: $kvkLeaf,
			openCorporates: $ocLeaf,
			searches: $searches,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end leaf()

	/**
	 * A KvK search by name returns the leaf's rows, asked with the text and page.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-7.1
	 */
	public function testAKvkSearchReturnsTheLeafsRows(): void {
		$rows = $this->leaf(kvk: ['results' => [['kvkNummer' => '69599084', 'naam' => 'Conduction B.V.'], 'not a row']])
			->kvkSearch(query: 'Conduction', limit: 10, page: 1, criteria: ['plaats' => 'Veenendaal']);

		$this->assertSame(expected: [['kvkNummer' => '69599084', 'naam' => 'Conduction B.V.']], actual: $rows);
		$search = $this->asked[0][1];
		$this->assertSame(expected: ['Conduction', 10, 1], actual: [$search->query, $search->limit, $search->page]);
		$this->assertSame(expected: ['plaats' => 'Veenendaal'], actual: $search->criteria);
	}//end testAKvkSearchReturnsTheLeafsRows()

	/**
	 * An unusable source or a throwing leaf reads as null, so the caller falls back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-7.1
	 */
	public function testAnUnusableSourceIsNull(): void {
		$this->assertNull(actual: $this->leaf(kvk: ['unavailable' => true, 'cause' => 'down'])->kvkCompany(kvkNumber: '69599084'));
		$this->assertNull(actual: $this->leaf(openCorporates: new RuntimeException('down'))->openCorporatesSearch(query: 'x', jurisdiction: 'nl', limit: 30, page: 1));
		$this->assertNull(actual: $this->leaf(kvk: ['total' => 0])->kvkSearch(query: 'x', limit: 1, page: 1));
	}//end testAnUnusableSourceIsNull()

	/**
	 * The KvK client asks the leaf in process, not over HTTP.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-7.1
	 */
	public function testTheKvkClientAsksTheLeafInProcess(): void {
		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->expects($this->never())->method('newClient');

		$client = new KvkApiClient(
			clientService: $clients,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			resultMapper: $this->createMock(originalClassName: KvkResultMapper::class),
			urlGenerator: $this->createMock(originalClassName: IURLGenerator::class),
			leaf: $this->leaf(kvk: ['results' => [['kvkNummer' => '69599084']]])
		);

		$this->assertSame(expected: [['kvkNummer' => '69599084']], actual: $client->searchByName(name: 'Conduction'));
		$this->assertSame(expected: [['kvkNummer' => '69599084']], actual: $client->companyByNumber(kvkNumber: '69599084'));
		$this->assertSame(expected: ['kvk', 'kvk-company'], actual: array_column($this->asked, 0));
		$this->assertSame(expected: '69599084', actual: $this->asked[1][1]);
	}//end testTheKvkClientAsksTheLeafInProcess()

	/**
	 * The OpenCorporates client asks the leaf in process for Dutch companies.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-7.1
	 */
	public function testTheOpenCorporatesClientAsksTheLeafInProcess(): void {
		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->expects($this->never())->method('newClient');
		$mapper = $this->createMock(originalClassName: OpenCorporatesResultMapper::class);

		$client = new OpenCorporatesApiClient(
			clientService: $clients,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			resultMapper: $mapper,
			urlGenerator: $this->createMock(originalClassName: IURLGenerator::class),
			leaf: $this->leaf(openCorporates: ['results' => [['name' => 'CONDUCTION B.V.', 'company_number' => '69599084']]])
		);

		$client->search(criteria: ['keywords' => ['Conduction']]);

		$this->assertSame(expected: 'opencorporates', actual: $this->asked[0][0] ?? null);
		$this->assertSame(expected: ['jurisdiction' => 'nl'], actual: $this->asked[0][1]->criteria);
	}//end testTheOpenCorporatesClientAsksTheLeafInProcess()
}//end class
