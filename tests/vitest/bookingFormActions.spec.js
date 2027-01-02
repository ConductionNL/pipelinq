// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Save and Cancel under a booking form: the test ids follow the form's
 * prefix, Save locks while the form is not valid, and each button emits
 * its own event.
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

let BookingFormActions

beforeAll(async () => {
	globalThis.t = (app, text) => text
	BookingFormActions = (
		await import('../../src/components/bookings/BookingFormActions.vue')
	).default
})

/**
 * @param {object} props The component's props.
 * @return {object} The wrapper.
 */
function actions(props) {
	return mount(BookingFormActions, {
		props: { testidPrefix: 'service-form', ...props },
		global: { mocks: { t: globalThis.t } },
	})
}

describe('BookingFormActions', () => {
	it('names its buttons after the form and emits save and cancel', async () => {
		const w = actions({})
		const save = w.find('[data-testid="service-form-save"]')
		const cancel = w.find('[data-testid="service-form-cancel"]')
		expect(save.text()).toBe('Save')
		expect(cancel.text()).toBe('Cancel')
		expect(save.attributes('disabled')).toBeUndefined()
		await save.trigger('click')
		await cancel.trigger('click')
		expect(w.emitted('save')).toHaveLength(1)
		expect(w.emitted('cancel')).toHaveLength(1)
	})

	it('locks Save, and only Save, while the form cannot be saved', async () => {
		const w = actions({ testidPrefix: 'resource-form', disabled: true })
		const save = w.find('[data-testid="resource-form-save"]')
		const cancel = w.find('[data-testid="resource-form-cancel"]')
		expect(save.attributes('disabled')).toBeDefined()
		expect(cancel.attributes('disabled')).toBeUndefined()
		await cancel.trigger('click')
		expect(w.emitted('cancel')).toHaveLength(1)
		expect(w.emitted('save')).toBeUndefined()
	})
})
