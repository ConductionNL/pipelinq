<?php

/**
 * Pipelinq IngestProductVendorMaster.
 *
 * Idempotent repair step that accepts the shillinq-product-vendor-to-pipelinq
 * export and maps it onto the pipelinq product supply master and supplier
 * commercial master.
 *
 * Products  — matched on sku/barcode; fill-only empty master-data fields; create
 *             when no match; preserve unmapped shillinq fields under MDM
 *             sourceRecord.rawAttributes. Returns {shillinqRef → productId}.
 *
 * Vendors   — resolve/create an NC contact (match KvK/VAT/email via
 *             ContactVcardService, else create) → contactsUid; create/fill a
 *             supplier record keyed by contactsUid; route financial fields (IBAN,
 *             payment terms) back as the shillinq AP payload. Returns
 *             {shillinqVendorRef → contactsUid}.
 *
 * Each ingested object receives a sourceRecord (sourceSystem shillinq-products /
 * shillinq-vendors) so the MDM golden-record layer picks up provenance.
 *
 * Re-running this step is a safe no-op: matches are resolved before any write,
 * pipelinq-authoritative pricing (unitPrice, cost) is NEVER overwritten.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/product-vendor-master/spec.md
 * @spec openspec/specs/product-vendor-master/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ContactVcardServiceInterface;
use OCA\Pipelinq\Repair\Support\SourceRecordLink;
use OCA\Pipelinq\Repair\Support\SupplierTarget;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Idempotent ingest of the shillinq product and vendor master-data export.
 *
 * Consumer of the CROSS-APP INTERFACE CONTRACT #1 (Wave-A producer):
 *   - productId   is the stable FK shillinq stock-keeping stores after ingest.
 *   - contactsUid is the stable FK shillinq AP records store after ingest.
 *
 * The export is passed via app-config key `shillinq_pvm_export` (JSON blob) by
 * the counterpart `shillinq-product-vendor-to-pipelinq` change, or can be
 * triggered programmatically by passing the payload array directly to
 * {@see self::ingest()}.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Legitimately wires the small
 *  set of NC + OR collaborators a data-migration step needs.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) A one-shot ingest step: product match/fill/
 *  create, vendor match/fill/create, contact resolution and source-record writing are one
 *  cohesive idempotent migration, deliberately kept in a single class.
 *
 * @spec openspec/specs/product-vendor-master/spec.md
 * @spec openspec/specs/product-vendor-master/spec.md
 */
class IngestProductVendorMaster implements IRepairStep {
	use \OCA\Pipelinq\Service\Support\IngestFieldMapping;
	use \OCA\Pipelinq\Service\Support\IngestVendorContacts;
	/**
	 * Pipelinq-authoritative product pricing fields that MUST NOT be overwritten
	 * during ingest (REQ-PVM-007: fill-only).
	 *
	 * @var string[]
	 */
	private const PRICING_FIELDS_PROTECTED = ['unitPrice', 'cost', 'priceTiers'];

	/**
	 * Product supply-master fields that may be filled from the shillinq export.
	 *
	 * @var string[]
	 */
	private const PRODUCT_FILLABLE_FIELDS = [
		'gtin',
		'manufacturer',
		'unitOfMeasure',
		'weight',
		'dimensions',
		'hazardClass',
		'preferredSupplier',
		'stockTracked',
		'consumableBy',
	];

	/**
	 * Supplier commercial fields that may be filled from the shillinq export.
	 *
	 * @var string[]
	 */
	private const SUPPLIER_FILLABLE_FIELDS = [
		'displayName',
		'category',
		'status',
		'termsOfTrade',
		'leadTimeDays',
		'catalog',
		'preferred',
		'notes',
	];

	/**
	 * Financial AP fields that belong to shillinq and MUST be routed back
	 * rather than stored on the pipelinq supplier schema.
	 *
	 * @var string[]
	 */
	private const VENDOR_FINANCIAL_FIELDS = ['iban', 'paymentMethod', 'creditLimit', 'taxWithholding'];

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param IAppConfig $appConfig The app configuration.
	 * @param ContactVcardServiceInterface $contactVcardService The vCard sync service.
	 * @param ContainerInterface $container The DI container (ObjectService lookup).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IAppConfig $appConfig,
		private readonly ContactVcardServiceInterface $contactVcardService,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/product-vendor-master/spec.md
	 */
	public function getName(): string {
		return 'Ingest shillinq product and vendor master-data export into pipelinq (idempotent)';
	}//end getName()

	/**
	 * Run the repair step (IRepairStep entry point).
	 *
	 * Reads the export from app-config key `shillinq_pvm_export`. If not set,
	 * logs an info and exits cleanly — this step is a no-op until the shillinq
	 * counterpart change provides the export.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-vendor-master/spec.md
	 */
	public function run(IOutput $output): void {
		$export = $this->readExport(output: $output);
		if ($export === null) {
			return;
		}

		try {
			$maps = $this->ingest(export: $export);
			$output->info(
				sprintf(
					'PVM ingest: %d products mapped, %d vendors mapped.',
					count($maps['products']),
					count($maps['vendors'])
				)
			);

			$this->persistMaps(maps: $maps);
		} catch (\Throwable $e) {
			$output->warning('PVM ingest failed: ' . $e->getMessage());
			$this->logger->error('PVM ingest failed', ['exception' => $e->getMessage()]);
		}//end try
	}//end run()

	/**
	 * The shillinq export from app-config, or null (with the reason told to the output) when there is nothing to ingest.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return array<string, mixed>|null The export.
	 */
	private function readExport(IOutput $output): ?array {
		$exportJson = $this->exportJson(output: $output);
		if ($exportJson === null) {
			return null;
		}

		$export = json_decode($exportJson, true);
		if (is_array($export) === false) {
			$output->warning('shillinq PVM export is not valid JSON — skipping ingest.');
			return null;
		}

		return $export;
	}//end readExport()

	/**
	 * The export JSON from app-config, or null (with the reason told to the output) without OpenRegister or an export.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return string|null The JSON.
	 */
	private function exportJson(IOutput $output): ?string {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			$output->warning('OpenRegister not installed — skipping PVM ingest.');
			return null;
		}

		$exportJson = $this->appConfig->getValueString(AppIdentity::APP_ID, 'shillinq_pvm_export', '');
		if ($exportJson === '') {
			$output->info('No shillinq PVM export found in app-config — skipping ingest (no-op).');
			return null;
		}

		return $exportJson;
	}//end exportJson()

	/**
	 * Persist the FK maps so shillinq can pick them up.
	 *
	 * @param array{products: array<string,string>, vendors: array<string,string>} $maps The FK maps.
	 *
	 * @return void
	 */
	private function persistMaps(array $maps): void {
		$this->appConfig->setValueString(AppIdentity::APP_ID, 'shillinq_pvm_product_map', json_encode($maps['products']));
		$this->appConfig->setValueString(AppIdentity::APP_ID, 'shillinq_pvm_vendor_map', json_encode($maps['vendors']));
	}//end persistMaps()

	/**
	 * Perform the full ingest of the shillinq export.
	 *
	 * Can be called directly (e.g. from an admin action or a unit test) with
	 * an explicit export array. Always idempotent.
	 *
	 * @param array<string,mixed> $export The shillinq export:
	 *                                    ['products' =>
	 *                                    [...], 'vendors' =>
	 *                                    [...]].
	 *
	 * @return array{products: array<string,string>, vendors: array<string,string>}
	 *                                                                              FK maps: products = {shillinqRef → productId},
	 *                                                                              vendors  = {shillinqVendorRef → contactsUid}.
	 *
	 * @spec openspec/specs/product-vendor-master/spec.md
	 * @spec openspec/specs/product-vendor-master/spec.md
	 */
	public function ingest(array $export): array {
		return [
			'products' => $this->ingestProducts(products: ($export['products'] ?? [])),
			'vendors' => $this->ingestVendors(vendors: ($export['vendors'] ?? [])),
		];
	}//end ingest()

	/**
	 * Ingest every exported product that carries a ref.
	 *
	 * @param mixed $products The exported products.
	 *
	 * @return array<string,string> {shillinqRef → productId}.
	 */
	private function ingestProducts(mixed $products): array {
		$productMap = [];
		foreach ($products as $shillinqProduct) {
			$ref = $this->exportRef(record: $shillinqProduct);
			if ($ref === '') {
				$this->logger->warning('PVM ingest: skipping product with no ref', $shillinqProduct);
				continue;
			}

			$productId = $this->ingestProduct(shillinqProduct: $shillinqProduct);
			if ($productId !== null) {
				$productMap[$ref] = $productId;
			}
		}

		return $productMap;
	}//end ingestProducts()

	/**
	 * Ingest every exported vendor that carries a ref.
	 *
	 * @param mixed $vendors The exported vendors.
	 *
	 * @return array<string,string> {shillinqVendorRef → contactsUid}.
	 */
	private function ingestVendors(mixed $vendors): array {
		$vendorMap = [];
		foreach ($vendors as $shillinqVendor) {
			$ref = $this->exportRef(record: $shillinqVendor);
			if ($ref === '') {
				$this->logger->warning('PVM ingest: skipping vendor with no ref', $shillinqVendor);
				continue;
			}

			[$contactsUid] = $this->ingestVendor(shillinqVendor: $shillinqVendor);
			if ($contactsUid !== null) {
				$vendorMap[$ref] = $contactsUid;
			}
		}

		return $vendorMap;
	}//end ingestVendors()

	/**
	 * An exported record's ref, falling back on its id; '' when it has neither.
	 *
	 * @param mixed $record The exported record.
	 *
	 * @return mixed
	 */
	private function exportRef(mixed $record): mixed {
		return $record['ref'] ?? ($record['id'] ?? '');
	}//end exportRef()

	/**
	 * Ingest one shillinq product master-data record.
	 *
	 * Match on sku/barcode; fill-only empty supply-master fields; create when
	 * no match. Preserve unmapped shillinq fields under MDM sourceRecord.
	 *
	 * @param array<string,mixed> $shillinqProduct The exported product record.
	 *
	 * @return string|null The pipelinq productId, or null on failure.
	 *
	 * @spec openspec/specs/product-vendor-master/spec.md
	 */
	private function ingestProduct(array $shillinqProduct): ?string {
		try {
			return $this->matchFillOrCreateProduct(shillinqProduct: $shillinqProduct);
		} catch (\Throwable $e) {
			$this->logger->error('PVM ingest: product ingest failed', ['sku' => $shillinqProduct['sku'] ?? '', 'exception' => $e->getMessage()]);
			return null;
		}//end try
	}//end ingestProduct()

	/**
	 * Match one product on sku/barcode, fill the match or create a new product.
	 *
	 * @param array<string,mixed> $shillinqProduct The exported product record.
	 *
	 * @return string|null The pipelinq productId, or null when not configured.
	 *
	 * @throws \Throwable When a lookup or write fails.
	 */
	private function matchFillOrCreateProduct(array $shillinqProduct): string|null {
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$registerId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'product_schema', '');

		if ($registerId === '' || $schemaId === '') {
			$this->logger->warning('PVM ingest: product register/schema not configured');
			return null;
		}

		// Match on sku first, then barcode.
		$lookup = ['register' => $registerId, 'schema' => $schemaId, 'product' => $shillinqProduct];
		$existing = $this->findProductBySku(objectService: $objectService, lookup: $lookup);

		$lookup['objectService'] = $objectService;
		if ($existing !== null) {
			return $this->fillExistingProduct(lookup: $lookup, existing: $existing);
		}

		return $this->createProduct(lookup: $lookup);
	}//end matchFillOrCreateProduct()

	/**
	 * Fill the empty supply-master fields of a matched product and link its source record.
	 *
	 * @param array<string,mixed> $lookup   Keys: register, schema, product (the shillinq record), objectService.
	 * @param array<string,mixed> $existing The matched pipelinq product.
	 *
	 * @return string The pipelinq productId.
	 *
	 * @throws \Throwable When a write fails.
	 */
	private function fillExistingProduct(array $lookup, array $existing): string {
		$objectService = $lookup['objectService'];
		$productId = $existing['productId'] ?? $existing['id'] ?? null;
		// Fill-only: only write supply-master fields that are currently empty.
		$updates = $this->buildProductFillPayload(existing: $existing, shillinqSource: $lookup['product']);
		if (empty($updates) === false) {
			$objectService->saveObject(
				object: array_merge($existing, $updates),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $lookup['register'], schema: $lookup['schema']),
					uuid: $existing['id'] ?? null
				)
			);
		}

		$this->writeSourceRecord(
			store: ['objectService' => $objectService, 'registerId' => $lookup['register']],
			link: new SourceRecordLink(entityType: 'product', masterEntity: (string)($productId ?? ''), rawAttributes: $lookup['product']),
		);

		return (string)$productId;
	}//end fillExistingProduct()

	/**
	 * Create a product from a shillinq record and link its source record.
	 *
	 * @param array<string,mixed> $lookup Keys: register, schema, product (the shillinq record), objectService.
	 *
	 * @return string The pipelinq productId.
	 *
	 * @throws \Throwable When a write fails.
	 */
	private function createProduct(array $lookup): string {
		$objectService = $lookup['objectService'];
		// Create: map shillinq fields onto the extended product schema.
		$newProduct = $this->mapShillinqProductToSchema(shillinqProduct: $lookup['product']);
		$created = $objectService->saveObject(
			object: $newProduct,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $lookup['register'], schema: $lookup['schema']))
		);
		$createdArr = (array)$created;
		if (is_object($created) === true && method_exists($created, 'jsonSerialize') === true) {
			$createdArr = $created->jsonSerialize();
		}

		$productId = $this->reconcileProductId(lookup: $lookup, createdArr: $createdArr);

		$this->writeSourceRecord(
			store: ['objectService' => $objectService, 'registerId' => $lookup['register']],
			link: new SourceRecordLink(entityType: 'product', masterEntity: (string)($productId ?? ''), rawAttributes: $lookup['product']),
		);

		return (string)$productId;
	}//end createProduct()

	/**
	 * Ensure a created product's productId equals its object UUID, returning the productId.
	 *
	 * @param array<string,mixed> $lookup     Keys: register, schema, product (the shillinq record), objectService.
	 * @param array<string,mixed> $createdArr The created product.
	 *
	 * @return mixed The productId.
	 *
	 * @throws \Throwable When the write fails.
	 */
	private function reconcileProductId(array $lookup, array $createdArr): mixed {
		$productId = $createdArr['productId'] ?? $createdArr['id'] ?? null;

		// Ensure productId == object UUID (REQ-PVM-002).
		if (isset($createdArr['id']) === true && ($createdArr['productId'] ?? null) !== $createdArr['id']) {
			$createdArr['productId'] = $createdArr['id'];
			$lookup['objectService']->saveObject(
				object: $createdArr,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $lookup['register'], schema: $lookup['schema']),
					uuid: $createdArr['id']
				)
			);
			$productId = $createdArr['id'];
		}

		return $productId;
	}//end reconcileProductId()

	/**
	 * Ingest one shillinq vendor master-data record.
	 *
	 * Resolve/create an NC contact (match on KvK/VAT/email); create/fill a
	 * supplier keyed by contactsUid; separate financial AP fields.
	 *
	 * @param array<string,mixed> $shillinqVendor The exported vendor record.
	 *
	 * @return array{0: string|null, 1: array<string,mixed>}
	 *                                                       [contactsUid|null, apPayload (financial fields routed back to shillinq)].
	 *
	 * @spec openspec/specs/product-vendor-master/spec.md
	 */
	private function ingestVendor(array $shillinqVendor): array {
		$target = $this->vendorSupplierTarget(vendor: $shillinqVendor);
		if ($target === null) {
			return [null, []];
		}

		$contactsUid = $this->vendorContactUid(vendor: $shillinqVendor);
		if ($contactsUid === null) {
			return [null, []];
		}

		// Separate financial AP fields — route back to shillinq, do not store here.
		$apPayload = $this->vendorFinancialFields(vendor: $shillinqVendor);
		$link = new SourceRecordLink(entityType: 'vendor', masterEntity: $contactsUid, rawAttributes: $shillinqVendor);

		return [$this->storeSupplierSafely(target: $target, link: $link), $apPayload];
	}//end ingestVendor()

	/**
	 * The supplier store, or null when OpenRegister is unavailable (logged as
	 * a failed vendor ingest) or the register/schema is not configured.
	 *
	 * @param array<string,mixed> $vendor The exported vendor, for the log line.
	 *
	 * @return SupplierTarget|null
	 */
	private function vendorSupplierTarget(array $vendor): ?SupplierTarget {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$registerId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
			$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'supplier_schema', '');
		} catch (\Throwable $e) {
			$this->logVendorFailure(vendor: $vendor, error: $e);
			return null;
		}

		if ($registerId === '' || $schemaId === '') {
			$this->logger->warning('PVM ingest: supplier register/schema not configured');
			return null;
		}

		return new SupplierTarget(objectService: $objectService, registerId: $registerId, schemaId: $schemaId);
	}//end vendorSupplierTarget()

	/**
	 * Resolve or create the NC contact of a vendor; null (logged) when neither works.
	 *
	 * @param array<string,mixed> $vendor The exported vendor.
	 *
	 * @return string|null
	 */
	private function vendorContactUid(array $vendor): ?string {
		$contactsUid = $this->resolveOrCreateContact(vendor: $vendor);
		if ($contactsUid === null) {
			$this->logger->warning(
				'PVM ingest: could not resolve/create contact',
				[
					'vendor' => $vendor['name'] ?? '',
				]
			);
		}

		return $contactsUid;
	}//end vendorContactUid()

	/**
	 * The financial AP fields a vendor carries; these go back to shillinq.
	 *
	 * @param array<string,mixed> $vendor The exported vendor.
	 *
	 * @return array<string,mixed>
	 */
	private function vendorFinancialFields(array $vendor): array {
		$apPayload = [];
		foreach (self::VENDOR_FINANCIAL_FIELDS as $field) {
			if (isset($vendor[$field]) === true) {
				$apPayload[$field] = $vendor[$field];
			}
		}

		return $apPayload;
	}//end vendorFinancialFields()

	/**
	 * Store the supplier and its source record; a failure is logged.
	 *
	 * @param SupplierTarget   $target The supplier store.
	 * @param SourceRecordLink $link   The vendor and its contactsUid.
	 *
	 * @return string|null The contactsUid, or null when the write failed.
	 */
	private function storeSupplierSafely(SupplierTarget $target, SourceRecordLink $link): ?string {
		try {
			$this->storeSupplier(target: $target, link: $link);
		} catch (\Throwable $e) {
			$this->logVendorFailure(vendor: $link->rawAttributes, error: $e);
			return null;
		}

		return $link->masterEntity;
	}//end storeSupplierSafely()

	/**
	 * Upsert the supplier (found by contactsUid for idempotency), then write
	 * the MDM source record.
	 *
	 * @param SupplierTarget   $target The supplier store.
	 * @param SourceRecordLink $link   The vendor and its contactsUid.
	 *
	 * @return void
	 */
	private function storeSupplier(SupplierTarget $target, SourceRecordLink $link): void {
		$this->upsertSupplier(target: $target, link: $link);

		$this->writeSourceRecord(store: ['objectService' => $target->objectService, 'registerId' => $target->registerId], link: $link);
	}//end storeSupplier()

	/**
	 * The supplier already stored for a contactsUid, if any.
	 *
	 * @param SupplierTarget $target      The supplier store.
	 * @param string         $contactsUid The vendor's contactsUid.
	 *
	 * @return array<string,mixed>|null
	 */
	private function existingSupplier(SupplierTarget $target, string $contactsUid): ?array {
		$results = $target->objectService->findAll(
			config: [
				'filters' => [
					'contactsUid' => $contactsUid,
					'register' => $target->registerId,
					'schema' => $target->schemaId,
				],
				'limit' => 1,
				'offset' => 0,
			]
		);

		if (empty($results) === true) {
			return null;
		}

		return self::rowArray(row: reset($results));
	}//end existingSupplier()

	/**
	 * Log a failed vendor ingest.
	 *
	 * @param array<string,mixed> $vendor The exported vendor.
	 * @param \Throwable          $error  The failure.
	 *
	 * @return void
	 */
	private function logVendorFailure(array $vendor, \Throwable $error): void {
		$this->logger->error(
			'PVM ingest: vendor ingest failed',
			[
				'vendor' => $vendor['name'] ?? '',
				'exception' => $error->getMessage(),
			]
		);
	}//end logVendorFailure()

	/**
	 * Persist the commercial supplier profile for a vendor (fill-only update or create).
	 *
	 * When a supplier already exists it is filled only where fields are empty; otherwise a
	 * new supplier commercial profile is created.
	 *
	 * @param SupplierTarget   $target The supplier store.
	 * @param SourceRecordLink $link   The incoming vendor record and its resolved NC contact UID.
	 *
	 * @return void
	 */
	private function upsertSupplier(SupplierTarget $target, SourceRecordLink $link): void {
		$objectService = $target->objectService;
		$shillinqVendor = $link->rawAttributes;
		$existingSupplier = $this->existingSupplier(target: $target, contactsUid: $link->masterEntity);
		if ($existingSupplier !== null) {
			// Fill-only: only write commercial fields that are currently empty.
			$updates = $this->buildSupplierFillPayload(existing: $existingSupplier, shillinqSource: $shillinqVendor);
			if (empty($updates) === false) {
				$objectService->saveObject(
					object: array_merge($existingSupplier, $updates),
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: $target->registerId, schema: $target->schemaId),
						uuid: $existingSupplier['id'] ?? null
					)
				);
			}

			return;
		}

		// Create new supplier commercial profile.
		$newSupplier = $this->mapShillinqVendorToSchema(shillinqVendor: $shillinqVendor);
		$newSupplier['contactsUid'] = $link->masterEntity;
		$objectService->saveObject(
			object: $newSupplier,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target->registerId, schema: $target->schemaId))
		);
	}//end upsertSupplier()

	/**
	 * Write an MDM sourceRecord for provenance tracking.
	 *
	 * @param array{objectService: mixed, registerId: string} $store The OpenRegister ObjectService and the register ID.
	 * @param SourceRecordLink                                $link  The ingested record and its master entity.
	 *
	 * @return void
	 */
	private function writeSourceRecord(array $store, SourceRecordLink $link): void {
		$sourceRecordSchemaId = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'sourceRecord_schema',
			''
		);

		if ($sourceRecordSchemaId === '') {
			// SourceRecord schema may not be configured; this is non-fatal.
			return;
		}

		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		try {
			$store['objectService']->saveObject(
				object: $link->toRecord(now: $now),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $store['registerId'], schema: $sourceRecordSchemaId))
			);
		} catch (\Throwable $e) {
			// Provenance write failure is non-fatal.
			$this->logger->warning(
				'PVM ingest: sourceRecord write failed',
				[
					'nativeId' => $link->nativeId,
					'exception' => $e->getMessage(),
				]
			);
		}//end try
	}//end writeSourceRecord()

	/**
	 * Find an existing pipelinq product by sku, then by barcode.
	 *
	 * @param mixed                                                              $objectService The OR ObjectService.
	 * @param array{register: string, schema: string, product: array<string, mixed>} $lookup        Where to look, and the shillinq product to match.
	 *
	 * @return array<string,mixed>|null The first matching product, or null.
	 */
	private function findProductBySku(mixed $objectService, array $lookup): ?array {
		$product = $lookup['product'];
		$keys = ['sku' => (string)($product['sku'] ?? ''), 'barcode' => (string)($product['barcode'] ?? '')];
		foreach (array_filter($keys) as $field => $value) {
			$found = $this->firstProduct(
				objectService: $objectService,
				filters: [$field => $value, 'register' => $lookup['register'], 'schema' => $lookup['schema']]
			);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end findProductBySku()

	/**
	 * The first product a filter set finds, as an array.
	 *
	 * @param mixed                $objectService The OR ObjectService.
	 * @param array<string, mixed> $filters       The findAll filters.
	 *
	 * @return array<string,mixed>|null The first product, or null when none matches.
	 */
	private function firstProduct(mixed $objectService, array $filters): ?array {
		$results = $objectService->findAll(config: ['filters' => $filters, 'limit' => 1, 'offset' => 0]);
		if (empty($results) === true) {
			return null;
		}

		return self::rowArray(row: reset($results));
	}//end firstProduct()

	/**
	 * A found row as an array: serialised when it is an entity, cast otherwise.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string,mixed>
	 */
	private static function rowArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return $row->jsonSerialize();
		}

		return (array)$row;
	}//end rowArray()
}//end class
