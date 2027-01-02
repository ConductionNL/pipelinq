// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Cancel and submit in the footer of a POS dialog: both locked while the
 * save runs, submit also while the dialog cannot be submitted, and the
 * submit button saying "Saving…" meanwhile.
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
				this.$slots.default?.(),
			)
		},
	},
}))

let PosDialogActions

beforeAll(async () => {
	globalThis.t = (app, text) => text
	PosDialogActions = (await import('../../src/components/pos/PosDialogActions.vue')).default
})

/**
 * @param {object} props The component's props.
 * @return {object} The wrapper.
 */
function actions(props) {
	return mount(PosDialogActions, {
		props: { submitLabel: 'Add tender', ...props },
		global: { mocks: { t: globalThis.t } },
	})
}

describe('PosDialogActions', () => {
	it('offers Cancel and the submit label, both enabled', async () => {
		const w = actions({})
		const [cancel, submit] = w.findAll('button')
		expect(cancel.text()).toBe('Cancel')
		expect(submit.text()).toBe('Add tender')
		expect(cancel.attributes('disabled')).toBeUndefined()
		expect(submit.attributes('disabled')).toBeUndefined()
		await cancel.trigger('click')
		await submit.trigger('click')
		expect(w.emitted('cancel')).toHaveLength(1)
		expect(w.emitted('submit')).toHaveLength(1)
	})

	it('locks both and says Saving… while the save runs', () => {
		const [cancel, submit] = actions({ saving: true }).findAll('button')
		expect(cancel.attributes('disabled')).toBeDefined()
		expect(submit.attributes('disabled')).toBeDefined()
		expect(submit.text()).toBe('Saving…')
	})

	it('locks only submit while the dialog is blocked', () => {
		const [cancel, submit] = actions({ blocked: true }).findAll('button')
		expect(cancel.attributes('disabled')).toBeUndefined()
		expect(submit.attributes('disabled')).toBeDefined()
	})
})
