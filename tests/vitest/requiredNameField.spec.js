// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The required Name input of the resource and service forms: the starred
 * label, the 255-character limit, the error under it, and every keystroke
 * handed up before the parent is asked to validate. Also the comma-separated
 * skill list both forms parse.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))
vi.mock('@nextcloud/vue', () => ({
	NcTextField: {
		name: 'NcTextField',
		props: ['label', 'modelValue', 'error', 'helperText', 'maxlength'],
		emits: ['update:modelValue'],
		render() {
			return h('input', { value: this.modelValue })
		},
	},
}))

const { default: RequiredNameField } =
	await import('../../src/components/bookings/RequiredNameField.vue')
const { commaList } = await import('../../src/utils/formFields.js')

/**
 * @param {object} props The field's props.
 * @return {object} The mounted field.
 */
function mountIt(props = {}) {
	return mount(RequiredNameField, { props: { id: 'x-name', ...props } })
}

describe('RequiredNameField', () => {
	it('shows a starred, limited Name with no error while valid', () => {
		const field = mountIt({ modelValue: 'Room A' }).findComponent({
			name: 'NcTextField',
		})
		expect(field.props()).toEqual({
			label: 'Name *',
			modelValue: 'Room A',
			error: false,
			helperText: '',
			maxlength: 255,
		})
		expect(field.attributes('id')).toBe('x-name')
	})

	it('shows the error under the field', () => {
		const field = mountIt({ error: 'Name is required' }).findComponent({
			name: 'NcTextField',
		})
		expect(field.props('error')).toBe(true)
		expect(field.props('helperText')).toBe('Name is required')
	})

	it('hands the typed name up, then asks for validation', async () => {
		const order = []
		const w = mount(RequiredNameField, {
			props: {
				id: 'x-name',
				'onUpdate:modelValue': (v) => order.push(['update', v]),
				onValidate: () => order.push(['validate']),
			},
		})
		await w
			.findComponent({ name: 'NcTextField' })
			.vm.$emit('update:modelValue', 'Bob')
		expect(order).toEqual([['update', 'Bob'], ['validate']])
	})
})

describe('commaList', () => {
	it('splits on commas and drops blanks', () => {
		expect(commaList(' wifi , beamer,,  ,x ')).toEqual(['wifi', 'beamer', 'x'])
	})

	it('gives an empty list for nothing typed', () => {
		expect(commaList('')).toEqual([])
		expect(commaList(null)).toEqual([])
		expect(commaList(undefined)).toEqual([])
	})
})
