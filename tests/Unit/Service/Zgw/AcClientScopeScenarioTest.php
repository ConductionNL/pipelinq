<?php

/**
 * AcClient: the pre-flight scope guard names the missing scope, and a refreshed grant opens the call.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Zgw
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

namespace OCA\Pipelinq\Tests\Unit\Service\Zgw;

use OCA\Pipelinq\Service\Zgw\AcClient;
use OCA\Pipelinq\Service\Zgw\InsufficientScopeException;
use OCA\Pipelinq\Service\Zgw\ZgwApiClient;
use OCA\Pipelinq\Service\Zgw\ZgwRegisterAccess;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The scope guard of the ZGW bridge, as the zgw-api-bridge scenarios describe it.
 */
class AcClientScopeScenarioTest extends TestCase {

	/**
	 * The client over an AC whose answer is read from $acBody at every call.
	 *
	 * @param array<int, mixed> $acBody The AC body, by reference so a test can change it.
	 * @param int               $calls  Number of AC reads, by reference.
	 *
	 * @return AcClient
	 */
	private function client(array &$acBody, int &$calls): AcClient {
		$api = $this->createMock(ZgwApiClient::class);
		$api->method('callComponent')->willReturnCallback(
			static function () use (&$acBody, &$calls): array {
				$calls++;
				return ['body' => $acBody];
			}
		);
		$registers = $this->createMock(ZgwRegisterAccess::class);
		$registers->method('findClientForEndpoint')->willReturn(['clientIdentifier' => 'pipelinq-zoetermeer']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnArgument(2);

		return new AcClient($api, $registers, $appConfig, $this->createMock(LoggerInterface::class));
	}//end client()

	/**
	 * A grant list for the client with the given scopes on one zaaktype.
	 *
	 * @param array<int, string> $scopes The scopes.
	 *
	 * @return array<int, mixed>
	 */
	private function grants(array $scopes): array {
		return [['clientIds' => ['pipelinq-zoetermeer'], 'autorisaties' => [['caseType' => 'https://zk/zaaktype/1', 'scopes' => $scopes]]]];
	}//end grants()

	/**
	 * @spec openspec/specs/zgw-api-bridge/spec.md#scenario-missing-scope-blocks-createzaak
	 *
	 * The refusal lists the missing scope by name and the resource; no AC read is repeated.
	 *
	 * @return void
	 */
	public function testAMissingScopeIsNamedInTheRefusal(): void {
		$body = $this->grants(['zaken.lezen']);
		$calls = 0;
		$client = $this->client($body, $calls);
		$endpoint = ['id' => 'zgw-ep-zoetermeer-openzaak', 'componenten' => ['ac' => 'https://ac']];

		try {
			$client->require($endpoint, 'https://zk/zaaktype/1', 'zaken.aanmaken');
			$this->fail('A missing scope must raise InsufficientScopeException.');
		} catch (InsufficientScopeException $e) {
			$this->assertStringContainsString('zaken.aanmaken', $e->getMessage());
			$this->assertStringContainsString('https://zk/zaaktype/1', $e->getMessage());
			$this->assertSame('zaken.aanmaken', $e->scope);
		}

		$this->assertSame(1, $calls);
	}//end testAMissingScopeIsNamedInTheRefusal()

	/**
	 * @spec openspec/specs/zgw-api-bridge/spec.md#scenario-scope-refresh-picks-up-newly-granted-permission
	 *
	 * The first read reports only zaken.lezen; after the refresh interval the new grant is read and the call is permitted.
	 *
	 * @return void
	 */
	public function testARefreshPicksUpANewlyGrantedScope(): void {
		$body = $this->grants(['zaken.lezen']);
		$calls = 0;
		$client = $this->client($body, $calls);
		$endpoint = ['id' => 'ep-refresh', 'componenten' => ['ac' => 'https://ac']];

		$this->assertFalse($client->hasScope($endpoint, 'https://zk/zaaktype/1', 'zaken.aanmaken'));
		$this->assertSame(1, $calls);

		$body = $this->grants(['zaken.lezen', 'zaken.aanmaken']);
		// The 15-minute window elapsed: the cache entry is older than the interval but within the hard cap.
		$client->primeCache('ep-refresh', ['https://zk/zaaktype/1' => ['zaken.lezen']], time() - 1000);

		$client->require($endpoint, 'https://zk/zaaktype/1', 'zaken.aanmaken');
		$this->assertSame(2, $calls);
		$this->assertTrue($client->hasScope($endpoint, 'https://zk/zaaktype/1', 'zaken.aanmaken'));
	}//end testARefreshPicksUpANewlyGrantedScope()
}//end class
