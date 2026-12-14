// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The relationship types: the shipped list, the list an admin configured
 * (app config `relationship_types`, a JSON list; empty = shipped), and the
 * pair operations the Relatietypen admin section performs.
 *
 * Mirrors lib/Service/Relationship/RelationshipTypes.php, which reads the
 * same configured list for the server's end-kind check.
 *
 * Imports nothing, so it runs in the node test environment.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
 */

/** The app-config key that holds the configured list. */
export const CONFIG_KEY = 'relationship_types'

/** A natural person at one end. */
export const PERSON = 'naturalPerson'

/** An organisation at one end. */
export const ORGANIZATION = 'organization'

/** The category a type added by an admin gets. */
export const CUSTOM_CATEGORY = 'Eigen'

/**
 * What a pair may connect, as the board's Tussen column names it.
 *
 * @type {Array<{id: string, from: string, to: string, label: string}>}
 */
export const BETWEEN_OPTIONS = Object.freeze([
	{ id: 'person-person', from: PERSON, to: PERSON, label: 'Person and person' },
	{
		id: 'person-organization',
		from: PERSON,
		to: ORGANIZATION,
		label: 'Person and organisation',
	},
	{
		id: 'organization-organization',
		from: ORGANIZATION,
		to: ORGANIZATION,
		label: 'Organisation and organisation',
	},
])

/**
 * The shipped types, used while nothing is configured.
 *
 * @type {ReadonlyArray<{value: string, inverse: string, category: string, label: string, symmetric: boolean, from: string, to: string}>}
 */
export const DEFAULT_RELATIONSHIP_TYPES = Object.freeze([
	{
		value: 'partner',
		inverse: 'partner',
		category: 'Familie',
		label: 'Partner',
		symmetric: true,
		from: PERSON,
		to: PERSON,
	},
	{
		value: 'ouder',
		inverse: 'kind',
		category: 'Familie',
		label: 'Ouder',
		symmetric: false,
		from: PERSON,
		to: PERSON,
	},
	{
		value: 'kind',
		inverse: 'ouder',
		category: 'Familie',
		label: 'Kind',
		symmetric: false,
		from: PERSON,
		to: PERSON,
	},
	{
		value: 'broer/zus',
		inverse: 'broer/zus',
		category: 'Familie',
		label: 'Broer/Zus',
		symmetric: true,
		from: PERSON,
		to: PERSON,
	},
	{
		value: 'werkgever',
		inverse: 'werknemer',
		category: 'Professioneel',
		label: 'Werkgever',
		symmetric: false,
		from: ORGANIZATION,
		to: PERSON,
	},
	{
		value: 'werknemer',
		inverse: 'werkgever',
		category: 'Professioneel',
		label: 'Werknemer',
		symmetric: false,
		from: PERSON,
		to: ORGANIZATION,
	},
	{
		value: 'collega',
		inverse: 'collega',
		category: 'Professioneel',
		label: 'Collega',
		symmetric: true,
		from: PERSON,
		to: PERSON,
	},
	{
		value: 'contactpersoon',
		inverse: 'organisatie',
		category: 'Professioneel',
		label: 'Contactpersoon',
		symmetric: false,
		from: PERSON,
		to: ORGANIZATION,
	},
	{
		value: 'organisatie',
		inverse: 'contactpersoon',
		category: 'Professioneel',
		label: 'Organisatie',
		symmetric: false,
		from: ORGANIZATION,
		to: PERSON,
	},
	{
		value: 'moederorganisatie',
		inverse: 'dochterorganisatie',
		category: 'Organisatie',
		label: 'Moederorganisatie',
		symmetric: false,
		from: ORGANIZATION,
		to: ORGANIZATION,
	},
	{
		value: 'dochterorganisatie',
		inverse: 'moederorganisatie',
		category: 'Organisatie',
		label: 'Dochterorganisatie',
		symmetric: false,
		from: ORGANIZATION,
		to: ORGANIZATION,
	},
	{
		value: 'mentor',
		inverse: 'mentee',
		category: 'Professioneel',
		label: 'Mentor',
		symmetric: false,
		from: PERSON,
		to: PERSON,
	},
	{
		value: 'mentee',
		inverse: 'mentor',
		category: 'Professioneel',
		label: 'Mentee',
		symmetric: false,
		from: PERSON,
		to: PERSON,
	},
])

/**
 * Read a stored list. An empty, malformed or non-list value, or one with an
 * entry without a value, reads as the shipped types (the server refuses to
 * store such a value; this guards a hand-edited one).
 *
 * @param {(string|Array|null|undefined)} raw The stored value.
 * @return {Array<object>} The types in force, each with a label.
 */
export function parseRelationshipTypes(raw) {
	let list = raw
	if (typeof raw === 'string') {
		if (raw.trim() === '') {
			return DEFAULT_RELATIONSHIP_TYPES.map((type) => ({ ...type }))
		}
		try {
			list = JSON.parse(raw)
		} catch {
			list = null
		}
	}
	const valid =
		Array.isArray(list)
		&& list.length > 0
		&& list.every(
			(type) =>
				type && typeof type.value === 'string' && type.value.trim() !== '',
		)
	if (!valid) {
		return DEFAULT_RELATIONSHIP_TYPES.map((type) => ({ ...type }))
	}
	return list.map((type) => {
		const value = type.value.trim()
		const inverse = (type.inverse || '').trim() || value
		return {
			value,
			inverse,
			category: type.category || '',
			label: (type.label || '').trim() || value,
			symmetric: inverse === value,
			from: type.from || '',
			to: type.to || '',
		}
	})
}

/**
 * The list as it is stored.
 *
 * @param {Array<object>} types The types.
 * @return {string} JSON.
 */
export function serialiseRelationshipTypes(types) {
	return JSON.stringify(
		types.map(({ value, inverse, category, label, symmetric, from, to }) => ({
			value,
			inverse,
			category,
			label,
			symmetric: !!symmetric,
			from,
			to,
		})),
	)
}

/**
 * The Tussen option a type's ends match, or null when it declares none.
 *
 * @param {{from: string, to: string}} type The type.
 * @return {string|null} A BETWEEN_OPTIONS id.
 */
export function betweenOf(type) {
	const match = BETWEEN_OPTIONS.find(
		(option) =>
			(option.from === type.from && option.to === type.to)
			|| (option.from === type.to && option.to === type.from),
	)
	return match ? match.id : null
}

/**
 * The types as the admin table lists them: one row per pair, the type
 * first and its inverse beside it; a symmetric type is its own inverse.
 *
 * @param {Array<object>} types The types.
 * @return {Array<{type: object, inverse: object}>}
 */
export function relationshipTypePairs(types) {
	const seen = new Set()
	const pairs = []
	for (const type of types) {
		if (seen.has(type.value)) continue
		seen.add(type.value)
		const inverse = types.find((other) => other.value === type.inverse) || type
		seen.add(inverse.value)
		pairs.push({ type, inverse })
	}
	return pairs
}

/**
 * Why a new pair cannot be added, or null when it can.
 *
 * @param {Array<object>} types The types.
 * @param {{label: string, inverseLabel: string, between: string}} draft The add row.
 * @return {('empty'|'exists'|'between')|null}
 */
export function pairProblem(types, draft) {
	const value = (draft.label || '').trim().toLowerCase()
	const inverse = (draft.inverseLabel || '').trim().toLowerCase() || value
	if (value === '') return 'empty'
	if (!BETWEEN_OPTIONS.some((option) => option.id === draft.between))
		return 'between'
	if (types.some((type) => type.value === value || type.value === inverse))
		return 'exists'
	return null
}

/**
 * The list with a new pair added: the type and, unless it is symmetric,
 * its inverse with the ends swapped. The identifier is the label in lower
 * case and never changes after (labels are display-only).
 *
 * @param {Array<object>} types The types.
 * @param {{label: string, inverseLabel: string, between: string}} draft The add row.
 * @return {Array<object>}
 */
export function addRelationshipPair(types, draft) {
	const label = draft.label.trim()
	const inverseLabel = (draft.inverseLabel || '').trim() || label
	const value = label.toLowerCase()
	const inverse = inverseLabel.toLowerCase()
	const ends = BETWEEN_OPTIONS.find((option) => option.id === draft.between)
	const symmetric = value === inverse
	const added = [
		{
			value,
			inverse,
			category: CUSTOM_CATEGORY,
			label,
			symmetric,
			from: ends.from,
			to: ends.to,
		},
	]
	if (!symmetric) {
		added.push({
			value: inverse,
			inverse: value,
			category: CUSTOM_CATEGORY,
			label: inverseLabel,
			symmetric,
			from: ends.to,
			to: ends.from,
		})
	}
	return [...types, ...added]
}

/**
 * The list with a pair's labels changed; the identifiers stay.
 *
 * @param {Array<object>} types The types.
 * @param {string} value The pair's type identifier.
 * @param {{label: string, inverseLabel: string}} labels The new labels.
 * @return {Array<object>}
 */
export function relabelRelationshipPair(types, value, labels) {
	const type = types.find((t) => t.value === value)
	if (!type) return types
	return types.map((t) => {
		if (t.value === type.value)
			return { ...t, label: labels.label.trim() || t.label }
		if (t.value === type.inverse)
			return { ...t, label: (labels.inverseLabel || '').trim() || t.label }
		return t
	})
}

/**
 * The list without a pair (the type and its inverse).
 *
 * @param {Array<object>} types The types.
 * @param {string} value The pair's type identifier.
 * @return {Array<object>}
 */
export function removeRelationshipPair(types, value) {
	const type = types.find((t) => t.value === value)
	if (!type) return types
	return types.filter((t) => t.value !== type.value && t.value !== type.inverse)
}
