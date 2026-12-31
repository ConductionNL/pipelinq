// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The inputs of the fields an administrator added to the client schema: one
 * input per field, typed by the field's kind, and every change passed up as a
 * new values object that keeps the other values.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-a-field-an-administrator-adds-to-the-client-schema-shows-on-the-client-pages
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcCheckboxRadioSwitch: defineComponent({
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue'],
		emits: ['update:modelValue'],
		render() {
			return h('div', { 'data-stub': 'switch' }, this.$slots.default?.())
		},
	}),
	NcSelect: defineComponent({
		name: 'NcSelect',
		props: ['modelValue', 'inputId', 'inputLabel', 'options', 'clearable'],
		emits: ['update:modelValue'],
		render() {
			return h('div', { 'data-stub': 'select' })
		},
	}),
	NcTextField: defineComponent({
		name: 'NcTextField',
		props: ['modelValue', 'id', 'label', 'type', 'helperText'],
		emits: ['update:modelValue'],
		render() {
			return h('div', { 'data-stub': 'text' })
		},
	}),
}))

const { default: ClientCustomFieldInputs } =
	await import('../../src/components/ClientCustomFieldInputs.vue')

const fields = [
	{ key: 'vip', kind: 'boolean', label: 'VIP' },
	{ key: 'tier', kind: 'choice', label: 'Tier', options: ['Gold', 'Silver'] },
	{ key: 'staff', kind: 'number', label: 'Staff', description: 'Head count' },
	{ key: 'since', kind: 'date', label: 'Customer since' },
	{ key: 'motto', kind: 'text', label: 'Motto' },
]

/**
 * @param {object} values The values by key.
 * @return {object} The mounted inputs.
 */
function inputs(values = {}) {
	return mount(ClientCustomFieldInputs, { props: { fields, values } })
}

describe('ClientCustomFieldInputs', () => {
	it('draws one block per field, a switch for a boolean and a select for a choice', () => {
		const wrapper = inputs()

		expect(
			wrapper
				.findAll('[data-testid^="client-custom-field-"]')
				.map((el) => el.attributes('data-testid')),
		).toEqual([
			'client-custom-field-vip',
			'client-custom-field-tier',
			'client-custom-field-staff',
			'client-custom-field-since',
			'client-custom-field-motto',
		])
		expect(
			wrapper.findAllComponents({ name: 'NcCheckboxRadioSwitch' }),
		).toHaveLength(1)
		expect(wrapper.findAllComponents({ name: 'NcSelect' })).toHaveLength(1)
		expect(wrapper.findAllComponents({ name: 'NcTextField' })).toHaveLength(3)
		expect(wrapper.findComponent({ name: 'NcCheckboxRadioSwitch' }).text()).toBe(
			'VIP',
		)
	})

	it('labels each input through its own id and gives the select its options', () => {
		const wrapper = inputs({ tier: 'Gold' })
		const select = wrapper.findComponent({ name: 'NcSelect' })

		expect(wrapper.find('label[for="client-custom-tier"]').text()).toBe('Tier')
		expect(select.props('inputId')).toBe('client-custom-tier')
		expect(select.props('options')).toEqual(['Gold', 'Silver'])
		expect(select.props('modelValue')).toBe('Gold')
		expect(select.props('clearable')).toBe(true)
	})

	it('types the text inputs by the field kind and shows the description', () => {
		const texts = inputs({ staff: 12 }).findAllComponents({
			name: 'NcTextField',
		})

		expect(texts.map((text) => text.props('type'))).toEqual([
			'number',
			'date',
			'text',
		])
		expect(texts[0].props('modelValue')).toBe(12)
		expect(texts[0].props('helperText')).toBe('Head count')
		expect(texts[2].props('modelValue')).toBe('')
	})

	it('reads a switch as on only for true, and an empty choice as none', () => {
		expect(
			inputs({ vip: true })
				.findComponent({ name: 'NcCheckboxRadioSwitch' })
				.props('modelValue'),
		).toBe(true)
		expect(
			inputs({ vip: 'yes' })
				.findComponent({ name: 'NcCheckboxRadioSwitch' })
				.props('modelValue'),
		).toBe(false)
		expect(
			inputs({ tier: '' })
				.findComponent({ name: 'NcSelect' })
				.props('modelValue'),
		).toBeNull()
	})

	it('passes a change up as a new values object that keeps the other values', async () => {
		const values = { motto: 'Be kind', staff: 3 }
		const wrapper = inputs(values)

		wrapper
			.findComponent({ name: 'NcCheckboxRadioSwitch' })
			.vm.$emit('update:modelValue', true)
		wrapper
			.findAllComponents({ name: 'NcTextField' })[0]
			.vm.$emit('update:modelValue', '15')
		wrapper
			.findComponent({ name: 'NcSelect' })
			.vm.$emit('update:modelValue', 'Silver')
		wrapper
			.findComponent({ name: 'NcSelect' })
			.vm.$emit('update:modelValue', null)

		expect(wrapper.emitted('update:values')).toEqual([
			[{ motto: 'Be kind', staff: 3, vip: true }],
			[{ motto: 'Be kind', staff: '15' }],
			[{ motto: 'Be kind', staff: 3, tier: 'Silver' }],
			[{ motto: 'Be kind', staff: 3, tier: '' }],
		])
		expect(values).toEqual({ motto: 'Be kind', staff: 3 })
	})
})
