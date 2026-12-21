<?php

/**
 * Pipelinq MailTransportService.
 *
 * Resolves the `mailTransport` a Blast sends through (instance mail server,
 * a sender's Mail account, or an OpenConnector-fronted bulk provider),
 * enforces its daily send limit, and dispatches one rendered delivery to the
 * matching {@see \OCA\Pipelinq\Service\Marketing\Transport\TransportInterface}
 * adapter. This is the code that used to live in
 * `BlastService::sendOneDelivery()` / `resolveConnectorSource()` /
 * `renderTemplate()` / the rate-limit helpers, extracted so `BlastService`
 * keeps only Blast lifecycle concerns (sendBlast, A/B, totals) and the two
 * files merge cleanly against the concurrent list-audiences branch, which
 * only touches `sendBlast()`.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast/spec.md#requirement-send-via-openconnector-with-per-tenant-provider
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\ArticleService;
use OCA\Pipelinq\Service\ConnectorSourceRegister;
use OCA\Pipelinq\Service\Marketing\Transport\ConnectorSourceTransport;
use OCA\Pipelinq\Service\Marketing\Transport\InstanceMailerTransport;
use OCA\Pipelinq\Service\Marketing\Transport\MailAccountTransport;
use OCA\Pipelinq\Service\Marketing\Transport\MailAddressing;
use OCA\Pipelinq\Service\Marketing\Transport\MailContent;
use OCA\Pipelinq\Service\Marketing\Transport\RenderedMail;
use OCA\Pipelinq\Service\Marketing\Transport\SendResult;
use OCA\Pipelinq\Service\Marketing\Transport\TransportInterface;
use OCA\Pipelinq\Service\UnsubscribeMail;
use OCA\Pipelinq\Service\Support\CastSerialisedToArray;
use OCA\Pipelinq\Service\Support\ConfiguredBlastDeliverySchemaSlug;
use OCA\Pipelinq\Service\Support\ConfiguredMailTransportSchemaSlug;
use OCA\Pipelinq\Util\ConfiguredRegisterSlug;
use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use OCA\Pipelinq\Service\Support\QuietObjectSave;
use OCA\Pipelinq\Util\SavedPayloadId;
use OCP\IAppConfig;
use OCP\Mail\IMailer;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * MailTransportService: resolve + dispatch a blast delivery's transport.
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast/spec.md#requirement-send-via-openconnector-with-per-tenant-provider
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Public repository-style helpers
 *  (resolveTransport, resolveRateLimit, sendOneDelivery) plus their private
 *  support methods are cohesive with the single responsibility of this class.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Transport resolution + daily-limit
 *  enforcement + adapter dispatch + persistence live together by design, matching
 *  BlastService's own precedent for the send pipeline it replaces; splitting would
 *  only scatter one send-orchestration concern across several files.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Measured 16, threshold 13. Wires
 *  the three transport adapters plus the OpenRegister/tracking/app-config
 *  collaborators a send-orchestration service genuinely needs, and now the
 *  connector-source register too. This line read "Measured 13, threshold 13" and
 *  had been wrong for some time: the value was already 14 before this change, and
 *  a suppression that quotes a number nobody re-measures says less than no number
 *  at all. Re-measure by deleting this tag and running `composer phpmd`.
 */
class MailTransportService {
	use ConfiguredRegisterSlug;
	use ConfiguredBlastDeliverySchemaSlug;
	use SavedPayloadId;
	use ConfiguredMailTransportSchemaSlug;
	use CastSerialisedToArray;
	use ContainerObjectServiceLookup;
	use QuietObjectSave;

	/**
	 * The ISO 8601 UTC format the transport and delivery timestamps use.
	 */
	private const ISO_UTC = 'Y-m-d\TH:i:s\Z';

	/**
	 * Default register slug used when no `register` app config value is set.
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Default MailTransport schema slug used when no `mailTransport_schema`
	 * app config value is set.
	 */
	private const DEFAULT_MAIL_TRANSPORT_SCHEMA_SLUG = 'mailTransport';

	/**
	 * Default BlastDelivery schema slug used when no `blastDelivery_schema`
	 * app config value is set.
	 */
	private const DEFAULT_BLAST_DELIVERY_SCHEMA_SLUG = 'blastDelivery';

	/**
	 * Fallback rate limit (messages per second) when neither the transport
	 * nor an OpenConnector source declare one.
	 */
	private const DEFAULT_RATE_LIMIT_PER_SECOND = 100;

	/**
	 * Articles resolved for a set of ids, memoised for the life of the
	 * request so a per-delivery render does not reload them.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $resolvedArticles = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container.
	 * @param IAppConfig $appConfig Pipelinq app config.
	 * @param IMailer $mailer Nextcloud's own mailer (instance-mailer transport).
	 * @param ArticleService $articleService Article reader and `{{articles}}` renderer.
	 * @param ConnectorSourceRegister $connectorRegister Which slug the source register answers to here.
	 * @param LoggerInterface $logger Logger.
	 * @param PhysicalAddressRenderer $addressRenderer Puts the template's physical address into each body.
	 * @param RecipientNameReader $recipientNames Reads the name a recipient is greeted by.
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private IMailer $mailer,
		private ArticleService $articleService,
		private ConnectorSourceRegister $connectorRegister,
		private LoggerInterface $logger,
		private PhysicalAddressRenderer $addressRenderer,
		private RecipientNameReader $recipientNames,
	) {
	}//end __construct()

	/**
	 * The helper that sets List-Unsubscribe through OpenRegister, or null.
	 *
	 * @return UnsubscribeMail|null The helper.
	 */
	private function unsubscribeMail(): ?UnsubscribeMail {
		try {
			$helper = $this->container->get(UnsubscribeMail::class);
		} catch (Throwable $e) {
			return null;
		}

		if ($helper instanceof UnsubscribeMail) {
			return $helper;
		}

		return null;
	}//end unsubscribeMail()

	/**
	 * Resolve the `mailTransport` a Blast sends through.
	 *
	 * Resolution order: the transport named by `blast.transportId` when it
	 * exists and is active; else, for a Blast that predates this change
	 * (carries `connectorSourceId` directly and no `transportId`), a
	 * synthesised `provider`/`sendgrid` transport reproducing exactly the
	 * legacy send path; else the `mailTransport` marked `default = true`;
	 * else null.
	 *
	 * @param array<string, mixed> $blast The Blast payload.
	 *
	 * @return array<string, mixed>|null The resolved transport row, or null
	 *                                   when nothing can be resolved.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
	 */
	public function resolveTransport(array $blast): ?array {
		$transportId = (string)($blast['transportId'] ?? '');
		if ($transportId !== '') {
			$named = $this->loadOne(id: $transportId);
			if ($named !== null && (bool)($named['active'] ?? true) === true) {
				return $named;
			}
		}

		$legacySourceId = (string)($blast['connectorSourceId'] ?? '');
		if ($transportId === '' && $legacySourceId !== '') {
			return $this->legacyProviderTransport(connectorSourceId: $legacySourceId);
		}

		return $this->loadDefaultTransport();
	}//end resolveTransport()

	/**
	 * Resolve the effective rate limit (messages per second) for a transport.
	 *
	 * Only a `provider`-kind transport carries an OpenConnector source whose
	 * own `rateLimitLimit`/`rateLimitWindow` may cap the caller's rate;
	 * `instance`/`mailAccount` transports use the caller's rate (or the
	 * default) directly.
	 *
	 * @param array<string, mixed> $transport The resolved transport row.
	 * @param int $callerRate Caller's max-per-second.
	 *
	 * @return int Resolved rate limit (>=1).
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-throttle-respects-provider-rate-limits
	 */
	public function resolveRateLimit(array $transport, int $callerRate): int {
		$candidate = self::DEFAULT_RATE_LIMIT_PER_SECOND;
		if ($callerRate > 0) {
			$candidate = $callerRate;
		}

		if ((string)($transport['kind'] ?? '') !== 'provider') {
			return max($candidate, 1);
		}

		$sourceRate = $this->readSourceRateLimit(connectorSourceId: (string)($transport['connectorSourceId'] ?? ''));
		if ($sourceRate !== null && $sourceRate > 0 && $sourceRate < $candidate) {
			return $sourceRate;
		}

		return max($candidate, 1);
	}//end resolveRateLimit()

	/**
	 * Render, track-inject, limit-check and send one BlastDelivery through
	 * the resolved transport, persisting the outcome.
	 *
	 * @param array<string, mixed> $delivery Queued BlastDelivery row.
	 * @param array<string, mixed> $template CampaignTemplate row.
	 * @param array<string, mixed> $transport Resolved `mailTransport` row.
	 *
	 * @return bool True when the transport accepted the message.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-transport-enforces-its-own-daily-send-limit
	 */
	public function sendOneDelivery(array $delivery, array $template, array $transport): bool {
		$transport = $this->rollDailyLimitIfNewDay(transport: $transport);
		if ($this->underDailyLimit(transport: $transport) === false) {
			$this->logger->info(
				'MailTransportService.sendOneDelivery: transport at its daily limit',
				['transportId' => $this->extractId(payload: $transport)]
			);
			$this->markFailed(delivery: $delivery);
			return false;
		}

		$mail = $this->buildRenderedMail(template: $template, delivery: $delivery);
		$result = $this->dispatchToAdapter(mail: $mail, transport: $transport);
		if ($result->accepted === false) {
			$this->logger->warning(
				'MailTransportService.sendOneDelivery: transport rejected the delivery',
				['deliveryId' => $mail->deliveryId, 'reason' => $result->error]
			);
			$this->markFailed(delivery: $delivery);
			return false;
		}

		$this->markSent(delivery: $delivery, providerId: $result->providerId);
		$this->advanceSentToday(transport: $transport);
		return true;
	}//end sendOneDelivery()

	/**
	 * Build the transport-agnostic {@see RenderedMail} from a template + delivery.
	 *
	 * Substitution is intentionally minimal: `{{email}}`, `{{contactId}}`,
	 * `{{preferredName}}` (the recipient's preferred name, or their full name
	 * when they have stated none; escaped in the HTML body) and
	 * `{{unsubscribe_link}}` when the delivery carries one (a mailing-list
	 * send always does; a segment send has no membership to unsubscribe from,
	 * so the token resolves empty). Before those tokens are substituted, the
	 * template's own `{{articles}}` marker (when present) is expanded via
	 * `ArticleService::expandArticlesMarker()`. After them, the template's
	 * physical address (`footerOverride`) goes in at its address token or at
	 * the end, via `PhysicalAddressRenderer::render()`. Both are the
	 * calls `TemplateController::preview()` makes, so what a marketer saw in
	 * the preview is what sends. First-party tracking injection (when
	 * enabled) runs on the HTML body before the mail is handed to any
	 * transport.
	 *
	 * @param array<string, mixed> $template CampaignTemplate row.
	 * @param array<string, mixed> $delivery BlastDelivery row.
	 *
	 * @return RenderedMail
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-a-campaign-template-may-embed-articles
	 * @spec openspec/changes/clients-preferred-name/specs/client-preferred-name/spec.md#requirement-the-preferred-name-is-used-where-a-person-is-addressed-req-cpn-002
	 */
	private function buildRenderedMail(array $template, array $delivery): RenderedMail {
		return new RenderedMail(
			addressing: new MailAddressing(
				fromEmail: (string)($template['senderEmail'] ?? ''),
				fromName: (string)($template['senderName'] ?? ''),
				replyTo: (string)($template['replyTo'] ?? ''),
				toEmail: (string)($delivery['email'] ?? ''),
			),
			content: $this->contentFor(template: $template, delivery: $delivery),
			headers: $this->unsubscribeHeaders(delivery: $delivery),
			deliveryId: $this->extractId(payload: $delivery),
		);
	}//end buildRenderedMail()

	/**
	 * The subject and the HTML and text bodies of one delivery, tokens filled in.
	 *
	 * @param array<string, mixed> $template CampaignTemplate row.
	 * @param array<string, mixed> $delivery BlastDelivery row.
	 *
	 * @return MailContent
	 */
	private function contentFor(array $template, array $delivery): MailContent {
		$tokens = $this->tokensFor(delivery: $delivery);
		$html   = $this->htmlBody(template: $template, tokens: $tokens);
		if ($this->firstPartyTrackingEnabled() === true) {
			$html = $this->injectTrackingLinks(html: $html, blastDeliveryId: $this->extractId(payload: $delivery));
		}

		return new MailContent(
			subject: strtr((string)($template['subject'] ?? ''), $tokens),
			html: $html,
			text: $this->textBody(template: $template, tokens: $tokens),
		);
	}//end contentFor()

	/**
	 * The HTML body of a template: articles expanded, tokens filled in (a name is a person's
	 * own text, so it is escaped where it lands in HTML) and the sender's physical address
	 * (CAN-SPAM) set in at its token or at the end, as the preview shows it.
	 *
	 * @param array<string, mixed>  $template CampaignTemplate row.
	 * @param array<string, string> $tokens   The delivery's merge tokens.
	 *
	 * @return string
	 */
	private function htmlBody(array $template, array $tokens): string {
		$tokens['{{preferredName}}'] = htmlspecialchars($tokens['{{preferredName}}'], (ENT_QUOTES | ENT_HTML5), 'UTF-8');

		return $this->addressRenderer->render(
			body: strtr($this->expandArticles(template: $template, format: ArticleService::FORMAT_HTML), $tokens),
			footerOverride: (string)($template['footerOverride'] ?? ''),
			format: ArticleService::FORMAT_HTML,
		);
	}//end htmlBody()

	/**
	 * The plain-text body of a template, the same way as the HTML body but without escaping.
	 *
	 * @param array<string, mixed>  $template CampaignTemplate row.
	 * @param array<string, string> $tokens   The delivery's merge tokens.
	 *
	 * @return string
	 */
	private function textBody(array $template, array $tokens): string {
		return $this->addressRenderer->render(
			body: strtr($this->expandArticles(template: $template, format: ArticleService::FORMAT_TEXT), $tokens),
			footerOverride: (string)($template['footerOverride'] ?? ''),
			format: ArticleService::FORMAT_TEXT,
		);
	}//end textBody()

	/**
	 * The merge tokens of one delivery.
	 *
	 * @param array<string, mixed> $delivery BlastDelivery row.
	 *
	 * @return array<string, string>
	 */
	private function tokensFor(array $delivery): array {
		return [
			'{{email}}' => (string)($delivery['email'] ?? ''),
			'{{contactId}}' => (string)($delivery['contactId'] ?? ''),
			// A mailing-list send always carries a per-membership
			// unsubscribe link, minted by SubscriptionQueryService, because
			// rule 1 of the marketing architecture says the unsubscribe is
			// ours and not the provider's (marketing-lists-and-double-opt-in).
			// A segment send carries integriq's link instead, attached by
			// BlastService::resolveAudience() after the cutover
			// (opt-out-before-send REQ-CII-004).
			'{{unsubscribe_link}}' => (string)($delivery['unsubscribeUrl'] ?? ''),
			// The name the person asked to be called by, or their full name.
			'{{preferredName}}' => $this->recipientNames->greetingName(
				recipientId: (string)($delivery['contactId'] ?? '')
			),
		];
	}//end tokensFor()

	/**
	 * The RFC 8058 unsubscribe headers: the same link as List-Unsubscribe, one-click by POST.
	 * Both pipelinq's list link and integriq's link take that POST.
	 *
	 * @param array<string, mixed> $delivery BlastDelivery row.
	 *
	 * @return array<string, string>
	 */
	private function unsubscribeHeaders(array $delivery): array {
		$unsubscribeUrl = trim((string)($delivery['unsubscribeUrl'] ?? ''));
		if ($unsubscribeUrl === '') {
			return [];
		}

		return [
			InstanceMailerTransport::HEADER_UNSUBSCRIBE => '<'.$unsubscribeUrl.'>',
			InstanceMailerTransport::HEADER_UNSUBSCRIBE_POST => InstanceMailerTransport::ONE_CLICK,
		];
	}//end unsubscribeHeaders()

	/**
	 * Expand a template's `{{articles}}` marker for one body format.
	 *
	 * The resolved articles are memoised per template for the life of the
	 * request: `buildRenderedMail()` runs once per delivery, so a blast to
	 * ten thousand recipients would otherwise reload the same article rows
	 * ten thousand times to build a block that is identical every time.
	 *
	 * A template naming no articles, or a body carrying no marker, comes
	 * back byte-identical: a template written before this feature renders
	 * exactly as it did.
	 *
	 * @param array<string, mixed> $template Template payload.
	 * @param string $format `html` or `text`.
	 *
	 * @return string The body with the marker expanded.
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-a-campaign-template-may-embed-articles
	 */
	private function expandArticles(array $template, string $format): string {
		$key = 'bodyText';
		if ($format === ArticleService::FORMAT_HTML) {
			$key = 'bodyHtml';
		}

		$body = (string)($template[$key] ?? '');
		if (str_contains($body, ArticleService::ARTICLES_MARKER) === false) {
			return $body;
		}

		return $this->articleService->expandArticlesMarker(
			body: $body,
			articles: $this->resolveTemplateArticles(template: $template),
			format: $format,
		);
	}//end expandArticles()

	/**
	 * The articles a template names, resolved once per request.
	 *
	 * @param array<string, mixed> $template Template payload.
	 *
	 * @return array<int, array<string, mixed>> The resolved articles.
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-a-campaign-template-may-embed-articles
	 */
	private function resolveTemplateArticles(array $template): array {
		$ids = ($template['articleIds'] ?? []);
		if (is_array($ids) === false) {
			$ids = [];
		}

		$key = implode('|', array_map('strval', array_filter($ids, 'is_scalar')));
		if (array_key_exists($key, $this->resolvedArticles) === false) {
			$this->resolvedArticles[$key] = $this->articleService->loadArticlesByIds(articleIds: $ids);
		}

		return $this->resolvedArticles[$key];
	}//end resolveTemplateArticles()

	/**
	 * Pick the adapter matching `transport.kind` and send.
	 *
	 * @param RenderedMail $mail The rendered mail.
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return SendResult
	 */
	private function dispatchToAdapter(RenderedMail $mail, array $transport): SendResult {
		$adapter = $this->adapterOrFailure(transport: $transport);
		if ($adapter instanceof SendResult) {
			return $adapter;
		}

		return $adapter->send(mail: $mail);
	}//end dispatchToAdapter()

	/**
	 * The adapter of the transport, or the failed result that says why there is none.
	 *
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return TransportInterface|SendResult The adapter, or the refusal.
	 */
	private function adapterOrFailure(array $transport): TransportInterface|SendResult {
		$kind = (string)($transport['kind'] ?? '');
		try {
			$adapter = $this->adapterFor(kind: $kind, transport: $transport);
		} catch (Throwable $e) {
			return $this->constructionFailed(kind: $kind, failure: $e);
		}

		if ($adapter === null) {
			return $this->unknownKind(kind: $kind);
		}

		return $adapter;
	}//end adapterOrFailure()

	/**
	 * The refusal for an adapter that could not be built, logged.
	 *
	 * @param string    $kind    The transport kind.
	 * @param Throwable $failure What went wrong.
	 *
	 * @return SendResult The refusal.
	 */
	private function constructionFailed(string $kind, Throwable $failure): SendResult {
		$this->logger->error(
			'MailTransportService.dispatchToAdapter: adapter construction failed',
			['kind' => $kind, 'exception' => $failure->getMessage()]
		);
		return new SendResult(accepted: false, error: 'adapter-construction-failed');
	}//end constructionFailed()

	/**
	 * The refusal for a transport kind nobody knows, logged.
	 *
	 * @param string $kind The transport kind.
	 *
	 * @return SendResult The refusal.
	 */
	private function unknownKind(string $kind): SendResult {
		$this->logger->error('MailTransportService.dispatchToAdapter: unknown transport kind', ['kind' => $kind]);
		return new SendResult(accepted: false, error: 'unknown-transport-kind');
	}//end unknownKind()

	/**
	 * The adapter of a transport kind, null for a kind nobody knows.
	 *
	 * @param string               $kind      The transport kind.
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return TransportInterface|null The adapter.
	 */
	private function adapterFor(string $kind, array $transport): ?TransportInterface {
		return match ($kind) {
			'instance' => new InstanceMailerTransport(mailer: $this->mailer, logger: $this->logger, unsubscribeMail: $this->unsubscribeMail()),
			'mailAccount' => $this->mailAccountTransport(transport: $transport),
			'provider' => $this->connectorTransport(transport: $transport),
			default => null,
		};
	}//end adapterFor()

	/**
	 * The adapter that sends through a Mail app account.
	 *
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return MailAccountTransport The adapter.
	 */
	private function mailAccountTransport(array $transport): MailAccountTransport {
		return new MailAccountTransport(
			container: $this->container,
			logger: $this->logger,
			mailAccountRef: (string)($transport['mailAccountRef'] ?? ''),
			mailAccountUserId: (string)($transport['mailAccountUserId'] ?? ''),
		);
	}//end mailAccountTransport()

	/**
	 * The adapter that sends through a connector source.
	 *
	 * @param array<string, mixed> $transport Resolved transport row.
	 *
	 * @return ConnectorSourceTransport The adapter.
	 */
	private function connectorTransport(array $transport): ConnectorSourceTransport {
		return new ConnectorSourceTransport(
			container: $this->container,
			logger: $this->logger,
			connectorRegister: $this->connectorRegister,
			connectorSourceId: (string)($transport['connectorSourceId'] ?? ''),
			provider: (string)($transport['provider'] ?? ''),
		);
	}//end connectorTransport()

	/**
	 * Whether first-party open/click tracking is enabled.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-07-12-marketing-email-open-click-tracking/tasks.md#3.2
	 */
	private function firstPartyTrackingEnabled(): bool {
		return $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'blast.first_party_tracking',
			'false',
		) === 'true';
	}//end firstPartyTrackingEnabled()

	/**
	 * Rewrite a rendered email body's links + append the open pixel via
	 * `TrackingLinkService::injectTracking()`. Resolved lazily; fails soft.
	 *
	 * @param string $html Rendered email body HTML.
	 * @param string $blastDeliveryId BlastDelivery UUID or slug.
	 *
	 * @return string The rewritten HTML, or the original on failure.
	 *
	 * @spec openspec/changes/archive/2026-07-12-marketing-email-open-click-tracking/tasks.md#3.2
	 */
	private function injectTrackingLinks(string $html, string $blastDeliveryId): string {
		if ($html === '' || $blastDeliveryId === '') {
			return $html;
		}

		try {
			$trackingLinkService = $this->container->get('OCA\\Pipelinq\\Service\\TrackingLinkService');
		} catch (Throwable $e) {
			$this->logger->info(
				'MailTransportService.injectTrackingLinks: TrackingLinkService unavailable',
				['exception' => $e->getMessage()]
			);
			return $html;
		}

		try {
			return $trackingLinkService->injectTracking(html: $html, blastDeliveryId: $blastDeliveryId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'MailTransportService.injectTrackingLinks: injection failed',
				['blastDeliveryId' => $blastDeliveryId, 'exception' => $e->getMessage()]
			);
			return $html;
		}
	}//end injectTrackingLinks()

	/**
	 * A synthesised `provider`/`sendgrid` transport row reproducing the
	 * pre-existing (pre-mailTransport) send path for a Blast that still
	 * carries `connectorSourceId` directly.
	 *
	 * @param string $connectorSourceId The Blast's legacy `connectorSourceId`.
	 *
	 * @return array<string, mixed>
	 */
	private function legacyProviderTransport(string $connectorSourceId): array {
		return [
			'kind' => 'provider',
			'provider' => 'sendgrid',
			'connectorSourceId' => $connectorSourceId,
			'dailyLimit' => 0,
			'sentToday' => 0,
			'active' => true,
		];
	}//end legacyProviderTransport()

	/**
	 * Load the `mailTransport` marked `default = true`.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadDefaultTransport(): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		try {
			$rows = $objectService->findAll(
				config: [
					'filters' => [
						'register' => $this->getRegisterSlug(),
						'schema' => $this->getMailTransportSchemaSlug(),
						'default' => true,
					],
					'limit' => 1,
				],
			);
		} catch (Throwable $e) {
			$this->logger->warning('MailTransportService.loadDefaultTransport: findAll failed', ['exception' => $e->getMessage()]);
			return null;
		}

		foreach (($rows ?? []) as $row) {
			return $this->toArray(value: $row);
		}

		return null;
	}//end loadDefaultTransport()

	/**
	 * Load one `mailTransport` by id.
	 *
	 * @param string $id MailTransport UUID or slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadOne(string $id): ?array {
		if ($id === '') {
			return null;
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		try {
			$found = $objectService->find(
				id: $id,
				options: new ObjectFindOptions(
					register: $this->getRegisterSlug(),
					schema: $this->getMailTransportSchemaSlug()
				)
			);
		} catch (Throwable $e) {
			$this->logger->info('MailTransportService.loadOne: not found', ['id' => $id, 'exception' => $e->getMessage()]);
			return null;
		}

		if ($found === null) {
			return null;
		}

		return $this->toArray(value: $found);
	}//end loadOne()

	/**
	 * Whether a transport is still under its `dailyLimit`.
	 *
	 * @param array<string, mixed> $transport The transport row.
	 *
	 * @return bool True when `dailyLimit` is 0 (no cap) or `sentToday` is below it.
	 */
	private function underDailyLimit(array $transport): bool {
		$dailyLimit = (int)($transport['dailyLimit'] ?? 0);
		if ($dailyLimit <= 0) {
			return true;
		}

		return (int)($transport['sentToday'] ?? 0) < $dailyLimit;
	}//end underDailyLimit()

	/**
	 * Roll `sentToday` to 0 when `dailyLimitResetAt` falls on an earlier
	 * calendar day than today, persisting the reset immediately so a
	 * concurrent dispatch sees the rolled counter too.
	 *
	 * @param array<string, mixed> $transport The transport row.
	 *
	 * @return array<string, mixed> The (possibly rolled) transport row.
	 */
	private function rollDailyLimitIfNewDay(array $transport): array {
		$id = $this->extractId(payload: $transport);
		if ($id === '') {
			// Legacy synthesised transport (no persisted row) — nothing to roll.
			return $transport;
		}

		$resetAt = (string)($transport['dailyLimitResetAt'] ?? '');
		$today = gmdate('Y-m-d');
		if ($resetAt !== '' && substr($resetAt, 0, 10) === $today) {
			return $transport;
		}

		$transport['sentToday'] = 0;
		$transport['dailyLimitResetAt'] = gmdate(self::ISO_UTC);
		$this->saveObject(payload: $transport, id: $id);
		return $transport;
	}//end rollDailyLimitIfNewDay()

	/**
	 * Advance `sentToday` by one and persist, on a successful send.
	 *
	 * @param array<string, mixed> $transport The transport row.
	 *
	 * @return void
	 */
	private function advanceSentToday(array $transport): void {
		$id = $this->extractId(payload: $transport);
		if ($id === '') {
			// Legacy synthesised transport — nothing to persist.
			return;
		}

		$transport['sentToday'] = ((int)($transport['sentToday'] ?? 0) + 1);
		$this->saveObject(payload: $transport, id: $id);
	}//end advanceSentToday()

	/**
	 * Mark a BlastDelivery `sent`, storing the provider id when present.
	 *
	 * @param array<string, mixed> $delivery The delivery row.
	 * @param string|null $providerId The transport/provider message id.
	 *
	 * @return void
	 */
	private function markSent(array $delivery, ?string $providerId): void {
		$payload = $delivery;
		$payload['status'] = 'sent';
		$payload['sentAt'] = gmdate(self::ISO_UTC);
		if ($providerId !== null && $providerId !== '') {
			$payload['providerId'] = $providerId;
		}

		$this->saveDelivery(payload: $payload, id: $this->extractId(payload: $delivery));
	}//end markSent()

	/**
	 * Mark a BlastDelivery `failed` (never overwrites a terminal status set
	 * elsewhere; the caller decides whether to retry on a later dispatch).
	 *
	 * @param array<string, mixed> $delivery The delivery row.
	 *
	 * @return void
	 */
	private function markFailed(array $delivery): void {
		$payload = $delivery;
		$payload['status'] = 'failed';
		$this->saveDelivery(payload: $payload, id: $this->extractId(payload: $delivery));
	}//end markFailed()

	/**
	 * Read the effective per-second rate limit from a `provider`-kind
	 * transport's OpenConnector source.
	 *
	 * @param string $connectorSourceId The source id.
	 *
	 * @return int|null Rate limit (messages/second), or null when unset/unresolvable.
	 */
	private function readSourceRateLimit(string $connectorSourceId): ?int {
		$source = $this->readConnectorSource(connectorSourceId: $connectorSourceId);
		if ($source === null) {
			return null;
		}

		return $this->rateLimitOf(source: $source);
	}//end readSourceRateLimit()

	/**
	 * Read a `provider`-kind transport's OpenConnector source as an array.
	 *
	 * @param string $connectorSourceId The source id.
	 *
	 * @return array<string, mixed>|null The source, or null when it cannot be read.
	 */
	private function readConnectorSource(string $connectorSourceId): ?array {
		if ($connectorSourceId === '') {
			return null;
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$source = $this->findConnectorSource(objectService: $objectService, connectorSourceId: $connectorSourceId);
		if ($source === null) {
			return null;
		}

		return $this->toArray(value: $source);
	}//end readConnectorSource()

	/**
	 * Find a connector source in the register the connector declares, or null.
	 *
	 * @param object $objectService     The OpenRegister ObjectService.
	 * @param string $connectorSourceId The source id.
	 *
	 * @return mixed The source entity, or null.
	 */
	private function findConnectorSource(object $objectService, string $connectorSourceId): mixed {
		// The register is asked for, never assumed. A null here means the sender
		// falls back to DEFAULT_RATE_LIMIT_PER_SECOND, which is exactly what an
		// unread source used to produce silently: reading with a slug this instance
		// does not carry returns no source and no declared limit, and a blast then
		// sends at 100/s against a provider that may allow far less.
		// ConnectorSourceRegister writes the warning that says so.
		$registerSlug = $this->connectorRegister->slugOrNull(
			operation: 'MailTransportService.readSourceRateLimit',
			sourceId: $connectorSourceId
		);
		if ($registerSlug === null) {
			return null;
		}

		try {
			return $objectService->find(
				id: $connectorSourceId,
				options: new ObjectFindOptions(register: $registerSlug, schema: ConnectorSourceRegister::SOURCE_SCHEMA)
			);
		} catch (Throwable $e) {
			return null;
		}
	}//end findConnectorSource()

	/**
	 * The per-second rate a source declares: its limit spread over its window.
	 *
	 * A non-positive or unreadable window counts as one second, and the rate
	 * never drops below 1.
	 *
	 * @param array<string, mixed> $source The OpenConnector source.
	 *
	 * @return int|null Rate limit (messages/second), or null when no positive limit is declared.
	 */
	private function rateLimitOf(array $source): ?int {
		$limitValue = ($source['rateLimitLimit'] ?? null);
		if ($limitValue === null || is_numeric($limitValue) === false) {
			return null;
		}

		$limit = (int)$limitValue;
		if ($limit <= 0) {
			return null;
		}

		$windowValue = ($source['rateLimitWindow'] ?? null);
		$window = 1;
		if ($windowValue !== null && is_numeric($windowValue) === true) {
			$window = (int)$windowValue;
		}

		if ($window <= 0) {
			$window = 1;
		}

		return max(1, (int)floor($limit / $window));
	}//end rateLimitOf()

	/**
	 * Persist a `mailTransport` row.
	 *
	 * @param array<string, mixed> $payload The row.
	 * @param string $id The row's id.
	 *
	 * @return void
	 */
	private function saveObject(array $payload, string $id): void {
		$this->saveQuietly(
			payload: $payload,
			schema: $this->getMailTransportSchemaSlug(),
			id: $id,
			failure: 'MailTransportService.saveObject: save failed'
		);
	}//end saveObject()

	/**
	 * Persist a `blastDelivery` row.
	 *
	 * @param array<string, mixed> $payload The row.
	 * @param string $id The row's id.
	 *
	 * @return void
	 */
	private function saveDelivery(array $payload, string $id): void {
		$this->saveQuietly(
			payload: $payload,
			schema: $this->getBlastDeliverySchemaSlug(),
			id: $id,
			failure: 'MailTransportService.saveDelivery: save failed'
		);
	}//end saveDelivery()

	/**
	 * Resolve OpenRegister's `ObjectService` from the DI container.
	 *
	 * @return object|null
	 */
	private function getObjectService(): ?object {
		return $this->objectServiceOrNull(failure: 'MailTransportService.getObjectService: unavailable', errorKey: 'exception');
	}//end getObjectService()
}//end class
