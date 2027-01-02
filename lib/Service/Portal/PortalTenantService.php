<?php

/**
 * Pipelinq PortalTenantService.
 *
 * Owns portal_tenant_config: resolving the tenant for a request (custom domain,
 * subdomain, or the X-Portal-Tenant widget header), reading the public branding
 * a portal page renders, and persisting admin config with WCAG AA contrast
 * validation on the brand colours. Tenant resolution is server-side only — a
 * client never supplies a tenant id in a body or query string (REQ-002), so it
 * can never read across the tenant boundary by parameter tampering.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Kernel\Contracts\PortalTenantServiceInterface;
use OCA\Pipelinq\Util\ContrastRatioCalculator;
use OCP\AppFramework\Http;
use Override;

/**
 * Resolves and persists portal tenant configuration.
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */
class PortalTenantService implements PortalTenantServiceInterface {
	/**
	 * Schema slug for tenant config.
	 *
	 * @var string
	 */
	private const SCHEMA = 'portalTenantConfig';

	/**
	 * The status of a portal residents can use.
	 *
	 * @var string
	 */
	public const STATUS_LIVE = 'live';

	/**
	 * Public (client-safe) config fields. Everything else is admin-only.
	 *
	 * @var array<int, string>
	 */
	private const PUBLIC_FIELDS = [
		'tenantId',
		'displayName',
		'logoFileId',
		'faviconFileId',
		'brandPrimaryColor',
		'brandSecondaryColor',
		'brandBackgroundColor',
		'enabledFeatures',
		'b2bEnabled',
		'b2cEnabled',
		'supportEmail',
		'supportPhone',
		'termsVersion',
		'privacyVersion',
	];

	/**
	 * Constructor.
	 *
	 * @param PortalObjectRepository $repository The portal object repository.
	 * @param ContrastRatioCalculator $contrast The contrast calculator.
	 */
	public function __construct(
		private PortalObjectRepository $repository,
		private ContrastRatioCalculator $contrast,
	) {
	}//end __construct()

	/**
	 * Resolve the tenant id for a request from server-trusted signals only.
	 *
	 * Resolution order: custom-domain match, then subdomain match, then an
	 * explicit widget header. Falls back to the single-instance default tenant.
	 * Never reads a tenant id from a request body or query string.
	 *
	 * @param string|null $host The request hostname.
	 * @param string|null $widgetTenant The X-Portal-Tenant header value (widget mode).
	 *
	 * @return string The resolved tenant id.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function resolveTenantId(?string $host, ?string $widgetTenant): string {
		$byHost = $this->tenantByHost(host: strtolower(trim((string)$host)));
		if ($byHost !== null) {
			return $byHost;
		}

		if ($widgetTenant !== null && trim($widgetTenant) !== '') {
			return trim($widgetTenant);
		}

		return self::DEFAULT_TENANT;
	}//end resolveTenantId()

	/**
	 * The tenant id a hostname resolves to, by custom domain first and subdomain second, or null.
	 *
	 * @param string $host The lower-cased, trimmed request hostname.
	 *
	 * @return string|null The tenant id, or null when the host matches no tenant.
	 * @spec exclude the portal backend has no owning requirement (see resolveTenantId)
	 */
	private function tenantByHost(string $host): ?string {
		if ($host === '') {
			return null;
		}

		$tenant = $this->recordForHost(host: $host);
		if ($tenant === null) {
			return null;
		}

		return (string)($tenant['tenantId'] ?? self::DEFAULT_TENANT);
	}//end tenantByHost()

	/**
	 * The tenant record whose custom domain is the host, or failing that whose subdomain is its first label.
	 *
	 * @param string $host The request host, not empty.
	 *
	 * @return array<string, mixed>|null The record, or null when no tenant claims the host.
	 */
	private function recordForHost(string $host): ?array {
		$tenant = $this->repository->findOneBy(self::SCHEMA, ['customDomain' => $host]);
		$subdomain = explode('.', $host)[0];
		if ($tenant === null && $subdomain !== '' && $subdomain !== $host) {
			$tenant = $this->repository->findOneBy(self::SCHEMA, ['subdomain' => $subdomain]);
		}

		return $tenant;
	}//end recordForHost()

	/**
	 * Load a tenant's full config record, or null when it does not exist.
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return array<string, mixed>|null The config, or null.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function getConfig(string $tenantId): ?array {
		return $this->repository->findOneBy(self::SCHEMA, ['tenantId' => $tenantId]);
	}//end getConfig()

	/**
	 * The full admin view of a tenant's config: the stored record, or the
	 * defaults the portal applies when no record exists yet.
	 *
	 * The admin screen reads this before it saves, because saveConfig()
	 * replaces the whole record: an admin who could not read the current
	 * values back would overwrite them blind.
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return array{config: array<string, mixed>, configured: bool} The config and whether it is stored.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function getAdminConfig(string $tenantId): array {
		$stored = $this->getConfig(tenantId: $tenantId);
		if ($stored === null) {
			return ['config' => $this->defaults(tenantId: $tenantId), 'configured' => false];
		}

		return ['config' => $stored, 'configured' => true];
	}//end getAdminConfig()

	/**
	 * The client-safe public branding for a tenant (no admin/security fields).
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return array<string, mixed> The public config (defaults when unconfigured).
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function getPublicConfig(string $tenantId): array {
		$config = ($this->getConfig(tenantId: $tenantId) ?? $this->defaults(tenantId: $tenantId));
		$public = [];
		foreach (self::PUBLIC_FIELDS as $field) {
			if (array_key_exists($field, $config) === true) {
				$public[$field] = $config[$field];
			}
		}

		$public['tenantId'] = $tenantId;
		return $public;
	}//end getPublicConfig()

	/**
	 * Persist tenant config (admin), validating brand-colour contrast first.
	 *
	 * @param string $tenantId The tenant id.
	 * @param array<string, mixed> $config The config to save (tenantId forced).
	 *
	 * @return array<string, mixed> The saved config.
	 *
	 * @throws PortalException When contrast is below AA.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function saveConfig(string $tenantId, array $config): array {
		$config['tenantId'] = $tenantId;
		$this->assertContrast(config: $config);

		$existing = $this->getConfig(tenantId: $tenantId);
		$id = null;
		if ($existing !== null) {
			$id = $this->repository->idOf(object: $existing);
		}

		return $this->repository->save(self::SCHEMA, $config, $id);
	}//end saveConfig()

	/**
	 * Every stored tenant config, sorted by display name. A record without a
	 * status reads as live.
	 *
	 * @return array<int, array<string, mixed>> The configs.
		 * @spec openspec/changes/archive/2026-11-29-portal-tenants-on-one-admin-tab/specs/customer-portal/spec.md#requirement-the-admin-tab-lists-every-portal-tenant
	 */
	#[Override]
	public function listConfigs(): array {
		$configs = [];
		foreach ($this->repository->findAll(self::SCHEMA) as $config) {
			$config['status'] = (string)($config['status'] ?? self::STATUS_LIVE);
			$configs[] = $config;
		}

		usort(
			$configs,
			static function (array $left, array $right): int {
				return strcmp((string)($left['displayName'] ?? ''), (string)($right['displayName'] ?? ''));
			}
		);

		return $configs;
	}//end listConfigs()

	/**
	 * Whether a feature is enabled for a tenant.
	 *
	 * @param string $tenantId The tenant id.
	 * @param string $feature The feature key (e.g. invoices).
	 *
	 * @return bool True when enabled.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function isFeatureEnabled(string $tenantId, string $feature): bool {
		$config = ($this->getConfig(tenantId: $tenantId) ?? $this->defaults(tenantId: $tenantId));
		$features = ($config['enabledFeatures'] ?? []);
		return is_array($features) === true && in_array($feature, $features, true) === true;
	}//end isFeatureEnabled()

	/**
	 * Assert a feature is enabled or throw a 404 featureNotEnabled.
	 *
	 * @param string $tenantId The tenant id.
	 * @param string $feature The feature key.
	 *
	 * @return void
	 *
	 * @throws PortalException When the feature is disabled.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function requireFeature(string $tenantId, string $feature): void {
		if ($this->isFeatureEnabled(tenantId: $tenantId, feature: $feature) === false) {
			throw new PortalException(
				Http::STATUS_NOT_FOUND,
				'featureNotEnabled',
				'Deze functie is niet beschikbaar.'
			);
		}
	}//end requireFeature()

	/**
	 * Whether MFA is enforced tenant-wide.
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return bool True when enforced.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function mfaEnforced(string $tenantId): bool {
		$config = $this->getConfig(tenantId: $tenantId);
		return $config !== null && ($config['mfaEnforced'] ?? false) === true;
	}//end mfaEnforced()

	/**
	 * The session TTL (hours) for a tenant.
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return int The TTL in hours.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function sessionTtlHours(string $tenantId): int {
		$config = $this->getConfig(tenantId: $tenantId);
		$ttl = (int)($config['sessionTtlHours'] ?? PortalSessionManager::DEFAULT_TTL_HOURS);
		if ($ttl > 0) {
			return $ttl;
		}

		return PortalSessionManager::DEFAULT_TTL_HOURS;
	}//end sessionTtlHours()

	/**
	 * Whether a request Origin is allowed to embed the widget for a tenant.
	 *
	 * @param string $tenantId The tenant id.
	 * @param string|null $origin The request Origin header.
	 *
	 * @return bool True when widget embedding from this origin is allowed.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function isWidgetOriginAllowed(string $tenantId, ?string $origin): bool {
		$config = $this->embedConfig(tenantId: $tenantId);
		$clean = trim((string)$origin);
		if ($config === null || $clean === '') {
			return false;
		}

		return $this->isListedOrigin(origin: rtrim($clean, '/'), allowed: ($config['widgetAllowedOrigins'] ?? []));
	}//end isWidgetOriginAllowed()

	/**
	 * A tenant's config when it lets its widget be embedded, else null.
	 *
	 * @param string $tenantId The tenant.
	 *
	 * @return array<string, mixed>|null The config, or null when there is none or embedding is off.
	 */
	private function embedConfig(string $tenantId): ?array {
		$config = $this->getConfig(tenantId: $tenantId);
		if ($config === null || ($config['widgetEmbedAllowed'] ?? false) !== true) {
			return null;
		}

		return $config;
	}//end embedConfig()

	/**
	 * Whether the origin is one of the allowed origins, ignoring a trailing slash.
	 *
	 * @param string $origin  The origin without trailing slash.
	 * @param mixed  $allowed The configured list of allowed origins.
	 *
	 * @return bool True when it is listed.
	 */
	private function isListedOrigin(string $origin, mixed $allowed): bool {
		return is_array($allowed) === true && in_array(
			$origin,
			array_map(
				static fn ($value): string => rtrim((string)$value, '/'),
				$allowed
			),
			true
		) === true;
	}//end isListedOrigin()

	/**
	 * Whether self-signup is allowed for a tenant.
	 *
	 * NOT AN ACTIVE GUARD — it has no callers, because the portal has no
	 * self-signup endpoint: no controller or service creates a
	 * `portalAccount` (`PortalAccountService` only closes existing accounts;
	 * `PortalAuthController` only authenticates them). It reads a real
	 * schema field (`register.d/40-portal.json`), so a tenant admin can set
	 * `selfSignupAllowed` and nothing consumes it.
	 *
	 * Kept rather than deleted because the flow is a plausible near-term
	 * feature on a live schema field — but it must not be mistaken for
	 * enforcement, and the fix for the gate-6 finding it raises is to BUILD
	 * the flow and call this from it, never to invent an account-creation
	 * endpoint just to give the predicate a caller. Tracked in pipelinq#764
	 * ("Decision needed: consume-or-remove the 7 dormant capabilities behind
	 * gate-6 and gate-57"), which carries the full per-finding evidence; see
	 * also the archived `2026-07-16-orphan-auth-remediation` change.
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return bool True when self-signup is allowed.
	 *
	 * @orphan-auth exclude reads a live schema field for a self-signup flow that is not built yet. The
	 * fix is to BUILD that flow and call this from it — never to invent an
	 * account-creation endpoint just to give the predicate a caller. Decision
	 * pending in pipelinq#764.
	 *
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function isSelfSignupAllowed(string $tenantId): bool {
		$config = $this->getConfig(tenantId: $tenantId);
		return $config !== null && ($config['selfSignupAllowed'] ?? false) === true;
	}//end isSelfSignupAllowed()

	/**
	 * Validate brand-colour contrast, throwing a 422 below AA.
	 *
	 * @param array<string, mixed> $config The config being saved.
	 *
	 * @return void
	 *
	 * @throws PortalException When contrast is insufficient.
	 */
	private function assertContrast(array $config): void {
		$primary = ($config['brandPrimaryColor'] ?? null);
		$background = ($config['brandBackgroundColor'] ?? '#FFFFFF');
		if ($primary === null || $primary === '') {
			return;
		}

		$ratio = $this->contrastRatio(primary: (string)$primary, background: (string)$background);

		if ($this->contrast->meetsAaStandard(ratio: $ratio) === false) {
			throw new PortalException(
				Http::STATUS_UNPROCESSABLE_ENTITY,
				'contrastRatioBelowMinimum',
				sprintf(
					'Kleurcontrast is onvoldoende (%s:1). Minimaal vereist: 4.5:1. Kies een donkerder of lichter kleur.',
					$ratio
				),
				['contrastRatio' => $ratio, 'requiredMinimum' => ContrastRatioCalculator::AA_MINIMUM]
			);
		}
	}//end assertContrast()

	/**
	 * The contrast ratio between two brand colours.
	 *
	 * @param string $primary    The primary colour.
	 * @param string $background The background colour.
	 *
	 * @return float The ratio.
	 *
	 * @throws PortalException When either colour is not a valid hex colour.
	 */
	private function contrastRatio(string $primary, string $background): float {
		try {
			return $this->contrast->calculate(color1: $primary, color2: $background);
		} catch (\InvalidArgumentException $e) {
			throw new PortalException(
				Http::STATUS_UNPROCESSABLE_ENTITY,
				'invalidColor',
				'Ongeldige kleurwaarde. Gebruik een hex-kleur zoals #21468B.'
			);
		}
	}//end contrastRatio()

	/**
	 * Default config for an unconfigured tenant.
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return array<string, mixed> The defaults.
	 */
	private function defaults(string $tenantId): array {
		return [
			'tenantId' => $tenantId,
			'displayName' => 'Klantportaal',
			'brandPrimaryColor' => '#21468B',
			'brandSecondaryColor' => '#FFFFFF',
			'brandBackgroundColor' => '#FFFFFF',
			'enabledFeatures' => ['invoices', 'contracts', 'orders', 'requests', 'documents', 'profile'],
			'b2bEnabled' => true,
			'b2cEnabled' => true,
		];
	}//end defaults()
}//end class
