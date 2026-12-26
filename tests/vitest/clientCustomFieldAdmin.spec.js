/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The page's field checks match lib/Service/ClientFields/ClientCustomFields.php
 * (custom-client-fields-admin).
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

import { describe, expect, it, vi } from 'vitest'
import {
	fieldProblem,
	fieldsUrl,
	fieldToSave,
	formOf,
	keyOf,
	optionsOf,
} from '../../src/services/clientCustomFieldAdmin.js'

vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		path.replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole),
}))

describe('clientCustomFieldAdmin', () => {
	it('makes the same keys as the server', () => {
		expect(keyOf('Contractnummer')).toBe('contractnummer')
		expect(keyOf('Contract verloopt')).toBe('contractVerloopt')
		expect(keyOf('Oud ID')).toBe('oudId')
		expect(keyOf('Één - twee / drie')).toBe('eenTweeDrie')
		expect(keyOf('2026 jaar')).toBe('jaar')
		expect(keyOf('!!!')).toBe('')
	})

	it('pins the label length, the label-before-type order and the other types', () => {
		const long = (n) => 'a'.repeat(n)
		expect(fieldProblem({ label: long(80), type: 'date' })).toBe('')
		expect(fieldProblem({ label: long(81), type: 'date' })).toContain('label')
		expect(fieldProblem({ label: '  ', type: 'file' })).toContain('label')
		expect(fieldProblem({ label: ' A ', type: 'number' })).toBe('')
		expect(fieldProblem({ label: ' ' + long(80), type: 'date' })).toBe('')
		expect(fieldProblem({ label: 'A', type: 'date', options: 'x' })).toBe('')
		expect(fieldProblem({ label: 'A', type: 'number', options: 'x' })).toBe('')
		expect(fieldProblem({ label: 'A', type: 'choice', options: 'x' })).toContain(
			'2 to 50',
		)
	})

	it('names the first problem', () => {
		expect(
			fieldProblem({
				label: 'Contractnummer',
				type: 'text',
				maxLength: '50',
				options: '',
			}),
		).toBe('')
		expect(
			fieldProblem({
				label: 'Contractnummer',
				type: 'text',
				maxLength: '',
				options: '',
			}),
		).toBe('')
		expect(
			fieldProblem({
				label: 'Niveau',
				type: 'choice',
				maxLength: '',
				options: 'Brons, Zilver',
			}),
		).toBe('')
		expect(fieldProblem({ label: '', type: 'text' })).toContain('label')
		expect(fieldProblem({ label: '123', type: 'text' })).toContain('label')
		expect(fieldProblem({ label: 'A', type: 'file' })).toContain('type')
		expect(fieldProblem({ label: 'A', type: 'text', maxLength: '0' })).toContain(
			'1 to 1000',
		)
		expect(
			fieldProblem({ label: 'A', type: 'text', maxLength: '5.5' }),
		).toContain('1 to 1000')
		expect(fieldProblem({ label: 'A', type: 'text', maxLength: ' 1000 ' })).toBe(
			'',
		)
		expect(
			fieldProblem({ label: 'A', type: 'text', maxLength: '1001' }),
		).toContain('1 to 1000')
		expect(
			fieldProblem({ label: 'A', type: 'choice', options: 'Een' }),
		).toContain('2 to 50')
		expect(
			fieldProblem({ label: 'A', type: 'choice', options: 'Een, een' }),
		).toContain('only once')
		expect(
			fieldProblem({
				label: 'A',
				type: 'choice',
				options: `Een, ${'b'.repeat(81)}`,
			}),
		).toContain('80')
	})

	it('sends what the type needs', () => {
		expect(
			fieldToSave({
				label: ' Contractnummer ',
				type: 'text',
				maxLength: '50',
				options: 'x, y',
			}),
		).toEqual({
			label: 'Contractnummer',
			type: 'text',
			maxLength: 50,
			options: null,
		})
		expect(
			fieldToSave({
				label: 'Niveau',
				type: 'choice',
				maxLength: '50',
				options: 'Brons, , Zilver',
			}),
		).toEqual({
			label: 'Niveau',
			type: 'choice',
			maxLength: null,
			options: ['Brons', 'Zilver'],
		})
		expect(optionsOf(['a ', ' ', 'b'])).toEqual(['a', 'b'])
	})

	it('fills the form from a stored field', () => {
		expect(formOf(null)).toEqual({
			label: '',
			type: 'choice',
			maxLength: '',
			options: '',
		})
		expect(
			formOf({
				key: 'n',
				label: 'Niveau',
				type: 'choice',
				options: ['A', 'B'],
			}),
		).toEqual({
			label: 'Niveau',
			type: 'choice',
			maxLength: '',
			options: 'A, B',
		})
		expect(
			formOf({ key: 'c', label: 'C', type: 'text', maxLength: 50 }).maxLength,
		).toBe('50')
	})

	it('names the addresses', () => {
		expect(fieldsUrl()).toBe('/apps/pipelinq/api/settings/client-fields')
		expect(fieldsUrl('oudId')).toBe(
			'/apps/pipelinq/api/settings/client-fields/oudId',
		)
		expect(fieldsUrl('oudId', 'usage')).toBe(
			'/apps/pipelinq/api/settings/client-fields/oudId/usage',
		)
	})
})
