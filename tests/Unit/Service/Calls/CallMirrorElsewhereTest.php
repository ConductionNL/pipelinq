<?php

/**
 * A mirrored call stores where its caller is also known elsewhere in the fleet.
 *
 * The mirror, the caller resolver and the elsewhere resolver are the real ones; the
 * doubles are the object store, the config and OpenRegister's identifier match.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Calls
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#scenario-a-caller-matching-a-requester-row-elsewhere-in-the-fleet
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Calls;

use OCA\OpenRegister\Contract\IdentifierMatchInterface;
use OCA\Pipelinq\Service\Calls\CallMirror;
use OCA\Pipelinq\Service\Calls\CallerResolver;
use OCA\Pipelinq\Service\Calls\MirroredCallRow;
use OCA\Pipelinq\Service\PhoneNormaliser;
use OCA\Pipelinq\Tests\Unit\Support\FakeBackgroundAccount;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

require_once __DIR__ . '/FakeObjectStore.php';

#[CoversClass(\OCA\Pipelinq\Service\Calls\CallMirror::class)]
#[CoversClass(\OCA\Pipelinq\Service\Calls\ElsewhereResolver::class)]
#[UsesClass(\OCA\Pipelinq\Service\Calls\CallerResolver::class)]
#[UsesClass(\OCA\Pipelinq\Service\Calls\MirroredCallRow::class)]
#[UsesClass(\OCA\Pipelinq\Service\PhoneNormaliser::class)]
#[UsesClass(\OCA\Pipelinq\Service\BackgroundServiceAccount::class)]
#[UsesClass(\OCA\Pipelinq\Service\ServiceAccount::class)]
#[UsesClass(\OCA\Pipelinq\Util\RegisterOptions::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class CallMirrorElsewhereTest extends TestCase {
	private const NOW = 1791813600;

	private const UUID = '11111111-2222-3333-4444-555555555555';

	private const BSN = '999993653';

	/**
	 * Mirror a call whose BSN matches a person row in another app, and read the stored row.
	 *
	 * @param array<int, array<string, mixed>> $matchRows What the identifier match answers.
	 *
	 * @return array<string, mixed> The stored mirroredCall row.
	 */
	private function mirrored(array $matchRows): array {
		$world = (new FakeBackgroundAccount($this))->usable();
		$store = new FakeObjectStore();
		$store->acting = fn (): ?string => $world->actingUid();
		$store->onlyFor = FakeBackgroundAccount::UID;

		$config    = ['register' => 'reg-1', 'mirroredCall_schema' => 'sch-call', 'client_schema' => 'sch-client', 'contact_schema' => 'sch-contact', 'ticket_schema' => 'sch-ticket'];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$seam = $this->createMock(IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturn($matchRows);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Service\ObjectService' => $store,
				IdentifierMatchInterface::class          => $seam,
				default                                  => throw new \RuntimeException('No service ' . $id),
			}
		);

		$logger = new NullLogger();
		$apps   = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);

		$mirror = new CallMirror(
			$appConfig,
			$container,
			new CallerResolver($appConfig, $container, new PhoneNormaliser($appConfig, $logger), $logger),
			new MirroredCallRow(),
			$world->account,
			$logger,
			$apps,
		);

		$id = $mirror->mirror(
			call: [
				'callId'            => '42',
				'kind'              => 'ringing',
				'sourceId'          => 'source-1',
				'callerNumber'      => '+31612345678',
				'callerName'        => 'Anna de Vries',
				'callerIdentifiers' => [['kind' => 'bsn', 'value' => self::BSN]],
				'openCases'         => [],
				'agentId'           => 'noor',
				'at'                => '2026-10-12T14:00:00+02:00',
				'durationSeconds'   => 0,
			],
			now: self::NOW
		);
		$this->assertIsString($id);

		return $store->rows[$id];
	}//end mirrored()

	/**
	 * The stored record names the source app and id of the row that carries the caller's BSN.
	 *
	 * @return void
	 */
	public function testAMatchInAnotherAppIsStoredWithItsSourceAppAndId(): void {
		$row = $this->mirrored(
			matchRows: [
				[
					'app'                  => 'dossiq',
					'register'             => 'dossiq',
					'schema'               => 'brp-person',
					'id'                   => self::UUID,
					'displayName'          => 'Anna de Vries',
					'citizenServiceNumber' => self::BSN,
				],
			]
		);

		$this->assertSame(
			expected: [['app' => 'dossiq', 'register' => 'dossiq', 'schema' => 'brp-person', 'id' => self::UUID, 'name' => 'Anna de Vries']],
			actual: $row['elsewhere']
		);
		$this->assertStringNotContainsString(needle: self::BSN, haystack: (string)json_encode($row), message: 'The BSN is asked for, never stored.');
	}//end testAMatchInAnotherAppIsStoredWithItsSourceAppAndId()

	/**
	 * Without a match elsewhere the stored record lists none.
	 *
	 * @return void
	 */
	public function testNoMatchElsewhereStoresNone(): void {
		$this->assertSame(expected: [], actual: $this->mirrored(matchRows: [])['elsewhere']);
	}//end testNoMatchElsewhereStoresNone()
}//end class
