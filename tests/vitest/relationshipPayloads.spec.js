/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The relationship objects a save writes: the kind of a chosen type, a new
 * relationship as a pair of it and its inverse, an edit that rewrites both,
 * and the name of the entity at the other end.
 *
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-contacts-ui/tasks.md#task-15
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const {
	editedRelationshipPair,
	linkedEntityName,
	newRelationshipPair,
	relationshipKind,
} = await import('../../src/services/relationshipPayloads.js')

const types = [
	{ value: 'parent-of', inverse: 'child-of', category: 'family' },
	{ value: 'colleague', inverse: 'colleague', category: 'work' },
]

const form = {
	type: 'parent-of',
	notes: 'Since birth',
	startDate: '2000-01-01',
	endDate: '',
	strength: 'strong',
}
const details = {
	notes: 'Since birth',
	startDate: '2000-01-01',
	endDate: null,
	strength: 'strong',
}

describe('relationshipKind', () => {
	it('gives the inverse and category of a known type', () => {
		expect(relationshipKind(types, 'parent-of')).toEqual({
			inverseType: 'child-of',
			category: 'family',
		})
	})

	it('treats a type the list does not know as its own inverse with no category', () => {
		expect(relationshipKind(types, 'mentor-of')).toEqual({
			inverseType: 'mentor-of',
			category: '',
		})
		expect(relationshipKind([], 'x')).toEqual({ inverseType: 'x', category: '' })
	})
})

describe('newRelationshipPair', () => {
	const link = {
		from: { id: 'a', type: 'contact' },
		to: { id: 'b', type: 'client' },
	}

	it('writes the relationship from this entity to the other, then its inverse the other way round', () => {
		const pair = newRelationshipPair(link, {
			form,
			kind: relationshipKind(types, 'parent-of'),
		})

		expect(pair).toEqual([
			{
				fromContact: 'a',
				toContact: 'b',
				fromType: 'contact',
				toType: 'client',
				type: 'parent-of',
				inverseType: 'child-of',
				category: 'family',
				...details,
			},
			{
				fromContact: 'b',
				toContact: 'a',
				fromType: 'client',
				toType: 'contact',
				type: 'child-of',
				inverseType: 'parent-of',
				category: 'family',
				...details,
			},
		])
	})

	it('writes an empty start or end date as null and keeps a date it was given', () => {
		const [first] = newRelationshipPair(link, {
			form: { ...form, startDate: '', endDate: '2030-05-05' },
			kind: relationshipKind(types, 'colleague'),
		})

		expect(first.startDate).toBeNull()
		expect(first.endDate).toBe('2030-05-05')
	})
})

describe('editedRelationshipPair', () => {
	const draft = { form, kind: relationshipKind(types, 'parent-of') }

	it('rewrites the relationship and, when it has one, its inverse under their own ids', () => {
		const pair = editedRelationshipPair({ id: 'r1', _inverseId: 'r2' }, draft)

		expect(pair).toEqual([
			{
				id: 'r1',
				type: 'parent-of',
				inverseType: 'child-of',
				category: 'family',
				...details,
			},
			{
				id: 'r2',
				type: 'child-of',
				inverseType: 'parent-of',
				category: 'family',
				...details,
			},
		])
	})

	it('rewrites only the relationship when it has no inverse, and leaves the ends alone', () => {
		const pair = editedRelationshipPair({ id: 'r1' }, draft)

		expect(pair).toHaveLength(1)
		expect(pair[0].id).toBe('r1')
		expect(pair[0]).not.toHaveProperty('fromContact')
	})
})

describe('linkedEntityName', () => {
	it('answers the name of the entity at the other end', async () => {
		const store = { fetchObject: vi.fn().mockResolvedValue({ name: 'Acme' }) }

		expect(await linkedEntityName(store, { type: 'client', id: 'c-1' })).toBe(
			'Acme',
		)
		expect(store.fetchObject).toHaveBeenCalledWith('client', 'c-1')
	})

	it('falls back to the id for an entity without a name, says deleted for a gone one and the id for an unreadable one', async () => {
		const ref = { type: 'client', id: 'c-1' }

		expect(
			await linkedEntityName(
				{ fetchObject: vi.fn().mockResolvedValue({}) },
				ref,
			),
		).toBe('c-1')
		expect(
			await linkedEntityName(
				{ fetchObject: vi.fn().mockResolvedValue(null) },
				ref,
			),
		).toBe('[Deleted]')
		expect(
			await linkedEntityName(
				{ fetchObject: vi.fn().mockRejectedValue(new Error('offline')) },
				ref,
			),
		).toBe('c-1')
	})
})
