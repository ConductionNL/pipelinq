/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The relationship types as configuration: the shipped list, parsing a
 * stored one, the admin table's pairs and adding, relabelling and removing
 * a pair.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import {
	addRelationshipPair,
	betweenOf,
	DEFAULT_RELATIONSHIP_TYPES,
	pairProblem,
	parseRelationshipTypes,
	relabelRelationshipPair,
	relationshipTypePairs,
	removeRelationshipPair,
	serialiseRelationshipTypes,
} from '../../src/services/relationshipTypes.js'

describe('relationship types', () => {
	it('reads an empty, malformed or valueless list as the shipped types', () => {
		for (const raw of [
			'',
			null,
			undefined,
			'nope',
			'[]',
			'{"value":"x"}',
			'[{"label":"x"}]',
		]) {
			expect(parseRelationshipTypes(raw).map((t) => t.value)).toEqual(
				DEFAULT_RELATIONSHIP_TYPES.map((t) => t.value),
			)
		}
	})

	it('ships the same types, inverses and end kinds as the server', () => {
		const php = readFileSync(
			'lib/Service/Relationship/RelationshipTypes.php',
			'utf8',
		)
		const kind = { PERSON: 'naturalPerson', ORGANIZATION: 'organization' }
		const rows = [
			...php.matchAll(
				/'([^']+)' => \['([^']+)', '([^']+)', self::(PERSON|ORGANIZATION), self::(PERSON|ORGANIZATION)\]/g,
			),
		]
		expect(rows.map((r) => [r[1], r[2], kind[r[4]], kind[r[5]]])).toEqual(
			DEFAULT_RELATIONSHIP_TYPES.map((t) => [
				t.value,
				t.inverse,
				t.from,
				t.to,
			]),
		)
	})

	it('lists one row per pair with what it connects', () => {
		const pairs = relationshipTypePairs(parseRelationshipTypes(''))
		expect(
			pairs.map((p) => [p.type.value, p.inverse.value, betweenOf(p.type)]),
		).toEqual([
			['partner', 'partner', 'person-person'],
			['ouder', 'kind', 'person-person'],
			['broer/zus', 'broer/zus', 'person-person'],
			['werkgever', 'werknemer', 'person-organization'],
			['collega', 'collega', 'person-person'],
			['contactpersoon', 'organisatie', 'person-organization'],
			['moederorganisatie', 'dochterorganisatie', 'organization-organization'],
			['mentor', 'mentee', 'person-person'],
		])
	})

	it('adds a pair with swapped ends, and a symmetric type once', () => {
		let types = parseRelationshipTypes('')
		types = addRelationshipPair(types, {
			label: 'Adviseur van',
			inverseLabel: 'Klant van',
			between: 'person-organization',
		})
		types = addRelationshipPair(types, {
			label: 'Buur',
			inverseLabel: '',
			between: 'person-person',
		})
		const added = types.slice(-3)
		expect(added).toEqual([
			{
				value: 'adviseur van',
				inverse: 'klant van',
				category: 'Eigen',
				label: 'Adviseur van',
				symmetric: false,
				from: 'naturalPerson',
				to: 'organization',
			},
			{
				value: 'klant van',
				inverse: 'adviseur van',
				category: 'Eigen',
				label: 'Klant van',
				symmetric: false,
				from: 'organization',
				to: 'naturalPerson',
			},
			{
				value: 'buur',
				inverse: 'buur',
				category: 'Eigen',
				label: 'Buur',
				symmetric: true,
				from: 'naturalPerson',
				to: 'naturalPerson',
			},
		])
		const round = parseRelationshipTypes(serialiseRelationshipTypes(types))
		expect(round).toEqual(types)
	})

	it('refuses an empty name, a name in use and no Tussen', () => {
		const types = parseRelationshipTypes('')
		expect(pairProblem(types, { label: ' ', between: 'person-person' })).toBe(
			'empty',
		)
		expect(
			pairProblem(types, { label: 'Mentor', between: 'person-person' }),
		).toBe('exists')
		expect(
			pairProblem(types, {
				label: 'Coach',
				inverseLabel: 'kind',
				between: 'person-person',
			}),
		).toBe('exists')
		expect(pairProblem(types, { label: 'Coach', between: 'x' })).toBe('between')
		expect(
			pairProblem(types, {
				label: 'Coach',
				inverseLabel: 'Coachee',
				between: 'person-person',
			}),
		).toBeNull()
	})

	it('relabels both sides and keeps the identifiers', () => {
		const types = relabelRelationshipPair(parseRelationshipTypes(''), 'mentor', {
			label: 'Coach',
			inverseLabel: 'Coachee',
		})
		expect(types.find((t) => t.value === 'mentor').label).toBe('Coach')
		expect(types.find((t) => t.value === 'mentee').label).toBe('Coachee')
	})

	it('removes a pair with its inverse', () => {
		const types = removeRelationshipPair(parseRelationshipTypes(''), 'ouder')
		expect(types.some((t) => t.value === 'ouder' || t.value === 'kind')).toBe(
			false,
		)
		expect(types).toHaveLength(DEFAULT_RELATIONSHIP_TYPES.length - 2)
	})
})
