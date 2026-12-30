// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The button bars the admin forms share, mounted: Save, Cancel and the optional
 * test button of the export forms, and Add and Cancel of an admin add row.
 * Each only emits; the parent owns what a button does.
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcButton: defineComponent({
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{
					disabled: this.disabled,
					'data-variant': this.variant,
					onClick: () => this.$emit('click'),
				},
				this.$slots.default?.(),
			)
		},
	}),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnFlowSidebar: defineComponent({
		name: 'CnFlowSidebar',
		render: () => h('aside', { class: 'flow-sidebar' }),
	}),
}))

const { default: ExportFormActions } =
	await import('../../src/components/export/ExportFormActions.vue')
const { default: AddRowActions } =
	await import('../../src/components/settings/AddRowActions.vue')
const { default: FlowDetailSidebar } =
	await import('../../src/views/flows/FlowDetailSidebar.vue')

const translate = { mixins: [{ methods: { t: (app, text) => text } }] }

function exportBar(props = {}) {
	return mount(ExportFormActions, { props, global: translate })
}
const addRow = (props = {}) => mount(AddRowActions, { props, global: translate })
const labels = (wrapper) => wrapper.findAll('button').map((button) => button.text())

describe('ExportFormActions', () => {
	it('offers Save and Cancel, and the test button only when it has a label', () => {
		expect(labels(exportBar())).toEqual(['Save', 'Cancel'])
		expect(labels(exportBar({ testLabel: 'Send a test' }))).toEqual([
			'Send a test',
			'Save',
			'Cancel',
		])
	})

	it('locks Save and the test button while busy, and Save while a required field is missing', () => {
		const busy = exportBar({ testLabel: 'Test', busy: true })
		expect(
			busy.findAll('button').map((button) => button.element.disabled),
		).toEqual([true, true, false])

		const missing = exportBar({ testLabel: 'Test', missingRequired: true })
		expect(
			missing.findAll('button').map((button) => button.element.disabled),
		).toEqual([false, true, false])

		expect(
			exportBar()
				.findAll('button')
				.map((button) => button.element.disabled),
		).toEqual([false, false])
	})

	it('emits test, save and cancel from their own buttons', async () => {
		const wrapper = exportBar({ testLabel: 'Test' })
		const [test, save, cancel] = wrapper.findAll('button')

		await cancel.trigger('click')
		await save.trigger('click')
		await test.trigger('click')

		expect(wrapper.emitted('cancel')).toHaveLength(1)
		expect(wrapper.emitted('save')).toHaveLength(1)
		expect(wrapper.emitted('test')).toHaveLength(1)
		expect(save.attributes('data-variant')).toBe('primary')
	})
})

describe('AddRowActions', () => {
	it('enables Add for a complete row that is not saving', () => {
		const wrapper = addRow()

		expect(labels(wrapper)).toEqual(['Add', 'Cancel'])
		expect(
			wrapper.findAll('button').map((button) => button.element.disabled),
		).toEqual([false, false])
	})

	it('disables Add for an incomplete row and both buttons while saving', () => {
		expect(
			addRow({ canAdd: false })
				.findAll('button')
				.map((button) => button.element.disabled),
		).toEqual([true, false])
		expect(
			addRow({ saving: true })
				.findAll('button')
				.map((button) => button.element.disabled),
		).toEqual([true, true])
	})

	it('emits add and cancel', async () => {
		const wrapper = addRow()

		await wrapper.findAll('button')[0].trigger('click')
		await wrapper.findAll('button')[1].trigger('click')

		expect(wrapper.emitted('add')).toHaveLength(1)
		expect(wrapper.emitted('cancel')).toHaveLength(1)
	})
})

describe('FlowDetailSidebar', () => {
	it('is the library flow sidebar and nothing else', () => {
		const wrapper = mount(FlowDetailSidebar)

		expect(wrapper.findComponent({ name: 'CnFlowSidebar' }).exists()).toBe(true)
		expect(wrapper.element.className).toBe('flow-sidebar')
	})
})
