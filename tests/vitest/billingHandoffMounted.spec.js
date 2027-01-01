// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client's billing handoff section mounted: it stays empty unless billing
 * is available, offers the send to a manager, the Shillinq link to anyone
 * else, and shows each answer in the card that fits it.
 *
 * @spec openspec/specs/time-approval-workflow/spec.md#requirement-approved-time-entries-are-emitted-to-shillinqs-time-intake
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const api = vi.hoisted(() => ({
	getBillingHandoffAvailability: vi.fn(),
	sendToBilling: vi.fn(),
}))
vi.mock('../../src/services/billingHandoffApi.js', () => api)
vi.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: defineComponent({
		name: 'NcLoadingIcon',
		render: () => h('span', { class: 'loading' }),
	}),
	NcNoteCard: defineComponent({
		name: 'NcNoteCard',
		props: ['type'],
		render() {
			return h(
				'div',
				{ class: 'note', 'data-type': this.type },
				this.$slots.default?.(),
			)
		},
	}),
	NcButton: defineComponent({
		name: 'NcButton',
		props: ['disabled', 'href'],
		emits: ['click'],
		render() {
			return h(
				this.href ? 'a' : 'button',
				{
					href: this.href,
					disabled: this.disabled,
					onClick: () => this.$emit('click'),
				},
				this.$slots.default?.(),
			)
		},
	}),
}))

let Section

beforeAll(async () => {
	globalThis.t = (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, k) => String(vars[k] ?? m))
	globalThis.n = (app, singular, plural, count, vars = {}) =>
		(count === 1 ? singular : plural).replace(/\{(\w+)\}/g, (m, k) =>
			String(vars[k] ?? m),
		)
	Section = (
		await import('../../src/components/billing/ClientBillingHandoffSection.vue')
	).default
}, 60000)

beforeEach(() => {
	api.getBillingHandoffAvailability.mockReset()
	api.sendToBilling.mockReset()
})

const global = { mixins: [{ methods: { t: (app, text) => text } }] }

/**
 * Mount the section for a client with the given availability.
 *
 * @param {object} availability What the API says.
 * @return {Promise<object>} The wrapper.
 */
async function mounted(availability) {
	api.getBillingHandoffAvailability.mockResolvedValue(availability)
	const wrapper = mount(Section, { props: { clientId: 'client-1' }, global })
	await flushPromises()
	return wrapper
}

describe('ClientBillingHandoffSection mounted', () => {
	it('renders nothing without a client, without billing, or when the check fails', async () => {
		const none = mount(Section, { global })
		await flushPromises()
		expect(none.html()).toBe('<!--v-if-->')
		expect(api.getBillingHandoffAvailability).not.toHaveBeenCalled()

		const unavailable = await mounted({
			available: false,
			deepLinkUrl: '',
			isManager: true,
		})
		expect(unavailable.find('.client-billing-handoff-section').exists()).toBe(
			false,
		)

		api.getBillingHandoffAvailability.mockRejectedValue(new Error('offline'))
		const failed = mount(Section, { props: { clientId: 'client-1' }, global })
		await flushPromises()
		expect(failed.find('.client-billing-handoff-section').exists()).toBe(false)
	})

	it('offers the period and the send to a manager when billing is available', async () => {
		const wrapper = await mounted({
			available: true,
			deepLinkUrl: 'https://shillinq.example/x',
			isManager: true,
		})

		expect(api.getBillingHandoffAvailability).toHaveBeenCalledWith('client-1')
		expect(wrapper.find('#billing-handoff-period-start').element.value).toMatch(
			/^\d{4}-\d{2}-01$/,
		)
		expect(wrapper.find('#billing-handoff-period-end').element.value).toMatch(
			/^\d{4}-\d{2}-\d{2}$/,
		)
		expect(wrapper.find('[data-testid="billing-handoff-send"]').exists()).toBe(
			true,
		)
		expect(wrapper.find('a').exists()).toBe(false)
	})

	it('gives anyone else the link to Shillinq and no send', async () => {
		const wrapper = await mounted({
			available: true,
			deepLinkUrl: 'https://shillinq.example/x',
			isManager: false,
		})

		expect(wrapper.find('[data-testid="billing-handoff-send"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('a').attributes('href')).toBe(
			'https://shillinq.example/x',
		)
		expect(wrapper.find('a').text()).toBe('Continue in Shillinq')
	})

	it('disables the send while a period date is empty and sends the chosen period', async () => {
		const wrapper = await mounted({
			available: true,
			deepLinkUrl: '',
			isManager: true,
		})
		const send = () => wrapper.find('[data-testid="billing-handoff-send"]')
		api.sendToBilling.mockResolvedValue({
			status: 'synced',
			invoiceNumber: 'CONCEPT-1',
			entryCount: 3,
		})

		await wrapper.find('#billing-handoff-period-start').setValue('')
		expect(send().element.disabled).toBe(true)

		await wrapper.find('#billing-handoff-period-start').setValue('2026-11-01')
		await wrapper.find('#billing-handoff-period-end').setValue('2026-11-30')
		expect(send().element.disabled).toBe(false)
		await send().trigger('click')
		await flushPromises()

		expect(api.sendToBilling).toHaveBeenCalledWith(
			'client-1',
			'2026-11-01',
			'2026-11-30',
		)
		expect(wrapper.find('.note').attributes('data-type')).toBe('success')
		expect(wrapper.find('.note').text()).toBe(
			'Sent to billing — draft invoice CONCEPT-1 created (3 entries).',
		)
	})

	it.each([
		[
			{ status: 'synced', duplicated: true, invoiceNumber: 'CONCEPT-1' },
			'success',
			'Already sent — Shillinq returned the existing draft invoice CONCEPT-1.',
		],
		[
			{ status: 'synced', invoiceNumber: 'CONCEPT-2', entryCount: 1 },
			'success',
			'Sent to billing — draft invoice CONCEPT-2 created (1 entry).',
		],
		[
			{ status: 'empty' },
			'success',
			'No approved, un-billed hours in this period.',
		],
		[
			{ status: 'conflict' },
			'warning',
			'This batch is already being processed by Shillinq — try again shortly.',
		],
		[
			{ status: 'unmapped', message: 'No rate for Bob' },
			'error',
			'No rate for Bob',
		],
		[
			{ status: 'unmapped' },
			'error',
			'Shillinq could not resolve this client or a rate. Check the Shillinq organisation reference on this client.',
		],
		[{ status: 'failed' }, 'error', 'Could not send this batch to billing.'],
	])('shows %j as a %s card', async (result, type, text) => {
		const wrapper = await mounted({
			available: true,
			deepLinkUrl: '',
			isManager: true,
		})
		api.sendToBilling.mockResolvedValue(result)

		await wrapper.find('[data-testid="billing-handoff-send"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('.note').attributes('data-type')).toBe(type)
		expect(wrapper.find('.note').text()).toBe(text)
	})

	it('shows what the server refused with, or a plain failure when it said nothing', async () => {
		const wrapper = await mounted({
			available: true,
			deepLinkUrl: '',
			isManager: true,
		})
		const send = () =>
			wrapper.find('[data-testid="billing-handoff-send"]').trigger('click')

		api.sendToBilling.mockRejectedValueOnce({
			response: { data: { status: 'failed', message: 'Shillinq is down' } },
		})
		await send()
		await flushPromises()
		expect(wrapper.find('.note').text()).toBe('Shillinq is down')

		api.sendToBilling.mockRejectedValueOnce(new Error('network'))
		await send()
		await flushPromises()
		expect(wrapper.find('.note').attributes('data-type')).toBe('error')
		expect(wrapper.find('.note').text()).toBe(
			'Could not send this batch to billing.',
		)
	})
})
