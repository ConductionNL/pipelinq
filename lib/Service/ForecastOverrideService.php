<?php

/**
 * Pipelinq ForecastOverrideService.
 *
 * Validates and persists manager forecast overrides. The original (calculated)
 * amount and the creator are set server-side so a client can never forge them.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Support\ConfiguredObjectFind;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Manager-override lifecycle service.
 *
 * Overrides never touch the underlying deals; they are independent records the
 * {@see ForecastService::computeRollUp()} reads when applying overrides.
 *
 * @spec exclude forecast has no owning requirement. pipeline-insights defers its config
 *   scenario to admin-settings, which never grew one
 */
class ForecastOverrideService {
	use ResolvesRegister;
	use PayloadToArray;
	use InjectedObjectService;
	use ConfiguredObjectFind;

	/**
	 * The categories that may be overridden.
	 *
	 * @var array<int, string>
	 */
	public const OVERRIDE_CATEGORIES = ['commit', 'best_case'];

	/**
	 * Minimum characters required in an override reason.
	 *
	 * @var int
	 */
	public const REASON_MIN_LENGTH = 5;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param ForecastService $forecastService The forecast computation service.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ForecastService $forecastService,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Validate an override request payload.
	 *
	 * @param array<string, mixed> $payload The request payload.
	 *
	 * @return string|null An error message, or null when valid.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006-01
	 */
	public function validatePayload(array $payload): ?string {
		return ($this->identityRefusal(payload: $payload) ?? $this->choiceRefusal(payload: $payload) ?? $this->amountRefusal(payload: $payload));
	}//end validatePayload()

	/**
	 * The refusal for a missing period or override owner, or null.
	 *
	 * @param array<string, mixed> $payload The request payload.
	 *
	 * @return string|null An error message, or null when valid.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006-01
	 */
	private function identityRefusal(array $payload): ?string {
		if (trim((string)($payload['period_id'] ?? '')) === '') {
			return 'period_id is required.';
		}

		if (trim((string)($payload['override_owner_id'] ?? '')) === '') {
			return 'override_owner_id is required.';
		}

		return null;
	}//end identityRefusal()

	/**
	 * The refusal for an unknown level or category, or null.
	 *
	 * @param array<string, mixed> $payload The request payload.
	 *
	 * @return string|null An error message, or null when valid.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006-01
	 */
	private function choiceRefusal(array $payload): ?string {
		if (in_array((string)($payload['level'] ?? ''), ['rep', 'team', 'division'], true) === false) {
			return 'A valid level (rep, team, division) is required.';
		}

		if (in_array((string)($payload['category'] ?? ''), self::OVERRIDE_CATEGORIES, true) === false) {
			return 'A valid category (commit, best_case) is required.';
		}

		return null;
	}//end choiceRefusal()

	/**
	 * The refusal for a negative or non-numeric amount or a too-short reason, or null.
	 *
	 * @param array<string, mixed> $payload The request payload.
	 *
	 * @return string|null An error message, or null when valid.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006-01
	 */
	private function amountRefusal(array $payload): ?string {
		$amount = $payload['override_amount'] ?? null;
		if (is_numeric($amount) === false || (float)$amount < 0) {
			return 'override_amount must be a non-negative number.';
		}

		if (mb_strlen(trim((string)($payload['reason'] ?? ''))) < self::REASON_MIN_LENGTH) {
			return 'A reason of at least 5 characters is required.';
		}

		return null;
	}//end amountRefusal()

	/**
	 * Create and persist an override.
	 *
	 * The original (calculated) amount is resolved server-side from the current
	 * roll-up; created_by and created_at are server-set.
	 *
	 * @param array<string, mixed> $payload The validated request payload.
	 * @param string $managerId The acting manager UID.
	 *
	 * @return array<string, mixed> The created override data.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006-01
	 */
	public function createOverride(array $payload, string $managerId): array {
		$ownerId = (string)$payload['override_owner_id'];
		$original = $this->originalAmount(payload: $payload);

		$override = [
			'period_id' => (string)$payload['period_id'],
			'owner_id' => $managerId,
			'override_owner_id' => $ownerId,
			'level' => (string)$payload['level'],
			'category' => (string)$payload['category'],
			'override_amount' => (float)$payload['override_amount'],
			'original_amount' => $original,
			'reason' => trim((string)$payload['reason']),
			'created_by' => $managerId,
			'created_at' => (new DateTimeImmutable())->format('c'),
		];

		return $this->persist(override: $override);
	}//end createOverride()

	/**
	 * The calculated amount of the payload's category, from the current roll-up.
	 *
	 * @param array<string, mixed> $payload The validated request payload.
	 *
	 * @return float The calculated commit or best-case amount.
	 */
	private function originalAmount(array $payload): float {
		$rollUp = $this->forecastService->computeRollUp(
			ownerId: (string)$payload['override_owner_id'],
			periodId: (string)$payload['period_id'],
			level: (string)$payload['level']
		);
		$originalKey = 'original_best_case';
		if ((string)$payload['category'] === 'commit') {
			$originalKey = 'original_commit';
		}

		return (float)($rollUp[$originalKey] ?? 0);
	}//end originalAmount()

	/**
	 * Fetch an override by id.
	 *
	 * @param string $id The override UUID.
	 *
	 * @return array<string, mixed>|null The override data, or null.
	 * @spec exclude forecast has no owning requirement. pipeline-insights defers its config
	 *   scenario to admin-settings, which never grew one
	 */
	public function getOverride(string $id): ?array {
		return $this->findConfigured(ids: $this->config(), id: $id);
	}//end getOverride()

	/**
	 * Delete an override.
	 *
	 * @param string $id The override UUID.
	 *
	 * @return bool True when deleted.
	 * @spec exclude forecast has no owning requirement. pipeline-insights defers its config
	 *   scenario to admin-settings, which never grew one
	 */
	public function deleteOverride(string $id): bool {
		[$register, $schema] = $this->config();
		if ($register === '' || $schema === '' || $id === '') {
			return false;
		}

		try {
			return (bool)$this->getObjectService()->deleteObject(
				new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (\Throwable $e) {
			$this->logger->error('Pipelinq: failed to delete forecast override', ['exception' => $e->getMessage(), 'id' => $id]);
			return false;
		}
	}//end deleteOverride()

	/**
	 * Persist an override record.
	 *
	 * @param array<string, mixed> $override The override data.
	 *
	 * @return array<string, mixed> The saved override as an array.
	 */
	private function persist(array $override): array {
		[$register, $schema] = $this->config();
		if ($register === '' || $schema === '') {
			throw new RuntimeException('Forecast override schema is not configured.');
		}

		$saved = $this->getObjectService()->saveObject(
			object: $override,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		return $this->toArray(value: $saved);
	}//end persist()

	/**
	 * Resolve the register + override schema ids.
	 *
	 * Fails closed: '' on either id means "unconfigured", and every caller
	 * refuses the OpenRegister call on it. An empty id must never be handed to
	 * OpenRegister — ObjectService skips setRegister()/setSchema() for an empty
	 * value, so the query silently inherits whatever context an earlier call in
	 * the same request left on the shared service instance. The empty case is
	 * logged so an unprovisioned instance is visible rather than silent.
	 *
	 * @return array{0: string, 1: string} The [register, schema] ids, each ''
	 *                                     when unconfigured.
	 */
	private function config(): array {
		$registerId = $this->resolvedRegisterId();
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'forecastOverride_schema', '');
		if ($registerId === '' || $schemaId === '') {
			$this->logger->warning(
				'Pipelinq: register/forecastOverride_schema not configured; OpenRegister calls are refused, not run unscoped'
			);
		}

		return [$registerId, $schemaId];
	}//end config()
}//end class
