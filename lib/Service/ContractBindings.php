<?php

/**
 * Bindings of the Kernel contracts to their Service implementations
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Composition root wiring, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\ActivityTimelineServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\AnalyticsServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\AppointmentDepositServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\AppointmentEmailServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ApSyncNotifierInterface;
use OCA\Pipelinq\Kernel\Contracts\ArticleMoveServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ArticleServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\AttributionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\AvailabilityServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BerichtenboxServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastAudienceInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastDispatchInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BookingCustomerInterface;
use OCA\Pipelinq\Kernel\Contracts\BookingFiguresServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BookingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BrpCacheServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BsnAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BudgetServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CallbackServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\CallMirrorInterface;
use OCA\Pipelinq\Kernel\Contracts\CallReviewTotalInterface;
use OCA\Pipelinq\Kernel\Contracts\CallTranscriptionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CampaignPerformanceServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CampaignReportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CampaignServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CashShiftServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CashShiftSummaryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ChannelProviderRepositoryInterface;
use OCA\Pipelinq\Kernel\Contracts\ClientBusinessReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\ClientContactCardSyncInterface;
use OCA\Pipelinq\Kernel\Contracts\ClientIdentifierServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ClientCaseReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\ClientHistorySummaryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ClientManagementIntegrationInterface;
use OCA\Pipelinq\Kernel\Contracts\ClientCustomFieldServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ClientRiskServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CoachingPointAgreementInterface;
use OCA\Pipelinq\Kernel\Contracts\CompetitorWatchRunnerInterface;
use OCA\Pipelinq\Kernel\Contracts\CompetitorWatchServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ComplianceServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ConnectionAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ConnectionReportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ConnectorEgressInterface;
use OCA\Pipelinq\Kernel\Contracts\ConsentMigrationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ConsentServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactCaptureServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ConfiguredListObjectStoreInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactPhotoReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactMomentFilingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactmomentServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactReportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactSyncServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactSyncSettingsServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactVcardServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContractFiguresServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContractServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CorrespondenceLanguageServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CostReconciliationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CronExpressionHelperInterface;
use OCA\Pipelinq\Kernel\Contracts\CtiContactMatcherInterface;
use OCA\Pipelinq\Kernel\Contracts\CtiServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\Customer360SummaryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\DeliverabilityCheckServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\DemoRegisterImporterInterface;
use OCA\Pipelinq\Kernel\Contracts\DemoSeedServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\DialLineReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\DocumentSigningServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\DossierQuestionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\EligibilityServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExampleSetLoaderInterface;
use OCA\Pipelinq\Kernel\Contracts\EmailMatchServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\EmailSyncServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\EntityActivityServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\EventEmailServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\EventRegistrationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\EventReminderServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExchangeRateServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportAccessPolicyInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportDestinationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportExecutionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportJobServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportRunServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\FilinqLetterAdapterInterface;
use OCA\Pipelinq\Kernel\Contracts\FirstTicketServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ForecastDealServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ForecastExportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ForecastOverrideDeskInterface;
use OCA\Pipelinq\Kernel\Contracts\ForecastServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\FormDestinationBackfillInterface;
use OCA\Pipelinq\Kernel\Contracts\FormsQuestionReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\FullExportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\FullExportStateInterface;
use OCA\Pipelinq\Kernel\Contracts\GiftCardServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\HaalCentraalClientInterface;
use OCA\Pipelinq\Kernel\Contracts\HeldObjectDrainInterface;
use OCA\Pipelinq\Kernel\Contracts\IcpConfigServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\AgentPanelReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\CompanyAbroadSearchInterface;
use OCA\Pipelinq\Kernel\Contracts\IncomingCallFinderInterface;
use OCA\Pipelinq\Kernel\Contracts\IntegrationDetectorInterface;
use OCA\Pipelinq\Kernel\Contracts\JourneyServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\JourneyStepRunnerInterface;
use OCA\Pipelinq\Kernel\Contracts\KassakoppelingAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\KccWerkplekServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\KeywordProposalsInterface;
use OCA\Pipelinq\Kernel\Contracts\KeywordTargetServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\KvkApiClientInterface;
use OCA\Pipelinq\Kernel\Contracts\LabelRenameServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LeadScoreCriteriaServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LandingPageProvisioningServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LeadRelatedSummaryInterface;
use OCA\Pipelinq\Kernel\Contracts\LeadRotationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LetterLogInterface;
use OCA\Pipelinq\Kernel\Contracts\LetterRenderIntoInterface;
use OCA\Pipelinq\Kernel\Contracts\LetterTemplateLookupInterface;
use OCA\Pipelinq\Kernel\Contracts\LineRollUpInterface;
use OCA\Pipelinq\Kernel\Contracts\ListObjectStoreInterface;
use OCA\Pipelinq\Kernel\Contracts\LogiusConnectorInterface;
use OCA\Pipelinq\Kernel\Contracts\LoyaltyAccountServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LoyaltyEngineServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LoyaltyPaymentServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LoyaltyProgrammeServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LoyaltyReportingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\MailingListServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\MainRegisterReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\MatomoReportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\MdmObjectRepositoryInterface;
use OCA\Pipelinq\Kernel\Contracts\MenuStructureInterface;
use OCA\Pipelinq\Kernel\Contracts\MergedAwayCardInterface;
use OCA\Pipelinq\Kernel\Contracts\MergedAwayStampInterface;
use OCA\Pipelinq\Kernel\Contracts\MessagingContactReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\MessagingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\MockPipelineCleanupServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\NaviServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\NoteEventServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\NotesServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\NotificationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ObjectEventHandlerServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OpenMailServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OpenRegisterSyncServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OrganisationEnrichmentServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OrphanedLeadRepairServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PartyIndicatorServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PartyKindRegistryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PartyLinkServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PartyOrganisationTreeServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PartyReferenceMoverInterface;
use OCA\Pipelinq\Kernel\Contracts\PartyReferencesInterface;
use OCA\Pipelinq\Kernel\Contracts\PasswordResetServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PhoneHistoryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PhysicalAddressRendererInterface;
use OCA\Pipelinq\Kernel\Contracts\PointsLedgerServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalAccountServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalAuthServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalCleanupServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalContractServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalDelegationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalExportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalInvoiceServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalMfaServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalObjectRepositoryInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalOrderServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalProfileServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestAttachmentsInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestGuardInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalSessionManagerInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalTenantReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalTenantServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosBookkeepingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosCartRepricerInterface;
use OCA\Pipelinq\Kernel\Contracts\PosCustomerLinkServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosPaymentServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosRefundServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosRoleServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosStaffReportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosStaffServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosTenderServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PosTransactionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PreferenceCentreServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ProductCatalogServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ProgrammeEstimationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ProgrammePortfolioServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ProspectDiscoveryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\QuestionAnsweredNoticeInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalNewsNoticeInterface;
use OCA\Pipelinq\Kernel\Contracts\QuestionDetailServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\QuotaServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\QuoteNumberSequenceInterface;
use OCA\Pipelinq\Kernel\Contracts\RapportageServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ReceiptDeliveryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RecentActivityServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RecurringRevenueServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RedemptionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterAccessSyncInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RenewalEngineServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ReportingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RetentionBackfillServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RoadmapFeatureCatalogInterface;
use OCA\Pipelinq\Kernel\Contracts\RoutingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SatisfactionAggregationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ScheduledTaskServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SchemaEvolutionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SchemaSlugMapInterface;
use OCA\Pipelinq\Kernel\Contracts\SearchConsoleImportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SearchQueryReportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SegmentServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SegmentSignalsInterface;
use OCA\Pipelinq\Kernel\Contracts\SemanticHandoffServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SettingsReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ShillinqApServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ShillinqStockReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\ShillinqWipServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SlaAttainmentServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SlaEngineServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SlaEntitySweeperInterface;
use OCA\Pipelinq\Kernel\Contracts\SlaSweepSourceInterface;
use OCA\Pipelinq\Kernel\Contracts\SmsAdapterInterface;
use OCA\Pipelinq\Kernel\Contracts\SnapshotGenerationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SocialAccountServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SocialAdvocacyServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SocialMetricsServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SocialPostServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SocialPublicationStoreInterface;
use OCA\Pipelinq\Kernel\Contracts\StoreInstallLedgerInterface;
use OCA\Pipelinq\Kernel\Contracts\StoreTemplateAssemblerInterface;
use OCA\Pipelinq\Kernel\Contracts\SubmittedLeadIntakeInterface;
use OCA\Pipelinq\Kernel\Contracts\SubscriptionQueryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SubscriptionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SurveyDispatchServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SurveyInvitationSenderInterface;
use OCA\Pipelinq\Kernel\Contracts\SurveyResponseServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemAccountRunnerInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemObjectStoreInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemTagServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TaskNameBackfillServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TaskRecurrenceInterface;
use OCA\Pipelinq\Service\ScheduledTask\TaskRecurrence;
use OCA\Pipelinq\Kernel\Contracts\TeamLoadServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TemplateApprovalSyncServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketPhoneNumberInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketReferenceSequenceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TierServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TimeBillingHandoffServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TouchpointServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TrackingLinkServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\UplListImporterInterface;
use OCA\Pipelinq\Kernel\Contracts\VatRatesInterface;
use OCA\Pipelinq\Kernel\Contracts\WalkInQueueServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WatchEventStoreInterface;
use OCA\Pipelinq\Kernel\Contracts\WebChatAgentInterface;
use OCA\Pipelinq\Kernel\Contracts\WebChatVisitorInterface;
use OCA\Pipelinq\Kernel\Contracts\WebFormBindingCheckInterface;
use OCA\Pipelinq\Kernel\Contracts\WebFormFinderInterface;
use OCA\Pipelinq\Kernel\Contracts\WebFormIntakeServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WebhookProcessorServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WeeklyReviewServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WhatsAppAdapterInterface;
use OCA\Pipelinq\Kernel\Contracts\WipSyncNotifierInterface;
use OCA\Pipelinq\Kernel\Contracts\WooRequestConversionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WorklistServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\XWikiServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ZgwApiClientInterface;
use OCA\Pipelinq\Kernel\Contracts\ZgwRegisterAccessInterface;
use OCA\Pipelinq\Kernel\Contracts\ZrcClientInterface;
use OCA\Pipelinq\Kernel\Contracts\ZtcClientInterface;
use OCA\Pipelinq\Service\Access\RegisterAccessSync;
use OCA\Pipelinq\Service\CallReview\CallReviewTotal;
use OCA\Pipelinq\Service\CallReview\CallTranscriptionService;
use OCA\Pipelinq\Service\CallReview\CoachingPointAgreement;
use OCA\Pipelinq\Service\Calls\CallMirror;
use OCA\Pipelinq\Service\Competitor\CompetitorWatchService;
use OCA\Pipelinq\Service\Competitor\WatchEventStore;
use OCA\Pipelinq\Service\Cti\DialLineReader;
use OCA\Pipelinq\Service\Calls\AgentPanelReader;
use OCA\Pipelinq\Service\CompanyAbroadSearch;
use OCA\Pipelinq\Service\Cti\IncomingCallFinder;
use OCA\Pipelinq\Service\Demo\DemoRegisterImporter;
use OCA\Pipelinq\Service\Egress\ConnectorEgress;
use OCA\Pipelinq\Service\Event\EventReminderService;
use OCA\Pipelinq\Service\Export\CronExpressionHelper;
use OCA\Pipelinq\Service\Export\ExportAccessPolicy;
use OCA\Pipelinq\Service\Export\ExportDestinationService;
use OCA\Pipelinq\Service\Export\ExportExecutionService;
use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Export\ExportRunService;
use OCA\Pipelinq\Service\Export\FullExportService;
use OCA\Pipelinq\Service\Export\FullExportState;
use OCA\Pipelinq\Service\Export\SchemaEvolutionService;
use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldService;
use OCA\Pipelinq\Service\Labels\LabelRenameService;
use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteriaService;
use OCA\Pipelinq\Service\Lead\LeadRelatedSummary;
use OCA\Pipelinq\Service\Letter\FilinqLetterAdapter;
use OCA\Pipelinq\Service\Letter\LetterLog;
use OCA\Pipelinq\Service\LineTotals\LineRollUp;
use OCA\Pipelinq\Service\MailAddIn\OpenMailService;
use OCA\Pipelinq\Service\Marketing\ArticleMoveService;
use OCA\Pipelinq\Service\Marketing\DeliverabilityCheckService;
use OCA\Pipelinq\Service\Marketing\EventEmailService;
use OCA\Pipelinq\Service\Marketing\EventRegistrationService;
use OCA\Pipelinq\Service\Marketing\FormDestinationBackfill;
use OCA\Pipelinq\Service\Marketing\JourneyService;
use OCA\Pipelinq\Service\Marketing\JourneyStepRunner;
use OCA\Pipelinq\Service\Marketing\ListObjectStore;
use OCA\Pipelinq\Service\Marketing\PhysicalAddressRenderer;
use OCA\Pipelinq\Service\Marketing\PreferenceCentreService;
use OCA\Pipelinq\Service\Marketing\SubmittedLeadIntake;
use OCA\Pipelinq\Service\Marketing\SubscriptionQueryService;
use OCA\Pipelinq\Service\Marketing\SystemAccountObjectStore;
use OCA\Pipelinq\Service\Marketing\WeeklyReviewService;
use OCA\Pipelinq\Service\Matomo\ReportingMatomoReader;
use OCA\Pipelinq\Service\Mdm\MdmObjectRepository;
use OCA\Pipelinq\Service\Mdm\OpenRegisterSyncService;
use OCA\Pipelinq\Service\Merge\MergedAwayCard;
use OCA\Pipelinq\Service\Merge\MergedAwayStamp;
use OCA\Pipelinq\Service\Merge\PartyReferenceMover;
use OCA\Pipelinq\Service\Merge\PartyReferences;
use OCA\Pipelinq\Service\MyWork\RecentActivityService;
use OCA\Pipelinq\Service\Portal\DocumentSigningService;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PasswordResetService;
use OCA\Pipelinq\Service\Portal\PortalAccountService;
use OCA\Pipelinq\Service\Portal\PortalAuditService;
use OCA\Pipelinq\Service\Portal\PortalAuthService;
use OCA\Pipelinq\Service\Portal\PortalCleanupService;
use OCA\Pipelinq\Service\Portal\PortalContractService;
use OCA\Pipelinq\Service\Portal\PortalDelegationService;
use OCA\Pipelinq\Service\Portal\PortalExportService;
use OCA\Pipelinq\Service\Portal\PortalInvoiceService;
use OCA\Pipelinq\Service\Portal\PortalMfaService;
use OCA\Pipelinq\Service\Portal\PortalObjectRepository;
use OCA\Pipelinq\Service\Portal\PortalOrderService;
use OCA\Pipelinq\Service\Portal\PortalProfileService;
use OCA\Pipelinq\Service\Portal\PortalRequestAttachments;
use OCA\Pipelinq\Service\Portal\PortalRequestGuard;
use OCA\Pipelinq\Service\Portal\PortalRequestService;
use OCA\Pipelinq\Service\Portal\PortalSessionManager;
use OCA\Pipelinq\Service\Portal\PortalTenantService;
use OCA\Pipelinq\Service\Portal\PortalNewsNotice;
use OCA\Pipelinq\Service\Portal\QuestionAnsweredNotice;
use OCA\Pipelinq\Service\Portal\QuestionDetailService;
use OCA\Pipelinq\Service\PosCart\PosCartRepricer;
use OCA\Pipelinq\Service\Search\KeywordProposals;
use OCA\Pipelinq\Service\Search\KeywordTargetService;
use OCA\Pipelinq\Service\SearchConsole\SearchConsoleImportService;
use OCA\Pipelinq\Service\SearchConsole\SearchQueryReportService;
use OCA\Pipelinq\Service\Settings\MenuStructure;
use OCA\Pipelinq\Service\Settings\SchemaSlugMap;
use OCA\Pipelinq\Service\Sla\SlaEntitySweeper;
use OCA\Pipelinq\Service\Sla\SlaSweepSource;
use OCA\Pipelinq\Service\Social\ConnectionAuditService;
use OCA\Pipelinq\Service\Social\SocialAdapterLookupInterface;
use OCA\Pipelinq\Service\Social\SocialAdapterRegistry;
use OCA\Pipelinq\Service\Social\SocialPublicationStore;
use OCA\Pipelinq\Service\Social\SocialReadinessLookupInterface;
use OCA\Pipelinq\Service\Store\StoreInstallLedger;
use OCA\Pipelinq\Service\Store\StoreTemplateAssembler;
use OCA\Pipelinq\Service\Upl\UplListImporter;
use OCA\Pipelinq\Service\WebChat\WebChatService;
use OCA\Pipelinq\Service\WebForm\FormsQuestionReader;
use OCA\Pipelinq\Service\WebForm\HeldObjectDrain;
use OCA\Pipelinq\Service\WebForm\WebFormBindingCheck;
use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCA\Pipelinq\Service\WebForm\WebFormIntakeService;
use OCA\Pipelinq\Service\Zgw\ZgwApiClient;
use OCA\Pipelinq\Service\Zgw\ZgwRegisterAccess;
use OCA\Pipelinq\Service\Zgw\ZrcClient;
use OCA\Pipelinq\Service\Zgw\ZtcClient;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Nextcloud autowires concrete classes but not interfaces, so every contract
 * in OCA\Pipelinq\Kernel\Contracts that a caller type-hints needs an alias to
 * the class that implements it. An alias resolves to the same shared instance
 * as the implementation itself.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
final class ContractBindings {

	/**
	 * Alias every contract to its implementation.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerNumberedAliases(context: $context);
		$this->registerLaterNumberedAliases(context: $context);
		$this->registerNamedContracts(context: $context);
	}//end register()

	/**
	 * Alias the contracts registered in numbered parts.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 */
	private function registerNumberedAliases(IRegistrationContext $context): void {
		$this->registerAliasesPart1(context: $context);
		$this->registerAliasesPart2(context: $context);
		$this->registerAliasesPart3(context: $context);
		$this->registerAliasesPart4(context: $context);
		$this->registerAliasesPart5(context: $context);
		$this->registerAliasesPart6(context: $context);
		$this->registerAliasesPart7(context: $context);
		$this->registerAliasesPart8(context: $context);
		$this->registerAliasesPart9(context: $context);
	}//end registerNumberedAliases()

	/**
	 * Alias the contracts registered in the second run of numbered parts.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 */
	private function registerLaterNumberedAliases(IRegistrationContext $context): void {
		$this->registerAliasesPart10(context: $context);
		$this->registerAliasesPart11(context: $context);
		$this->registerAliasesPart12(context: $context);
		$this->registerAliasesPart13(context: $context);
		$this->registerAliasesPart14(context: $context);
		$this->registerAliasesPart15(context: $context);
		$this->registerAliasesPart16(context: $context);
		$this->registerAliasesPart17(context: $context);
		$this->registerAliasesPart18(context: $context);
	}//end registerLaterNumberedAliases()

	/**
	 * Alias the contracts registered in named groups.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 */
	private function registerNamedContracts(IRegistrationContext $context): void {
		$this->registerObjectStoreContracts(context: $context);
		$this->registerClientContracts(context: $context);
		$this->registerMyWorkContracts(context: $context);
		$this->registerTelephonyContracts(context: $context);
		$this->registerPortalContracts(context: $context);
		$this->registerLeadContracts(context: $context);
	}//end registerNamedContracts()

	/**
	 * Alias contracts ActivityTimelineServiceInterface to BookingServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart1(IRegistrationContext $context): void {
		$context->registerServiceAlias(ActivityTimelineServiceInterface::class, ActivityTimelineService::class);
		$context->registerServiceAlias(AnalyticsServiceInterface::class, AnalyticsService::class);
		$context->registerServiceAlias(ApSyncNotifierInterface::class, ApSyncNotifier::class);
		$context->registerServiceAlias(ArticleMoveServiceInterface::class, ArticleMoveService::class);
		$context->registerServiceAlias(AppointmentDepositServiceInterface::class, AppointmentDepositService::class);
		$context->registerServiceAlias(AppointmentEmailServiceInterface::class, AppointmentEmailService::class);
		$context->registerServiceAlias(ArticleServiceInterface::class, ArticleService::class);
		$context->registerServiceAlias(AttributionServiceInterface::class, AttributionService::class);
		$context->registerServiceAlias(AvailabilityServiceInterface::class, AvailabilityService::class);
		$context->registerServiceAlias(BerichtenboxServiceInterface::class, BerichtenboxService::class);
		$context->registerServiceAlias(BlastServiceInterface::class, BlastService::class);
		$context->registerServiceAlias(BlastAudienceInterface::class, BlastService::class);
		$context->registerServiceAlias(BlastDispatchInterface::class, BlastService::class);
		$context->registerServiceAlias(BookingFiguresServiceInterface::class, BookingFiguresService::class);
		$context->registerServiceAlias(BookingServiceInterface::class, BookingService::class);
		$context->registerServiceAlias(BookingCustomerInterface::class, BookingService::class);
	}//end registerAliasesPart1()

	/**
	 * Alias contracts BrpCacheServiceInterface to CashShiftSummaryServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart2(IRegistrationContext $context): void {
		$context->registerServiceAlias(BrpCacheServiceInterface::class, BrpCacheService::class);
		$context->registerServiceAlias(BsnAuditServiceInterface::class, BsnAuditService::class);
		$context->registerServiceAlias(BudgetServiceInterface::class, BudgetService::class);
		$context->registerServiceAlias(CallMirrorInterface::class, CallMirror::class);
		$context->registerServiceAlias(CallReviewTotalInterface::class, CallReviewTotal::class);
		$context->registerServiceAlias(CallTranscriptionServiceInterface::class, CallTranscriptionService::class);
		$context->registerServiceAlias(CallbackServiceInterface::class, CallbackService::class);
		$context->registerServiceAlias(CallerObjectReaderInterface::class, CallerObjectReader::class);
		$context->registerServiceAlias(CampaignPerformanceServiceInterface::class, CampaignPerformanceService::class);
		$context->registerServiceAlias(CampaignReportServiceInterface::class, CampaignReportService::class);
		$context->registerServiceAlias(CampaignServiceInterface::class, CampaignService::class);
		$context->registerServiceAlias(CashShiftServiceInterface::class, CashShiftService::class);
		$context->registerServiceAlias(CashShiftSummaryServiceInterface::class, CashShiftSummaryService::class);
	}//end registerAliasesPart2()

	/**
	 * Alias contracts ChannelProviderRepositoryInterface to ContactSyncServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart3(IRegistrationContext $context): void {
		$context->registerServiceAlias(ChannelProviderRepositoryInterface::class, ChannelProviderRepository::class);
		$context->registerServiceAlias(CoachingPointAgreementInterface::class, CoachingPointAgreement::class);
		$context->registerServiceAlias(CompetitorWatchServiceInterface::class, CompetitorWatchService::class);
		$context->registerServiceAlias(CompetitorWatchRunnerInterface::class, CompetitorWatchService::class);
		$context->registerServiceAlias(ComplianceServiceInterface::class, ComplianceService::class);
		$context->registerServiceAlias(ConnectionAuditServiceInterface::class, ConnectionAuditService::class);
		$context->registerServiceAlias(ConnectionReportServiceInterface::class, ConnectionReportService::class);
		$context->registerServiceAlias(ConnectorEgressInterface::class, ConnectorEgress::class);
		$context->registerServiceAlias(ConsentMigrationServiceInterface::class, ConsentMigrationService::class);
		$context->registerServiceAlias(ConsentServiceInterface::class, ConsentService::class);
		$context->registerServiceAlias(ContactCaptureServiceInterface::class, ContactCaptureService::class);
		$context->registerServiceAlias(ContactPhotoReaderInterface::class, ContactPhotoReader::class);
		$context->registerServiceAlias(ContactMomentFilingServiceInterface::class, ContactMomentFilingService::class);
		$context->registerServiceAlias(ContactSyncServiceInterface::class, ContactSyncService::class);
	}//end registerAliasesPart3()

	/**
	 * Alias contracts ContactSyncSettingsServiceInterface to DemoRegisterImporterInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart4(IRegistrationContext $context): void {
		$context->registerServiceAlias(ContactSyncSettingsServiceInterface::class, ContactSyncSettingsService::class);
		$context->registerServiceAlias(ContactVcardServiceInterface::class, ContactVcardService::class);
		$context->registerServiceAlias(ContactmomentServiceInterface::class, ContactmomentService::class);
		$context->registerServiceAlias(ContractFiguresServiceInterface::class, ContractFiguresService::class);
		$context->registerServiceAlias(ContractServiceInterface::class, ContractService::class);
		$context->registerServiceAlias(CorrespondenceLanguageServiceInterface::class, CorrespondenceLanguageService::class);
		$context->registerServiceAlias(CostReconciliationServiceInterface::class, CostReconciliationService::class);
		$context->registerServiceAlias(CronExpressionHelperInterface::class, CronExpressionHelper::class);
		$context->registerServiceAlias(CtiContactMatcherInterface::class, CtiContactMatcher::class);
		$context->registerServiceAlias(CtiServiceInterface::class, CtiService::class);
		$context->registerServiceAlias(Customer360SummaryServiceInterface::class, Customer360SummaryService::class);
		$context->registerServiceAlias(DeliverabilityCheckServiceInterface::class, DeliverabilityCheckService::class);
		$context->registerServiceAlias(DemoRegisterImporterInterface::class, DemoRegisterImporter::class);
	}//end registerAliasesPart4()

	/**
	 * Alias contracts DemoSeedServiceInterface to ExportAccessPolicyInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart5(IRegistrationContext $context): void {
		$context->registerServiceAlias(DemoSeedServiceInterface::class, DemoSeedService::class);
		$context->registerServiceAlias(DocumentSigningServiceInterface::class, DocumentSigningService::class);
		$context->registerServiceAlias(DossierQuestionServiceInterface::class, DossierQuestionService::class);
		$context->registerServiceAlias(EligibilityServiceInterface::class, EligibilityService::class);
		$context->registerServiceAlias(ExampleSetLoaderInterface::class, ExampleSetLoader::class);
		$context->registerServiceAlias(EmailMatchServiceInterface::class, EmailMatchService::class);
		$context->registerServiceAlias(EmailSyncServiceInterface::class, EmailSyncService::class);
		$context->registerServiceAlias(EntityActivityServiceInterface::class, EntityActivityService::class);
		$context->registerServiceAlias(EventEmailServiceInterface::class, EventEmailService::class);
		$context->registerServiceAlias(EventRegistrationServiceInterface::class, EventRegistrationService::class);
		$context->registerServiceAlias(EventReminderServiceInterface::class, EventReminderService::class);
		$context->registerServiceAlias(ExchangeRateServiceInterface::class, ExchangeRateService::class);
		$context->registerServiceAlias(ExportAccessPolicyInterface::class, ExportAccessPolicy::class);
	}//end registerAliasesPart5()

	/**
	 * Alias contracts ExportDestinationServiceInterface to FullExportServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart6(IRegistrationContext $context): void {
		$context->registerServiceAlias(ExportDestinationServiceInterface::class, ExportDestinationService::class);
		$context->registerServiceAlias(ExportExecutionServiceInterface::class, ExportExecutionService::class);
		$context->registerServiceAlias(ExportJobServiceInterface::class, ExportJobService::class);
		$context->registerServiceAlias(ExportRunServiceInterface::class, ExportRunService::class);
		$context->registerServiceAlias(FilinqLetterAdapterInterface::class, FilinqLetterAdapter::class);
		$context->registerServiceAlias(LetterRenderIntoInterface::class, FilinqLetterAdapter::class);
		$context->registerServiceAlias(LetterTemplateLookupInterface::class, FilinqLetterAdapter::class);
		$context->registerServiceAlias(FirstTicketServiceInterface::class, FirstTicketService::class);
		$context->registerServiceAlias(ForecastDealServiceInterface::class, ForecastDealService::class);
		$context->registerServiceAlias(ForecastExportServiceInterface::class, ForecastExportService::class);
		$context->registerServiceAlias(ForecastOverrideDeskInterface::class, ForecastOverrideDesk::class);
		$context->registerServiceAlias(ForecastServiceInterface::class, ForecastService::class);
		$context->registerServiceAlias(FormDestinationBackfillInterface::class, FormDestinationBackfill::class);
		$context->registerServiceAlias(FormsQuestionReaderInterface::class, FormsQuestionReader::class);
		$context->registerServiceAlias(FullExportServiceInterface::class, FullExportService::class);
	}//end registerAliasesPart6()

	/**
	 * Alias contracts FullExportStateInterface to KvkApiClientInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart7(IRegistrationContext $context): void {
		$context->registerServiceAlias(FullExportStateInterface::class, FullExportState::class);
		$context->registerServiceAlias(GiftCardServiceInterface::class, GiftCardService::class);
		$context->registerServiceAlias(HaalCentraalClientInterface::class, HaalCentraalClient::class);
		$context->registerServiceAlias(HeldObjectDrainInterface::class, HeldObjectDrain::class);
		$context->registerServiceAlias(IcpConfigServiceInterface::class, IcpConfigService::class);
		$context->registerServiceAlias(IntegrationDetectorInterface::class, IntegrationDetector::class);
		$context->registerServiceAlias(JourneyServiceInterface::class, JourneyService::class);
		$context->registerServiceAlias(JourneyStepRunnerInterface::class, JourneyStepRunner::class);
		$context->registerServiceAlias(KassakoppelingAuditServiceInterface::class, KassakoppelingAuditService::class);
		$context->registerServiceAlias(KccWerkplekServiceInterface::class, KccWerkplekService::class);
		$context->registerServiceAlias(KeywordProposalsInterface::class, KeywordProposals::class);
		$context->registerServiceAlias(KeywordTargetServiceInterface::class, KeywordTargetService::class);
		$context->registerServiceAlias(KvkApiClientInterface::class, KvkApiClient::class);
	}//end registerAliasesPart7()

	/**
	 * Alias contracts LabelRenameServiceInterface to MatomoReportServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart8(IRegistrationContext $context): void {
		$context->registerServiceAlias(LabelRenameServiceInterface::class, LabelRenameService::class);
		$context->registerServiceAlias(LandingPageProvisioningServiceInterface::class, LandingPageProvisioningService::class);
		$context->registerServiceAlias(LetterLogInterface::class, LetterLog::class);
		$context->registerServiceAlias(LineRollUpInterface::class, LineRollUp::class);
		$context->registerServiceAlias(LogiusConnectorInterface::class, LogiusConnector::class);
		$context->registerServiceAlias(LoyaltyAccountServiceInterface::class, LoyaltyAccountService::class);
		$context->registerServiceAlias(LoyaltyEngineServiceInterface::class, LoyaltyEngineService::class);
		$context->registerServiceAlias(LoyaltyPaymentServiceInterface::class, LoyaltyPaymentService::class);
		$context->registerServiceAlias(LoyaltyProgrammeServiceInterface::class, LoyaltyProgrammeService::class);
		$context->registerServiceAlias(LoyaltyReportingServiceInterface::class, LoyaltyReportingService::class);
		$context->registerServiceAlias(MailingListServiceInterface::class, MailingListService::class);
		$context->registerServiceAlias(MainRegisterReaderInterface::class, MainRegisterReader::class);
		$context->registerServiceAlias(MatomoReportServiceInterface::class, ReportingMatomoReader::class);
	}//end registerAliasesPart8()

	/**
	 * Alias contracts MdmObjectRepositoryInterface to OpenRegisterSyncServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart9(IRegistrationContext $context): void {
		$context->registerServiceAlias(MdmObjectRepositoryInterface::class, MdmObjectRepository::class);
		$context->registerServiceAlias(MenuStructureInterface::class, MenuStructure::class);
		$context->registerServiceAlias(MergedAwayCardInterface::class, MergedAwayCard::class);
		$context->registerServiceAlias(MergedAwayStampInterface::class, MergedAwayStamp::class);
		$context->registerServiceAlias(MessagingServiceInterface::class, MessagingService::class);
		$context->registerServiceAlias(MessagingContactReaderInterface::class, MessagingService::class);
		$context->registerServiceAlias(MockPipelineCleanupServiceInterface::class, MockPipelineCleanupService::class);
		$context->registerServiceAlias(NaviServiceInterface::class, NaviService::class);
		$context->registerServiceAlias(NoteEventServiceInterface::class, NoteEventService::class);
		$context->registerServiceAlias(NotesServiceInterface::class, NotesService::class);
		$context->registerServiceAlias(NotificationServiceInterface::class, NotificationService::class);
		$context->registerServiceAlias(ObjectEventHandlerServiceInterface::class, ObjectEventHandlerService::class);
		$context->registerServiceAlias(OpenMailServiceInterface::class, OpenMailService::class);
		$context->registerServiceAlias(OpenRegisterSyncServiceInterface::class, OpenRegisterSyncService::class);
	}//end registerAliasesPart9()

	/**
	 * Alias contracts OptOutServiceInterface to PointsLedgerServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart10(IRegistrationContext $context): void {
		$context->registerServiceAlias(OptOutServiceInterface::class, OptOutService::class);
		$context->registerServiceAlias(OrganisationEnrichmentServiceInterface::class, OrganisationEnrichmentService::class);
		$context->registerServiceAlias(OrphanedLeadRepairServiceInterface::class, OrphanedLeadRepairService::class);
		$context->registerServiceAlias(PartyIndicatorServiceInterface::class, PartyIndicatorService::class);
		$context->registerServiceAlias(PartyKindRegistryServiceInterface::class, PartyKindRegistryService::class);
		$context->registerServiceAlias(PartyLinkServiceInterface::class, PartyLinkService::class);
		$context->registerServiceAlias(PartyOrganisationTreeServiceInterface::class, PartyOrganisationTreeService::class);
		$context->registerServiceAlias(PartyReferenceMoverInterface::class, PartyReferenceMover::class);
		$context->registerServiceAlias(PartyReferencesInterface::class, PartyReferences::class);
		$context->registerServiceAlias(PasswordResetServiceInterface::class, PasswordResetService::class);
		$context->registerServiceAlias(PhoneHistoryServiceInterface::class, PhoneHistoryService::class);
		$context->registerServiceAlias(PhysicalAddressRendererInterface::class, PhysicalAddressRenderer::class);
		$context->registerServiceAlias(PointsLedgerServiceInterface::class, PointsLedgerService::class);
	}//end registerAliasesPart10()

	/**
	 * Alias contracts PosBookkeepingServiceInterface to ProgrammeEstimationServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart11(IRegistrationContext $context): void {
		$context->registerServiceAlias(PosBookkeepingServiceInterface::class, PosBookkeepingService::class);
		$context->registerServiceAlias(PosCartRepricerInterface::class, PosCartRepricer::class);
		$context->registerServiceAlias(PosCustomerLinkServiceInterface::class, PosCustomerLinkService::class);
		$context->registerServiceAlias(PosPaymentServiceInterface::class, PosPaymentService::class);
		$context->registerServiceAlias(PosRefundServiceInterface::class, PosRefundService::class);
		$context->registerServiceAlias(PosRoleServiceInterface::class, PosRoleService::class);
		$context->registerServiceAlias(PosStaffReportServiceInterface::class, PosStaffReportService::class);
		$context->registerServiceAlias(PosStaffServiceInterface::class, PosStaffService::class);
		$context->registerServiceAlias(PosTenderServiceInterface::class, PosTenderService::class);
		$context->registerServiceAlias(PosTransactionServiceInterface::class, PosTransactionService::class);
		$context->registerServiceAlias(PreferenceCentreServiceInterface::class, PreferenceCentreService::class);
		$context->registerServiceAlias(ProductCatalogServiceInterface::class, ProductCatalogService::class);
		$context->registerServiceAlias(ProgrammeEstimationServiceInterface::class, ProgrammeEstimationService::class);
	}//end registerAliasesPart11()

	/**
	 * Alias contracts ProgrammePortfolioServiceInterface to RegisterResolverServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart12(IRegistrationContext $context): void {
		$context->registerServiceAlias(ProgrammePortfolioServiceInterface::class, ProgrammePortfolioService::class);
		$context->registerServiceAlias(ProspectDiscoveryServiceInterface::class, ProspectDiscoveryService::class);
		$context->registerServiceAlias(QuestionAnsweredNoticeInterface::class, QuestionAnsweredNotice::class);
		$context->registerServiceAlias(PortalNewsNoticeInterface::class, PortalNewsNotice::class);
		$context->registerServiceAlias(QuestionDetailServiceInterface::class, QuestionDetailService::class);
		$context->registerServiceAlias(QuotaServiceInterface::class, QuotaService::class);
		$context->registerServiceAlias(QuoteNumberSequenceInterface::class, QuoteNumberSequence::class);
		$context->registerServiceAlias(RapportageServiceInterface::class, RapportageService::class);
		$context->registerServiceAlias(ReceiptDeliveryServiceInterface::class, ReceiptDeliveryService::class);
		$context->registerServiceAlias(RecurringRevenueServiceInterface::class, RecurringRevenueService::class);
		$context->registerServiceAlias(RedemptionServiceInterface::class, RedemptionService::class);
		$context->registerServiceAlias(RegisterAccessSyncInterface::class, RegisterAccessSync::class);
		$context->registerServiceAlias(RegisterResolverServiceInterface::class, RegisterResolverService::class);
	}//end registerAliasesPart12()

	/**
	 * Alias contracts RenewalEngineServiceInterface to SearchQueryReportServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart13(IRegistrationContext $context): void {
		$context->registerServiceAlias(RenewalEngineServiceInterface::class, RenewalEngineService::class);
		$context->registerServiceAlias(ReportingServiceInterface::class, ReportingService::class);
		$context->registerServiceAlias(ContactReportServiceInterface::class, ContactReportService::class);
		$context->registerServiceAlias(RetentionBackfillServiceInterface::class, RetentionMetadataBackfillService::class);
		$context->registerServiceAlias(RoadmapFeatureCatalogInterface::class, RoadmapFeatureCatalog::class);
		$context->registerServiceAlias(RoutingServiceInterface::class, RoutingService::class);
		$context->registerServiceAlias(SatisfactionAggregationServiceInterface::class, SatisfactionAggregationService::class);
		$context->registerServiceAlias(ScheduledTaskServiceInterface::class, ScheduledTaskService::class);
		$context->registerServiceAlias(SchemaEvolutionServiceInterface::class, SchemaEvolutionService::class);
		$context->registerServiceAlias(SchemaMapServiceInterface::class, SchemaMapService::class);
		$context->registerServiceAlias(SchemaSlugMapInterface::class, SchemaSlugMap::class);
		$context->registerServiceAlias(SearchConsoleImportServiceInterface::class, SearchConsoleImportService::class);
		$context->registerServiceAlias(SearchQueryReportServiceInterface::class, SearchQueryReportService::class);
	}//end registerAliasesPart13()

	/**
	 * Alias contracts SegmentServiceInterface to SocialAccountServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart14(IRegistrationContext $context): void {
		$context->registerServiceAlias(SegmentServiceInterface::class, SegmentService::class);
		$context->registerServiceAlias(SegmentSignalsInterface::class, SegmentService::class);
		$context->registerServiceAlias(SemanticHandoffServiceInterface::class, SemanticHandoffService::class);
		$context->registerServiceAlias(SettingsServiceInterface::class, SettingsService::class);
		$context->registerServiceAlias(SettingsReaderInterface::class, SettingsService::class);
		$context->registerServiceAlias(ShillinqApServiceInterface::class, ShillinqApService::class);
		$context->registerServiceAlias(ShillinqStockReaderInterface::class, ShillinqStockReader::class);
		$context->registerServiceAlias(ShillinqWipServiceInterface::class, ShillinqWipService::class);
		$context->registerServiceAlias(SlaAttainmentServiceInterface::class, SlaAttainmentService::class);
		$context->registerServiceAlias(SlaEngineServiceInterface::class, SlaEngineService::class);
		$context->registerServiceAlias(SlaEntitySweeperInterface::class, SlaEntitySweeper::class);
		$context->registerServiceAlias(SlaSweepSourceInterface::class, SlaSweepSource::class);
		$context->registerServiceAlias(SmsAdapterInterface::class, SmsAdapter::class);
		$context->registerServiceAlias(SnapshotGenerationServiceInterface::class, SnapshotGenerationService::class);
		$context->registerServiceAlias(SocialAccountServiceInterface::class, SocialAccountService::class);
	}//end registerAliasesPart14()

	/**
	 * Alias contracts SocialAdvocacyServiceInterface to SystemTagServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart15(IRegistrationContext $context): void {
		$context->registerServiceAlias(SocialAdvocacyServiceInterface::class, SocialAdvocacyService::class);
		$context->registerServiceAlias(SocialMetricsServiceInterface::class, SocialMetricsService::class);
		$context->registerServiceAlias(SocialPostServiceInterface::class, SocialPostService::class);
		$context->registerServiceAlias(SocialPublicationStoreInterface::class, SocialPublicationStore::class);
		$context->registerServiceAlias(StoreInstallLedgerInterface::class, StoreInstallLedger::class);
		$context->registerServiceAlias(StoreTemplateAssemblerInterface::class, StoreTemplateAssembler::class);
		$context->registerServiceAlias(SubmittedLeadIntakeInterface::class, SubmittedLeadIntake::class);
		$context->registerServiceAlias(SubscriptionQueryServiceInterface::class, SubscriptionQueryService::class);
		$context->registerServiceAlias(SubscriptionServiceInterface::class, SubscriptionService::class);
		$context->registerServiceAlias(SurveyDispatchServiceInterface::class, SurveyDispatchService::class);
		$context->registerServiceAlias(SurveyInvitationSenderInterface::class, SurveyInvitationSender::class);
		$context->registerServiceAlias(SurveyResponseServiceInterface::class, SurveyResponseService::class);
		$context->registerServiceAlias(SystemAccountRunnerInterface::class, SystemServiceAccount::class);
		$context->registerServiceAlias(SystemTagServiceInterface::class, SystemTagService::class);
	}//end registerAliasesPart15()

	/**
	 * Alias contracts TaskNameBackfillServiceInterface to WalkInQueueServiceInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart16(IRegistrationContext $context): void {
		$context->registerServiceAlias(TaskNameBackfillServiceInterface::class, TaskNameBackfillService::class);
		$context->registerServiceAlias(TeamLoadServiceInterface::class, TeamLoadService::class);
		$context->registerServiceAlias(TemplateApprovalSyncServiceInterface::class, TemplateApprovalSyncService::class);
		$context->registerServiceAlias(TicketPhoneNumberInterface::class, TicketPhoneNumber::class);
		$context->registerServiceAlias(TicketReferenceSequenceInterface::class, TicketReferenceSequence::class);
		$context->registerServiceAlias(TicketServiceInterface::class, TicketService::class);
		$context->registerServiceAlias(TierServiceInterface::class, TierService::class);
		$context->registerServiceAlias(TimeBillingHandoffServiceInterface::class, TimeBillingHandoffService::class);
		$context->registerServiceAlias(TouchpointServiceInterface::class, TouchpointService::class);
		$context->registerServiceAlias(TrackingLinkServiceInterface::class, TrackingLinkService::class);
		$context->registerServiceAlias(UplListImporterInterface::class, UplListImporter::class);
		$context->registerServiceAlias(VatRatesInterface::class, VatRates::class);
		$context->registerServiceAlias(WalkInQueueServiceInterface::class, WalkInQueueService::class);
	}//end registerAliasesPart16()

	/**
	 * Alias contracts WatchEventStoreInterface to ZrcClientInterface (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart17(IRegistrationContext $context): void {
		$context->registerServiceAlias(WatchEventStoreInterface::class, WatchEventStore::class);
		$context->registerServiceAlias(WebChatAgentInterface::class, WebChatService::class);
		$context->registerServiceAlias(WebChatVisitorInterface::class, WebChatService::class);
		$context->registerServiceAlias(WebFormBindingCheckInterface::class, WebFormBindingCheck::class);
		$context->registerServiceAlias(WebFormFinderInterface::class, WebFormFinder::class);
		$context->registerServiceAlias(WebFormIntakeServiceInterface::class, WebFormIntakeService::class);
		$context->registerServiceAlias(WebhookProcessorServiceInterface::class, WebhookProcessorService::class);
		$context->registerServiceAlias(WeeklyReviewServiceInterface::class, WeeklyReviewService::class);
		$context->registerServiceAlias(WhatsAppAdapterInterface::class, WhatsAppAdapter::class);
		$context->registerServiceAlias(WipSyncNotifierInterface::class, WipSyncNotifier::class);
		$context->registerServiceAlias(WooRequestConversionServiceInterface::class, WooRequestConversionService::class);
		$context->registerServiceAlias(XWikiServiceInterface::class, XWikiService::class);
		$context->registerServiceAlias(ZgwApiClientInterface::class, ZgwApiClient::class);
		$context->registerServiceAlias(ZgwRegisterAccessInterface::class, ZgwRegisterAccess::class);
		$context->registerServiceAlias(ZrcClientInterface::class, ZrcClient::class);
	}//end registerAliasesPart17()

	/**
	 * Alias contracts ZtcClientInterface and the two social adapter lookups (in registration order) to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerAliasesPart18(IRegistrationContext $context): void {
		$context->registerServiceAlias(ZtcClientInterface::class, ZtcClient::class);
		$context->registerServiceAlias(SocialAdapterLookupInterface::class, SocialAdapterRegistry::class);
		$context->registerServiceAlias(SocialReadinessLookupInterface::class, SocialAdapterRegistry::class);
	}//end registerAliasesPart18()


	/**
	 * Alias the register-scoped object store contracts: the session-free store,
	 * and the store that runs as the system account with access checks on.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerObjectStoreContracts(IRegistrationContext $context): void {
		$context->registerServiceAlias(ConfiguredListObjectStoreInterface::class, ListObjectStore::class);
		$context->registerServiceAlias(ListObjectStoreInterface::class, ListObjectStore::class);
		$context->registerServiceAlias(SystemObjectStoreInterface::class, SystemAccountObjectStore::class);
	}//end registerObjectStoreContracts()

	/**
	 * Alias the client contracts to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerClientContracts(IRegistrationContext $context): void {
		$context->registerServiceAlias(ClientBusinessReaderInterface::class, ClientBusinessReader::class);
		$context->registerServiceAlias(ClientIdentifierServiceInterface::class, ClientIdentifierService::class);
		$context->registerServiceAlias(ClientCaseReaderInterface::class, ClientCaseReader::class);
		$context->registerServiceAlias(ClientContactCardSyncInterface::class, ClientContactCardSync::class);
		$context->registerServiceAlias(ClientHistorySummaryServiceInterface::class, ClientHistorySummaryService::class);
		$context->registerServiceAlias(ClientManagementIntegrationInterface::class, ClientManagementIntegration::class);
		$context->registerServiceAlias(ClientCustomFieldServiceInterface::class, ClientCustomFieldService::class);
		$context->registerServiceAlias(ClientRiskServiceInterface::class, ClientRiskService::class);
	}//end registerClientContracts()

	/**
	 * Alias the lead contracts to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerLeadContracts(IRegistrationContext $context): void {
		$context->registerServiceAlias(LeadRelatedSummaryInterface::class, LeadRelatedSummary::class);
		$context->registerServiceAlias(LeadScoreCriteriaServiceInterface::class, LeadScoreCriteriaService::class);
		$context->registerServiceAlias(LeadRotationServiceInterface::class, LeadRotationService::class);
	}//end registerLeadContracts()

	/**
	 * Alias the My work contracts to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerMyWorkContracts(IRegistrationContext $context): void {
		$context->registerServiceAlias(RecentActivityServiceInterface::class, RecentActivityService::class);
		$context->registerServiceAlias(WorklistServiceInterface::class, WorklistService::class);
		$context->registerServiceAlias(TaskRecurrenceInterface::class, TaskRecurrence::class);
	}//end registerMyWorkContracts()

	/**
	 * Alias the contracts of the agent's own telephone line to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerTelephonyContracts(IRegistrationContext $context): void {
		$context->registerServiceAlias(DialLineReaderInterface::class, DialLineReader::class);
		$context->registerServiceAlias(IncomingCallFinderInterface::class, IncomingCallFinder::class);
		$context->registerServiceAlias(AgentPanelReaderInterface::class, AgentPanelReader::class);
		$context->registerServiceAlias(CompanyAbroadSearchInterface::class, CompanyAbroadSearch::class);
	}//end registerTelephonyContracts()

	/**
	 * Alias the customer portal contracts to their implementations.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerPortalContracts(IRegistrationContext $context): void {
		$context->registerServiceAlias(PortalAccountServiceInterface::class, PortalAccountService::class);
		$context->registerServiceAlias(PortalAuditServiceInterface::class, PortalAuditService::class);
		$context->registerServiceAlias(PortalAuthServiceInterface::class, PortalAuthService::class);
		$context->registerServiceAlias(PortalCleanupServiceInterface::class, PortalCleanupService::class);
		$context->registerServiceAlias(PortalContractServiceInterface::class, PortalContractService::class);
		$context->registerServiceAlias(PortalDelegationServiceInterface::class, PortalDelegationService::class);
		$context->registerServiceAlias(PortalExportServiceInterface::class, PortalExportService::class);
		$context->registerServiceAlias(PortalInvoiceServiceInterface::class, PortalInvoiceService::class);
		$context->registerServiceAlias(PortalMfaServiceInterface::class, PortalMfaService::class);
		$context->registerServiceAlias(PortalObjectRepositoryInterface::class, PortalObjectRepository::class);
		$context->registerServiceAlias(PortalOrderServiceInterface::class, PortalOrderService::class);
		$context->registerServiceAlias(PortalProfileServiceInterface::class, PortalProfileService::class);
		$context->registerServiceAlias(PortalRequestAttachmentsInterface::class, PortalRequestAttachments::class);
		$context->registerServiceAlias(PortalRequestGuardInterface::class, PortalRequestGuard::class);
		$context->registerServiceAlias(PortalRequestServiceInterface::class, PortalRequestService::class);
		$context->registerServiceAlias(PortalSessionManagerInterface::class, PortalSessionManager::class);
		$context->registerServiceAlias(PortalTenantServiceInterface::class, PortalTenantService::class);
		$context->registerServiceAlias(PortalTenantReaderInterface::class, PortalTenantService::class);
	}//end registerPortalContracts()
}//end class
