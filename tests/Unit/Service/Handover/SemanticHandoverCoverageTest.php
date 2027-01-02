<?php

/**
 * Coverage tests for SemanticHandover: the failure and fallback branches.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Handover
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

namespace OCA\Pipelinq\Tests\Unit\Service\Handover;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\SemanticHandoffServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;

#[CoversClass(\OCA\Pipelinq\Service\Handover\SemanticHandover::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ConfiguredSchemaSlug::class)]
class SemanticHandoverCoverageTest extends TestCase {
	private const CASE_TYPE = '11111111-2222-3333-4444-555555555555';

	private SemanticHandoffServiceInterface $handoff;
	private TicketServiceInterface $tickets;
	private LoggerInterface $logger;

	/**
	 * A fake OR object service.
	 *
	 * @var object
	 */
	private object $store;

	protected function setUp(): void {
		$this->handoff = $this->createMock(SemanticHandoffServiceInterface::class);
		$this->tickets = $this->createMock(TicketServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->store   = new class {
			/** @var array<string, mixed> */
			public array $objects = [];
			/** @var array<int, array<string, mixed>> */
			public array $saves = [];
			public bool $findThrows = false;
			public bool $saveThrows = false;
			/** @var array<int, ?ObjectFindOptions> */
			public array $finds = [];

			public function find(string $id, ?ObjectFindOptions $options = null): mixed {
				$this->finds[] = $options;
				if ($this->findThrows === true) {
					throw new RuntimeException('boom');
				}
				return ($this->objects[$id] ?? null);
			}

			public function saveObject(array $object, ObjectSaveOptions $options): array {
				if ($this->saveThrows === true) {
					throw new RuntimeException('save boom');
				}
				$this->saves[] = ['object' => $object, 'schema' => $options->target->schema, 'uuid' => $options->uuid];
				return $object;
			}
		};
	}

	/**
	 * @param mixed $service What the container hands out; a Throwable is thrown.
	 */
	private function make(mixed $service = 'store'): SemanticHandover {
		if ($service === 'store') {
			$service = $this->store;
		}
		$container = $this->createMock(ContainerInterface::class);
		if ($service instanceof \Throwable) {
			$container->method('get')->willThrowException($service);
		} else {
			$container->method('get')->willReturn($service);
		}
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $s, array $p = []) => vsprintf($s, $p));
		return new SemanticHandover(
			$this->handoff,
			$container,
			$appConfig,
			$this->tickets,
			$this->createMock(ObjectOwnerAccessPolicy::class),
			$this->logger,
			$l10n,
		);
	}

	public function testInvoiceRefusedWhenNoImplementer(): void {
		$this->handoff->method('hasImplementer')->with(SemanticHandover::KIND_INVOICE)->willReturn(false);
		$this->handoff->expects($this->never())->method('handoff');
		$out = $this->make()->invoice('c1', 'u', ['status' => 'active']);
		$this->assertSame(Http::STATUS_CONFLICT, $out['status']);
		$this->assertSame(['status' => 'not-available'], $out['body']);
	}

	/**
	 * A draft contract is refused with invalid-status before anything is handed off.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#scenario-a-draft-contract-is-not-sent
	 *
	 * @return void
	 */
	public function testADraftContractIsNotSent(): void {
		$this->handoff->method('hasImplementer')->willReturn(true);
		$this->handoff->expects($this->never())->method('handoff');
		$out = $this->make()->invoice(id: 'c1', uid: 'u', contract: ['status' => 'draft']);
		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $out['status']);
		$this->assertSame(expected: 'invalid-status', actual: $out['body']['status']);
		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testADraftContractIsNotSent()

	public function testInvoiceHandoffFailureIsBadGatewayAndSavesNothing(): void {
		$this->handoff->method('hasImplementer')->willReturn(true);
		$this->handoff->method('handoff')->willReturn(['ok' => false, 'reason' => 'down']);
		$out = $this->make()->invoice('c1', 'u', ['status' => 'expiring']);
		$this->assertSame(Http::STATUS_BAD_GATEWAY, $out['status']);
		$this->assertSame(['status' => 'handoff-failed', 'reason' => 'down'], $out['body']);
		$this->assertSame([], $this->store->saves);
	}

	public function testInvoiceReplacesNonArrayHistory(): void {
		$this->handoff->method('hasImplementer')->willReturn(true);
		$this->handoff->method('handoff')->willReturn(['ok' => true, 'targetUuid' => 'inv-1', 'correlationId' => 'k']);
		$out = $this->make()->invoice('c1', 'u', ['status' => 'active', 'invoiceHistory' => 'junk', 'value' => '12.5']);
		$this->assertSame(Http::STATUS_OK, $out['status']);
		$saved = $this->store->saves[0]['object'];
		$this->assertCount(1, $saved['invoiceHistory']);
		$this->assertSame('inv-1', $saved['invoiceHistory'][0]['reference']);
		$this->assertSame(12.5, $saved['invoiceHistory'][0]['amount']);
	}

	public function testConvertCaseTypeSaveFailureIsBadGateway(): void {
		$this->handoff->method('hasImplementer')->willReturn(true);
		$this->handoff->expects($this->never())->method('handoff');
		$this->store->saveThrows = true;
		$this->logger->expects($this->once())->method('warning')
			->with('SemanticHandover.saveObject: save failed', ['id' => 'r1', 'error' => 'save boom']);
		$out = $this->make()->convert('r1', ['request' => ['status' => 'in_progress'], 'caseType' => self::CASE_TYPE, 'keepOpen' => false, 'informCustomer' => false]);
		$this->assertSame(Http::STATUS_BAD_GATEWAY, $out['status']);
		$this->assertSame('case-type-not-saved', $out['body']['reason']);
	}

	public function testConvertWithoutObjectServiceIsUnsynced(): void {
		$this->handoff->method('hasImplementer')->willReturn(true);
		$this->handoff->method('handoff')->willReturn(['ok' => true, 'targetUuid' => 'case-1', 'correlationId' => 'k']);
		$out = $this->make(new RuntimeException('no OR'))->convert('r1', ['request' => ['status' => 'in_progress'], 'caseType' => '', 'keepOpen' => true, 'informCustomer' => true]);
		$this->assertSame(Http::STATUS_OK, $out['status']);
		$this->assertSame(['status' => 'converted-unsynced', 'caseReference' => 'case-1'], $out['body']);
	}

	public function testConvertInformingCustomerWithUnknownCaseAndJunkAnswers(): void {
		$this->handoff->method('hasImplementer')->willReturn(true);
		$this->handoff->method('handoff')->willReturn(['ok' => true, 'targetUuid' => 'case-1', 'correlationId' => 'k']);
		$this->store->findThrows = true;
		$out = $this->make()->convert('r1', ['request' => ['status' => 'in_progress', 'portalAnswers' => 'junk'], 'caseType' => '', 'keepOpen' => false, 'informCustomer' => true]);
		$this->assertSame('converted', $out['body']['status']);
		$saved = $this->store->saves[0]['object'];
		$this->assertSame('Your request is now a case. You can follow it on your personal page.', $saved['customerMessage']);
		$this->assertCount(1, $saved['portalAnswers']);
		$this->assertSame('converted', $saved['status']);
	}

	public function testConvertInformingCustomerWhenCaseMissing(): void {
		$this->handoff->method('hasImplementer')->willReturn(true);
		$this->handoff->method('handoff')->willReturn(['ok' => true, 'targetUuid' => 'case-1', 'correlationId' => 'k']);
		$this->make()->convert('r1', ['request' => ['status' => 'in_progress'], 'caseType' => '', 'keepOpen' => false, 'informCustomer' => true]);
		$this->assertNull($this->store->finds[0]);
		$this->assertStringStartsWith('Your request is now a case.', $this->store->saves[0]['object']['customerMessage']);
	}

	public function testTicketSchemaUsesConfiguredId(): void {
		$this->tickets->method('getSchemaId')->willReturn('42');
		$this->assertSame('42', $this->make()->ticketSchema());
	}

	public function testLoadRequestTicketEmptyIdIsNullWithoutLookup(): void {
		$this->assertNull($this->make()->loadRequestTicket(''));
		$this->assertSame([], $this->store->finds);
	}

	public function testLoadContractWithoutObjectServiceIsNull(): void {
		$this->assertNull($this->make(new RuntimeException('no OR'))->loadContract('c1'));
	}

	public function testLoadContractWhenServiceLacksFindIsNull(): void {
		$this->assertNull($this->make(new \stdClass())->loadContract('c1'));
	}

	public function testLoadContractFindThrowsIsNull(): void {
		$this->store->findThrows = true;
		$this->assertNull($this->make()->loadContract('c1'));
	}

	public function testLoadContractFoundUsesContractSchema(): void {
		$this->store->objects['c1'] = ['id' => 'c1', 'status' => 'active'];
		$this->assertSame(['id' => 'c1', 'status' => 'active'], $this->make()->loadContract('c1'));
		$this->assertSame('salesContract', $this->store->finds[0]->schema);
		$this->assertSame('pipelinq', $this->store->finds[0]->register);
	}
}//end class
