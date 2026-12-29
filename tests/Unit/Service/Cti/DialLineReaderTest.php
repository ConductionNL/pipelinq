<?php

/**
 * Tests for DialLineReader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-36.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti;

use OCA\Pipelinq\Service\Cti\AgentPresenceReader;
use OCA\Pipelinq\Service\Cti\DialLineReader;
use OCA\Pipelinq\Service\CtiService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Tests\Unit\Service\Calls\FakeObjectStore;
use OCA\Pipelinq\Tests\Unit\Support\FakeBackgroundAccount;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * An agent's dial line: off without a platform, a switch or an extension;
 * on with the agent's own extension, busy during a call.
 *
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-click-to-dial-outbound-req-cti-003
 * @uses \OCA\Pipelinq\Service\RegisterResolverService
 * @uses \OCA\Pipelinq\Util\ResolvesRegister
 */
#[CoversClass(\OCA\Pipelinq\Service\Cti\DialLineReader::class)]
#[CoversClass(\OCA\Pipelinq\Service\Cti\AgentPresenceReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\BackgroundServiceAccount::class)]
#[UsesClass(\OCA\Pipelinq\Service\ServiceAccount::class)]
#[UsesClass(\OCA\Pipelinq\Service\ServiceAccountUnavailableException::class)]
#[UsesClass(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesClass(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class DialLineReaderTest extends TestCase {
	/**
	 * The store.
	 *
	 * @var FakeObjectStore
	 */
	private FakeObjectStore $store;

	/**
	 * The Nextcloud around the background service account.
	 *
	 * @var FakeBackgroundAccount
	 */
	private FakeBackgroundAccount $world;

	/**
	 * App config values.
	 *
	 * @var array<string, string>
	 */
	private array $appValues = ['register' => 'reg-1', 'ctiAgentPresence_schema' => 'sch-presence'];

	/**
	 * The stored telephony configuration.
	 *
	 * @var array<string, mixed>
	 */
	private array $cti = ['platform' => 'asterisk', 'click_to_dial_enabled' => true];

	/**
	 * Set up the store and the account.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->world = (new FakeBackgroundAccount(test: $this))->usable();
		$this->store = new FakeObjectStore();
		$this->store->acting = fn (): ?string => $this->world->actingUid();
		$this->store->onlyFor = FakeBackgroundAccount::UID;
	}//end setUp()

	/**
	 * Build the reader over the fake store.
	 *
	 * @return DialLineReader The reader.
	 */
	private function installedApps(): \OCP\App\IAppManager {
		$apps = $this->createMock(\OCP\App\IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);

		return $apps;
	}//end installedApps()

	private function reader(): DialLineReader {
		$cti = $this->createMock(originalClassName: CtiService::class);
		$cti->method('loadConfig')->willReturnCallback(fn (): array => $this->cti);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->appValues[$key] ?? $default)
		);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($this->store);

		return new DialLineReader(
			ctiService: $cti,
			presence: new AgentPresenceReader(appConfig: $appConfig, registerResolver: new RegisterResolverService(appConfig: $appConfig), container: $container, account: $this->world->account, logger: new NullLogger(), appManager: $this->installedApps()),
		);
	}//end reader()

	/**
	 * Add one agent presence row, as CtiService::syncPresence() stores it.
	 *
	 * @param string $userId The agent.
	 * @param string $extension The extension.
	 * @param string $state The presence state.
	 *
	 * @return void
	 */
	private function presence(string $userId, string $extension, string $state = 'available'): void {
		$this->store->rows['p-' . $userId] = [
			'id' => 'p-' . $userId,
			'_schema' => 'sch-presence',
			'user_id' => $userId,
			'extension' => $extension,
			'presence_state' => $state,
			'last_updated_at' => '2026-11-21T10:00:00Z',
			'platform' => 'asterisk',
		];
	}//end presence()

	/**
	 * An available agent with an extension gets that extension, read as the service account.
	 *
	 * @return void
	 */
	public function testAnAvailableAgentGetsTheirExtension(): void {
		$this->presence(userId: 'noor', extension: '101');

		$this->assertSame(expected: ['enabled' => true, 'extension' => '101', 'busy' => false], actual: $this->reader()->forAgent(userId: 'noor'));
		$this->assertSame(
			expected: [['op' => 'findAll', 'schema' => 'sch-presence', 'rbac' => true, 'multitenancy' => false, 'as' => FakeBackgroundAccount::UID]],
			actual: $this->store->calls
		);
		$this->assertNull(actual: $this->world->actingUid(), message: 'The session is back to nobody after the read.');
	}//end testAnAvailableAgentGetsTheirExtension()

	/**
	 * During a call and its wrap-up the line is busy.
	 *
	 * @return void
	 */
	public function testOnACallOrInWrapUpTheLineIsBusy(): void {
		$this->presence(userId: 'noor', extension: '101', state: 'on-call');
		$this->assertSame(expected: ['enabled' => true, 'extension' => '101', 'busy' => true], actual: $this->reader()->forAgent(userId: 'noor'));

		$this->presence(userId: 'noor', extension: '101', state: 'wrap-up');
		$this->assertTrue(condition: $this->reader()->forAgent(userId: 'noor')['busy']);

		$this->presence(userId: 'noor', extension: '101', state: 'away');
		$this->assertFalse(condition: $this->reader()->forAgent(userId: 'noor')['busy']);
	}//end testOnACallOrInWrapUpTheLineIsBusy()

	/**
	 * Without a configured platform the line is off and no presence is read.
	 *
	 * @return void
	 */
	public function testWithoutAPlatformTheLineIsOff(): void {
		$this->presence(userId: 'noor', extension: '101');
		$this->cti = [];

		$this->assertSame(expected: ['enabled' => false, 'extension' => '', 'busy' => false], actual: $this->reader()->forAgent(userId: 'noor'));
		$this->assertSame(expected: [], actual: $this->store->calls);
	}//end testWithoutAPlatformTheLineIsOff()

	/**
	 * An administrator who switched click-to-dial off switches the line off.
	 *
	 * @return void
	 */
	public function testClickToDialSwitchedOffTurnsTheLineOff(): void {
		$this->presence(userId: 'noor', extension: '101');
		$this->cti['click_to_dial_enabled'] = false;

		$this->assertFalse(condition: $this->reader()->forAgent(userId: 'noor')['enabled']);
		$this->assertSame(expected: [], actual: $this->store->calls);
	}//end testClickToDialSwitchedOffTurnsTheLineOff()

	/**
	 * An agent the platform never reported, or reported without an extension, has no line.
	 *
	 * @return void
	 */
	public function testAnAgentWithoutAnExtensionHasNoLine(): void {
		$this->assertFalse(condition: $this->reader()->forAgent(userId: 'noor')['enabled']);

		$this->presence(userId: 'noor', extension: '  ');
		$this->assertFalse(condition: $this->reader()->forAgent(userId: 'noor')['enabled']);
	}//end testAnAgentWithoutAnExtensionHasNoLine()

	/**
	 * A store that ignores the filter does not hand an agent a colleague's extension.
	 *
	 * @return void
	 */
	public function testAColleaguesExtensionIsNeverHandedOn(): void {
		$this->presence(userId: 'sem', extension: '202');
		$this->store->ignoresFilters = true;

		$this->assertSame(expected: ['enabled' => false, 'extension' => '', 'busy' => false], actual: $this->reader()->forAgent(userId: 'noor'));
	}//end testAColleaguesExtensionIsNeverHandedOn()

	/**
	 * No usable service account, no presence schema, an anonymous caller or a
	 * failing store: the line is off and nothing throws.
	 *
	 * @return void
	 */
	public function testAPresenceThatCannotBeReadLeavesTheLineOff(): void {
		$this->presence(userId: 'noor', extension: '101');

		$this->assertFalse(condition: $this->reader()->forAgent(userId: '')['enabled']);

		$this->appValues['ctiAgentPresence_schema'] = '';
		$this->assertFalse(condition: $this->reader()->forAgent(userId: 'noor')['enabled']);
		$this->appValues['ctiAgentPresence_schema'] = 'sch-presence';

		$this->appValues['register'] = '';
		$this->assertFalse(condition: $this->reader()->forAgent(userId: 'noor')['enabled'], message: 'Without the register no presence is read.');
		$this->appValues['register'] = 'reg-1';

		$this->store->acting = static fn (): ?string => 'someone-else';
		$this->assertFalse(condition: $this->reader()->forAgent(userId: 'noor')['enabled'], message: 'A refused read is logged, not thrown.');

		$this->world->members = [];
		$this->assertFalse(condition: $this->reader()->forAgent(userId: 'noor')['enabled']);
	}//end testAPresenceThatCannotBeReadLeavesTheLineOff()
}//end class
