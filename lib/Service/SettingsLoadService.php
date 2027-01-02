<?php

/**
 * Pipelinq SettingsLoadService.
 *
 * Service for loading and importing Pipelinq configuration from JSON into OpenRegister.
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
 * @spec openspec/specs/openregister-integration/spec.md#requirement-register-configuration-file
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCA\OpenRegister\Service\ConfigurationService;

/**
 * Service for loading and importing Pipelinq configuration.
 *
 * @spec openspec/changes/archive/2026-06-14-migrate-kennisbank-to-xwiki-leaf/tasks.md#task-1.2
 */
class SettingsLoadService {
	/**
	 * Schema slugs to map.
	 *
	 * @var string[]
	 */
	private const SCHEMA_SLUGS = [
		'client',
		// Website chat channels (requests-web-chat-and-bot); WebChatStore reads the key.
		'webChatChannel',
		'contact',
		'lead',
		// Party fields and indicators (typed-fields-and-indicators-on-a-party).
		// PartyIndicatorService and PartyLeafProvider read these three keys;
		// without the slugs here the install never wrote them and the party
		// panel answered "no indicators" on every instance (pipelinq#2036).
		'partyFieldSet',
		'partyIndicator',
		'partyIndicatorValue',
		// The party kind vocabulary (party-kinds-accepted-per-case-type).
		// PartyKindRegistryService, PartyLinkService and the SeedPartyKinds
		// repair step read these three keys; until 2026-09-27 nothing wrote
		// them, because the slugs were not listed here.
		'partyKind',
		'partyKindAcceptance',
		'partyLink',
		// Website forms (website-forms-submit-into-tickets, decision 179): a
		// published webForm names the object a submit creates. WebFormFinder
		// reads `webForm_schema`; without this slug it is never written.
		'webForm',
		// Unified inbound-matter supertype (unify-ticket-supertype). It replaced
		// the retired `request`, `complaint` and `contactmoment` schemas; a
		// subtype is selected with the `ticketType` discriminator.
		'ticket',
		// The ticket category vocabulary; the customer portal offers the
		// categories open to clients (specify-capability-rows 20.1).
		'ticketCategory',
		'pipeline',
		'product',
		'productCategory',
		'billingCategory',
		'leadProduct',
		'crmTask',
		'relationship',
		'queue',
		'skill',
		'agentProfile',
		// Time & WIP tracking (time-wip).
		'billingTimeEntry',
		'posTransaction',
		'posTransactionLine',
		// POS split-tender schemas (pos-split-tender). Without these two slugs
		// the `posTenderType_schema` app-config key is never populated on import,
		// and PosTenderService::config() throws OCSNotFoundException -> the
		// GET /pos/tender-types endpoint 500s. Mapping them here provisions the
		// config on every (re-)import so the endpoint returns a 200 list.
		'posTenderType',
		'posTender',
		'receiptTemplate',
		'receiptPrintLog',
		'refundReason',
		'posRefund',
		'posRefundLine',
		// POS cash-drawer (pos-cash-management).
		'cashShift',
		'cashDrop',
		'posCashCount',
		'cashDiff',
		// POS staff/roles (pos-end-of-day-bookkeeping) and end-of-day Z-reports.
		'posRole',
		'posStaff',
		'posZReport',
		// POS kassakoppeling audit trail (pos-kassakoppeling-audit).
		'kassakoppelingAuditLog',
		// Customer portal schemas (live in the separate pipelinq-portal register).
		'crmPortalAccount',
		'crmPortalSession',
		'portalDelegation',
		'portalAuditEvent',
		'portalTenantConfig',
		// BI export + data-warehouse sink schemas.
		'exportDestination',
		'exportJob',
		'exportRun',
		'exportSchemaSnapshot',
		// Loyalty programme schemas (loyalty-program).
		'loyaltyProgramme',
		'pointsRule',
		'tierRule',
		'customerLoyaltyAccount',
		'pointsLedgerEntry',
		'redemptionOption',
		'redemption',
		'giftCard',
		'giftCardTransaction',
		// CTI screen-pop / click-to-dial adapter schemas (cti-screenpop-adapter).
		'ctiAdapterConfig',
		'ctiEventLog',
		'ctiAgentPresence',
		// The call mirror (kcc-agent-panel): without this slug the
		// `mirroredCall_schema` key is never set and CallMirror writes nothing.
		'mirroredCall',
		// SLA engine (sla-engine-and-escalation) — separate sla register.
		'slaPolicy',
		'slaBreachEvent',
		// AVG/GDPR data-subject-request workflow removed by consume-or-dsar
		// (ADR-047 Phase 3): the avgVerzoek + satellite schemas moved to
		// OpenRegister's data-subject-request register.
		// Master-data-management golden-record governance (master-data-management).
		// syncQueueItem removed by retire-mdm-sync-queue — downstream delivery is
		// OpenRegister's WebhookService, no app-side queue schema.
		'masterEntity',
		'sourceRecord',
		'trustConfiguration',
		'masterMergeOperation',
		// Supplier commercial master (pipelinq-product-vendor-master). Without
		// this slug the `supplier_schema` app-config key is never populated on
		// import, so ProductVendorProviderService::resolveSupplier() and the
		// IngestProductVendorMaster repair step cannot locate supplier objects.
		'supplier',
		// Contract & renewal tracking (contract-renewal-tracking) — recurring-revenue
		// contracts with renewal-window detection and churn metrics.
		'salesContract',
		// Appointment booking (appointment-booking).
		'appointmentService',
		'appointmentResource',
		'appointmentBooking',
		'walkInTicket',
		'availabilityCache',
		'appointmentLocation',
		// Expense-to-Shillinq accounts-payable sync (expense-shillinq-ap).
		'billableExpense',
		// Marketing segmentation & blast (marketing-segmentation-blast).
		'blast',
		// Berichtenbox messaging channel (berichtenbox).
		'berichtenboxMessage',
		'berichtenboxReply',
		'berichtenboxTemplate',
		'mailboxResolution',
		'deliveryAuditLog',
		// Customer satisfaction, closed loop (customer-satisfaction-closed-loop).
		// SurveyDispatchService, SurveyResponseService and
		// DetractorFollowUpService read the invitation and response keys.
		// `survey` and `surveyInvitation` collided with openregister's own
		// survey schemas and were renamed apart (RenameCollidingSchemaSlugs);
		// the config keys kept their names, mapped in SCHEMA_CONFIG_KEYS.
		'satisfactionSurvey',
		'satisfactionSurveyInvitation',
		'surveyResponse',
		// Programme portfolio (programme-portfolio). `deliveryProgramme` maps to
		// the persisted `programme_schema` key in SCHEMA_CONFIG_KEYS; the
		// ProgrammeController and the portfolio and estimation services read
		// the task, work item and cycle keys.
		'deliveryProgramme',
		'programmeTask',
		'programmeTeamMember',
		'programmeWorkItem',
		'estimationScale',
		'programmeEstimate',
		// The rest of the slugs whose `<slug>_schema` key a service reads. Every
		// one below was declared in a fragment and imported, and its key was
		// never written, because the slug was not listed here; measured on
		// 2026-09-27 as 51 read-but-unwritten keys, 30 of them this block.
		// SchemaConfigKeysAreWrittenTest keeps the list closed from now on.
		//
		// Marketing: campaigns, segments and blasts (articles live in portaliq).
		'attributionLink',
		'blastDelivery',
		'campaign',
		'campaignTemplate',
		'journey',
		'journeyRun',
		'segment',
		'subscription',
		'touchpoint',
		'weeklyReview',
		// Marketing: search intelligence and social.
		'competitor',
		'competitorWatch',
		'keywordTarget',
		'searchQueryDaily',
		'socialConnection',
		'socialPublication',
		'watchEvent',
		// Marketing: mail transports.
		'mailTransport',
		// Messaging channels (whatsapp-sms-channel). `channelConversation` and
		// `channelMessage` were renamed apart from hermiq's bare slugs; their
		// readers kept the persisted keys, mapped in SCHEMA_CONFIG_KEYS.
		'channelConversation',
		'channelMessage',
		'channelProvider',
		'messageSendBudget',
		'messageTemplate',
		'messagingConsentRecord',
		// BRP lookups and the BSN audit trail.
		'brpLookupVerzoek',
		'brpPersoon',
		'bsnAuditRecord',
		'optOutVlag',
		// Forecasting and quota.
		'forecastOverride',
		'forecastSnapshot',
		'salesQuota',
		// Quotes: the quote number listener and the line roll-up read these keys.
		'salesQuote',
		'salesQuoteLine',
		// Served municipalities: the portal reads this key to stamp a request
		// (requests-municipality-per-contact).
		'servedMunicipality',
		// Price lists: the price resolver reads this key (products-price-lists).
		'priceList',
		// Campaign events: the reminder and check-in read these two keys.
		'campaignEvent',
		'eventRegistration',
		// Call review: the save listener reads the review and its scorecard by these keys.
		'callScorecard',
		'callReview',
	];

	/**
	 * Slug of the separate auth-domain portal register (ADR-005).
	 *
	 * @var string
	 */
	private const PORTAL_REGISTER_SLUG = 'pipelinq-portal';

	/**
	 * Slug of the cross-cutting SLA engine register.
	 *
	 * @var string
	 */
	private const SLA_REGISTER_SLUG = 'sla';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param IAppManager $appManager The app manager.
	 * @param SettingsMapBuilder $mapBuilder The map builder.
	 * @param ConfigFileLoaderService $fileLoader The file loader.
	 * @param ConfigurationService $configurationService OpenRegister's configuration importer.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IAppManager $appManager,
		private SettingsMapBuilder $mapBuilder,
		private ConfigFileLoaderService $fileLoader,
		private readonly ConfigurationService $configurationService,
	) {
	}//end __construct()

	/**
	 * Load settings by importing the register JSON via ConfigurationService.
	 *
	 * @param bool $force Whether to force re-import.
	 *
	 * @return array The import result.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) — $force is a simple re-import toggle
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-register-configuration-file
	 */
	public function loadSettings(bool $force = false): array {
		$data = $this->fileLoader->loadConfigurationFile();
		$data = $this->fileLoader->ensureSourceType(data: $data);

		$configurationService = $this->getConfigurationService();
		$currentAppVersion = $this->appManager->getAppVersion(AppIdentity::APP_ID);

		$result = (new OpenRegisterAppImport())->run(
			importer: $configurationService,
			import: ['appId' => AppIdentity::APP_ID, 'data' => $data, 'version' => $currentAppVersion, 'force' => $force]
		);

		$this->updateObjectTypeConfiguration(importResult: $result);

		return $result;
	}//end loadSettings()

	/**
	 * Update IAppConfig with imported register and schema IDs.
	 *
	 * @param array $importResult The import result from ConfigurationService.
	 *
	 * @return void
	 */
	private function updateObjectTypeConfiguration(array $importResult): void {
		$schemaMap = $this->mapBuilder->buildSchemaSlugMap(
			schemas: ($importResult['schemas'] ?? [])
		);

		$this->applyRegisterConfig(importResult: $importResult);
		$this->applySchemaConfig(schemaMap: $schemaMap);

		$defaultViewId = $this->mapBuilder->findDefaultViewId(
			views: ($importResult['views'] ?? [])
		);

		if ($defaultViewId !== null) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'default_view', (string)$defaultViewId);
		}
	}//end updateObjectTypeConfiguration()

	/**
	 * Store the imported main/portal/SLA register ids in app config.
	 *
	 * @param array $importResult The import result from ConfigurationService.
	 *
	 * @return void
	 */
	private function applyRegisterConfig(array $importResult): void {
		$registerId = $this->mapBuilder->findRegisterIdBySlug(
			registers: ($importResult['registers'] ?? [])
		);

		if ($registerId !== null) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'register', (string)$registerId);
		}

		$portalRegisterId = $this->resolveRegisterIdBySlug(
			registers: ($importResult['registers'] ?? []),
			slug: self::PORTAL_REGISTER_SLUG
		);
		if ($portalRegisterId !== null) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'portal_register', (string)$portalRegisterId);
		}

		$slaRegisterId = $this->resolveRegisterIdBySlug(
			registers: ($importResult['registers'] ?? []),
			slug: self::SLA_REGISTER_SLUG
		);
		if ($slaRegisterId !== null) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, 'sla_register', (string)$slaRegisterId);
		}
	}//end applyRegisterConfig()

	/**
	 * App-config keys that are pinned instead of derived from the schema slug.
	 *
	 * `applySchemaConfig()` otherwise derives the key as `<slug>_schema`, which
	 * couples a PERSISTED app-config key to the slug: rename the slug and the
	 * writer silently emits a new key while every reader keeps looking at the old
	 * one, with no migration in between. The app then reads an empty schema id and
	 * refuses its own OpenRegister calls — an outage that no linter and no unit
	 * test can see, because both halves are individually correct.
	 *
	 * A slug whose app-config key must NOT follow it is pinned here:
	 *
	 * - `slaPolicy` / `slaBreachEvent` — the engine has always read the snake_case
	 *   `sla_policy_schema` / `sla_breach_event_schema` keys.
	 * - `customerLoyaltyAccount` — the slug moved from `klantLoyaltyAccount` in the
	 *   English-vocabulary pass, but `klantLoyaltyAccount_schema` is live persisted
	 *   state on existing installs. Pinning it here is what makes "the key stays
	 *   until a migration ships" TRUE: intent alone does not hold a derived key
	 *   still, because the key is computed from the very slug that moved.
	 *
	 * Public because a reader that looks a schema id up by slug must apply the
	 * same pin: the customer portal read `crmPortalAccount_schema` while the
	 * install wrote `portalAccount_schema`, and no resident could log in
	 * (pipelinq#2037).
	 *
	 * @var array<string, string>
	 */
	public const SCHEMA_CONFIG_KEYS = [
		'slaPolicy' => 'sla_policy_schema',
		'slaBreachEvent' => 'sla_breach_event_schema',
		'customerLoyaltyAccount' => 'klantLoyaltyAccount_schema',
		// `cashCount` was a global slug two apps claimed: this POS drawer count
		// and shillinq's kasadministratie Z-report, which share NO fields. The
		// slug moved to `posCashCount`, matching the app's other POS schemas.
		// The config KEY deliberately did not: it is live persisted state.
		'posCashCount' => 'cashCount_schema',
		// Same again for `contract`, which shillinq, stackiq and this app all
		// claimed. All three carry `contractNumber`, so they are one contract
		// seen three ways; shillinq owns it and this is the sales side.
		'salesContract' => 'contract_schema',
		// The portal pair: portaliq owns the portal, so its `portalAccount` and
		// `portalSession` keep the bare slugs. These two are the CRM side: a
		// local credential store (password hash, MFA secrets, reset tokens)
		// against portaliq's OIDC identity projection. They share an email
		// address and nothing else that identifies the record, so they are
		// renamed apart rather than folded.
		'crmPortalAccount' => 'portalAccount_schema',
		'crmPortalSession' => 'portalSession_schema',
		// The appointment resource. shillinq's bookings subsystem is the larger
		// claimant of `resource`, so its slug stays bare; this one is the room,
		// chair or person a customer books time with. The two share only `name`,
		// `status` and `type`, none of which identifies the record.
		'appointmentResource' => 'resource_schema',
		// The appointment booking, same reasoning as the resource above.
		'appointmentBooking' => 'booking_schema',
		// The bookable service, same reasoning as the booking above.
		'appointmentService' => 'service_schema',
		// The desk-appointment office, same reasoning as the service above.
		'appointmentLocation' => 'location_schema',
		// The CRM task, same reasoning as the appointment schemas above.
		'crmTask' => 'task_schema',
		// The last two colliding slugs; keys stay as persisted.
		'billableExpense' => 'expense_schema',
		'masterMergeOperation' => 'mergeOperation_schema',
		// The programme portfolio's head schema. learniq's `programme` is the
		// education programme; this one is the delivery programme above the
		// zaken, so the slug moved to `deliveryProgramme`. The key did not:
		// `programme_schema` is already written on every instance that has the
		// portfolio, and every reader in this app asks for it by that name.
		'deliveryProgramme' => 'programme_schema',
		// The billing time entry. The slug moved from `timeEntry` to
		// `billingTimeEntry` (RenameTimeEntrySchemaSlug) because humaniq and
		// planninq declare a `timeEntry` too. TimeEntryWipController,
		// TimeApprovalListener and TimeBillingHandoffService read
		// `timeEntry_schema`, and SchemaMapService maps that key to the new
		// slug; until 2026-09-27 the install wrote `billingTimeEntry_schema`,
		// which nothing reads, so the WIP endpoint answered 400 on every call.
		'billingTimeEntry' => 'timeEntry_schema',
		// The channel pair, renamed apart from hermiq's `conversation` and
		// `message` (RenameCollidingSchemaSlugs). The adapters and
		// CostReconciliationService read the persisted keys and fall back to
		// the new slugs, so they worked by fallback; the keys now say so.
		'channelConversation' => 'conversation_schema',
		'channelMessage' => 'message_schema',
		// The satisfaction survey and its invitation. openregister ships a
		// `survey` and a `surveyInvitation` of its own (a generic questionnaire
		// with questions and answer sets); this is the KTO survey sent after a
		// closed ticket, so the two are renamed apart. SurveyDispatchService,
		// SurveyResponseService and the Settings whitelist read the old keys.
		'satisfactionSurvey' => 'survey_schema',
		'satisfactionSurveyInvitation' => 'surveyInvitation_schema',
	];

	/**
	 * Store the imported schema ids in app config.
	 *
	 * Keys come from {@see SCHEMA_CONFIG_KEYS} where the slug is pinned, and are
	 * derived as `<slug>_schema` otherwise.
	 *
	 * @param array $schemaMap The slug => schema id map.
	 *
	 * @return void
	 */
	private function applySchemaConfig(array $schemaMap): void {
		foreach (self::SCHEMA_SLUGS as $slug) {
			// A null value is not isset(), so this is already the whole guard.
			if (isset($schemaMap[$slug]) === false) {
				continue;
			}

			$key = (self::SCHEMA_CONFIG_KEYS[$slug] ?? "{$slug}_schema");
			$this->appConfig->setValueString(AppIdentity::APP_ID, $key, (string)$schemaMap[$slug]);
		}
	}//end applySchemaConfig()

	/**
	 * Resolve an imported register id by its slug.
	 *
	 * Mirrors {@see SettingsMapBuilder::findRegisterIdBySlug()} but for an
	 * arbitrary slug, so the separate portal register id can be stored under
	 * its own app-config key without coupling the map builder to the portal.
	 *
	 * @param array $registers The imported registers (array or entity shape).
	 * @param string $slug The register slug to match.
	 *
	 * @return string|null The register id, or null when not present.
	 */
	private function resolveRegisterIdBySlug(array $registers, string $slug): ?string {
		foreach ($registers as $register) {
			$registerArray = $this->registerArray(register: $register);
			if ($registerArray === null || ($registerArray['slug'] ?? null) !== $slug) {
				continue;
			}

			$id = ($registerArray['id'] ?? $registerArray['uuid'] ?? null);
			if ($id !== null) {
				return (string)$id;
			}
		}//end foreach

		return null;
	}//end resolveRegisterIdBySlug()

	/**
	 * An imported register as an array: an array as is, an entity serialised, or null for anything else.
	 *
	 * @param mixed $register The imported register (array or entity shape).
	 *
	 * @return array<string, mixed>|null The register, or null when it has no array shape.
	 */
	private function registerArray(mixed $register): ?array {
		if (is_object($register) === true && method_exists($register, 'jsonSerialize') === true) {
			$serialized = $register->jsonSerialize();
			if (is_array($serialized) === true) {
				return $serialized;
			}
		}

		if (is_array($register) === true) {
			return $register;
		}

		return null;
	}//end registerArray()

	/**
	 * Get the OpenRegister ConfigurationService via the container.
	 *
	 * @return object The configuration service.
	 */
	private function getConfigurationService(): object {
		return $this->configurationService;
	}//end getConfigurationService()
}//end class
