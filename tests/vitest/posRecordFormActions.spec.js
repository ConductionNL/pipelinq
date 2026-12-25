// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Save and Delete of the POS role and staff forms: Delete only for an
 * existing record, both locked while a request runs, Save also while the form
 * misses a required field, and the forms wire both buttons to their own save
 * and to the delete confirmation.
 *
 * @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#8.2
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const axios = vi.hoisted(() => ({
	get: vi.fn(async () => ({ data: { role: { name: 'Kassa' } } })),
	post: vi.fn(),
	put: vi.fn(async () => ({ data: {} })),
	delete: vi.fn(),
}))

vi.mock('@nextcloud/axios', () => ({ default: axios }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{ disabled: this.disabled, onClick: () => this.$emit('click') },
				this.$slots.default?.(),
			)
		},
	},
	NcCheckboxRadioSwitch: { render: () => null },
	NcLoadingIcon: { render: () => null },
	NcSelect: { render: () => null },
	NcTextField: { render: () => null },
}))
vi.mock('../../src/dialogs/ConfirmDialog.vue', () => ({
	default: { name: 'ConfirmDialog', render: () => null },
}))

globalThis.t = (_app, text) => text
const global = { mocks: { t: globalThis.t } }

let PosRecordFormActions
let PosRoleForm
beforeAll(async () => {
	PosRecordFormActions = (
		await import('../../src/components/pos/PosRecordFormActions.vue')
	).default
	PosRoleForm = (await import('../../src/views/pos/PosRoleForm.vue')).default
}, 60000)

/**
 * @param {object} wrapper The mounted component.
 * @return {Array<{text: string, disabled: boolean}>} The buttons as shown.
 */
function buttons(wrapper) {
	return wrapper
		.findAll('button')
		.map((b) => ({ text: b.text(), disabled: b.element.disabled }))
}

describe('PosRecordFormActions', () => {
	it('offers only Save for a new record', () => {
		const wrapper = mount(PosRecordFormActions, {
			props: { isNew: true },
			global,
		})
		expect(buttons(wrapper)).toEqual([{ text: 'Save', disabled: false }])
	})

	it('offers Save and Delete for an existing record and emits each', async () => {
		const wrapper = mount(PosRecordFormActions, { global })
		expect(buttons(wrapper)).toEqual([
			{ text: 'Save', disabled: false },
			{ text: 'Delete', disabled: false },
		])
		const [save, remove] = wrapper.findAll('button')
		await save.trigger('click')
		await remove.trigger('click')
		expect(wrapper.emitted('save')).toHaveLength(1)
		expect(wrapper.emitted('delete')).toHaveLength(1)
	})

	it('locks Save while the form is incomplete', () => {
		const wrapper = mount(PosRecordFormActions, {
			props: { blocked: true },
			global,
		})
		expect(buttons(wrapper)).toEqual([
			{ text: 'Save', disabled: true },
			{ text: 'Delete', disabled: false },
		])
	})

	it('locks both while a request runs', () => {
		const wrapper = mount(PosRecordFormActions, {
			props: { saving: true },
			global,
		})
		expect(buttons(wrapper)).toEqual([
			{ text: 'Saving…', disabled: true },
			{ text: 'Delete', disabled: true },
		])
	})
})

describe('PosRoleForm actions', () => {
	it('wires Save to the save and Delete to the confirmation', async () => {
		const wrapper = mount(PosRoleForm, { props: { id: 'r1' }, global })
		await flushPromises()
		const actions = wrapper.findComponent(PosRecordFormActions)
		expect(actions.props()).toEqual({
			saving: false,
			blocked: false,
			isNew: false,
		})
		actions.vm.$emit('delete')
		expect(wrapper.vm.showDeleteConfirm).toBe(true)
		actions.vm.$emit('save')
		await flushPromises()
		expect(axios.put).toHaveBeenCalledTimes(1)
	})

	it('blocks Save on a new role until it has a name', async () => {
		const wrapper = mount(PosRoleForm, { global })
		const actions = wrapper.findComponent(PosRecordFormActions)
		expect(actions.props('blocked')).toBe(true)
		expect(actions.props('isNew')).toBe(true)
		wrapper.vm.form.name = 'Kassa'
		await wrapper.vm.$nextTick()
		expect(actions.props('blocked')).toBe(false)
	})
})
