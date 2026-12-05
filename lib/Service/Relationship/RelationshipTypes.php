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
 * A type not listed here (a free-text type such as "Eigenaar van" in an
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

/**
 * The shipped relationship types with their reciprocal and end kinds.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
 */
class RelationshipTypes {

	public const PERSON = 'naturalPerson';

	public const ORGANIZATION = 'organization';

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
	 * The kinds a type accepts at its ends, or null when it declares none.
	 *
	 * @param string $type The relationship type.
	 *
	 * @return array{from: string, to: string}|null
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
	 */
	public function endKinds(string $type): ?array {
		$known = self::TYPES[$type] ?? null;
		if ($known === null) {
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
		return (self::TYPES[$type][0] ?? $type);
	}//end inverseOf()
}//end class
