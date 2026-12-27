<?php

/**
 * Pipelinq PosCustomerLinkService.
 *
 * Server-authoritative service that attaches a pipelinq contact (the
 * "customer") to a POS transaction, fetches the customer's transaction
 * history at the register, captures marketing-consent opt-in, and syncs
 * that consent onto the linked contact while respecting the doNotContact
 * privacy flag.
 *
 * Per ADR-004 and the [[reference_contact-is-nextcloud-entity]] convention,
 * this service never invents a separate customer schema — it reuses the
 * existing pipelinq `contact` schema (synced via ContactSyncService to the
 * Nextcloud addressbook through `contactsUid`). All lookups, history reads
 * and consent writes flow through the OR ObjectService magic table.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-001
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-002
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-003
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-004
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-005
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-007
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PosCustomerLinkServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Pipelinq contact lookup, attachment, history and consent sync for the POS.
 *
 * The service is intentionally a thin orchestration layer over OR's
 * ObjectService — every storage call goes through the documented OR API
 * (`find` / `findAll` / `saveObject`); no custom SQL, no foreign-app
 * controller calls, and no service-token HTTP loop back into ourselves.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Aggregates the legitimate
 *  collaborators a POS-customer service needs: OR container, app config,
 *  PosTransactionService (for transaction fetch + persist), logger.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     The public surface is the
 *  six checkout-flow primitives (searchCustomers, getCustomer, attachCustomer,
 *  detachCustomer, getCustomerHistory, syncConsent) plus the on-account
 *  validator — all single-purpose and unit-tested.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The class is intentionally
 *  cohesive: six checkout primitives + four admin-config readers + small
 *  decoration / persistence helpers. Splitting it would scatter one
 *  transactional concern (POS ↔ contact link) across several classes
 *  without reducing real complexity.
 * @SuppressWarnings(PHPMD.TooManyMethods)           The primitives are built from
 *  small private steps so every method stays under the unit-size threshold.
 *
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-001
 */
class PosCustomerLinkService implements PosCustomerLinkServiceInterface {
	use ResolvesRegister;
	use CastingPayloadToArray;
	use InjectedObjectService;

	/**
	 * Hard upper bounds defensively applied to caller-supplied limits.
	 *
	 * @var int
	 */
	private const MAX_SEARCH_LIMIT = 100;

	/**
	 * Hard upper bound on history depth (prevents register-slow scans).
	 *
	 * @var int
	 */
	private const MAX_HISTORY_LIMIT = 50;

	/**
	 * The contact fields a lookup row carries as text, in row order after the id.
	 *
	 * @var array<int, string>
	 */
	private const CONTACT_TEXT_FIELDS = ['name', 'email', 'phone', 'role', 'client', 'contactsUid'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config (register + schema IDs + admin settings).
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param IL10N                  $l10n          Translates the refusals.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Search the pipelinq contact register for customers matching a query.
	 *
	 * Filters by admin-configurable search fields (name, email, phone). The
	 * query is matched as a case-insensitive substring against each enabled
	 * field; the union of matches is returned. Results are decorated with
	 * `doNotContact` (privacy flag) and `marketingConsent` so the UI can
	 * surface the indicator described in REQ-PCL-007 Scenario 1.
	 *
	 * @param string $query The search query (>= 2 chars).
	 * @param int $limit Max results (defaults to DEFAULT_SEARCH_LIMIT).
	 *
	 * @return array<int, array<string, mixed>> Decorated contact rows.
	 *
	 * @throws OCSBadRequestException When the query is too short.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-001
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-007
	 */
	public function searchCustomers(string $query, int $limit = self::DEFAULT_SEARCH_LIMIT): array {
		$needle = trim($query);
		if (mb_strlen($needle) < 2) {
			throw new OCSBadRequestException($this->l10n->t('A search needs at least 2 characters.'));
		}

		$cap = max(1, min(self::MAX_SEARCH_LIMIT, $limit));

		[$register, $schema] = $this->configScope(kind: 'contact');
		$fields = $this->enabledSearchFields();

		$rows = $this->findRowList(
			config: ['filters' => ['register' => $register, 'schema' => $schema], 'limit' => 200],
			failure: 'Pipelinq: contact search failed',
			logContext: []
		);
		if ($rows === null) {
			return [];
		}

		$matches = $this->matchingContacts(rows: $rows, search: new PosContactSearch(query: mb_strtolower($needle), fields: $fields, cap: $cap));

		$this->logger->info('Pipelinq: POS customer search', ['query' => $needle, 'count' => count($matches), 'fields' => $fields]);

		return $matches;
	}//end searchCustomers()

	/**
	 * Find rows as a list; a failed lookup is logged and yields null.
	 *
	 * @param array<string, mixed> $config     The findAll config.
	 * @param string               $failure    The warning logged when the lookup fails.
	 * @param array<string, mixed> $logContext Extra log context after the exception.
	 *
	 * @return array<int, mixed>|null
	 */
	private function findRowList(array $config, string $failure, array $logContext): array|null {
		try {
			$rows = $this->getObjectService()->findAll(config: $config);
		} catch (Throwable $e) {
			$this->logger->warning($failure, array_merge(['exception' => $e->getMessage()], $logContext));
			return null;
		}

		if (is_array($rows) === false) {
			$rows = [];
		}

		return array_values($rows);
	}//end findRowList()

	/**
	 * The decorated contacts that match a search, up to the cap.
	 *
	 * @param array<int, mixed> $rows   The contact rows.
	 * @param PosContactSearch  $search The lower-cased search, its fields and the cap.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function matchingContacts(array $rows, PosContactSearch $search): array {
		$matches = [];
		foreach ($rows as $row) {
			$data = $this->toArray(object: $row);
			if ($this->rowMatches(data: $data, search: $search) === false) {
				continue;
			}

			$matches[] = $this->decorateContact(data: $data);
			if (count($matches) >= $search->cap) {
				break;
			}
		}

		return $matches;
	}//end matchingContacts()

	/**
	 * Fetch a single contact by UUID, decorated with privacy flags.
	 *
	 * @param string $contactUuid The contact UUID.
	 *
	 * @return array<string, mixed> The decorated contact data.
	 *
	 * @throws OCSNotFoundException When the contact does not exist in the pipelinq register.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-002
	 */
	public function getCustomer(string $contactUuid): array {
		$data = $this->fetchObject(id: $contactUuid, scope: $this->configScope(kind: 'contact'));
		if ($data === null) {
			throw new OCSNotFoundException($this->l10n->t('Customer not found.'));
		}

		return $this->decorateContact(data: $data);
	}//end getCustomer()

	/**
	 * Attach a customer (and optionally capture marketing consent) to a draft transaction.
	 *
	 * Validates the contact exists, that the transaction is mutable (draft /
	 * parked — the lifecycle owns the rest), and writes the customer +
	 * marketingConsent fields. Consent sync to the linked contact is fired
	 * fire-and-forget after the transaction save so a consent-PATCH failure
	 * never reverts the attachment.
	 *
	 * @param string $transactionId The POS transaction UUID.
	 * @param string $contactUuid The contact UUID to attach.
	 * @param bool $marketingConsent Whether the cashier captured opt-in.
	 *
	 * @return array<string, mixed> The updated transaction.
	 *
	 * @throws OCSNotFoundException When the transaction or contact is missing.
	 * @throws OCSBadRequestException When the transaction is not in a mutable state.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) marketingConsent is the
	 *  GDPR opt-in state captured by the same UI action that attaches the
	 *  customer; splitting it into a setter would force the controller to
	 *  make two round-trips for one logical write.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-002
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-004
	 */
	public function attachCustomer(
		string $transactionId,
		string $contactUuid,
		bool $marketingConsent = false,
	): array {
		$contact = $this->getCustomer(contactUuid: $contactUuid);
		$transaction = $this->openTransaction(id: $transactionId);

		$transaction['customer'] = $contactUuid;
		$transaction['marketingConsent'] = $marketingConsent;

		$syncStatus = $this->consentSyncStatus(contact: $contact, marketingConsent: $marketingConsent);
		$transaction['consentSyncStatus'] = $syncStatus;

		$saved = $this->saveTransaction(id: $transactionId, transaction: $transaction);

		$this->logger->info(
			'Pipelinq: POS customer attached',
			[
				'transactionId' => $transactionId,
				'customer' => $contactUuid,
				'consent' => $marketingConsent,
				'consentSyncState' => $syncStatus,
			]
		);

		return $saved;
	}//end attachCustomer()

	/**
	 * Push the marketing consent to the customer's contact when sync is on; '' when nothing was synced.
	 *
	 * @param array<string, mixed> $contact          The customer's contact.
	 * @param bool                 $marketingConsent Whether the customer consented.
	 *
	 * @return string The sync status.
	 */
	private function consentSyncStatus(array $contact, bool $marketingConsent): string {
		if ($marketingConsent === true && $this->isSyncEnabled() === true) {
			return $this->syncConsent(contact: $contact, consent: true);
		}

		return '';
	}//end consentSyncStatus()

	/**
	 * A transaction a customer may still be attached to: a draft or a parked one.
	 *
	 * @param string $id The transaction UUID.
	 *
	 * @return array<string, mixed> The transaction data.
	 *
	 * @throws OCSNotFoundException When the transaction is missing.
	 * @throws OCSBadRequestException When the transaction is no longer open.
	 */
	private function openTransaction(string $id): array {
		$transaction = $this->fetchTransaction(id: $id);

		$status = (string)($transaction['status'] ?? 'draft');
		if (in_array($status, ['draft', 'parked'], true) === false) {
			throw new OCSBadRequestException($this->l10n->t('A customer can only be linked to an open transaction.'));
		}

		return $transaction;
	}//end openTransaction()

	/**
	 * Detach a customer from a draft / parked transaction.
	 *
	 * The corresponding contact is NOT mutated — detach is a local
	 * transaction-level operation only. Marketing consent stored on the
	 * transaction is reset to false because consent was given for that
	 * specific sale; the previously-captured value on the contact (if any)
	 * is preserved.
	 *
	 * @param string $transactionId The POS transaction UUID.
	 *
	 * @return array<string, mixed> The updated transaction.
	 *
	 * @throws OCSNotFoundException When the transaction is missing.
	 * @throws OCSBadRequestException When the transaction is not mutable.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-002
	 */
	public function detachCustomer(string $transactionId): array {
		$transaction = $this->fetchTransaction(id: $transactionId);

		$status = (string)($transaction['status'] ?? 'draft');
		if (in_array($status, ['draft', 'parked'], true) === false) {
			throw new OCSBadRequestException($this->l10n->t('A customer can only be unlinked from an open transaction.'));
		}

		$transaction['customer'] = null;
		$transaction['marketingConsent'] = false;
		$transaction['consentSyncStatus'] = '';

		return $this->saveTransaction(id: $transactionId, transaction: $transaction);
	}//end detachCustomer()

	/**
	 * Fetch the purchase history (most recent confirmed / settled / refunded
	 * transactions) for a customer.
	 *
	 * Drafts and parked carts are excluded because they are not real sales.
	 * The list is sorted descending by createdAt and capped at the
	 * admin-configured history depth (default 10, max 50).
	 *
	 * @param string $contactUuid The contact UUID.
	 * @param int $limit Max history rows (defaults to admin setting).
	 *
	 * @return array<int, array<string, mixed>> The history rows.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-003
	 */
	public function getCustomerHistory(string $contactUuid, int $limit = self::DEFAULT_HISTORY_LIMIT): array {
		$effectiveLimit = $this->historyDepth();
		if ($limit > 0) {
			$effectiveLimit = $limit;
		}

		$cap = max(1, min(self::MAX_HISTORY_LIMIT, $effectiveLimit));

		[$register, $schema] = $this->configScope(kind: 'transaction');

		$rows = $this->findRowList(
			config: ['filters' => ['register' => $register, 'schema' => $schema, 'customer' => $contactUuid], 'limit' => 200],
			failure: 'Pipelinq: POS customer history fetch failed',
			logContext: ['customer' => $contactUuid]
		);
		if ($rows === null) {
			return [];
		}

		return $this->newestWithItemCounts(history: $this->summariseSales(rows: $rows), cap: $cap, register: $register);
	}//end getCustomerHistory()

	/**
	 * Summarise the real sales among transaction rows (drafts and parked carts excluded).
	 *
	 * @param array<int, mixed> $rows The transaction rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function summariseSales(array $rows): array {
		$history = [];
		foreach ($rows as $row) {
			$data = $this->toArray(object: $row);
			$status = (string)($data['status'] ?? '');
			if (in_array($status, ['draft', 'parked'], true) === true) {
				continue;
			}

			$history[] = $this->summariseTransaction(data: $data);
		}

		return $history;
	}//end summariseSales()

	/**
	 * Sort history newest first, cap it and add each sale's line count.
	 *
	 * @param array<int, array<string, mixed>> $history  The summarised sales.
	 * @param int                              $cap      Max history rows.
	 * @param string                           $register The register.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function newestWithItemCounts(array $history, int $cap, string $register): array {
		usort(
			$history,
			static fn (array $a, array $b): int => strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? ''))
		);

		$history = array_slice($history, 0, $cap);
		foreach ($history as $index => $row) {
			$history[$index]['itemCount'] = $this->countLines(transactionId: (string)$row['id'], register: $register);
		}

		return $history;
	}//end newestWithItemCounts()

	/**
	 * How many lines a sale has: the history's Items column.
	 *
	 * @param string $transactionId The sale.
	 * @param string $register      The register.
	 *
	 * @return int The number of lines; 0 when they cannot be read.
	 */
	private function countLines(string $transactionId, string $register): int {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'posTransactionLine_schema', '');
		if ($transactionId === '' || $schema === '') {
			return 0;
		}

		try {
			$lines = $this->getObjectService()->findAll(
				config: [
					'filters' => ['register' => $register, 'schema' => $schema, 'transaction' => $transactionId],
					'limit' => 500,
				]
			);
		} catch (Throwable $e) {
			return 0;
		}

		return count((array)$lines);
	}//end countLines()

	/**
	 * Sync the marketing-consent flag onto the linked pipelinq contact.
	 *
	 * Respects `doNotContact`: when the contact carries the privacy flag we
	 * skip the write and return 'skipped'. Failure is caught and returned as
	 * 'failed' so the calling transaction save can still commit (POS is the
	 * authoritative ledger).
	 *
	 * @param array<string, mixed> $contact The decorated contact data.
	 * @param bool $consent The consent value to write.
	 *
	 * @return string One of 'success', 'skipped', 'failed'.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-004
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-007
	 */
	public function syncConsent(array $contact, bool $consent): string {
		$contactUuid = (string)($contact['id'] ?? $contact['uuid'] ?? '');
		if ($contactUuid === '') {
			return 'failed';
		}

		if (($contact['doNotContact'] ?? false) === true) {
			$this->logger->info(
				'Pipelinq: marketing-consent sync skipped (doNotContact set)',
				['contact' => $contactUuid]
			);
			return 'skipped';
		}

		return $this->syncStoredConsent(contactUuid: $contactUuid, consent: $consent);
	}//end syncConsent()

	/**
	 * Write the consent flag onto the stored contact record.
	 *
	 * @param string $contactUuid The contact UUID.
	 * @param bool   $consent     The consent value to write.
	 *
	 * @return string One of 'success', 'failed'.
	 */
	private function syncStoredConsent(string $contactUuid, bool $consent): string {
		[$register, $schema] = $this->configScope(kind: 'contact');

		// 🔴 WRITE AGAINST THE STORED RECORD, NOT THE DECORATED PROJECTION.
		//
		// The $contact handed in comes from getCustomer(), which returns
		// decorateContact()'s ten-key VIEW of the contact. saveObject() is
		// PUT-semantic, so writing that projection back nulled every stored
		// field the projection does not carry -- vatNumber, billingAddress and
		// the rest -- as a side effect of ticking a consent box at the till.
		//
		// Re-reading the stored object and setting one key on it means the
		// write carries everything the record already had. Falling back to the
		// projection when the re-read fails would reinstate the bug, so a
		// failed re-read is a failed sync.
		$stored = $this->fetchObject(id: $contactUuid, scope: [$register, $schema]);
		if ($stored === null) {
			$this->logger->warning(
				'Pipelinq: marketing-consent sync could not re-read the contact; not writing a partial record',
				['contact' => $contactUuid]
			);
			return 'failed';
		}

		$payload = $stored;
		unset($payload['@self'], $payload['doNotContactBadge']);
		$payload['marketingConsent'] = $consent;

		if ($this->saveConsent(payload: $payload, target: ['uuid' => $contactUuid, 'register' => $register, 'schema' => $schema]) === false) {
			return 'failed';
		}

		$this->logger->info('Pipelinq: marketing-consent synced to contact', ['contact' => $contactUuid, 'consent' => $consent]);

		return 'success';
	}//end syncStoredConsent()

	/**
	 * Save the consent payload; a failed save is logged.
	 *
	 * @param array<string, mixed>  $payload The stored contact with the consent set.
	 * @param array<string, string> $target  The contact UUID (`uuid`), its `register` and its `schema`.
	 *
	 * @return bool True when saved.
	 */
	private function saveConsent(array $payload, array $target): bool {
		try {
			$this->getObjectService()->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
					uuid: $target['uuid']
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: marketing-consent sync failed', ['contact' => $target['uuid'], 'exception' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end saveConsent()

	/**
	 * Validate that an on-account transaction carries a linked customer.
	 *
	 * Called by the controller before settle (and by the on-account guard at
	 * confirm-time when settle = onAccount). Raises a 422 when the invariant
	 * is violated; otherwise returns silently.
	 *
	 * @param array<string, mixed> $transaction The transaction data.
	 *
	 * @return void
	 *
	 * @throws OCSBadRequestException When tenderType is 'onAccount' and no customer is set.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-005
	 */
	public function assertOnAccountHasCustomer(array $transaction): void {
		$tender = (string)($transaction['tenderType'] ?? '');
		$customer = (string)($transaction['customer'] ?? '');

		if ($tender !== 'onAccount') {
			return;
		}

		// Admin can disable the invariant (REQ-PCL-006); when the toggle is
		// off the cashier can still ring up on-account sales without a linked
		// customer (e.g. for legacy / paper-ledger debtor flows).
		if ($this->requiresCustomerForOnAccount() === false) {
			return;
		}

		if ($customer === '') {
			throw new OCSBadRequestException(
				"Klant is verplicht voor 'op rekening' transacties."
			);
		}
	}//end assertOnAccountHasCustomer()

	/**
	 * Whether a contact row matches the search query across the enabled fields.
	 *
	 * @param array<string, mixed> $data   The contact data.
	 * @param PosContactSearch     $search The lower-cased query and the enabled fields.
	 *
	 * @return bool Whether the row matches.
	 */
	private function rowMatches(array $data, PosContactSearch $search): bool {
		foreach ($search->fields as $field) {
			$value = mb_strtolower((string)($data[$field] ?? ''));
			if ($value !== '' && str_contains($value, $search->query) === true) {
				return true;
			}
		}

		return false;
	}//end rowMatches()

	/**
	 * Decorate a contact row with the UI-facing flags (id, doNotContact, etc.).
	 *
	 * @param array<string, mixed> $data The raw contact data.
	 *
	 * @return array<string, mixed> The decorated row.
	 */
	private function decorateContact(array $data): array {
		$doNotContact = (bool)($data['doNotContact'] ?? false);
		$contact      = ['id' => (string)($data['id'] ?? $data['uuid'] ?? self::selfIdOf(data: $data))];
		foreach (self::CONTACT_TEXT_FIELDS as $field) {
			$contact[$field] = (string)($data[$field] ?? '');
		}

		$contact['marketingConsent']  = (bool)($data['marketingConsent'] ?? false);
		$contact['doNotContact']      = $doNotContact;
		$contact['doNotContactBadge'] = self::doNotContactBadge(doNotContact: $doNotContact);

		return $contact;
	}//end decorateContact()

	/**
	 * The id in a contact's @self block, or '' when it has none.
	 *
	 * @param array<string, mixed> $data The contact.
	 *
	 * @return mixed The id.
	 */
	private static function selfIdOf(array $data): mixed {
		if (is_array($data['@self'] ?? null) === false) {
			return '';
		}

		return ($data['@self']['id'] ?? '');
	}//end selfIdOf()

	/**
	 * The badge a contact who must not be approached carries, or ''.
	 *
	 * @param bool $doNotContact Whether the contact must not be approached.
	 *
	 * @return string The badge.
	 */
	private static function doNotContactBadge(bool $doNotContact): string {
		if ($doNotContact === true) {
			return 'Niet benaderen';
		}

		return '';
	}//end doNotContactBadge()

	/**
	 * Summarise a transaction into the history-panel shape used by the UI.
	 *
	 * @param array<string, mixed> $data The raw transaction data.
	 *
	 * @return array<string, mixed> The summarised history row.
	 */
	private function summariseTransaction(array $data): array {
		$self = [];
		if (is_array($data['@self'] ?? null) === true) {
			$self = $data['@self'];
		}

		return [
			'id' => (string)($data['id'] ?? $data['uuid'] ?? ($self['id'] ?? '')),
			'reference' => (string)($data['reference'] ?? ''),
			'createdAt' => (string)($data['confirmedAt'] ?? $data['settledAt'] ?? ($self['created'] ?? '')),
			'total' => (float)($data['total'] ?? 0),
			'totalTax' => (float)($data['totalTax'] ?? 0),
			'tenderType' => (string)($data['tenderType'] ?? 'cash'),
			'status' => (string)($data['status'] ?? ''),
		];
	}//end summariseTransaction()

	/**
	 * Admin-configurable search fields for the lookup modal.
	 *
	 * Reads `customerSearchFields` from app config (comma-separated). Defaults
	 * to name + email + phone when unset or empty.
	 *
	 * @return array<int, string> The enabled fields.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
	 */
	public function enabledSearchFields(): array {
		$raw = $this->appConfig->getValueString(AppIdentity::APP_ID, 'customerSearchFields', 'name,email,phone');
		$parts = array_filter(array_map('trim', explode(',', $raw)));

		$allowed = ['name', 'email', 'phone'];
		$filtered = array_values(array_intersect($parts, $allowed));

		if (count($filtered) === 0) {
			return $allowed;
		}

		return $filtered;
	}//end enabledSearchFields()

	/**
	 * Admin-configurable history depth.
	 *
	 * Reads `customerHistoryDepth` from app config. Defaults to 10. Capped at
	 * MAX_HISTORY_LIMIT defensively.
	 *
	 * @return int The history depth.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
	 */
	public function historyDepth(): int {
		$value = (int)$this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'customerHistoryDepth',
			(string)self::DEFAULT_HISTORY_LIMIT
		);
		if ($value <= 0) {
			return self::DEFAULT_HISTORY_LIMIT;
		}

		return min(self::MAX_HISTORY_LIMIT, $value);
	}//end historyDepth()

	/**
	 * Whether the admin has enabled consent sync to pipelinq contacts.
	 *
	 * Defaults to true. When false, the consent is recorded on the transaction
	 * but the contact is not mutated (transaction-local consent).
	 *
	 * @return bool Whether sync is enabled.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
	 */
	public function isSyncEnabled(): bool {
		$value = $this->appConfig->getValueString(AppIdentity::APP_ID, 'enablePipelinqSync', 'true');
		return strtolower($value) !== 'false';
	}//end isSyncEnabled()

	/**
	 * Whether on-account tenders require a linked customer.
	 *
	 * Default: true. Surfaces as REQ-PCL-006 Scenario 1 admin toggle.
	 *
	 * @return bool Whether the invariant is enforced.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
	 */
	public function requiresCustomerForOnAccount(): bool {
		$value = $this->appConfig->getValueString(AppIdentity::APP_ID, 'requireCustomerForOnAccount', 'true');
		return strtolower($value) !== 'false';
	}//end requiresCustomerForOnAccount()

	/**
	 * Fetch a transaction by UUID via OR ObjectService.
	 *
	 * @param string $id The transaction UUID.
	 *
	 * @return array<string, mixed> The transaction data.
	 *
	 * @throws OCSNotFoundException When the transaction is missing.
	 */
	private function fetchTransaction(string $id): array {
		$data = $this->fetchObject(id: $id, scope: $this->configScope(kind: 'transaction'));
		if ($data === null) {
			throw new OCSNotFoundException($this->l10n->t('Transaction not found.'));
		}

		return $data;
	}//end fetchTransaction()

	/**
	 * Persist a transaction via OR ObjectService.
	 *
	 * @param string $id The transaction UUID.
	 * @param array<string, mixed> $transaction The transaction payload.
	 *
	 * @return array<string, mixed> The saved transaction.
	 */
	private function saveTransaction(string $id, array $transaction): array {
		[$register, $schema] = $this->configScope(kind: 'transaction');

		unset($transaction['@self']);

		$saved = $this->getObjectService()->saveObject(
			object: $transaction,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: $schema),
				uuid: $id
			)
		);

		return $this->toArray(object: $saved);
	}//end saveTransaction()

	/**
	 * Try to fetch a single OR object; return null on absence / error.
	 *
	 * @param string            $id    The object UUID.
	 * @param array<int, string> $scope The register ID and the schema ID.
	 *
	 * @return array<string, mixed>|null The object data, or null on miss.
	 */
	private function fetchObject(string $id, array $scope): ?array {
		[$register, $schema] = $scope;
		try {
			$object = $this->getObjectService()->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			return null;
		}

		if ($object === null) {
			return null;
		}

		return $this->toArray(object: $object);
	}//end fetchObject()

	/**
	 * Resolve the (register, schema) pair of one kind from app config.
	 *
	 * @param string $kind Either `contact` or `transaction`.
	 *
	 * @return array{0: string, 1: string}
	 *
	 * @throws OCSNotFoundException When config is missing.
	 */
	private function configScope(string $kind): array {
		$isContact = $kind === 'contact';
		$schemaKey = 'posTransaction_schema';
		if ($isContact === true) {
			$schemaKey = 'contact_schema';
		}

		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');

		if ($register === '' || $schema === '') {
			throw $this->notConfigured(isContact: $isContact);
		}

		return [$register, $schema];
	}//end configScope()

	/**
	 * The refusal for a kind whose register or schema is not configured.
	 *
	 * @param bool $isContact Whether the kind is `contact`.
	 *
	 * @return OCSNotFoundException The exception to throw.
	 */
	private function notConfigured(bool $isContact): OCSNotFoundException {
		if ($isContact === true) {
			return new OCSNotFoundException($this->l10n->t('The contact register or schema is not configured.'));
		}

		return new OCSNotFoundException($this->l10n->t('The POS register or schema is not configured.'));
	}//end notConfigured()
}//end class
