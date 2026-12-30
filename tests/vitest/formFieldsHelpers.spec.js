/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The form helpers the edit dialogs share: filling a form from a record with
 * fallbacks, dropping empty fields before a save, the watcher that fills a
 * form when its record arrives, and the client form's empty and loaded state.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import { clientFormFrom, emptyClientForm } from '../../src/utils/clientFormFields.js'
import {
	fieldsOr,
	populateFormWatcher,
	withoutEmptyFields,
} from '../../src/utils/formFields.js'

describe('fieldsOr', () => {
	it('takes the record value and falls back for a missing or empty one', () => {
		const fields = fieldsOr(
			{ name: 'Acme', phone: '', extra: 'ignored' },
			{ name: 'x', phone: '+31', email: 'none' },
		)

		expect(fields).toEqual({ name: 'Acme', phone: '+31', email: 'none' })
	})
})

describe('withoutEmptyFields', () => {
	it('removes the listed keys that are empty and keeps the rest', () => {
		const data = {
			name: 'Acme',
			phone: '',
			notes: null,
			email: 'a@b.nl',
			other: '',
		}

		const result = withoutEmptyFields(data, ['phone', 'notes', 'email'])

		expect(result).toBe(data)
		expect(result).toEqual({ name: 'Acme', email: 'a@b.nl', other: '' })
	})
})

describe('populateFormWatcher', () => {
	it('runs at once and fills the form for a record with values only', () => {
		const watcher = populateFormWatcher()
		const host = { populateForm: vi.fn() }

		expect(watcher.immediate).toBe(true)
		watcher.handler.call(host, { name: 'Acme' })
		expect(host.populateForm).toHaveBeenCalledWith({ name: 'Acme' })

		watcher.handler.call(host, {})
		watcher.handler.call(host, null)
		expect(host.populateForm).toHaveBeenCalledTimes(1)
	})
})

describe('emptyClientForm', () => {
	it('starts blank and gives every call its own lists', () => {
		const first = emptyClientForm()
		const second = emptyClientForm()

		expect(first.name).toBe('')
		expect(first.type).toBeNull()
		expect(first.industry).toEqual([])
		first.industry.push('ICT')
		first.labels.push('vip')
		expect(second.industry).toEqual([])
		expect(second.labels).toEqual([])
	})
})

describe('clientFormFrom', () => {
	it('copies a record, falls back for empty fields and cleans the lists', () => {
		const labels = ['vip']
		const form = clientFormFrom({
			name: 'Acme',
			email: '',
			industry: ['ICT', '', 7],
			labels,
			accountOwner: 'sanne',
		})

		expect(form.name).toBe('Acme')
		expect(form.email).toBe('')
		expect(form.type).toBeNull()
		expect(form.accountOwner).toBe('sanne')
		expect(form.industry).toEqual(['ICT'])
		expect(form.labels).toEqual(['vip'])
		expect(form.labels).not.toBe(labels)
	})

	it('turns a single industry string into a list and a non-list of labels into none', () => {
		const form = clientFormFrom({ industry: ' Retail ', labels: 'vip' })

		expect(form.industry).toEqual(['Retail'])
		expect(form.labels).toEqual([])
	})
})
