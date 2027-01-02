// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The parts the admin sections that edit their rows in place share: the
 * Cancel and Save buttons, the add button, and the answer to the delete dialog.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['variant'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{ onClick: () => this.$emit('click') },
				this.$slots.default?.(),
			)
		},
	},
}))
vi.stubGlobal('t', (app, text) => text)

const { default: InlineEditActions } =
	await import('../../src/components/admin/InlineEditActions.vue')
const { default: AddRowButton } =
	await import('../../src/components/admin/AddRowButton.vue')
const { default: inlineEditRowsMixin } =
	await import('../../src/components/admin/inlineEditRowsMixin.js')

describe('InlineEditActions', () => {
	it('emits cancel from the first button and save from the second', async () => {
		const wrapper = mount(InlineEditActions, {
			global: { mocks: { t: (a, s) => s } },
		})
		const buttons = wrapper.findAll('button')

		expect(buttons.map((b) => b.text())).toEqual(['Cancel', 'Save'])

		await buttons[0].trigger('click')
		expect(wrapper.emitted('cancel')).toHaveLength(1)
		expect(wrapper.emitted('save')).toBeUndefined()

		await buttons[1].trigger('click')
		expect(wrapper.emitted('save')).toHaveLength(1)
	})
})

describe('AddRowButton', () => {
	it('shows its label and emits add when clicked', async () => {
		const wrapper = mount(AddRowButton, {
			props: { label: 'Add skill' },
			global: { stubs: { Plus: true } },
		})

		expect(wrapper.text()).toContain('Add skill')

		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('add')).toHaveLength(1)
	})
})

describe('inlineEditRowsMixin.settleDelete', () => {
	function host(deleting) {
		const setResult = vi.fn()
		return { deleting, $refs: { deleteDialog: { setResult } }, setResult }
	}

	it('deletes the asked row and reports success to the dialog', async () => {
		const self = host({ id: 'a1' })
		const deleteRow = vi.fn().mockResolvedValue(true)

		await inlineEditRowsMixin.methods.settleDelete.call(
			self,
			{ error: null },
			deleteRow,
		)

		expect(deleteRow).toHaveBeenCalledWith('a1')
		expect(self.setResult).toHaveBeenCalledWith({ success: true })
	})

	it('reports the store error when the delete failed, else a generic one', async () => {
		const failed = host({ id: 'a1' })
		await inlineEditRowsMixin.methods.settleDelete.call(
			failed,
			{ error: 'Boom' },
			async () => false,
		)
		expect(failed.setResult).toHaveBeenCalledWith({ error: 'Boom' })

		const generic = host({ id: 'a2' })
		await inlineEditRowsMixin.methods.settleDelete.call(
			generic,
			{ error: null },
			async () => false,
		)
		expect(generic.setResult).toHaveBeenCalledWith({ error: 'Deleting failed.' })
	})
})
