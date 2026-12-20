<?php

/**
 * Pipelinq RelationshipTypes.
 *
 * The relationship types pipelinq ships, each with its reciprocal and the
 * party kind it accepts at each end. A relationship row reads "fromContact is
 * <type> of toContact" (contact-relationship-mapping: "werkgever from Gemeente
 * Utrecht to Jan"), so `from` is the kind of the party the type describes and
 * `to` the kind of the other end. Kinds use the fleet's identity shapes
 * (party-kind-registry): `naturalPerson` and `organization`.
 *
 * An admin may replace the list (CONFIG_KEY, Relatietypen on the admin page's
 * Algemeen tab). A type not listed (a free-text type such as "Eigenaar van" in an
 * example set, or a CRM role on a lead) declares no kinds, so nothing about
 * its ends is refused.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Relationship
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Relationship;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * The shipped relationship types with their reciprocal and end kinds.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
 */
class RelationshipTypes {

	public const PERSON = 'naturalPerson';

	public const ORGANIZATION = 'organization';

	/**
	 * The app-config key that holds the types an admin configured, as a JSON
	 * list; empty means the shipped types below.
	 */
	public const CONFIG_KEY = 'relationship_types';

	/**
	 * Type => [inverse, category, kind of the from end, kind of the to end].
	 *
	 * Mirrors DEFAULT_RELATIONSHIP_TYPES in src/components/ContactRelationships.vue.
	 *
	 * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private const TYPES = [
		'partner' => ['partner', 'Familie', self::PERSON, self::PERSON],
		'ouder' => ['kind', 'Familie', self::PERSON, self::PERSON],
		'kind' => ['ouder', 'Familie', self::PERSON, self::PERSON],
		'broer/zus' => ['broer/zus', 'Familie', self::PERSON, self::PERSON],
		'werkgever' => ['werknemer', 'Professioneel', self::ORGANIZATION, self::PERSON],
		'werknemer' => ['werkgever', 'Professioneel', self::PERSON, self::ORGANIZATION],
		'collega' => ['collega', 'Professioneel', self::PERSON, self::PERSON],
		'contactpersoon' => ['organisatie', 'Professioneel', self::PERSON, self::ORGANIZATION],
		'organisatie' => ['contactpersoon', 'Professioneel', self::ORGANIZATION, self::PERSON],
		'moederorganisatie' => ['dochterorganisatie', 'Organisatie', self::ORGANIZATION, self::ORGANIZATION],
		'dochterorganisatie' => ['moederorganisatie', 'Organisatie', self::ORGANIZATION, self::ORGANIZATION],
		'mentor' => ['mentee', 'Professioneel', self::PERSON, self::PERSON],
		'mentee' => ['mentor', 'Professioneel', self::PERSON, self::PERSON],
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig|null $appConfig Reads the configured types; null reads the shipped ones.
	 */
	public function __construct(
		private readonly ?IAppConfig $appConfig=null,
	) {
	}//end __construct()

	/**
	 * Read a configured list into type => [inverse, category, from kind, to kind].
	 *
	 * An entry without a `value` makes the whole list malformed. A kind that
	 * is not `naturalPerson` or `organization` is stored as '' (no kind).
	 *
	 * @param string $raw The JSON list as stored.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>|null Null when malformed or empty.
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
	 */
	public static function parse(string $raw): ?array {
		$list = json_decode($raw, true);
		if (is_array($list) === false || $list === [] || array_is_list($list) === false) {
			return null;
		}

		$types = [];
		foreach ($list as $entry) {
			$row = self::rowOf(entry: $entry);
			if ($row === null) {
				return null;
			}

			$types[$row[0]] = $row[1];
		}

		return $types;
	}//end parse()

	/**
	 * Read one stored entry into its value and its [inverse, category, from, to] row.
	 *
	 * @param mixed $entry One decoded list entry.
	 *
	 * @return array{0: string, 1: array{0: string, 1: string, 2: string, 3: string}}|null Null when malformed.
	 */
	private static function rowOf(mixed $entry): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$value = trim((string) ($entry['value'] ?? ''));
		if ($value === '') {
			return null;
		}

		return [$value, self::typeRow(entry: $entry, value: $value)];
	}//end rowOf()

	/**
	 * The [inverse, category, from, to] row of one entry; the inverse defaults to the value.
	 *
	 * @param array<string, mixed> $entry The decoded entry.
	 * @param string               $value Its trimmed value.
	 *
	 * @return array{0: string, 1: string, 2: string, 3: string}
	 */
	private static function typeRow(array $entry, string $value): array {
		$inverse = trim((string) ($entry['inverse'] ?? ''));
		if ($inverse === '') {
			$inverse = $value;
		}

		return [
			$inverse,
			(string) ($entry['category'] ?? ''),
			self::kindOf(value: $entry['from'] ?? ''),
			self::kindOf(value: $entry['to'] ?? ''),
		];
	}//end typeRow()

	/**
	 * Whether a value may be stored under CONFIG_KEY: empty, or a well-formed list.
	 *
	 * @param string $raw The value to store.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
	 */
	public static function isStorable(string $raw): bool {
		return trim($raw) === '' || self::parse(raw: $raw) !== null;
	}//end isStorable()

	/**
	 * A party kind, or '' when the value names none.
	 *
	 * @param mixed $value The stored kind.
	 *
	 * @return string
	 */
	private static function kindOf(mixed $value): string {
		if ($value === self::PERSON || $value === self::ORGANIZATION) {
			return $value;
		}

		return '';
	}//end kindOf()

	/**
	 * The types in force: the configured list, else the shipped one.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private function types(): array {
		if ($this->appConfig === null) {
			return self::TYPES;
		}

		$raw = $this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '');
		return (self::parse(raw: $raw) ?? self::TYPES);
	}//end types()

	/**
	 * The kinds a type accepts at its ends, or null when it declares none.
	 *
	 * @param string $type The relationship type.
	 *
	 * @return array{from: string, to: string}|null
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
	 */
	public function endKinds(string $type): ?array {
		$known = $this->types()[$type] ?? null;
		if ($known === null || $known[2] === '' || $known[3] === '') {
			return null;
		}

		return ['from' => $known[2], 'to' => $known[3]];
	}//end endKinds()

	/**
	 * The reciprocal of a type; an unknown type is its own reciprocal.
	 *
	 * @param string $type The relationship type.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
	 */
	public function inverseOf(string $type): string {
		return ($this->types()[$type][0] ?? $type);
	}//end inverseOf()
}//end class
