<?php

/**
 * Pipelinq ElsewhereResolver.
 *
 * Finds the rows of other apps that belong to a caller, through OpenRegister's identifier match.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Calls
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/kcc-agent-panel/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Calls;

use OCA\Pipelinq\AppInfo\Application;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The "Elsewhere" matches of a mirrored call: rows of another app's schema that
 * implements a requester or customer and carries one of the caller's numbers.
 *
 * Pipelinq never reads another app's personal-data field. It hands the number
 * to OpenRegister's identifier match (decision 29 Nov 2026, option (a)), which
 * matches on the property the owning schema annotated with
 * `x-openregister-identifier` and answers only where the row lives and its
 * name. Without that seam (an older OpenRegister) there are no matches.
 *
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */
class ElsewhereResolver {
	/**
	 * OpenRegister's identifier match contract, looked up at run time.
	 */
	private const SEAM = 'OCA\\OpenRegister\\Contract\\IdentifierMatchInterface';

	/**
	 * The semantic kinds a caller's row elsewhere implements.
	 */
	public const KINDS = [
		'https://openregister.app/ns#Requester',
		'https://openregister.app/ns#Customer',
	];

	/**
	 * Klantinteracties `codeSoortObjectId` values per identifier kind.
	 */
	private const SOORT = [
		'bsn' => 'bsn',
		'kvk' => 'kvk',
		'kvk_nummer' => 'kvk',
		'kvknummer' => 'kvk',
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Finds OpenRegister's identifier match at run time.
	 * @param LoggerInterface $logger Logger. A caller's number MUST NOT be written here.
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The rows elsewhere that carry the caller's phone number or one of the identifiers integriq resolved.
	 *
	 * @param string $e164 The caller's number in E.164, or '' when withheld.
	 * @param array<int, array{kind: string, value: string}> $identifiers The caller's BSN/KVK numbers.
	 *
	 * @return array<int, array{app: string, register: string, schema: string, id: string, name: string}>
	 *
	 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	public function elsewhere(string $e164, array $identifiers): array {
		$asked = $identifiers;
		if ($e164 !== '') {
			$asked[] = ['kind' => 'phone', 'value' => $e164];
		}

		$seam = $this->seam();
		if ($seam === null || $asked === []) {
			return [];
		}

		$matches = [];
		foreach ($asked as $identifier) {
			foreach ($this->match(seam: $seam, identifier: $identifier) as $match) {
				$matches[$match['app'] . '/' . $match['id']] = $match;
			}
		}

		return array_slice(array_values($matches), 0, MirroredCallRow::MAX_MATCHES);
	}//end elsewhere()

	/**
	 * The BSN and KVK numbers of the party integriq resolved, without the party itself.
	 *
	 * Reads Klantinteracties `partijIdentificatoren`, nested
	 * (`partijIdentificator.codeSoortObjectId` / `objectId`) or flat. An entry
	 * without a kind counts by its shape: nine digits is a BSN, eight a KVK
	 * number. Anything else is not asked for.
	 *
	 * @param mixed $caller The resolved party, or null.
	 *
	 * @return array<int, array{kind: string, value: string}>
	 *
	 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	public static function identifiersOf(mixed $caller): array {
		$entries = is_array($caller) === true ? ($caller['partijIdentificatoren'] ?? []) : [];
		if (is_array($entries) === false) {
			return [];
		}

		$found = [];
		foreach ($entries as $entry) {
			$identifier = self::identifierOf(entry: $entry);
			if ($identifier !== null) {
				$found[$identifier['kind'] . ':' . $identifier['value']] = $identifier;
			}
		}

		return array_values($found);
	}//end identifiersOf()

	/**
	 * One identifier of a `partijIdentificatoren` entry, or null.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return array{kind: string, value: string}|null
	 */
	private static function identifierOf(mixed $entry): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$inner = is_array($entry['partijIdentificator'] ?? null) === true ? $entry['partijIdentificator'] : $entry;
		$value = $inner['objectId'] ?? null;
		if (is_string($value) === false || preg_match('/^[0-9]{8,9}$/', $value) !== 1) {
			return null;
		}

		$kind = self::kindOf(soort: ($inner['codeSoortObjectId'] ?? ''), value: $value);
		if ($kind === null) {
			return null;
		}

		return ['kind' => $kind, 'value' => $value];
	}//end identifierOf()

	/**
	 * The identifier kind of a `codeSoortObjectId`, or by the value's shape when it names none.
	 *
	 * @param mixed $soort The `codeSoortObjectId`.
	 * @param string $value The digits.
	 *
	 * @return string|null bsn, kvk, or null for a kind pipelinq does not ask for.
	 */
	private static function kindOf(mixed $soort, string $value): ?string {
		$soort = is_string($soort) === true ? strtolower(trim($soort)) : '';
		if ($soort !== '') {
			return self::SOORT[$soort] ?? null;
		}

		return strlen($value) === 9 ? 'bsn' : 'kvk';
	}//end kindOf()

	/**
	 * The matches of one identifier, pipelinq's own rows left out (those are "In pipelinq").
	 *
	 * @param object $seam OpenRegister's identifier match.
	 * @param array{kind: string, value: string} $identifier The identifier.
	 *
	 * @return array<int, array{app: string, register: string, schema: string, id: string, name: string}>
	 */
	private function match(object $seam, array $identifier): array {
		try {
			$rows = $seam->findByIdentifier($identifier['kind'], $identifier['value'], self::KINDS);
		} catch (Throwable $e) {
			$this->logger->warning('ElsewhereResolver: the identifier match failed', ['kind' => $identifier['kind'], 'exception' => $e->getMessage()]);
			return [];
		}

		$matches = [];
		foreach ((array)$rows as $row) {
			$match = self::matchOf(row: $row);
			if ($match !== null && $match['app'] !== Application::APP_ID) {
				$matches[] = $match;
			}
		}

		return $matches;
	}//end match()

	/**
	 * A match inside the mirroredCall schema's bounds, or null when it names no app or id.
	 *
	 * @param mixed $row One answer of the identifier match.
	 *
	 * @return array{app: string, register: string, schema: string, id: string, name: string}|null
	 */
	private static function matchOf(mixed $row): ?array {
		if (is_array($row) === false) {
			return null;
		}

		$match = [
			'app' => self::bounded(value: ($row['app'] ?? ''), max: 64),
			'register' => self::bounded(value: ($row['register'] ?? ''), max: MirroredCallRow::MAX_TEXT),
			'schema' => self::bounded(value: ($row['schema'] ?? ''), max: MirroredCallRow::MAX_TEXT),
			'id' => self::bounded(value: ($row['id'] ?? ''), max: MirroredCallRow::MAX_TEXT),
			'name' => self::bounded(value: ($row['displayName'] ?? ''), max: MirroredCallRow::MAX_TEXT),
		];
		if ($match['app'] === '' || $match['id'] === '') {
			return null;
		}

		return $match;
	}//end matchOf()

	/**
	 * One line of text, without control characters, cut to the schema's bound.
	 *
	 * @param mixed $value The value.
	 * @param int $max The bound.
	 *
	 * @return string
	 */
	private static function bounded(mixed $value, int $max): string {
		if (is_string($value) === false) {
			return '';
		}

		return mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', '', $value)), 0, $max);
	}//end bounded()

	/**
	 * OpenRegister's identifier match, or null when this OpenRegister has none.
	 *
	 * @return object|null
	 */
	private function seam(): ?object {
		if (interface_exists(self::SEAM) === false || $this->container->has(self::SEAM) === false) {
			return null;
		}

		try {
			$seam = $this->container->get(self::SEAM);
		} catch (Throwable $e) {
			$this->logger->warning('ElsewhereResolver: the identifier match is not available', ['exception' => $e->getMessage()]);
			return null;
		}

		return (is_object($seam) === true && method_exists($seam, 'findByIdentifier') === true) ? $seam : null;
	}//end seam()
}//end class
