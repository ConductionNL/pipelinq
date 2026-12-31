// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The option-list form field: it offers the tenant's own values by their
 * words, keeps a stored value the list no longer names, and stays a plain
 * text field when there is nothing to offer.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcSelect: defineComponent({
		name: 'NcSelect',
		props: ['modelValue', 'options', 'inputLabel', 'disabled', 'clearable'],
		emits: ['update:modelValue'],
		render() {
			return h('div', { 'data-stub': 'NcSelect' })
		},
	}),
	NcTextField: defineComponent({
		name: 'NcTextField',
		props: ['modelValue', 'label', 'disabled', 'error', 'helperText'],
		emits: ['update:modelValue'],
		render() {
			return h('div', { 'data-stub': 'NcTextField' })
		},
	}),
}))

const { default: OptionListField } =
	await import('../../src/components/fields/OptionListField.vue')

const choices = [
	{ value: 'billing', label: 'Billing' },
	{ value: 'support', label: 'Support' },
]

/**
 * @param {object} props The props of the field.
 * @return {object} The wrapper.
 */
function field(props = {}) {
	return mount(OptionListField, { props: { label: 'Category', ...props } })
}

describe('OptionListField', () => {
	it('is a plain text field when there is nothing to offer', () => {
		const wrapper = field({ modelValue: 'free text' })

		expect(wrapper.findComponent({ name: 'NcSelect' }).exists()).toBe(false)
		const text = wrapper.findComponent({ name: 'NcTextField' })
		expect(text.props('modelValue')).toBe('free text')
		expect(text.props('error')).toBe(false)
	})

	it('passes the form error to the text field and edits through it', async () => {
		const wrapper = field({ error: 'Required' })
		const text = wrapper.findComponent({ name: 'NcTextField' })

		expect(text.props('error')).toBe(true)
		expect(text.props('helperText')).toBe('Required')

		text.vm.$emit('update:modelValue', 'typed')
		expect(wrapper.emitted('update:modelValue')).toEqual([['typed']])
	})

	it('offers the choices and selects the one the stored value names', () => {
		const wrapper = field({ choices, modelValue: 'support' })
		const select = wrapper.findComponent({ name: 'NcSelect' })

		expect(select.props('options')).toEqual(choices)
		expect(select.props('modelValue')).toEqual({
			value: 'support',
			label: 'Support',
		})
		expect(select.props('inputLabel')).toBe('Category')
		expect(select.props('clearable')).toBe(true)
	})

	it('keeps a stored value the list does not name as its own option', () => {
		const wrapper = field({ choices, modelValue: 'legacy' })
		const select = wrapper.findComponent({ name: 'NcSelect' })

		expect(select.props('options')).toEqual([
			...choices,
			{ value: 'legacy', label: 'legacy' },
		])
		expect(select.props('modelValue')).toEqual({
			value: 'legacy',
			label: 'legacy',
		})
	})

	it('selects nothing when no value is stored, and adds no extra option', () => {
		const select = field({ choices, modelValue: '' }).findComponent({
			name: 'NcSelect',
		})

		expect(select.props('options')).toEqual(choices)
		expect(select.props('modelValue')).toBeNull()
	})

	it('emits the chosen value, and an empty string when the choice is cleared', () => {
		const wrapper = field({ choices, modelValue: 'support' })
		const select = wrapper.findComponent({ name: 'NcSelect' })

		select.vm.$emit('update:modelValue', choices[0])
		select.vm.$emit('update:modelValue', null)

		expect(wrapper.emitted('update:modelValue')).toEqual([['billing'], ['']])
	})

	it('passes the read-only state on to the control', () => {
		expect(
			field({ choices, disabled: true })
				.findComponent({ name: 'NcSelect' })
				.props('disabled'),
		).toBe(true)
		expect(
			field({ disabled: true })
				.findComponent({ name: 'NcTextField' })
				.props('disabled'),
		).toBe(true)
	})
})
