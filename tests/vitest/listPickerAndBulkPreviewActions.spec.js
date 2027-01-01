// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two small dialog parts mounted: the list picker (one button per choice that
 * emits the choice's value) and the footer of a bulk dialog that previews
 * before it commits (Cancel, then Preview, then Confirm).
 *
 * @spec openspec/changes/clients-registry-numbers-and-enrichment/tasks.md#task-4.2
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: defineComponent({
		name: 'CnDialog',
		props: ['name', 'width'],
		emits: ['closing'],
		render() {
			return h('div', { 'data-name': this.name }, this.$slots.default?.())
		},
	}),
}))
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
				[this.$slots.icon?.(), this.$slots.default?.()],
			)
		},
	}),
	NcLoadingIcon: defineComponent({
		name: 'NcLoadingIcon',
		render: () => h('span', { class: 'loading' }),
	}),
}))
vi.mock('vue-material-design-icons/Check.vue', () => ({
	default: defineComponent({
		name: 'Check',
		render: () => h('i', { class: 'check' }),
	}),
}))

const { default: ListPickerDialog } =
	await import('../../src/dialogs/ListPickerDialog.vue')
const { default: BulkPreviewActions } =
	await import('../../src/components/BulkPreviewActions.vue')

const translate = { mixins: [{ methods: { t: (app, text) => text } }] }

describe('ListPickerDialog', () => {
	const choices = [
		{ key: 'low', label: 'Low', value: 1, active: false },
		{ key: 'high', label: 'High', value: 3, active: true },
	]

	it('shows one button per choice, the active one as primary, under the given title', () => {
		const wrapper = mount(ListPickerDialog, {
			props: { title: 'Priority', choices },
		})

		expect(wrapper.find('[data-name]').attributes('data-name')).toBe('Priority')
		const buttons = wrapper.findAll('button')
		expect(
			buttons.map((button) => [
				button.text(),
				button.attributes('data-variant'),
			]),
		).toEqual([
			['Low', 'secondary'],
			['High', 'primary'],
		])
	})

	it('emits the value of the clicked choice, not its label', async () => {
		const wrapper = mount(ListPickerDialog, {
			props: { title: 'Priority', choices },
		})

		await wrapper.findAll('button')[0].trigger('click')
		await wrapper.findAll('button')[1].trigger('click')

		expect(wrapper.emitted('select')).toEqual([[1], [3]])
	})

	it('emits close when the dialog closes, and shows no button without choices', () => {
		const wrapper = mount(ListPickerDialog)

		expect(wrapper.findAll('button')).toHaveLength(0)
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('closing')
		expect(wrapper.emitted('close')).toHaveLength(1)
	})
})

describe('BulkPreviewActions', () => {
	/**
	 * @param {object} props The props of the footer.
	 * @return {object} The mounted footer.
	 */
	function footer(props = {}) {
		return mount(BulkPreviewActions, {
			props: { testidPrefix: 'bulk', ...props },
			global: translate,
		})
	}

	it('offers Cancel and a Preview that waits for what a preview needs', () => {
		const wrapper = footer()

		expect(wrapper.findAll('button').map((button) => button.text())).toEqual([
			'Cancel',
			'Preview',
		])
		expect(wrapper.find('[data-testid="bulk-preview"]').element.disabled).toBe(
			true,
		)
		expect(wrapper.find('[data-testid="bulk-confirm"]').exists()).toBe(false)
	})

	it('enables Preview when the dialog can preview, and disables it again while one runs, with a spinner', () => {
		expect(
			footer({ canPreview: true }).find('[data-testid="bulk-preview"]').element
				.disabled,
		).toBe(false)

		const running = footer({ canPreview: true, previewing: true })
		expect(running.find('[data-testid="bulk-preview"]').element.disabled).toBe(
			true,
		)
		expect(running.find('.loading').exists()).toBe(true)
	})

	it('swaps Preview for Confirm once a preview stands, and confirms only when it changes something', () => {
		const empty = footer({ previewed: true, changed: 0 })
		expect(empty.findAll('button').map((button) => button.text())).toEqual([
			'Cancel',
			'Confirm',
		])
		expect(empty.find('[data-testid="bulk-preview"]').exists()).toBe(false)
		expect(empty.find('[data-testid="bulk-confirm"]').element.disabled).toBe(
			true,
		)

		const ready = footer({ previewed: true, changed: 4 })
		expect(ready.find('[data-testid="bulk-confirm"]').element.disabled).toBe(
			false,
		)
		expect(ready.find('.check').exists()).toBe(true)

		expect(
			footer({ previewed: true, changed: 4, committing: true }).find(
				'[data-testid="bulk-confirm"]',
			).element.disabled,
		).toBe(true)
	})

	it('emits close, preview and confirm from their buttons, and locks Cancel while committing', async () => {
		const wrapper = footer({ canPreview: true })
		await wrapper.findAll('button')[0].trigger('click')
		await wrapper.find('[data-testid="bulk-preview"]').trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(wrapper.emitted('preview')).toHaveLength(1)

		const confirm = footer({ previewed: true, changed: 2 })
		await confirm.find('[data-testid="bulk-confirm"]').trigger('click')
		expect(confirm.emitted('confirm')).toHaveLength(1)

		expect(
			footer({ previewed: true, changed: 2, committing: true }).findAll(
				'button',
			)[0].element.disabled,
		).toBe(true)
	})
})
