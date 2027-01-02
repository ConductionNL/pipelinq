<?php

/**
 * RenewalEngineService: window edges, no-op outcomes, unconfigured schemas and failing saves.
 *
 * @category Test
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

use JsonSerializable;
use OCA\Pipelinq\Service\ContractService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\RenewalEngineService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The branches of the engine not reached by the happy-path suite.
 */
#[CoversClass(\OCA\Pipelinq\Service\RenewalEngineService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ContractSystemStore::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class RenewalEngineServiceTail2Test extends TestCase {

	/**
	 * The contract service; its register lookup answers unconfigured so the store writes nothing.
	 *
	 * @var ContractService&MockObject
	 */
	private ContractService&MockObject $contracts;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Contracts passed to assertTransitionAllowed, with the target status.
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string}>
	 */
	private array $transitions = [];

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->contracts = $this->createMock(ContractService::class);
		$this->contracts->method('getRegisterAndSchema')->willReturn(['', '']);
		$this->contracts->method('assertTransitionAllowed')->willReturnCallback(
			function (array $contract, string $status): void {
				$this->transitions[] = [$contract, $status];
			}
		);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A contract that is not active, has no end date, or an unparseable one is not in its window.
	 *
	 * @return void
	 */
	public function testWindowEdges(): void {
		$engine = $this->engine(objects: null);

		$this->assertFalse($engine->isInRenewalWindow(contract: ['status' => 'draft', 'endDate' => '2027-01-01'], today: '2026-12-31'));
		$this->assertFalse($engine->isInRenewalWindow(contract: ['status' => 'active'], today: '2026-12-31'));
		$this->assertFalse($engine->isInRenewalWindow(contract: ['status' => 'active', 'endDate' => 'not-a-date'], today: '2026-12-31'));
		$this->assertTrue($engine->isInRenewalWindow(contract: ['status' => 'active', 'endDate' => '2027-01-01'], today: '2026-12-31'));
	}//end testWindowEdges()

	/**
	 * One-off and unknown intervals keep the value as is.
	 *
	 * @return void
	 */
	public function testOneOffAndUnknownIntervalsAreNotMultiplied(): void {
		$engine = $this->engine(objects: null);

		$this->assertSame(100.5, $engine->annualizedValue(contract: ['valuePerInterval' => 100.5, 'billingInterval' => 'one-off']));
		$this->assertSame(7.0, $engine->annualizedValue(contract: ['valuePerInterval' => 7, 'billingInterval' => 'weekly']));
	}//end testOneOffAndUnknownIntervalsAreNotMultiplied()

	/**
	 * A contract outside its window and an undecided reconcile do nothing.
	 *
	 * @return void
	 */
	public function testNoops(): void {
		$engine = $this->engine(objects: null);

		$this->assertSame('noop', $engine->processContract(contract: ['id' => 'c1', 'status' => 'active', 'endDate' => '2030-01-01'], today: '2026-12-09'));
		$this->assertSame('noop', $engine->reconcile(contract: ['id' => 'c1', 'renewalLeadOutcome' => 'pending']));
		$this->assertSame('noop', $engine->processContract(contract: ['id' => 'c1', 'status' => 'expiring'], today: '2026-12-09'));
		$this->assertSame([], $this->transitions);
	}//end testNoops()

	/**
	 * Without a lead schema the contract still flips to expiring, with no lead.
	 *
	 * @return void
	 */
	public function testWindowWithoutLeadSchemaFlipsWithoutLead(): void {
		$objects = $this->objects(result: null);
		$engine = $this->engine(objects: $objects, config: ['register' => 'r']);

		$this->assertSame('expiring', $engine->processContract(contract: $this->dueContract(), today: '2026-12-09'));
		$this->assertSame([], $objects->calls);
		$this->assertSame('', $this->transitions[0][0]['renewalLeadRef']);
		$this->assertSame('expiring', $this->transitions[0][1]);
	}//end testWindowWithoutLeadSchemaFlipsWithoutLead()

	/**
	 * A failing lead save is logged and leaves the lead reference empty.
	 *
	 * @return void
	 */
	public function testFailingLeadSaveIsLogged(): void {
		$objects = $this->objects(result: new RuntimeException('down'));
		$this->logger->expects($this->once())->method('error')
			->with('RenewalEngineService: renewal-lead creation failed', ['error' => 'down']);

		$this->assertSame('expiring', $this->engine(objects: $objects)->processContract(contract: $this->dueContract(), today: '2026-12-09'));
		$this->assertSame('', $this->transitions[0][0]['renewalLeadRef']);
	}//end testFailingLeadSaveIsLogged()

	/**
	 * A saved lead returned as a JsonSerializable object gives its id to the contract.
	 *
	 * @return void
	 */
	public function testSerialisableLeadIdIsUsed(): void {
		$lead = new class implements JsonSerializable {
			/**
			 * The data.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'lead-7'];
			}
		};
		$objects = $this->objects(result: $lead);

		$this->assertSame('expiring', $this->engine(objects: $objects)->processContract(contract: $this->dueContract(), today: '2026-12-09'));
		$this->assertSame('lead-7', $this->transitions[0][0]['renewalLeadRef']);
		$this->assertSame('Renewal: Support', $objects->calls[0]['title']);
	}//end testSerialisableLeadIdIsUsed()

	/**
	 * Without a task schema the notice is still marked, with no task written.
	 *
	 * @return void
	 */
	public function testNoticeWithoutTaskSchemaWritesNoTask(): void {
		$objects = $this->objects(result: null);
		$engine = $this->engine(objects: $objects, config: ['register' => 'r', 'lead_schema' => 'l']);

		$this->assertSame('noticed', $engine->processContract(contract: $this->noticeContract(), today: '2027-01-15'));
		$this->assertSame([], $objects->calls);
	}//end testNoticeWithoutTaskSchemaWritesNoTask()

	/**
	 * A failing notice task save is logged; the contract is still marked noticed.
	 *
	 * @return void
	 */
	public function testFailingNoticeTaskIsLogged(): void {
		$objects = $this->objects(result: new RuntimeException('nope'));
		$this->logger->expects($this->once())->method('error')
			->with('RenewalEngineService: notice My Work entry failed', ['error' => 'nope']);

		$this->assertSame('noticed', $this->engine(objects: $objects)->processContract(contract: $this->noticeContract(), today: '2027-01-15'));
		$this->assertSame('Contract C-1 renews automatically unless cancelled by the notice deadline', $objects->calls[0]['subject']);
	}//end testFailingNoticeTaskIsLogged()

	/**
	 * A contract that does not renew by itself gets a decision task, written as a follow-up on the contract.
	 *
	 * @return void
	 */
	public function testManualRenewalNoticeAsksForADecision(): void {
		$objects = $this->objects(result: null);
		$contract = ['ownerId' => 'maria', 'uuid' => 'u-9'] + $this->noticeContract();
		unset($contract['id']);
		$contract['autoRenew'] = false;

		$this->assertSame('noticed', $this->engine(objects: $objects)->processContract(contract: $contract, today: '2027-01-15'));
		$this->assertSame(
			[
				'type' => 'follow_up',
				'subject' => 'Renewal decision due for contract C-1',
				'status' => 'open',
				'assigneeUserId' => 'maria',
				'relatedEntityType' => 'contract',
				'relatedEntityId' => 'u-9',
			],
			$objects->calls[0]
		);
	}//end testManualRenewalNoticeAsksForADecision()

	/**
	 * An active contract inside its window without a lead.
	 *
	 * @return array<string, mixed>
	 */
	private function dueContract(): array {
		return ['id' => 'c1', 'title' => 'Support', 'status' => 'active', 'endDate' => '2027-01-01'];
	}//end dueContract()

	/**
	 * An expiring contract past its notice deadline but before its end.
	 *
	 * @return array<string, mixed>
	 */
	private function noticeContract(): array {
		return ['id' => 'c2', 'contractNumber' => 'C-1', 'status' => 'expiring', 'endDate' => '2027-01-31', 'noticePeriodDays' => 30, 'autoRenew' => true];
	}//end noticeContract()

	/**
	 * An object service double that records payloads and returns or throws the given result.
	 *
	 * @param mixed $result The return value, or a Throwable to throw.
	 *
	 * @return object
	 */
	private function objects(mixed $result): object {
		return new class ($result) {
			/**
			 * Saved payloads.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $result The result.
			 */
			public function __construct(private mixed $result) {
			}

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object  The payload.
			 * @param mixed                $options The options.
			 * @param bool                 $_rbac   RBAC flag.
			 * @param bool                 $_multitenancy Multitenancy flag.
			 *
			 * @return mixed
			 */
			public function saveObject(array $object, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
				$this->calls[] = $object;
				if ($this->result instanceof \Throwable) {
					throw $this->result;
				}

				return $this->result;
			}
		};
	}//end objects()

	/**
	 * Build the engine.
	 *
	 * @param object|null                $objects The object service double.
	 * @param array<string, string>|null $config  The app config.
	 *
	 * @return RenewalEngineService
	 */
	private function engine(?object $objects, ?array $config = null): RenewalEngineService {
		$config = ($config ?? ['register' => 'r', 'lead_schema' => 'l', 'task_schema' => 't']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new RenewalEngineService(
			appConfig: $appConfig,
			container: $container,
			contractService: $this->contracts,
			logger: $this->logger,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end engine()
}//end class
