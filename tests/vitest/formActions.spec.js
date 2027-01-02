// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Cancel and Save of the inline request and lead forms: Save reads Create for
 * a new record and Save for an existing one, locks while the form cannot be
 * saved, and both buttons emit.
 *
 * @spec none, no behaviour change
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
				[this.$slots.default?.()],
			)
		},
	},
}))

globalThis.t = (_app, text) => text
const global = { mocks: { t: globalThis.t } }

let FormActions
beforeAll(async () => {
	FormActions = (await import('../../src/components/FormActions.vue')).default
})

/**
 * @param {object} props The component props.
 * @return {object} The mounted component.
 */
function mountActions(props = {}) {
	return mount(FormActions, { props, global })
}

describe('FormActions', () => {
	it('offers Cancel and Create for a new record, and emits both', async () => {
		const wrapper = mountActions()
		const [cancel, save] = wrapper.findAll('button')
		expect(wrapper.classes()).toContain('form-actions')
		expect([cancel.text(), save.text()]).toEqual(['Cancel', 'Create'])
		expect(save.element.disabled).toBe(false)
		await cancel.trigger('click')
		await save.trigger('click')
		expect(wrapper.emitted('cancel')).toHaveLength(1)
		expect(wrapper.emitted('save')).toHaveLength(1)
	})

	it('reads Save for an existing record', () => {
		const save = mountActions({ isEdit: true }).findAll('button')[1]
		expect(save.text()).toBe('Save')
	})

	it('locks Save while the form cannot be saved', () => {
		const save = mountActions({ blocked: true }).findAll('button')[1]
		expect(save.element.disabled).toBe(true)
	})
})
