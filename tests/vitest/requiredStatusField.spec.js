// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The required Status select of the resource and service forms: the starred
 * label tied to the select's id, the options handed through, and the chosen
 * value handed up.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))
vi.mock('@nextcloud/vue', () => ({
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'inputId', 'options', 'reduce', 'label', 'labelOutside'],
		emits: ['update:modelValue'],
		render() {
			return h('select', { id: this.inputId })
		},
	},
}))

const { default: RequiredStatusField } =
	await import('../../src/components/bookings/RequiredStatusField.vue')

const OPTIONS = [
	{ value: 'active', label: 'Active' },
	{ value: 'archived', label: 'Archived' },
]

describe('RequiredStatusField', () => {
	it('shows a starred label tied to the select and hands the options through', () => {
		const w = mount(RequiredStatusField, {
			props: { id: 'x-status', modelValue: 'active', options: OPTIONS },
		})
		expect(w.find('label').text()).toBe('Status *')
		expect(w.find('label').attributes('for')).toBe('x-status')
		const select = w.findComponent({ name: 'NcSelect' })
		expect(select.props('inputId')).toBe('x-status')
		expect(select.props('modelValue')).toBe('active')
		expect(select.props('options')).toEqual(OPTIONS)
		expect(select.props('reduce')(OPTIONS[1])).toBe('archived')
	})

	it('hands the chosen value up', () => {
		const w = mount(RequiredStatusField, {
			props: { id: 'x-status', options: OPTIONS },
		})
		w.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', 'archived')
		expect(w.emitted('update:modelValue')).toEqual([['archived']])
	})
})
