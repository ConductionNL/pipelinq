/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The record-template logic every kind of admin template shares
 * (request-templates-admin): the list of one schema, the form, its checks
 * and the public body, also bound to one kind.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		path.replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole),
}))

const records = await import('../../src/services/recordTemplateAdmin.js')

const SOURCE = { register: 'pipelinq', schema: 'thing' }
const FIELDS = [
	{ key: 'label', max: 5, tooLong: 'Too long.' },
	{ key: 'colour', allowed: ['red', 'blue'], notAllowed: 'Not a colour.' },
]

describe('recordTemplateAdmin', () => {
	it('lists the templates of one schema by name', () => {
		const rows = records.templatesOf(
			[
				{ uuid: 'b', name: 'Beta', register: 'pipelinq', schema: 'thing' },
				{ uuid: 'a', name: 'Alpha', register: 'pipelinq', schema: 'thing' },
				{ uuid: 'c', name: 'Other', register: 'pipelinq', schema: 'other' },
			],
			SOURCE,
		)
		expect(rows.map((row) => row.name)).toEqual(['Alpha', 'Beta'])
	})

	it('checks the name, each field and that something is filled', () => {
		expect(records.templateProblem({ name: 'X', label: 'abc' }, FIELDS)).toBe('')
		expect(records.templateProblem({ name: '', label: 'abc' }, FIELDS)).toBe(
			'Give the template a name of at most 255 characters.',
		)
		expect(records.templateProblem({ name: 'X', label: 'abcdef' }, FIELDS)).toBe(
			'Too long.',
		)
		expect(records.templateProblem({ name: 'X', colour: 'green' }, FIELDS)).toBe(
			'Not a colour.',
		)
		expect(
			records.templateProblem({ name: 'X', label: ' ', colour: '' }, FIELDS),
		).toBe('A template fills in at least one field.')
	})

	it('takes a value of exactly the maximum and checks a pattern, after the allowed list', () => {
		const fields = [
			{ key: 'label', max: 5, tooLong: 'Too long.' },
			{ key: 'days', pattern: /^\d+$/, invalid: 'Not a number.' },
			{
				key: 'mix',
				allowed: ['a1', 'bb'],
				notAllowed: 'Not allowed.',
				pattern: /^a/,
				invalid: 'Not an a.',
			},
		]
		expect(records.templateProblem({ name: 'X', label: 'abcde' }, fields)).toBe(
			'',
		)
		expect(records.templateProblem({ name: 'X', days: '12' }, fields)).toBe('')
		expect(records.templateProblem({ name: 'X', days: 'x1' }, fields)).toBe(
			'Not a number.',
		)
		expect(records.templateProblem({ name: 'X', mix: 'zz' }, fields)).toBe(
			'Not allowed.',
		)
		expect(records.templateProblem({ name: 'X', mix: 'bb' }, fields)).toBe(
			'Not an a.',
		)
		expect(records.templateProblem({ name: 'X', mix: 'a1' }, fields)).toBe('')
	})

	it('binds the functions to one kind', () => {
		const kind = records.templateKind(SOURCE, FIELDS)
		expect(
			kind.formOf({ name: 'N', values: { colour: 'red', extra: 'x' } }),
		).toEqual({ name: 'N', label: '', colour: 'red' })
		expect(kind.valuesOf({ label: ' ab ', colour: '' })).toEqual({ label: 'ab' })
		expect(kind.templateProblem({ name: 'N' })).toBe(
			'A template fills in at least one field.',
		)
		expect(kind.templateToSave({ name: ' N ', colour: 'blue' })).toEqual({
			name: 'N',
			register: 'pipelinq',
			schema: 'thing',
			isPublic: true,
			values: { colour: 'blue' },
		})
		expect(
			kind.templatesOf({
				results: [
					{ id: 1, name: 'N', register: 'pipelinq', schema: 'thing' },
				],
			}),
		).toHaveLength(1)
	})
})
