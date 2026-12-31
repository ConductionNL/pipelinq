// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client and contact create dialogs the lead, request and contactmoment
 * forms share: each shows only while it is open, gets the typed name (and the
 * contact its client), the client dialog stays on the page, and every outcome
 * goes back to the form unchanged.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('../../src/dialogs/ClientCreateDialog.vue', () => ({
	default: {
		name: 'ClientCreateDialog',
		props: { name: String, stayOnPage: Boolean },
		emits: ['created', 'close'],
		render: () => h('div', { class: 'client-dialog' }),
	},
}))
vi.mock('../../src/dialogs/ContactCreateDialog.vue', () => ({
	default: {
		name: 'ContactCreateDialog',
		props: ['name', 'client'],
		emits: ['created', 'close'],
		render: () => h('div', { class: 'contact-dialog' }),
	},
}))

const { default: LinkedPartyCreateDialogs } =
	await import('../../src/components/LinkedPartyCreateDialogs.vue')

/**
 * @param {object} props The component props.
 * @return {object} The mounted component.
 */
function mountDialogs(props = {}) {
	return mount(LinkedPartyCreateDialogs, { props })
}

describe('LinkedPartyCreateDialogs', () => {
	it('shows neither dialog while both are closed', () => {
		const wrapper = mountDialogs()
		expect(wrapper.find('.client-dialog').exists()).toBe(false)
		expect(wrapper.find('.contact-dialog').exists()).toBe(false)
	})

	it('opens the client dialog with the typed name, staying on the page', () => {
		const wrapper = mountDialogs({ clientOpen: true, name: 'Acme' })
		const dialog = wrapper.findComponent({ name: 'ClientCreateDialog' })
		expect(dialog.props()).toEqual({ name: 'Acme', stayOnPage: true })
		expect(wrapper.find('.contact-dialog').exists()).toBe(false)
	})

	it('opens the contact dialog with the typed name and the chosen client', () => {
		const wrapper = mountDialogs({
			contactOpen: true,
			client: 'c-1',
			name: 'Jan',
		})
		const dialog = wrapper.findComponent({ name: 'ContactCreateDialog' })
		expect(dialog.props()).toEqual({ name: 'Jan', client: 'c-1' })
		expect(wrapper.find('.client-dialog').exists()).toBe(false)
	})

	it('passes every outcome back unchanged', () => {
		const wrapper = mountDialogs({ clientOpen: true, contactOpen: true })
		const client = wrapper.findComponent({ name: 'ClientCreateDialog' })
		const contact = wrapper.findComponent({ name: 'ContactCreateDialog' })
		client.vm.$emit('created', 'c-9', { name: 'Acme' })
		client.vm.$emit('close')
		contact.vm.$emit('created', { id: 'k-1' })
		contact.vm.$emit('close')
		expect(wrapper.emitted('clientCreated')).toEqual([['c-9', { name: 'Acme' }]])
		expect(wrapper.emitted('clientClose')).toHaveLength(1)
		expect(wrapper.emitted('contactCreated')).toEqual([[{ id: 'k-1' }]])
		expect(wrapper.emitted('contactClose')).toHaveLength(1)
	})
})
