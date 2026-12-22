// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Cancel and Save of the campaign and journey form dialogs: Save carries the
 * dialog's test id, shows a spinner and locks while the save runs, locks while
 * the form cannot be saved, and both buttons emit.
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-campaign-owns-its-campaign-value-and-its-channel-vocabulary
 */

import { mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{ disabled: this.disabled, onClick: () => this.$emit('click') },
				[this.$slots.icon?.(), this.$slots.default?.()],
			)
		},
	},
	NcLoadingIcon: { name: 'NcLoadingIcon', render: () => h('i', 'spinner') },
}))

globalThis.t = (_app, text) => text
const global = { mocks: { t: globalThis.t } }

let DialogSaveActions
beforeAll(async () => {
	DialogSaveActions = (await import('../../src/components/DialogSaveActions.vue'))
		.default
})

/**
 * @param {object} props The component props.
 * @return {object} The mounted component.
 */
function mountActions(props = {}) {
	return mount(DialogSaveActions, { props, global })
}

describe('DialogSaveActions', () => {
	it('offers Cancel and Save, with the test id on Save, and emits both', async () => {
		const wrapper = mountActions({ saveTestid: 'journey-form-save' })
		const [cancel, save] = wrapper.findAll('button')
		expect([cancel.text(), save.text()]).toEqual(['Cancel', 'Save'])
		expect(save.attributes('data-testid')).toBe('journey-form-save')
		expect(save.element.disabled).toBe(false)
		await cancel.trigger('click')
		await save.trigger('click')
		expect(wrapper.emitted('cancel')).toHaveLength(1)
		expect(wrapper.emitted('save')).toHaveLength(1)
	})

	it('shows a spinner and locks Save while saving', () => {
		const idle = mountActions()
		expect(idle.findComponent({ name: 'NcLoadingIcon' }).exists()).toBe(false)
		const saving = mountActions({ saving: true })
		const save = saving.findAll('button')[1]
		expect(save.element.disabled).toBe(true)
		expect(saving.findComponent({ name: 'NcLoadingIcon' }).exists()).toBe(true)
	})

	it('locks Save while the form cannot be saved', () => {
		const save = mountActions({ blocked: true }).findAll('button')[1]
		expect(save.element.disabled).toBe(true)
	})
})
