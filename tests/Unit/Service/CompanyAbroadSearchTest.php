<?php

/**
 * CompanyAbroadSearch: one country's company register, through OpenCorporates.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\CompanyAbroadSearch;
use OCA\Pipelinq\Service\CompanyRegistryLeaf;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Searches one country's register by name and answers what a new organisation needs.
 */
#[CoversClass(\OCA\Pipelinq\Service\CompanyAbroadSearch::class)]
#[UsesClass(\OCA\Pipelinq\Service\CompanyRegistryHttp::class)]
class CompanyAbroadSearchTest extends TestCase {
	/**
	 * Two companies as OpenCorporates answers them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows(): array {
		return [
			[
				'name' => 'Stadt Aachen Verkehrsbetriebe GmbH',
				'company_number' => 'HRB 1234',
				'jurisdiction_code' => 'de',
				'current_status' => 'currently registered',
				'registered_address' => ['street_address' => 'Neuköllner Straße 1', 'locality' => 'Aachen', 'postal_code' => '52068', 'country' => 'Germany'],
			],
			[
				'name' => 'Alte Verkehrs GmbH',
				'company_number' => 'HRB 9',
				'dissolution_date' => '2019-04-01',
				'registered_address' => null,
			],
			['name' => '', 'company_number' => 'HRB 0'],
		];
	}//end rows()

	/**
	 * The search over a leaf that answers these rows (null: the leaf is not usable).
	 *
	 * @param array<int, array<string, mixed>>|null $leafRows What the leaf answers.
	 * @param array<int, string> $asked Collects the jurisdictions the leaf was asked for.
	 * @param IClientService|null $clients The HTTP client service for the direct API.
	 *
	 * @return CompanyAbroadSearch
	 */
	private function search(?array $leafRows, array &$asked, ?IClientService $clients = null): CompanyAbroadSearch {
		$leaf = $this->createMock(CompanyRegistryLeaf::class);
		$leaf->method('openCorporatesSearch')->willReturnCallback(
			static function (string $query, ?string $jurisdiction, int $limit, int $page) use ($leafRows, &$asked): ?array {
				$asked[] = $jurisdiction . ':' . $query . ':' . $limit;
				return $leafRows;
			}
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);

		return new CompanyAbroadSearch($leaf, ($clients ?? $this->createMock(IClientService::class)), $config, new NullLogger());
	}//end search()

	/**
	 * The country is the register's jurisdiction, and each company comes back as a new organisation needs it.
	 *
	 * @return void
	 */
	public function testACountrysRegisterAnswersWhatANewOrganisationNeeds(): void {
		$asked = [];
		$companies = $this->search(leafRows: self::rows(), asked: $asked)->search(name: ' Aachen ', country: 'de');

		$this->assertSame(['de:Aachen:20'], $asked);
		$this->assertSame(
			[
				['name' => 'Stadt Aachen Verkehrsbetriebe GmbH', 'registrationNumber' => 'HRB 1234', 'place' => 'Aachen', 'address' => 'Neuköllner Straße 1, 52068 Aachen', 'country' => 'DE', 'active' => true],
				['name' => 'Alte Verkehrs GmbH', 'registrationNumber' => 'HRB 9', 'place' => '', 'address' => '', 'country' => 'DE', 'active' => false],
			],
			$companies,
			'A dissolved company reads inactive; a row without a name is left out.'
		);
	}//end testACountrysRegisterAnswersWhatANewOrganisationNeeds()

	/**
	 * Without a name, for the Netherlands or for a code it does not cover, nothing is asked.
	 *
	 * @return void
	 */
	public function testNoNameOrACountryOutsideTheListAsksNothing(): void {
		$asked = [];
		$search = $this->search(leafRows: self::rows(), asked: $asked);

		$this->assertSame([], $search->search(name: '', country: 'DE'));
		$this->assertSame([], $search->search(name: 'Aachen', country: 'NL'), 'A Dutch company is looked up in the KVK.');
		$this->assertSame([], $search->search(name: 'Aachen', country: 'XX'));
		$this->assertSame([], $asked);
	}//end testNoNameOrACountryOutsideTheListAsksNothing()

	/**
	 * When OpenRegister's source is not usable the API is asked directly, for the same jurisdiction.
	 *
	 * @return void
	 */
	public function testWithoutTheLeafTheApiIsAskedDirectly(): void {
		$urls = [];
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(json_encode(['results' => ['companies' => [['company' => self::rows()[0]]]]]));
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			static function (string $uri) use (&$urls, $response): IResponse {
				$urls[] = $uri;
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$asked = [];
		$companies = $this->search(leafRows: null, asked: $asked, clients: $clients)->search(name: 'Aachen', country: 'DE');

		$this->assertCount(1, $urls);
		$this->assertStringStartsWith('https://api.opencorporates.com/v0.4/companies/search?', $urls[0]);
		$this->assertStringContainsString('jurisdiction_code=de', $urls[0]);
		$this->assertSame('HRB 1234', $companies[0]['registrationNumber']);
	}//end testWithoutTheLeafTheApiIsAskedDirectly()
	/**
	 * A register that cannot be reached answers no companies.
	 *
	 * @return void
	 */
	public function testAnUnreachableApiAnswersNothing(): void {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new \RuntimeException('timeout'));
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$asked = [];
		$this->assertSame([], $this->search(leafRows: null, asked: $asked, clients: $clients)->search(name: 'Aachen', country: 'DE'));
	}//end testAnUnreachableApiAnswersNothing()

	/**
	 * A status naming a closed company reads inactive even without a dissolution date.
	 *
	 * @return void
	 */
	public function testAClosedStatusReadsInactive(): void {
		$asked = [];
		$rows = [['name' => 'Liquidated GmbH', 'company_number' => 'HRB 7', 'current_status' => 'In Liquidation']];

		$companies = $this->search(leafRows: $rows, asked: $asked)->search(name: 'Liquidated', country: 'DE');

		$this->assertFalse($companies[0]['active']);
	}//end testAClosedStatusReadsInactive()
}//end class
