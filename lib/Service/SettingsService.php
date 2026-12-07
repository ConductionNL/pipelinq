<?php

/**
 * Pipelinq SettingsService.
 *
 * Service for managing Pipelinq application settings and configuration.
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
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/specs/skill-routing/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Pipelinq\Service\Access\RegisterAccessSync;
use OCA\Pipelinq\Service\Alert\PipelineValueDropAlert;
use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Matomo\MatomoReportService;
use OCA\Pipelinq\Service\Quote\QuoteSettings;
use OCA\Pipelinq\Service\Relationship\RelationshipTypes;
use OCP\IAppConfig;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * Service for managing Pipelinq settings.
 *
 * @spec openspec/changes/archive/2026-06-14-migrate-kennisbank-to-xwiki-leaf/tasks.md#task-1.2
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `MatomoReportService::looksLikeAToken()`
 *  is a pure predicate over a string shape. It is a static on that class
 *  rather than a constant here so the rule and the service that depends on
 *  it cannot drift, and there is no state an injected instance could hold.
 */
class SettingsService implements SettingsServiceInterface {
	private const CONFIG_KEYS = [
		'register',
		'currency',
		// The client "See an example" opens on the contact dashboard (an
		// example set's sample resident); unset, the link is not drawn.
		'example_client',
		'client_schema',
		'contact_schema',
		'lead_schema',
		// Unified ticket supertype (unify-ticket-supertype): the separate request,
		// complaint and contactmoment schemas were retired and folded into a single
		// `ticket` schema, narrowed by the `ticketType` discriminator.
		'ticket_schema',
		'pipeline_schema',
		'product_schema',
		'productCategory_schema',
		'leadProduct_schema',
		'task_schema',
		'relationship_schema',
		'skill_schema',
		'agentProfile_schema',
		'timeEntry_schema',
		'posTransaction_schema',
		'posTransactionLine_schema',
		'receiptTemplate_schema',
		'receiptPrintLog_schema',
		'refundReason_schema',
		'posRefund_schema',
		'posRefundLine_schema',
		'cashShift_schema',
		'cashDrop_schema',
		'cashCount_schema',
		'cashDiff_schema',
		// POS staff PIN + role permissions (pos-staff-pin-permissions).
		'posRole_schema',
		'posStaff_schema',
		// POS end-of-day bookkeeping post pipeline (pos-end-of-day-bookkeeping-post).
		// The journal entry + GL chart delegate to shillinq via the ADR-019 integration
		// registry (pipelinq-bookkeeping-to-shillinq); only the operational posZReport
		// (cash-drawer / takings reconciliation) stays owned by pipelinq.
		'posZReport_schema',
		// POS split-tender (multi-method payment on a single transaction; pos-split-tender).
		'posTenderType_schema',
		'posTender_schema',
		// POS Kassakoppeling-compliant Audit Log (pos-kassakoppeling-audit).
		'kassakoppelingAuditLog_schema',
		'exportDestination_schema',
		'exportJob_schema',
		'exportRun_schema',
		'exportSchemaSnapshot_schema',
		// AVG/GDPR data-subject-request workflow removed by consume-or-dsar
		// (ADR-047 Phase 3): the avgVerzoek + satellite schemas moved to
		// OpenRegister's data-subject-request register. The MigrateAvgVerzoekenToOrDsar
		// repair step still reads any pre-existing avgVerzoek_schema config value
		// (persisted from an earlier import) directly to migrate legacy objects.
		'complaint_sla_service',
		'complaint_sla_product',
		'complaint_sla_communication',
		'complaint_sla_billing',
		'complaint_sla_other',
		// Customer portal (separate auth-domain register; ADR-005 / ADR-037).
		'portal_register',
		'portalAccount_schema',
		'portalSession_schema',
		'portalDelegation_schema',
		'portalAuditEvent_schema',
		'portalTenantConfig_schema',
		// Loyalty programme schemas (loyalty-program).
		'loyaltyProgramme_schema',
		'pointsRule_schema',
		'tierRule_schema',
		'klantLoyaltyAccount_schema',
		'pointsLedgerEntry_schema',
		'redemptionOption_schema',
		'redemption_schema',
		'giftCard_schema',
		'giftCardTransaction_schema',
		// Expense → Shillinq AP integration (pipelinq-expense-to-shillinq-ap).
		'expense_schema',
		// Billing categories (billable-categories-and-tags) — REQ-BCT-001.
		'billingCategory_schema',
		// Appointment booking schemas (appointment-booking 01..11).
		'service_schema',
		'resource_schema',
		'booking_schema',
		'walkInTicket_schema',
		'availabilityCache_schema',
		// Berichtenbox bridge (burgerportaal-mijnoverheid-bridge).
		'berichtenboxMessage_schema',
		'berichtenboxReply_schema',
		'berichtenboxTemplate_schema',
		'mailboxResolution_schema',
		'deliveryAuditLog_schema',
		// Marketing segmentation & blast (marketing-segmentation-blast).
		'blast_schema',
		// SLA engine (sla-engine-and-escalation) — separate register identifier.
		'sla_register',
		'sla_policy_schema',
		'sla_breach_event_schema',
		// Supplier commercial master (pipelinq-product-vendor-master) — keyed by
		// contactsUid; read by ProductVendorProviderService + IngestProductVendorMaster.
		'supplier_schema',
		// Contract & renewal tracking (contract-renewal-tracking).
		'contract_schema',
		// Renewal engine tuning (contract-renewal-tracking).
		'renewal_default_lead_time_days',
		// Typed fields and standing indicators on a party
		// (typed-fields-and-indicators-on-a-party).
		'partyFieldSet_schema',
		'partyIndicator_schema',
		'partyIndicatorValue_schema',
		// How deep a customer organisation tree may go. Administered rather
		// than fixed: a breadcrumb past this depth is unreadable and the
		// queries under it are slow, and where that line sits is a customer's.
		'party_organisation_max_depth',
		// The party kind vocabulary and the acceptance per record type
		// (party-kinds-accepted-per-case-type).
		'partyKind_schema',
		'partyKindAcceptance_schema',
		'partyLink_schema',
		// Customer satisfaction, closed loop (customer-satisfaction-closed-loop).
		'survey_schema',
		'surveyInvitation_schema',
		'surveyResponse_schema',
		// The dispatch rules, as a JSON array, so an administrator adds a rule
		// without a release.
		'survey_dispatch_rules',
		// At or below this 1 to 5 rating a response counts as a detractor.
		'survey_detractor_rating_threshold',
		// Who follows up when the client has no owner. Without it an ownerless
		// client's unhappy response reaches nobody, which looks exactly like
		// one that was followed up.
		'survey_default_assignee',
		// The programme above the cases (the-project-above-the-cases).
		'programme_schema',
		'programmeTask_schema',
		'programmeTeamMember_schema',
		'programmeWorkItem_schema',
		'programmeCycle_schema',
		'programmeEstimate_schema',
		'estimationScale_schema',
		// Where a programme's progress figure comes from by default, with a
		// per-programme override.
		'programme_progress_mode',
		// Which structure the app shows, and which modules join the simple
		// menu (simple-structure-profile). Read through
		// Service\Settings\MenuStructure, which decides what a stored value means.
		'menu_structure',
		'menu_modules',
	];

	/**
	 * User setting keys and their defaults.
	 *
	 * @var array<string, string>
	 */
	private const USER_SETTING_DEFAULTS = [
		'notify_assignments' => 'true',
		'notify_stage_status' => 'true',
		'notify_notes' => 'true',
	];

	/**
	 * Tenant-tunable admin-config keys migrated from hardcoded constants
	 * (Phase 7). Each value is the historical constant default, so an
	 * unconfigured install preserves prior behavior exactly.
	 *
	 * These keys are surfaced through getSettings()/updateSettings() so the
	 * existing admin-gated SettingsController write path persists them.
	 *
	 * @var array<string, string>
	 */
	public const TUNABLE_DEFAULTS = [
		'task_expiry.poll_interval_seconds' => '900',
		'task_expiry.escalation_threshold_seconds' => '14400',
		'task_expiry.in_progress_grace_seconds' => '86400',
		'task_expiry.escalation_group' => '',
		'task.business_hour_start' => '8',
		'task.business_hour_end' => '17',
		'prospect_discovery.cache_ttl_seconds' => '3600',
		'kvk.api_base_url' => 'https://api.kvk.nl/api/v1',
		'opencorporates.api_base_url' => 'https://api.opencorporates.com/v0.4',
		'receipt_company_name' => 'Conduction B.V.',
		'receipt_company_address' => '',
		'receipt_company_phone' => '',
		'receipt_company_vat' => '',
		'receipt_company_kvk' => '',
		// The organisation step's address and contact details
		// (pipelinq-setup-wizard-review). `receipt_company_address` stays the
		// one-line override; when it is empty the receipt composes these.
		'receipt_company_street' => '',
		'receipt_company_postcode' => '',
		'receipt_company_city' => '',
		'receipt_company_country' => '',
		'receipt_company_email' => '',
		'receipt_company_website' => '',
		// The VAT rate per VAT class as JSON, e.g. {"high":21,"low":9,"zero":0,"exempt":0}
		// (VatRates, pipelinq-forms-review). Empty means the Dutch defaults.
		'vat_rates' => '',
		'receipt_email_sender' => '',
		'receipt_printer_host' => '',
		'receipt_printer_port' => '9100',
		'receipt_default_template' => '',
		// No Shillinq WIP, AP or journal webhook URL: the hand-offs follow the detected
		// Shillinq app (IntegrationDetector, pipelinq-audit-admin-forms-pos).
		// Gates the real shillinq time-intake emit (time-billing-handoff-emit).
		// Default off: an unconfigured install keeps the deep-link-only handoff
		// to the detected Shillinq app (IntegrationDetector). The manager group allowed to
		// trigger "Send to billing" (empty = NC admins only).
		'shillinq_time_intake_enabled' => 'false',
		'billing_handoff_manager_group' => '',
		// Lead-management: number of inactivity days before a lead is flagged stale.
		// Default mirrors REQ-LM-002 (14 days). Tenant-tunable through admin settings.
		// spec: openspec/changes/lead-management/specs/lead-management/spec.md#REQ-LM-002.
		'lead_stale_threshold_days' => '14',
		// Assign new leads without an assignee in turn (pipeline-lead-rotation,
		// LeadRotationService). Default off: a handler assigns from the suggestion.
		'lead_rotation_enabled' => 'false',
		// Notify the admins when the open pipeline value fell this many percent
		// since yesterday (pipeline-value-drop-alert, PipelineValueDropAlert).
		// Empty: no alert.
		PipelineValueDropAlert::CONFIG_KEY => '',
		// The groups whose members see their team's work on My work (my-work-roadmap
		// REQ-MW-180, WorkScope). Group ids, comma separated. Empty: nobody has a team scope.
		'my_work_manager_groups' => '',
		// Transcribe a recorded call after the platform attaches it (contact-moments-call-review
		// D1, CallTranscriptionService). Default off: the audio leaves for the speech-to-text app.
		'call_transcription_enabled' => 'false',
		// BI export + data-warehouse sink — admin settings (bi-export-and-data-warehouse-sink#14.1).
		'export.retention_days' => '365',
		'export.default_compression' => 'none',
		'export.failure_notification_email' => '',
		'export.at_risk_warning_hours' => '24',
		// Failed export runs in a row that switch a job off, 1 to 10
		// (exports-switch-off-after-repeated-failure, ExportJobService::failureThreshold).
		'export_failure_threshold' => '3',
		// POS end-of-day Z-report generation + alerting (pos-end-of-day-bookkeeping-post).
		// The journal raise itself goes to the detected shillinq app
		// (pipelinq-bookkeeping-to-shillinq); these keys only tune the operational
		// Z-report close and the failure alert.
		'pos_eod.z_report_time' => '23:59',
		'pos_eod.alert_email' => '',
		'pos_eod.max_retry_attempts' => '5',
		// POS refund limit in euros (pos-refund-limit, REQ-PLG-007): a refund at or
		// below it needs no manager. Empty means every refund needs a manager.
		'pos.refund_limit' => '',
		// XWiki integration (xwiki-integration). The XWiki base URL is detected,
		// never typed (IntegrationDetector, pipelinq-setup-wizard-review).
		'xwiki_default_space' => '',
		'xwiki_cache_ttl' => '300',
		// SLA engine (sla-engine-and-escalation) — admin settings.
		// @spec openspec/specs/sla-engine-and-escalation/spec.md .
		'sla_sweep_interval_seconds' => '300',
		'sla_business_hours_start' => '09:00',
		'sla_business_hours_end' => '17:00',
		'sla_default_holiday_calendar' => 'nl-feestdagen-rijksoverheid',
		'sla_tenant_holiday_overrides' => '',
		'sla_bevrijdingsdag_yearly' => 'false',
		'sla_actor_fallback' => '',
		'sla_actor_assignee' => '',
		'sla_actor_team-lead' => '',
		'sla_actor_manager' => '',
		'sla_actor_director' => '',
		'sla_resolved_statuses' => 'resolved,completed,closed,afgehandeld',
		// AVG (GDPR data-subject request) workflow tunables.
		'avg_dpia_threshold' => '10',
		'avg_evidence_retention_days' => '30',
		'avg_download_validity_days' => '30',
		'avg_pki_cert_path' => '',
		'avg_evidence_sources' => '',
		'avg_dpia_auto_procest' => 'no',
		'avg_handler_group' => '',
		'avg_teamlead_group' => '',
		'avg_dpo_group' => '',
		// Additional group whose members are privileged for the CRM surfaces
		// (ObjectOwnerAccessPolicy::CRM_GROUP_KEY). Additive to that class's
		// built-in PRIVILEGED_GROUPS = ['admin', 'sales']; empty means only
		// those two, like every other group key here.
		'crm_group' => '',
		// A group that READS the parties and contact moments other apps show
		// as the signed-in user (dossiq's party panel), without any CRM write
		// right. RegisterAccessSync grants it read and export on exactly
		// those schemas (close-pipelinq-register-to-staff). Empty = nobody.
		'crm_read_group' => '',
		// The relationship types an admin configured on Algemeen > Relatietypen,
		// as a JSON list; empty = the shipped types (relationship-types-admin).
		RelationshipTypes::CONFIG_KEY => '',
		// The quote settings on Algemeen > Offertes (quote-settings-admin):
		// number format, days a quote holds, default VAT class, PDF folder.
		QuoteSettings::FORMAT_KEY => QuoteSettings::DEFAULTS[QuoteSettings::FORMAT_KEY],
		QuoteSettings::VALID_DAYS_KEY => QuoteSettings::DEFAULTS[QuoteSettings::VALID_DAYS_KEY],
		QuoteSettings::VAT_CLASS_KEY => QuoteSettings::DEFAULTS[QuoteSettings::VAT_CLASS_KEY],
		QuoteSettings::FOLDER_KEY => QuoteSettings::DEFAULTS[QuoteSettings::FOLDER_KEY],
		// First-party marketing-email open/click tracking
		// (marketing-email-open-click-tracking) — off by default so today's
		// provider-webhook-only render path is unchanged until an admin
		// opts in. `_ttl_days` is the admin-overridable token TTL (90-day
		// fixed default per design.md's Open Questions ruling).
		// spec ref: marketing-email-open-click-tracking Requirement "Render-time
		// injection is feature-flagged with a provider fallback".
		'blast.first_party_tracking' => 'false',
		'blast.tracking_token_ttl_days' => '90',
		// Portal slug in Portaliq that mail opens and clicks are reported to
		// as traffic events. Leave empty to keep mail tracking inside
		// Pipelinq. Read by TrafficEventEmitter; the dual-write is skipped
		// silently when this is empty or Portaliq is not installed.
		// spec ref: marketing-email-tracking Requirement "Opens and clicks are
		// reported to Portaliq as email traffic events".
		'blast.traffic_portal' => '',
		// Campaign parameters on blast links (marketing-campaign-attribution):
		// every link in a blast body gets utm_source/medium/campaign/content
		// appended when absent. On by default; `false` sends links as authored.
		'blast.utm_auto' => 'true',
		// Search Console properties (site URLs or sc-domain: properties), one
		// per line or comma-separated, imported daily by SearchConsoleImportJob
		// with the service account key in SECRET_KEYS below.
		'search.gsc.properties' => '',
		// When the last Search Console import finished, ISO 8601. Written by
		// the importer, read back for the settings page.
		'search.gsc.last_import_at' => '',
		// The lowercase source and medium vocabulary a campaign may draw
		// from (marketing-campaigns), comma-separated. Empty means the
		// built-in list in CampaignService. A value outside the list is
		// refused rather than lowercased, because `LinkedIn` and `linkedin`
		// are two campaigns in every analytics tool and the split is
		// invisible until a report comes back short.
		'campaign.utm_sources' => '',
		'campaign.utm_mediums' => '',
		// The portal campaign landing pages are created on. Empty falls back
		// to blast.traffic_portal, so a tenant with one portal configures it
		// once.
		'marketing.landing_portal' => '',
		// Marketing search intelligence (marketing-search-intelligence).
		// The OpenConnector source that reaches OUR OWN site, so the content
		// gap check can read what our pages say. Empty means the gap check
		// does not run, and the page says so rather than reporting no gaps.
		'search.crawl_source' => '',
		// Impressions a query needs over the window before any keyword
		// derivation calls it a finding. Empty falls back to the documented
		// default in KeywordAnalysisService.
		'search.striking_min_impressions' => '',
		// Matomo. The base URL and site id are for the settings page and for
		// links out; the CALL goes through the OpenConnector source in
		// matomo.source_id, which is where the credential is resolved.
		'matomo.base_url' => '',
		'matomo.site_id' => '',
		'matomo.source_id' => '',
		// The BROKERED CREDENTIAL for Matomo, by reference. Never a token:
		// a value that looks like Matomo's 32-character token_auth is refused
		// at the write, because pasting one here is the likeliest way rule 2
		// of the marketing architecture gets broken and it is silent
		// otherwise (ADR-064).
		'matomo.credential_ref' => '',
		// The OpenConnector source competitor reads leave through, and the
		// user agent those reads identify themselves with. Relevance scoring
		// is OFF unless it says true: it sends a competitor's headline to the
		// configured model, which is a decision an administrator makes.
		'competitor.egress_source' => '',
		'competitor.user_agent' => '',
		'competitor.relevance' => 'false',
		'competitor.relevance_context' => '',
	];

	/**
	 * Secrets written through the settings API but never read back through
	 * it. Stored sensitive in app config; `getSettings()` reports only
	 * `<key>_set` so a page can say "a key is on file" without seeing it.
	 * An empty value in the payload is ignored (a form save must not wipe
	 * the key); `<key>_clear` = `true` deletes it.
	 *
	 * @var array<int, string>
	 */
	private const SECRET_KEYS = [
		'search.gsc.service_account_key',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param IConfig $config The user config service.
	 * @param SettingsLoadService $settingsLoadService The settings load service.
	 * @param DefaultPipelineService $pipelineService The default pipeline service.
	 * @param DefaultSkillService $skillService The default skill service.
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterAccessSync|null $registerAccess Writes the CRM group into the registers' access rules.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IConfig $config,
		private SettingsLoadService $settingsLoadService,
		private DefaultPipelineService $pipelineService,
		private DefaultSkillService $skillService,
		private LoggerInterface $logger,
		private ?RegisterAccessSync $registerAccess=null,
	) {
	}//end __construct()

	/**
	 * Get all Pipelinq settings.
	 *
	 * @return array The settings as key-value pairs.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getSettings(): array {
		$config = [];
		foreach (self::CONFIG_KEYS as $key) {
			$config[$key] = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
		}

		foreach (self::TUNABLE_DEFAULTS as $key => $default) {
			$config[$key] = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, $default);
		}

		foreach (self::SECRET_KEYS as $key) {
			$config[$key . '_set'] = 'false';
			if ($this->appConfig->getValueString(AppIdentity::APP_ID, $key, '') !== '') {
				$config[$key . '_set'] = 'true';
			}
		}

		// Read only: the counter the next quote gets, for the Offertes preview.
		$quoteSettings = new QuoteSettings(appConfig: $this->appConfig);
		$config[QuoteSettings::NEXT_SEQUENCE_KEY] = (string) $quoteSettings->nextSequence();

		return $config;
	}//end getSettings()

	/**
	 * Update Pipelinq settings with the given data.
	 *
	 * @param array $data The settings data to update.
	 *
	 * @return array The updated settings.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-a-configured-read-group-reads-the-parties-and-contact-moments-and-writes-nothing
	 */
	public function updateSettings(array $data): array {
		$this->refuseAMatomoToken(data: $data);
		$this->refuseAnExportThresholdOutOfRange(data: $data);
		$this->refuseMalformedRelationshipTypes(data: $data);
		$this->refuseBrokenQuoteSettings(data: $data);
		$this->refuseADropThresholdOutOfRange(data: $data);

		$this->writePlainKeys(data: $data, keys: self::CONFIG_KEYS);
		$this->writePlainKeys(data: $data, keys: array_keys(array: self::TUNABLE_DEFAULTS));
		$this->writeSecretKeys(data: $data);

		$this->logger->info('Pipelinq settings updated', ['keys' => array_keys($data)]);
		$this->registerAccess?->sync();

		return $this->getSettings();
	}//end updateSettings()

	/**
	 * Store each given key present in the data as a plain string.
	 *
	 * @param array<string, mixed> $data The submitted settings.
	 * @param array<int, string> $keys The keys to store.
	 *
	 * @return void
	 */
	private function writePlainKeys(array $data, array $keys): void {
		foreach ($keys as $key) {
			if (isset($data[$key]) === true) {
				$this->appConfig->setValueString(AppIdentity::APP_ID, $key, (string)$data[$key]);
			}
		}
	}//end writePlainKeys()

	/**
	 * Clear or store (as sensitive) each secret key; an empty value keeps the stored secret.
	 *
	 * @param array<string, mixed> $data The submitted settings.
	 *
	 * @return void
	 */
	private function writeSecretKeys(array $data): void {
		foreach (self::SECRET_KEYS as $key) {
			if ((string)($data[$key . '_clear'] ?? '') === 'true') {
				$this->appConfig->deleteKey(AppIdentity::APP_ID, $key);
				continue;
			}

			$value = trim((string)($data[$key] ?? ''));
			if ($value !== '') {
				$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $value, false, true);
			}
		}
	}//end writeSecretKeys()

	/**
	 * Refuse a raw Matomo token written into the credential REFERENCE field.
	 *
	 * Rule 2 of the marketing architecture and ADR-064 say a token lives in
	 * the credential broker and never in a setting. `matomo.credential_ref`
	 * holds a credential UUID, and the single most likely way that rule gets
	 * broken is somebody pasting the `token_auth` from Matomo's own settings
	 * page into a field that accepts any string. Matomo's token is 32
	 * hexadecimal characters, which is recognisable, so it is recognised and
	 * refused rather than stored and quietly logged.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the reference field carries a token.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 */
	private function refuseAMatomoToken(array $data): void {
		$value = trim((string)($data[MatomoReportService::CREDENTIAL_KEY] ?? ''));
		if ($value === '' || MatomoReportService::looksLikeAToken(value: $value) === false) {
			return;
		}

		throw new UnexpectedValueException(
			'That looks like a Matomo token rather than a credential reference. '
			. 'Store the token in the credential broker and put the credential\'s id here, '
			. 'so Pipelinq never holds the secret.'
		);
	}//end refuseAMatomoToken()

	/**
	 * Refuse an export failure threshold that is not a whole number from 1 to 10,
	 * so the stored threshold stays as it was.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the threshold is out of range.
	 *
	 * @spec openspec/changes/exports-switch-off-after-repeated-failure/specs/export-failure-switch-off/spec.md#requirement-an-administrator-sets-the-threshold-req-efs-004
	 */
	private function refuseAnExportThresholdOutOfRange(array $data): void {
		if (isset($data[ExportJobService::FAILURE_THRESHOLD_KEY]) === false) {
			return;
		}

		$value = trim((string)$data[ExportJobService::FAILURE_THRESHOLD_KEY]);
		if (ExportJobService::isValidThreshold(value: $value) === true) {
			return;
		}

		throw new UnexpectedValueException('Enter a number from 1 to 10');
	}//end refuseAnExportThresholdOutOfRange()

	/**
	 * Refuse a relationship-type list that is not a JSON list of types with a
	 * value, so the stored list stays as it was.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the list is malformed.
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
	 */
	private function refuseMalformedRelationshipTypes(array $data): void {
		if (isset($data[RelationshipTypes::CONFIG_KEY]) === false) {
			return;
		}

		if (RelationshipTypes::isStorable(raw: (string) $data[RelationshipTypes::CONFIG_KEY]) === true) {
			return;
		}

		throw new UnexpectedValueException('The relationship types are not a list of types with a value');
	}//end refuseMalformedRelationshipTypes()

	/**
	 * Refuse quote settings that would break quotes (a number format without
	 * the year and counter once each, days outside 1 to 365, an unknown VAT
	 * class, a folder that is not a folder in Files), so the stored value
	 * stays as it was.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a quote setting cannot be stored.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
	 */
	private function refuseBrokenQuoteSettings(array $data): void {
		$reason = QuoteSettings::refusal(data: $data);
		if ($reason === null) {
			return;
		}

		throw new UnexpectedValueException($reason);
	}//end refuseBrokenQuoteSettings()

	/**
	 * Refuse a pipeline value drop threshold that is not empty and not a whole
	 * number from 1 to 100, so the stored threshold stays as it was.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the threshold is out of range.
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	private function refuseADropThresholdOutOfRange(array $data): void {
		if (isset($data[PipelineValueDropAlert::CONFIG_KEY]) === false) {
			return;
		}

		if (PipelineValueDropAlert::isValidThreshold(value: (string) $data[PipelineValueDropAlert::CONFIG_KEY]) === true) {
			return;
		}

		throw new UnexpectedValueException('Enter a number from 1 to 100, or leave it empty');
	}//end refuseADropThresholdOutOfRange()

	/**
	 * Load settings by importing the register JSON via ConfigurationService.
	 * Delegates to SettingsLoadService.
	 *
	 * @param bool $force Whether to force re-import.
	 *
	 * @return array The import result.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) — $force is a simple re-import toggle
	 * @spec                                        openspec/changes/archive/2026-06-14-reverse-2026-05-26-be-settings/tasks.md#task-16
	 * @spec                                        openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 */
	public function loadSettings(bool $force = false): array {
		$result = $this->settingsLoadService->loadSettings(force: $force);

		// The import writes the file's access rules back, which name `sales`
		// but not the deployment's CRM group or CRM read group: grant them again.
		$this->registerAccess?->sync(force: true);

		return $result;
	}//end loadSettings()

	/**
	 * Create default pipelines if none exist.
	 * Delegates to DefaultPipelineService.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function createDefaultPipelines(): void {
		$this->pipelineService->createDefaultPipelines();
	}//end createDefaultPipelines()

	/**
	 * Create default skills if none exist.
	 * Delegates to DefaultSkillService.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skill-routing/spec.md
	 */
	public function createDefaultSkills(): void {
		$this->skillService->createDefaultSkills();
	}//end createDefaultSkills()

	/**
	 * Get user settings for the given user.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array The user settings as key-boolean pairs.
	 * @spec   openspec/changes/archive/2026-06-14-reverse-2026-05-26-be-settings/tasks.md#task-15
	 */
	public function getUserSettings(string $userId): array {
		$settings = [];
		foreach (self::USER_SETTING_DEFAULTS as $key => $default) {
			$settings[$key] = $this->config->getUserValue(
				userId: $userId,
				appName: AppIdentity::APP_ID,
				key: $key,
				default: $default
			) === 'true';
		}

		return $settings;
	}//end getUserSettings()

	/**
	 * Update user settings for the given user.
	 *
	 * @param string $userId The user ID.
	 * @param array $data The settings data to update.
	 *
	 * @return array The updated user settings.
	 * @spec   openspec/changes/archive/2026-06-14-reverse-2026-05-26-be-settings/tasks.md#task-17
	 */
	public function updateUserSettings(string $userId, array $data): array {
		foreach (array_keys(array: self::USER_SETTING_DEFAULTS) as $key) {
			if (array_key_exists(key: $key, array: $data) === true) {
				$value = 'false';
				if ($data[$key] === true) {
					$value = 'true';
				}

				$this->config->setUserValue(
					userId: $userId,
					appName: AppIdentity::APP_ID,
					key: $key,
					value: $value
				);
			}
		}

		return $this->getUserSettings(userId: $userId);
	}//end updateUserSettings()

	/**
	 * Get a config value by key.
	 *
	 * @param string $key The config key.
	 * @param string $default The default value.
	 *
	 * @return string The config value.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-admin-settings/tasks.md#task-1
	 */
	public function getConfigValue(string $key, string $default = ''): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $key, $default);
	}//end getConfigValue()

	/**
	 * Set a config value by key.
	 *
	 * @param string $key The config key.
	 * @param string $value The config value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-admin-settings/tasks.md#task-1
	 */
	public function setConfigValue(string $key, string $value): void {
		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $value);
	}//end setConfigValue()

	/**
	 * Get an integer admin-config value by key.
	 *
	 * Used by background jobs and services for the tenant-tunable timing and
	 * threshold values migrated from hardcoded constants (Phase 7). The
	 * caller supplies the historical constant as the default so an
	 * unconfigured install preserves prior behavior.
	 *
	 * @param string $key The config key.
	 * @param int $default The default value (the historical constant).
	 *
	 * @return int The configured value, or the default if unset.
	 *
	 * @spec openspec/specs/pipelinq-or-adoption/spec.md
	 */
	public function getIntValue(string $key, int $default): int {
		return $this->appConfig->getValueInt(AppIdentity::APP_ID, $key, $default);
	}//end getIntValue()

	/**
	 * Get a string admin-config value by key (typed wrapper).
	 *
	 * Used for the tenant-tunable third-party API base URLs migrated from
	 * hardcoded constants (Phase 7). The caller supplies the known host as
	 * the default. The key is admin-only (written via the admin-gated
	 * SettingsController), so no untrusted input reaches the URL.
	 *
	 * @param string $key The config key.
	 * @param string $default The default value (the historical constant).
	 *
	 * @return string The configured value, or the default if unset.
	 *
	 * @spec openspec/specs/pipelinq-or-adoption/spec.md
	 */
	public function getStringValue(string $key, string $default): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $key, $default);
	}//end getStringValue()
}//end class
