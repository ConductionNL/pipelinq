<?php

/**
 * Behavioural tests for the ComplianceWithdrawal trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Consent\ConsentRecordKey;
use OCA\Pipelinq\Service\Consent\ConsentWithdrawalRequest;
use OCA\Pipelinq\Service\Support\ComplianceWithdrawal;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A consent withdrawal is recorded once and stops the queued deliveries of
 * the contact, or is handed to integriq when that app is active.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\ComplianceWithdrawal::class)]
#[UsesClass(\OCA\Pipelinq\Service\BlastDeliveryCollection::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentWithdrawal::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentRecordKey::class)]
class ComplianceWithdrawalTest extends TestCase {

	/**
	 * Build a host with a fake object service, integriq and consent lookup.
	 *
	 * @param array<string, mixed>|null        $record     The existing consent record, if any.
	 * @param array<int, array<string, mixed>> $deliveries The contact's stored deliveries.
	 * @param bool                             $integriq   Whether integriq is active and accepts the withdrawal.
	 * @param bool                             $broken     Whether the object service throws.
	 *
	 * @return object The host; `saved`, `updated`, `queries` and `infos` record what happened.
	 */
	private function host(?array $record = null, array $deliveries = [], bool $integriq = false, bool $broken = false): object {
		return new class($record, $deliveries, $integriq, $broken) {
			use ComplianceWithdrawal;

			private const QUEUED_DELIVERY_STATUSES = ['queued'];

			private const STATUS_UNSUBSCRIBED_BEFORE_SEND = 'unsubscribed-before-send';

			private const DEFAULT_BLAST_DELIVERY_SCHEMA_SLUG = 'blastDelivery';

			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			/** @var array<int, array<string, mixed>> */
			public array $updated = [];

			/** @var array<int, array<string, mixed>> */
			public array $queries = [];

			/** @var array<int, string> */
			public array $infos = [];

			public object $appConfig;

			public object $logger;

			public object $integriq;

			private object $objectService;

			/**
			 * @param array<string, mixed>|null        $record     The consent record.
			 * @param array<int, array<string, mixed>> $deliveries The deliveries.
			 * @param bool                             $active     Whether integriq takes the withdrawal.
			 * @param bool                             $broken     Whether the service throws.
			 */
			public function __construct(private ?array $record, array $deliveries, bool $active, bool $broken) {
				$self = $this;
				$this->appConfig = new class() {
					public function getValueString(string $app, string $key, string $default = ''): string {
						return $default;
					}
				};
				$this->logger = new class($self) {
					public function __construct(private object $host) {
					}

					public function info(string $message, array $context = []): void {
						$this->host->infos[] = $message;
					}

					public function warning(string $message, array $context = []): void {
					}
				};
				$this->integriq = new class($active) {
					public function __construct(private bool $active) {
					}

					public function isActive(): bool {
						return $this->active;
					}

					public function recordWithdrawal(string $contactId, string $channel, string $reason, ?string $listId): bool {
						return $this->active;
					}
				};
				$this->objectService = new class($self, $deliveries, $broken) {
					public function __construct(private object $host, private array $deliveries, private bool $broken) {
					}

					public function findAll(array $config = []): array {
						$this->host->queries[] = $config;
						if ($this->broken === true) {
							throw new \RuntimeException('down');
						}

						return $this->deliveries;
					}

					public function updateObject(mixed ...$args): void {
						$this->host->updated[] = $args;
					}

					public function saveObject(mixed ...$args): void {
						$this->host->saved[] = $args['object'];
					}
				};
			}

			/**
			 * @return object The fake object service.
			 */
			private function getObjectService(): object {
				return $this->objectService;
			}

			/**
			 * @return string The register slug.
			 */
			private function getRegisterSlug(): string {
				return 'reg';
			}

			/**
			 * @return string The consent record schema slug.
			 */
			private function getConsentRecordSchemaSlug(): string {
				return 'consentRecord';
			}

			/**
			 * @param ConsentRecordKey $key The key.
			 *
			 * @return array<string, mixed>|null The existing record.
			 */
			private function findConsentRecord(ConsentRecordKey $key): ?array {
				return $this->record;
			}

			/**
			 * @param array<string, mixed> $payload A stored row.
			 *
			 * @return string Its id.
			 */
			private function extractObjectId(array $payload): string {
				return (string)($payload['id'] ?? '');
			}

			/**
			 * @param mixed $value A row.
			 *
			 * @return array<string, mixed> The row as an array.
			 */
			private function toArray(mixed $value): array {
				return (is_array($value) === true) ? $value : [];
			}
		};
	}

	/**
	 * Nothing is recorded without a contact, a channel or a reason.
	 *
	 * @return void
	 */
	public function testIncompleteWithdrawalIsIgnored(): void {
		$host = $this->host();
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: '', channel: 'email', reason: 'asked'));
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: '  ', reason: 'asked'));
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: 'email', reason: ''));

		$this->assertSame([], $host->saved);
		$this->assertSame([], $host->queries);
		$this->assertSame([], $host->infos);
	}

	/**
	 * Without a consent record a withdrawal ledger row is written with the list id.
	 *
	 * @return void
	 */
	public function testWithoutRecordALedgerRowIsWritten(): void {
		$host = $this->host();
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: ' EMail ', reason: 'asked', listId: 'list-1'));

		$row = $host->saved[0];
		$this->assertSame('c1', $row['contactId']);
		$this->assertSame('email', $row['channel']);
		$this->assertSame('list-1', $row['listId']);
		$this->assertSame('consent', $row['lawfulBasis']);
		$this->assertSame('auto-withdrawal-ledger', $row['consentSource']);
		$this->assertSame('asked', $row['withdrawnReason']);
		$this->assertSame($row['withdrawnAt'], $row['consentedAt']);
		$this->assertSame(0, $row['softBounceCount']);
		$this->assertSame(['ComplianceService.recordConsentWithdrawal: withdrawal recorded'], $host->infos);
	}

	/**
	 * A ledger row without a list leaves the list id out.
	 *
	 * @return void
	 */
	public function testLedgerRowWithoutListHasNoListId(): void {
		$host = $this->host();
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: 'sms', reason: 'asked'));

		$this->assertArrayNotHasKey('listId', $host->saved[0]);
	}

	/**
	 * An existing active record is updated in place with the time and the reason.
	 *
	 * @return void
	 */
	public function testActiveRecordIsUpdatedWithWithdrawal(): void {
		$host = $this->host(record: ['id' => 'rec-1', 'contactId' => 'c1']);
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: 'email', reason: 'asked'));

		$this->assertSame([], $host->saved);
		$this->assertSame('rec-1', $host->updated[0]['id']);
		$this->assertSame('asked', $host->updated[0]['object']['withdrawnReason']);
		$this->assertNotEmpty($host->updated[0]['object']['withdrawnAt']);
	}

	/**
	 * A record that is already withdrawn is left alone and only logged.
	 *
	 * @return void
	 */
	public function testAlreadyWithdrawnRecordIsNotRewritten(): void {
		$host = $this->host(record: ['id' => 'rec-1', 'withdrawnAt' => '2026-01-01T00:00:00Z']);
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: 'email', reason: 'again'));

		$this->assertSame([], $host->saved);
		$this->assertSame([], $host->updated);
		$this->assertContains('ComplianceService.recordConsentWithdrawal: already withdrawn', $host->infos);
	}

	/**
	 * When integriq takes the withdrawal nothing is written locally.
	 *
	 * @return void
	 */
	public function testIntegriqTakesTheWithdrawalInsteadOfTheLocalLedger(): void {
		$host = $this->host(integriq: true);
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: 'email', reason: 'asked'));

		$this->assertSame([], $host->saved);
		$this->assertSame(['ComplianceService.recordConsentWithdrawal: withdrawal recorded in integriq'], $host->infos);
	}

	/**
	 * Queued deliveries of the contact are marked unsubscribed; sent ones are not.
	 *
	 * @return void
	 */
	public function testQueuedDeliveriesAreMarkedUnsubscribedBeforeSend(): void {
		$host = $this->host(deliveries: [
			['id' => 'd1', 'status' => 'QUEUED', 'blastId' => 'b1'],
			['id' => 'd2', 'status' => 'sent', 'blastId' => 'b1'],
			['id' => 'd3', 'status' => 'queued', 'blastId' => 'b2'],
			['id' => '', 'status' => 'queued'],
		]);
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: 'email', reason: 'asked', sourceBlastId: null));

		$this->assertSame(['d1', 'd3'], array_column($host->updated, 'id'));
		$this->assertSame('unsubscribed-before-send', $host->updated[0]['object']['status']);
		$this->assertNotEmpty($host->updated[0]['object']['unsubscribedAt']);
		$this->assertSame('c1', $host->queries[0]['filters']['contactId']);
	}

	/**
	 * With a sourcing blast, a delivery of another blast is left alone.
	 *
	 * @return void
	 */
	public function testDeliveryOfAnotherBlastIsLeftAlone(): void {
		$host = $this->host(deliveries: [
			['id' => 'd1', 'status' => 'queued', 'blastId' => 'b1'],
			['id' => 'd2', 'status' => 'queued', 'blastId' => 'b2'],
			['id' => 'd3', 'status' => 'queued'],
		]);
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: 'email', reason: 'asked', sourceBlastId: 'b1'));

		$this->assertSame(['d1', 'd3'], array_column($host->updated, 'id'));
	}

	/**
	 * A failing delivery search is logged and does not stop the withdrawal.
	 *
	 * @return void
	 */
	public function testFailingDeliverySearchStillRecordsWithdrawal(): void {
		$host = $this->host(broken: true);
		$host->recordConsentWithdrawal(request: new ConsentWithdrawalRequest(contactId: 'c1', channel: 'email', reason: 'asked'));

		$this->assertSame([], $host->updated);
		$this->assertContains('ComplianceService.transitionQueuedDeliveries: findAll failed', $host->infos);
		$this->assertContains('ComplianceService.recordConsentWithdrawal: withdrawal recorded', $host->infos);
	}
}
