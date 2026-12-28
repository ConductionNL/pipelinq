<?php

/**
 * Pipelinq OptOutService.
 *
 * Manages geheimhouding / opt-out flags per BSN. Sources: BRP indicatieGeheim
 * (automatic from HaalCentraal response) or a medewerker (handmatige lokale-contact-opt-out).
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use OCA\Pipelinq\Service\Support\BsnHashRows;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Opt-out lookup + recording service.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006
 *
 * @SuppressWarnings(PHPMD.StaticAccess) BsnValidationService::hash() is a pure,
 *  side-effect-free hashing utility shared across BSN-handling services; injecting
 *  it as a collaborator would not change behaviour.
 */
class OptOutService implements OptOutServiceInterface {
	use ResolvesRegister;
	use SerialisedToArray;
	use InjectedObjectService;
	use BsnHashRows;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config.
	 * @param LoggerInterface $logger Logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Return true if an active OptOutVlag exists for the given raw BSN.
	 *
	 * @param string $rawBsn Raw BSN.
	 *
	 * @return bool True when an unexpired OptOutVlag exists.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
	 */
	public function hasOptOut(
		#[SensitiveParameter]
		string $rawBsn,
	): bool {
		return $this->getOptOut(rawBsn: $rawBsn) !== null;
	}//end hasOptOut()

	/**
	 * Fetch the OptOutVlag for a raw BSN (or null when none / all expired).
	 *
	 * @param string $rawBsn Raw BSN.
	 *
	 * @return array<string,mixed>|null Returns the array representation when active, else null.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
	 */
	public function getOptOut(
		#[SensitiveParameter]
		string $rawBsn,
	): ?array {
		try {
			$results = $this->rowsForBsn(rawBsn: $rawBsn);

			$today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
			foreach (($results ?? []) as $object) {
				$arr = $this->toArray(value: $object);
				if ($this->isActive(arr: $arr, today: $today) === true) {
					return $arr;
				}
			}
		} catch (Throwable $e) {
			$this->logger->error(
				'OptOut lookup failed',
				['error' => $e->getMessage()]
			);
		}//end try

		return null;
	}//end getOptOut()

	/**
	 * Record a geheimhouding flag derived from a BRP response (indicatieGeheim).
	 *
	 * Creates the flag at most once: re-firing only updates `notitie`.
	 *
	 * @param string $rawBsn Raw BSN (caller MUST not log it).
	 * @param string $indicationSecret Value of BRP's indicatieGeheim ("0" = none, "1" = present).
	 *
	 * @return bool True when an OptOutVlag was newly created / refreshed.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
	 */
	public function recordFromBrpResponse(
		#[SensitiveParameter]
		string $rawBsn,
		string $indicationSecret,
	): bool {
		if ($indicationSecret !== '1') {
			return false;
		}

		if ($this->hasOptOut(rawBsn: $rawBsn) === true) {
			return false;
		}

		try {
			[$register, $schema] = $this->config();
			$today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
			$object = [
				'bsnHash' => BsnValidationService::hash($rawBsn),
				'type' => 'confidentiality-municipality',
				'source' => 'BRP',
				'effectiveDate' => $today->format('Y-m-d'),
				'limited' => ['commerciele-derden', 'kerkgenootschappen', 'derdeportalen'],
			];
			$this->getObjectService()->saveObject(
				object: $object,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
			return true;
		} catch (Throwable $e) {
			$this->logger->error(
				'OptOut record from BRP response failed',
				['error' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end recordFromBrpResponse()

	/**
	 * Manually register a local opt-out (medewerker has captured a citizen request).
	 *
	 * @param string $rawBsn Raw BSN.
	 * @param string $actor The user UID who registered it.
	 * @param string|null $note Optional free-text explanation.
	 *
	 * @return bool True on success.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-02
	 */
	public function recordLocalOptOut(
		#[SensitiveParameter]
		string $rawBsn,
		string $actor,
		?string $note = null,
	): bool {
		try {
			[$register, $schema] = $this->config();
			$today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
			$object = [
				'bsnHash' => BsnValidationService::hash($rawBsn),
				'type' => 'local-contact-opt-out',
				'source' => 'local',
				'effectiveDate' => $today->format('Y-m-d'),
				'limited' => ['commerciele-derden'],
				'localEnteredBy' => $actor,
				'note' => $note,
			];
			$object = array_filter($object, static fn ($v) => $v !== null);
			$this->getObjectService()->saveObject(
				object: $object,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
			return true;
		} catch (Throwable $e) {
			$this->logger->error(
				'OptOut local record failed',
				['error' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end recordLocalOptOut()

	/**
	 * The restrictions of every opt-out flag active today for a BSN hash.
	 *
	 * @param string $bsnHash The SHA-256 hash of the BSN.
	 *
	 * @return list<string> The restrictions, each once.
	 *
	 * @throws RuntimeException When the flags cannot be read.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
	 */
	public function restrictionsForHash(string $bsnHash): array {
		$today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$restrictions = [];
		foreach ($this->flagsForHash(bsnHash: $bsnHash) as $object) {
			$arr = $this->toArray(value: $object);
			if ($this->isActive(arr: $arr, today: $today) === true) {
				$restrictions = [...$restrictions, ...array_map('strval', (array) ($arr['limited'] ?? []))];
			}
		}

		return array_values(array_unique($restrictions));
	}//end restrictionsForHash()

	/**
	 * The stored opt-out flags for a BSN hash; none for an empty hash or an unconfigured schema.
	 *
	 * @param string $bsnHash The SHA-256 hash of the BSN.
	 *
	 * @return iterable<mixed> The flags.
	 *
	 * @throws RuntimeException When the flags cannot be read.
	 */
	private function flagsForHash(string $bsnHash): iterable {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'optOutVlag_schema', '');
		if ($bsnHash === '' || $schema === '') {
			return [];
		}

		$filters = ['bsnHash' => $bsnHash, 'register' => $this->resolvedRegisterId(), 'schema' => $schema];
		try {
			return ($this->getObjectService()->findAll(config: ['filters' => $filters]) ?? []);
		} catch (Throwable $e) {
			$this->logger->error('OptOut restriction lookup failed', ['error' => $e->getMessage()]);
			throw new RuntimeException('The opt-out flags could not be read.', 0, $e);
		}
	}//end flagsForHash()

	/**
	 * Returns true when the opt-out is active today (ingangsdatum <= today <= einddatum-or-null).
	 *
	 * @param array<string,mixed> $arr Opt-out object as array.
	 * @param DateTimeImmutable $today Today's UTC date.
	 *
	 * @return bool
	 */
	private function isActive(array $arr, DateTimeImmutable $today): bool {
		$ingang = (string)($arr['effectiveDate'] ?? '');
		$endDate = $arr['endDate'] ?? null;
		if ($this->hasStarted(ingang: $ingang, today: $today) === false) {
			return false;
		}

		return $this->hasNotEnded(endDate: $endDate, today: $today);
	}//end isActive()

	/**
	 * Whether a readable effective date has been reached.
	 *
	 * @param string            $ingang The effective date.
	 * @param DateTimeImmutable $today  Today's UTC date.
	 *
	 * @return bool
	 */
	private function hasStarted(string $ingang, DateTimeImmutable $today): bool {
		if ($ingang === '') {
			return false;
		}

		try {
			$ingangDt = new DateTimeImmutable($ingang, new DateTimeZone('UTC'));
		} catch (Throwable $e) {
			return false;
		}

		if ($ingangDt > $today) {
			return false;
		}

		return true;
	}//end hasStarted()

	/**
	 * Whether the end date, if any, has not passed; an unreadable end date never ends.
	 *
	 * @param mixed             $endDate The end date, or null.
	 * @param DateTimeImmutable $today   Today's UTC date.
	 *
	 * @return bool
	 */
	private function hasNotEnded(mixed $endDate, DateTimeImmutable $today): bool {
		if ($endDate !== null && $endDate !== '') {
			try {
				$endDt = new DateTimeImmutable((string)$endDate, new DateTimeZone('UTC'));
			} catch (Throwable $e) {
				return true;
			}

			if ($today > $endDt) {
				return false;
			}
		}

		return true;
	}//end hasNotEnded()

	/**
	 * Resolve the [register, schema] pair.
	 *
	 * @return array{0: string, 1: string}
	 *
	 * @throws RuntimeException If misconfigured.
	 */
	private function config(): array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'optOutVlag_schema', '');
		if ($register === '' || $schema === '') {
			throw new RuntimeException('optOutVlag register/schema not configured.');
		}

		return [$register, $schema];
	}//end config()
}//end class
