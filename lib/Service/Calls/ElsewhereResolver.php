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
 * @spec openspec/changes/archive/2026-12-04-kcc-agent-panel/tasks.md#task-1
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
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */
class ElsewhereResolver {
	/**
	 * OpenRegister's identifier match contract, looked up at run time.
	 */
	private const SEAM = 'OCA\\OpenRegister\\Contract\\IdentifierMatchInterface';

	/**
	 * The longest page url kept, the mirroredCall schema's bound.
	 */
	private const MAX_URL = 512;

	/**
	 * The semantic kinds a caller's row elsewhere implements.
	 */
	public const KINDS = [
		'https://openregister.app/ns#Requester',
		'https://openregister.app/ns#Customer',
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
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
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
	 * The matches of one identifier, pipelinq's own rows left out (those are "In pipelinq").
	 *
	 * @param object $seam OpenRegister's identifier match.
	 * @param array{kind: string, value: string} $identifier The identifier.
	 *
	 * @return array<int, array{app: string, register: string, schema: string, id: string, name: string}>
	 */
	private function match(object $seam, array $identifier): array {
		try {
			// The app id lets OpenRegister log a match on a reveal-only identifier (a BSN) against pipelinq.
			$rows = $seam->findByIdentifier($identifier['kind'], $identifier['value'], self::KINDS, Application::APP_ID);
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
	 * @return array{app: string, register: string, schema: string, id: string, name: string, url?: string}|null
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

		$url = self::pageOf(value: ($row['url'] ?? ''));
		if ($url !== '') {
			$match['url'] = $url;
		}

		return $match;
	}//end matchOf()

	/**
	 * The owning app's page as OpenRegister answered it: a path on this
	 * instance, '' for anything else (another host, a scheme, control characters).
	 *
	 * @param mixed $value The answered url.
	 *
	 * @return string
	 */
	private static function pageOf(mixed $value): string {
		if (is_string($value) === false || mb_strlen($value) > self::MAX_URL
			|| preg_match('#^/[^/\\\\]#', $value) !== 1 || preg_match('/[\x00-\x20\x7F]/', $value) !== 0
		) {
			return '';
		}

		return $value;
	}//end pageOf()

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

		$clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $value);
		if (is_string($clean) === false) {
			return '';
		}

		return mb_substr(trim($clean), 0, $max);
	}//end bounded()

	/**
	 * OpenRegister's identifier match, or null when this OpenRegister has none.
	 *
	 * @return object|null
	 */
	private function seam(): ?object {
		if (interface_exists(self::SEAM) === false) {
			return null;
		}

		// Pipelinq's own container answers has() false for another app's
		// service, while get() resolves it through the server container.
		try {
			$seam = $this->container->get(self::SEAM);
		} catch (Throwable $e) {
			$this->logger->warning('ElsewhereResolver: the identifier match is not available', ['exception' => $e->getMessage()]);
			return null;
		}

		if (is_object($seam) === false || method_exists($seam, 'findByIdentifier') === false) {
			return null;
		}

		return $seam;
	}//end seam()
}//end class
