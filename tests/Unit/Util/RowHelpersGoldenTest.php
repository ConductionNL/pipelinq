<?php

/**
 * Golden test of the OpenRegister row helpers.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Util;

use JsonSerializable;
use OCA\Pipelinq\Tests\Unit\Support\ComparesGolden;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use stdClass;
use Throwable;

/**
 * Every class's toArray-like and idOf helper over one input matrix: the rows,
 * entities and values OpenRegister answers with, and values it should not. A
 * helper is called by reflection on an instance built without its constructor.
 * Compared with RowHelpersGolden.json; set GOLDEN_RECORD=1 to rewrite it, then
 * run once more without it.
 */
#[CoversClass(\OCA\Pipelinq\BackgroundJob\AppointmentDepositTimeoutJob::class)]
#[CoversClass(\OCA\Pipelinq\BackgroundJob\AvailabilityCacheRefreshJob::class)]
#[CoversClass(\OCA\Pipelinq\BackgroundJob\GenerateZReportJob::class)]
#[CoversClass(\OCA\Pipelinq\BackgroundJob\PointsExpiryBatchJob::class)]
#[CoversClass(\OCA\Pipelinq\BackgroundJob\PosRetryBackoffJob::class)]
#[CoversClass(\OCA\Pipelinq\BackgroundJob\ReminderDispatchJob::class)]
#[CoversClass(\OCA\Pipelinq\Controller\BerichtenboxAdminController::class)]
#[CoversClass(\OCA\Pipelinq\Controller\OpenDealsController::class)]
#[CoversClass(\OCA\Pipelinq\Controller\PortalController::class)]
#[CoversClass(\OCA\Pipelinq\Controller\SemanticHandoffController::class)]
#[CoversClass(\OCA\Pipelinq\Lifecycle\PosRefundManagerGuard::class)]
#[CoversClass(\OCA\Pipelinq\Repair\MigratePosBookkeepingToShillinq::class)]
#[CoversClass(\OCA\Pipelinq\Repair\UnifyClientContactIdentity::class)]
#[CoversClass(\OCA\Pipelinq\Service\AppointmentCalendarLeafProvider::class)]
#[CoversClass(\OCA\Pipelinq\Service\AppointmentDepositService::class)]
#[CoversClass(\OCA\Pipelinq\Service\AppointmentEmailService::class)]
#[CoversClass(\OCA\Pipelinq\Service\AppointmentPaymentProvider::class)]
#[CoversClass(\OCA\Pipelinq\Service\AvailabilityService::class)]
#[CoversClass(\OCA\Pipelinq\Service\BerichtenboxService::class)]
#[CoversClass(\OCA\Pipelinq\Service\BlastService::class)]
#[CoversClass(\OCA\Pipelinq\Service\BookingService::class)]
#[CoversClass(\OCA\Pipelinq\Service\BudgetService::class)]
#[CoversClass(\OCA\Pipelinq\Service\CashShiftService::class)]
#[CoversClass(\OCA\Pipelinq\Service\ComplianceService::class)]
#[CoversClass(\OCA\Pipelinq\Service\ConsentService::class)]
#[CoversClass(\OCA\Pipelinq\Service\ContactAddressLookup::class)]
#[CoversClass(\OCA\Pipelinq\Service\CostReconciliationService::class)]
#[CoversClass(\OCA\Pipelinq\Service\CtiContactMatcher::class)]
#[CoversClass(\OCA\Pipelinq\Service\CtiService::class)]
#[CoversClass(\OCA\Pipelinq\Service\Cti\IncomingCallFinder::class)]
#[CoversClass(\OCA\Pipelinq\Service\EligibilityService::class)]
#[CoversClass(\OCA\Pipelinq\Service\EmailMatchService::class)]
#[CoversClass(\OCA\Pipelinq\Service\Export\AbstractExportService::class)]
#[CoversClass(\OCA\Pipelinq\Service\GiftCardService::class)]
#[CoversClass(\OCA\Pipelinq\Service\KassakoppelingAuditService::class)]
#[CoversClass(\OCA\Pipelinq\Service\Labels\LabelRenameService::class)]
#[CoversClass(\OCA\Pipelinq\Service\LinkedContactRecords::class)]
#[CoversClass(\OCA\Pipelinq\Service\LoyaltyAccountService::class)]
#[CoversClass(\OCA\Pipelinq\Service\LoyaltyEngineService::class)]
#[CoversClass(\OCA\Pipelinq\Service\LoyaltyProgrammeService::class)]
#[CoversClass(\OCA\Pipelinq\Service\LoyaltyReportingService::class)]
#[CoversClass(\OCA\Pipelinq\Service\MailboxResolver::class)]
#[CoversClass(\OCA\Pipelinq\Service\MessagingService::class)]
#[CoversClass(\OCA\Pipelinq\Service\NoteEventService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PointsLedgerService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PointsRuleEngine::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\MainRegisterReader::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalCleanupService::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalObjectRepository::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalRequestService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PosBookkeepingService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PosCustomerLinkService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PosPaymentService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PosRefundService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PosRoleService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PosStaffReportService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PosStaffService::class)]
#[CoversClass(\OCA\Pipelinq\Service\PosTransactionService::class)]
#[CoversClass(\OCA\Pipelinq\Service\ProductCatalogService::class)]
#[CoversClass(\OCA\Pipelinq\Service\ReceiptDeliveryService::class)]
#[CoversClass(\OCA\Pipelinq\Service\RedemptionService::class)]
#[CoversClass(\OCA\Pipelinq\Service\ShillinqFxRateReader::class)]
#[CoversClass(\OCA\Pipelinq\Service\ShillinqInvoiceReader::class)]
#[CoversClass(\OCA\Pipelinq\Service\SmsAdapter::class)]
#[CoversClass(\OCA\Pipelinq\Service\SnapshotGenerationService::class)]
#[CoversClass(\OCA\Pipelinq\Service\TierService::class)]
#[CoversClass(\OCA\Pipelinq\Service\TimeBillingHandoffService::class)]
#[CoversClass(\OCA\Pipelinq\Service\WalkInQueueService::class)]
#[CoversClass(\OCA\Pipelinq\Service\WebhookProcessorService::class)]
#[CoversClass(\OCA\Pipelinq\Service\WhatsAppAdapter::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\AbstractPortalReadFacade::class)]
#[CoversTrait(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[CoversTrait(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[CoversTrait(\OCA\Pipelinq\Util\CastingPayloadToArray::class)]
#[CoversTrait(\OCA\Pipelinq\Util\EntityIdOf::class)]
#[CoversTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[CoversTrait(\OCA\Pipelinq\Util\NullablePayloadToArray::class)]
#[CoversTrait(\OCA\Pipelinq\Util\NullableRowIdOf::class)]
#[CoversTrait(\OCA\Pipelinq\Util\OptionalPayloadToArray::class)]
#[CoversTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[CoversTrait(\OCA\Pipelinq\Util\RowIdOf::class)]
#[CoversTrait(\OCA\Pipelinq\Util\RowIdentity::class)]
#[CoversTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[CoversTrait(\OCA\Pipelinq\Util\SerialisedToArray::class)]
#[CoversClass(\OCA\Pipelinq\Repair\IdentityObjectStore::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class RowHelpersGoldenTest extends TestCase {
	use ComparesGolden;

	/**
	 * The class that declares the helper, the class to instantiate and the helper.
	 *
	 * @var array<int, array{0: string, 1: string, 2: string}>
	 */
	private const HELPERS = [
		['OCA\\Pipelinq\\BackgroundJob\\AppointmentDepositTimeoutJob', 'OCA\\Pipelinq\\BackgroundJob\\AppointmentDepositTimeoutJob', 'idOf'],
		['OCA\\Pipelinq\\BackgroundJob\\AppointmentDepositTimeoutJob', 'OCA\\Pipelinq\\BackgroundJob\\AppointmentDepositTimeoutJob', 'toArray'],
		['OCA\\Pipelinq\\BackgroundJob\\AvailabilityCacheRefreshJob', 'OCA\\Pipelinq\\BackgroundJob\\AvailabilityCacheRefreshJob', 'idOf'],
		['OCA\\Pipelinq\\BackgroundJob\\AvailabilityCacheRefreshJob', 'OCA\\Pipelinq\\BackgroundJob\\AvailabilityCacheRefreshJob', 'toArray'],
		['OCA\\Pipelinq\\BackgroundJob\\GenerateZReportJob', 'OCA\\Pipelinq\\BackgroundJob\\GenerateZReportJob', 'toArray'],
		['OCA\\Pipelinq\\BackgroundJob\\PointsExpiryBatchJob', 'OCA\\Pipelinq\\BackgroundJob\\PointsExpiryBatchJob', 'toArray'],
		['OCA\\Pipelinq\\BackgroundJob\\PosRetryBackoffJob', 'OCA\\Pipelinq\\BackgroundJob\\PosRetryBackoffJob', 'toArray'],
		['OCA\\Pipelinq\\BackgroundJob\\ReminderDispatchJob', 'OCA\\Pipelinq\\BackgroundJob\\ReminderDispatchJob', 'idOf'],
		['OCA\\Pipelinq\\Controller\\BerichtenboxAdminController', 'OCA\\Pipelinq\\Controller\\BerichtenboxAdminController', 'toArray'],
		['OCA\\Pipelinq\\Controller\\OpenDealsController', 'OCA\\Pipelinq\\Controller\\OpenDealsController', 'toArray'],
		['OCA\\Pipelinq\\Controller\\PortalController', 'OCA\\Pipelinq\\Controller\\PortalController', 'idOf'],
		['OCA\\Pipelinq\\Controller\\PortalController', 'OCA\\Pipelinq\\Controller\\PortalController', 'toArray'],
		['OCA\\Pipelinq\\Lifecycle\\PosRefundManagerGuard', 'OCA\\Pipelinq\\Lifecycle\\PosRefundManagerGuard', 'toArray'],
		['OCA\\Pipelinq\\Repair\\MigratePosBookkeepingToShillinq', 'OCA\\Pipelinq\\Repair\\MigratePosBookkeepingToShillinq', 'toArray'],
		['OCA\\Pipelinq\\Repair\\IdentityObjectStore', 'OCA\\Pipelinq\\Repair\\IdentityObjectStore', 'toArray'],
		['OCA\\Pipelinq\\Service\\AppointmentCalendarLeafProvider', 'OCA\\Pipelinq\\Service\\AppointmentCalendarLeafProvider', 'idOf'],
		['OCA\\Pipelinq\\Service\\AppointmentCalendarLeafProvider', 'OCA\\Pipelinq\\Service\\AppointmentCalendarLeafProvider', 'toArray'],
		['OCA\\Pipelinq\\Service\\AppointmentDepositService', 'OCA\\Pipelinq\\Service\\AppointmentDepositService', 'toArray'],
		['OCA\\Pipelinq\\Service\\AppointmentEmailService', 'OCA\\Pipelinq\\Service\\AppointmentEmailService', 'toArray'],
		['OCA\\Pipelinq\\Service\\AppointmentPaymentProvider', 'OCA\\Pipelinq\\Service\\AppointmentPaymentProvider', 'toArray'],
		['OCA\\Pipelinq\\Service\\AvailabilityService', 'OCA\\Pipelinq\\Service\\AvailabilityService', 'idOf'],
		['OCA\\Pipelinq\\Service\\BerichtenboxService', 'OCA\\Pipelinq\\Service\\BerichtenboxService', 'toArray'],
		['OCA\\Pipelinq\\Service\\BlastService', 'OCA\\Pipelinq\\Service\\BlastService', 'toArray'],
		['OCA\\Pipelinq\\Service\\BookingService', 'OCA\\Pipelinq\\Service\\BookingService', 'idOf'],
		['OCA\\Pipelinq\\Service\\BookingService', 'OCA\\Pipelinq\\Service\\BookingService', 'toArray'],
		['OCA\\Pipelinq\\Service\\BudgetService', 'OCA\\Pipelinq\\Service\\BudgetService', 'toArray'],
		['OCA\\Pipelinq\\Service\\CashShiftService', 'OCA\\Pipelinq\\Service\\CashShiftService', 'toArray'],
		['OCA\\Pipelinq\\Service\\ComplianceService', 'OCA\\Pipelinq\\Service\\ComplianceService', 'toArray'],
		['OCA\\Pipelinq\\Service\\ConsentService', 'OCA\\Pipelinq\\Service\\ConsentService', 'toArray'],
		['OCA\\Pipelinq\\Service\\ContactAddressLookup', 'OCA\\Pipelinq\\Service\\ContactAddressLookup', 'toArray'],
		['OCA\\Pipelinq\\Service\\CostReconciliationService', 'OCA\\Pipelinq\\Service\\CostReconciliationService', 'toArray'],
		['OCA\\Pipelinq\\Service\\Cti\\IncomingCallFinder', 'OCA\\Pipelinq\\Service\\Cti\\IncomingCallFinder', 'toArray'],
		['OCA\\Pipelinq\\Service\\CtiContactMatcher', 'OCA\\Pipelinq\\Service\\CtiContactMatcher', 'toArray'],
		['OCA\\Pipelinq\\Service\\CtiService', 'OCA\\Pipelinq\\Service\\CtiService', 'toArray'],
		['OCA\\Pipelinq\\Service\\EligibilityService', 'OCA\\Pipelinq\\Service\\EligibilityService', 'idOf'],
		['OCA\\Pipelinq\\Service\\EligibilityService', 'OCA\\Pipelinq\\Service\\EligibilityService', 'toArray'],
		['OCA\\Pipelinq\\Service\\EmailMatchService', 'OCA\\Pipelinq\\Service\\EmailMatchService', 'idOf'],
		['OCA\\Pipelinq\\Service\\EmailMatchService', 'OCA\\Pipelinq\\Service\\EmailMatchService', 'toArray'],
		['OCA\\Pipelinq\\Service\\Export\\AbstractExportService', 'OCA\\Pipelinq\\Service\\Export\\ExportRunService', 'toArray'],
		['OCA\\Pipelinq\\Service\\GiftCardService', 'OCA\\Pipelinq\\Service\\GiftCardService', 'toArray'],
		['OCA\\Pipelinq\\Service\\Handover\\SemanticHandover', 'OCA\\Pipelinq\\Service\\Handover\\SemanticHandover', 'toArray'],
		['OCA\\Pipelinq\\Service\\KassakoppelingAuditService', 'OCA\\Pipelinq\\Service\\KassakoppelingAuditService', 'toArray'],
		['OCA\\Pipelinq\\Service\\Labels\\LabelRenameService', 'OCA\\Pipelinq\\Service\\Labels\\LabelRenameService', 'toArray'],
		['OCA\\Pipelinq\\Service\\LinkedContactRecords', 'OCA\\Pipelinq\\Service\\LinkedContactRecords', 'toArray'],
		['OCA\\Pipelinq\\Service\\LoyaltyAccountService', 'OCA\\Pipelinq\\Service\\LoyaltyAccountService', 'toArray'],
		['OCA\\Pipelinq\\Service\\LoyaltyEngineService', 'OCA\\Pipelinq\\Service\\LoyaltyEngineService', 'toArray'],
		['OCA\\Pipelinq\\Service\\LoyaltyProgrammeService', 'OCA\\Pipelinq\\Service\\LoyaltyProgrammeService', 'toArray'],
		['OCA\\Pipelinq\\Service\\LoyaltyReportingService', 'OCA\\Pipelinq\\Service\\LoyaltyReportingService', 'normalizeOptionResult'],
		['OCA\\Pipelinq\\Service\\MailboxResolver', 'OCA\\Pipelinq\\Service\\MailboxResolver', 'toArray'],
		['OCA\\Pipelinq\\Service\\MessagingService', 'OCA\\Pipelinq\\Service\\MessagingService', 'toArray'],
		['OCA\\Pipelinq\\Service\\NoteEventService', 'OCA\\Pipelinq\\Service\\NoteEventService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PointsLedgerService', 'OCA\\Pipelinq\\Service\\PointsLedgerService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PointsRuleEngine', 'OCA\\Pipelinq\\Service\\PointsRuleEngine', 'toArray'],
		['OCA\\Pipelinq\\Service\\Portal\\MainRegisterReader', 'OCA\\Pipelinq\\Service\\Portal\\MainRegisterReader', 'toArray'],
		['OCA\\Pipelinq\\Service\\Portal\\PortalCleanupService', 'OCA\\Pipelinq\\Service\\Portal\\PortalCleanupService', 'idOf'],
		['OCA\\Pipelinq\\Service\\Portal\\PortalObjectRepository', 'OCA\\Pipelinq\\Service\\Portal\\PortalObjectRepository', 'idOf'],
		['OCA\\Pipelinq\\Service\\Portal\\PortalObjectRepository', 'OCA\\Pipelinq\\Service\\Portal\\PortalObjectRepository', 'toArray'],
		['OCA\\Pipelinq\\Service\\Portal\\PortalRequestService', 'OCA\\Pipelinq\\Service\\Portal\\PortalRequestService', 'idOf'],
		['OCA\\Pipelinq\\Service\\PosBookkeepingService', 'OCA\\Pipelinq\\Service\\PosBookkeepingService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PosCustomerLinkService', 'OCA\\Pipelinq\\Service\\PosCustomerLinkService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PosPaymentService', 'OCA\\Pipelinq\\Service\\PosPaymentService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PosRefundService', 'OCA\\Pipelinq\\Service\\PosRefundService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PosRoleService', 'OCA\\Pipelinq\\Service\\PosRoleService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PosStaffReportService', 'OCA\\Pipelinq\\Service\\PosStaffReportService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PosStaffService', 'OCA\\Pipelinq\\Service\\PosStaffService', 'toArray'],
		['OCA\\Pipelinq\\Service\\PosTransactionService', 'OCA\\Pipelinq\\Service\\PosTransactionService', 'toArray'],
		['OCA\\Pipelinq\\Service\\ProductCatalogService', 'OCA\\Pipelinq\\Service\\ProductCatalogService', 'toArray'],
		['OCA\\Pipelinq\\Service\\ReceiptDeliveryService', 'OCA\\Pipelinq\\Service\\ReceiptDeliveryService', 'toArray'],
		['OCA\\Pipelinq\\Service\\RedemptionService', 'OCA\\Pipelinq\\Service\\RedemptionService', 'toArray'],
		['OCA\\Pipelinq\\Service\\ShillinqFxRateReader', 'OCA\\Pipelinq\\Service\\ShillinqFxRateReader', 'toArray'],
		['OCA\\Pipelinq\\Service\\ShillinqInvoiceReader', 'OCA\\Pipelinq\\Service\\ShillinqInvoiceReader', 'toArray'],
		['OCA\\Pipelinq\\Service\\SmsAdapter', 'OCA\\Pipelinq\\Service\\SmsAdapter', 'toArray'],
		['OCA\\Pipelinq\\Service\\SnapshotGenerationService', 'OCA\\Pipelinq\\Service\\SnapshotGenerationService', 'toArray'],
		['OCA\\Pipelinq\\Service\\TierService', 'OCA\\Pipelinq\\Service\\TierService', 'toArray'],
		['OCA\\Pipelinq\\Service\\TimeBillingHandoffService', 'OCA\\Pipelinq\\Service\\TimeBillingHandoffService', 'toArray'],
		['OCA\\Pipelinq\\Service\\WalkInQueueService', 'OCA\\Pipelinq\\Service\\WalkInQueueService', 'idOf'],
		['OCA\\Pipelinq\\Service\\WebhookProcessorService', 'OCA\\Pipelinq\\Service\\WebhookProcessorService', 'toArray'],
		['OCA\\Pipelinq\\Service\\WhatsAppAdapter', 'OCA\\Pipelinq\\Service\\WhatsAppAdapter', 'toArray'],
		['OCA\\Pipelinq\\Service\\Portal\\AbstractPortalReadFacade', 'OCA\\Pipelinq\\Service\\Portal\\PortalContractService', 'objectId'],
	];

	/**
	 * Run every helper over the matrix and compare it with the golden file.
	 *
	 * @return void
	 */
	public function testGolden(): void {
		$actual = [];
		foreach (self::HELPERS as [$declaring, $subject, $helper]) {
			$reflection = new ReflectionClass($subject);
			$method = new ReflectionMethod($subject, (method_exists($subject, $helper) === true ? $helper : 'toArray'));
			$instance = $reflection->newInstanceWithoutConstructor();
			$outcomes = [];
			foreach ($this->inputs(method: $method) as $name => $input) {
				try {
					$outcomes[$name] = $method->invoke($instance, $input);
				} catch (Throwable $e) {
					$outcomes[$name] = 'threw '.get_class($e);
				}
			}

			$actual[$declaring.'::'.$helper] = $outcomes;
		}

		$this->assertGolden(file: __DIR__.'/RowHelpersGolden.json', actual: $actual);
	}//end testGolden()

	/**
	 * The inputs the helper's parameter type accepts.
	 *
	 * @param ReflectionMethod $method The helper.
	 *
	 * @return array<string, mixed>
	 */
	private function inputs(ReflectionMethod $method): array {
		$type = $method->getParameters()[0]->getType();
		$rows = $this->rows();
		if ($type instanceof ReflectionNamedType && $type->getName() === 'array') {
			return $rows;
		}

		return $rows + $this->entities() + ['null' => null, 'string' => 'text', 'empty string' => '', 'int' => 5, 'zero' => 0, 'false' => false];
	}//end inputs()

	/**
	 * Rows: the identity in @self, at the top, in both, as uuid or id, empty or missing.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rows(): array {
		return [
			'empty row'        => [],
			'id'               => ['id' => 'top-id'],
			'uuid'             => ['uuid' => 'top-uuid'],
			'id and uuid'      => ['uuid' => 'top-uuid', 'id' => 'top-id'],
			'int id'           => ['id' => 42],
			'zero id'          => ['id' => 0],
			'empty id'         => ['id' => '', 'uuid' => 'top-uuid'],
			'null id'          => ['id' => null, 'uuid' => 'top-uuid'],
			'self id'          => ['@self' => ['id' => 'self-id'], 'id' => 'top-id'],
			'self uuid'        => ['@self' => ['uuid' => 'self-uuid'], 'uuid' => 'top-uuid'],
			'self both'        => ['@self' => ['uuid' => 'self-uuid', 'id' => 'self-id']],
			'self int id'      => ['@self' => ['id' => 42]],
			'self int uuid'    => ['@self' => ['uuid' => 42]],
			'self empty'       => ['@self' => [], 'id' => 'top-id'],
			'self empty id'    => ['@self' => ['id' => ''], 'id' => 'top-id'],
			'self null id'     => ['@self' => ['id' => null, 'uuid' => 'self-uuid']],
			'self not array'   => ['@self' => 'text', 'id' => 'top-id'],
			'no identity'      => ['subject' => 'x'],
		];
	}//end rows()

	/**
	 * Objects: what each of jsonSerialize, getObject and toArray answers, alone and together.
	 *
	 * @return array<string, object>
	 */
	private function entities(): array {
		$plain = new stdClass();
		$plain->id = 'plain-id';
		return [
			'object plain'         => $plain,
			'object empty'         => new stdClass(),
			'json array'           => new class implements JsonSerializable {
				public function jsonSerialize(): mixed {
					return ['id' => 'json-id', 'from' => 'json'];
				}
			},
			'json empty array'     => new class implements JsonSerializable {
				public function jsonSerialize(): mixed {
					return [];
				}
			},
			'json text'            => new class implements JsonSerializable {
				public $property = 'kept';

				public function jsonSerialize(): mixed {
					return 'text';
				}
			},
			'json self uuid'       => new class implements JsonSerializable {
				public function jsonSerialize(): mixed {
					return ['@self' => ['uuid' => 'json-self-uuid'], 'id' => 'json-id'];
				}
			},
			'getObject array'      => new class {
				public function getObject(): mixed {
					return ['id' => 'object-id', 'from' => 'getObject'];
				}
			},
			'getObject text'       => new class {
				public $property = 'kept';

				public function getObject(): mixed {
					return 'text';
				}
			},
			'toArray array'        => new class {
				public function toArray(): mixed {
					return ['id' => 'array-id', 'from' => 'toArray'];
				}
			},
			'toArray text'         => new class {
				public $property = 'kept';

				public function toArray(): mixed {
					return 'text';
				}
			},
			'json text, getObject' => new class implements JsonSerializable {
				public function jsonSerialize(): mixed {
					return 'text';
				}

				public function getObject(): mixed {
					return ['from' => 'getObject'];
				}
			},
			'all three'            => new class implements JsonSerializable {
				public function jsonSerialize(): mixed {
					return ['from' => 'json'];
				}

				public function getObject(): mixed {
					return ['from' => 'getObject'];
				}

				public function toArray(): mixed {
					return ['from' => 'toArray'];
				}
			},
			'getObject, toArray'   => new class {
				public function getObject(): mixed {
					return ['from' => 'getObject'];
				}

				public function toArray(): mixed {
					return ['from' => 'toArray'];
				}
			},
			'getObject text, toArray' => new class {
				public function getObject(): mixed {
					return 'text';
				}

				public function toArray(): mixed {
					return ['from' => 'toArray'];
				}
			},
		];
	}//end entities()
}//end class
