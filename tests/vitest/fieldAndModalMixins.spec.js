// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The shared mixins mounted: a registered form-field component drawn as one
 * option-list control with the form's props and the board look, the lead the
 * lead page's modals act on, and the props a detail-page header action takes.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcSelect: defineComponent({
		name: 'NcSelect',
		props: [
			'modelValue',
			'options',
			'inputId',
			'labelOutside',
			'inputLabel',
			'disabled',
		],
		emits: ['update:modelValue'],
		render: () => h('div'),
	}),
	NcTextField: defineComponent({
		name: 'NcTextField',
		props: [
			'modelValue',
			'id',
			'label',
			'labelOutside',
			'disabled',
			'error',
			'helperText',
		],
		emits: ['update:modelValue'],
		render: () => h('div'),
	}),
}))

const { default: optionListWidgetMixin } =
	await import('../../src/mixins/optionListWidgetMixin.js')
const { default: leadModalMixin } =
	await import('../../src/mixins/leadModalMixin.js')
const { default: detailHeaderActionsMixin } =
	await import('../../src/mixins/detailHeaderActionsMixin.js')

const Categories = defineComponent({
	mixins: [optionListWidgetMixin],
	data() {
		return {
			choices: [{ value: 'billing', label: 'Billing' }],
			defaultLabel: 'Category',
		}
	},
})

/**
 * @param {object} props The form's props.
 * @param {*} look What the app provides as its look.
 * @return {object} The mounted field.
 */
function field(props = {}, look) {
	return mount(Categories, {
		props,
		global: { provide: look === undefined ? {} : { cnLook: look } },
	})
}

describe('optionListWidgetMixin with fieldWidgetMixin', () => {
	it("draws one option-list control with the form's value, error and read-only state, and the component's choices", () => {
		const wrapper = field({
			modelValue: 'billing',
			error: 'Required',
			disabled: true,
		})
		const control = wrapper.findComponent({ name: 'OptionListField' })

		expect(control.props()).toMatchObject({
			modelValue: 'billing',
			label: 'Category',
			error: 'Required',
			disabled: true,
			choices: [{ value: 'billing', label: 'Billing' }],
			labelOutside: false,
		})
		expect(control.props('inputId')).toBeUndefined()
	})

	it("labels the control with the field's own label and key", () => {
		const control = field({
			field: { label: 'Kind of request', key: 'category' },
		}).findComponent({ name: 'OptionListField' })

		expect(control.props('label')).toBe('Kind of request')
		expect(control.props('inputId')).toBe('cn-form-category')
	})

	it('leaves the label to the form in the board look, whether the look is a string or a ref', () => {
		expect(
			field({}, 'board')
				.findComponent({ name: 'OptionListField' })
				.props('labelOutside'),
		).toBe(true)
		expect(
			field({}, ref('board'))
				.findComponent({ name: 'OptionListField' })
				.props('labelOutside'),
		).toBe(true)
		expect(
			field({}, ref('nextcloud'))
				.findComponent({ name: 'OptionListField' })
				.props('labelOutside'),
		).toBe(false)
		expect(
			field({}, null)
				.findComponent({ name: 'OptionListField' })
				.props('labelOutside'),
		).toBe(false)
	})

	it("writes the control's change back as update:modelValue", () => {
		const wrapper = field({ modelValue: '' })
		wrapper
			.findComponent({ name: 'OptionListField' })
			.vm.$emit('update:modelValue', 'billing')

		expect(wrapper.emitted('update:modelValue')).toEqual([['billing']])
	})
})

describe('leadModalMixin', () => {
	/**
	 * @param {object} props The modal's props.
	 * @param {object} route The route it sits under.
	 * @return {string} The lead it acts on.
	 */
	function leadOf(props, route) {
		const Modal = defineComponent({
			mixins: [leadModalMixin],
			render: () => h('div'),
		})
		return mount(Modal, { props, global: { mocks: { $route: route } } }).vm
			.resolvedLeadId
	}

	it('acts on the lead it was given', () => {
		expect(
			leadOf(
				{ leadId: 'given' },
				{ path: '/leads/other', params: { id: 'other' } },
			),
		).toBe('given')
	})

	it('reads the lead from the route on a lead page, and from nowhere else', () => {
		expect(leadOf({}, { path: '/leads/abc', params: { id: 'abc' } })).toBe('abc')
		expect(leadOf({}, { path: '/clients/abc', params: { id: 'abc' } })).toBe('')
		expect(leadOf({}, { path: '/leads/abc', params: {} })).toBe('')
		expect(leadOf({}, undefined)).toBe('')
	})
})

describe('detailHeaderActionsMixin', () => {
	it('takes the object and its id, empty by default', () => {
		const Action = defineComponent({
			mixins: [detailHeaderActionsMixin],
			render: () => h('div'),
		})

		expect(mount(Action).props()).toEqual({ object: null, objectId: '' })
		expect(
			mount(Action, {
				props: { object: { id: 'o-1' }, objectId: 'o-1' },
			}).props(),
		).toEqual({ object: { id: 'o-1' }, objectId: 'o-1' })
	})
})
