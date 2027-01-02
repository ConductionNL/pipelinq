// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

// The two modals that send something about the lead's waiting quote (Send for
// signing, Send reminder) share waitingQuoteSendMixin: reading the quote and
// its recipient, the send, the page refresh, and the failure lines.

import { flushPromises, mount } from '@vue/test-utils'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const quotes = vi.hoisted(() => ({
	fetchQuoteRecipient: vi.fn(),
	sendQuoteForSigning: vi.fn(),
	sendQuoteReminder: vi.fn(),
}))
const acceptance = vi.hoisted(() => ({
	fetchWaitingQuote: vi.fn(),
	rowId: (row) => row?.id || '',
}))
const bus = vi.hoisted(() => ({ emit: vi.fn() }))

vi.mock('../../src/services/quotes.js', () => quotes)
vi.mock('../../src/services/quoteAcceptance.js', () => acceptance)
vi.mock('@nextcloud/event-bus', () => bus)
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name'],
		render() {
			return h('div', { role: 'dialog' }, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	},
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: { disabled: Boolean },
		emits: ['click'],
		render() {
			return h(
				'button',
				{ type: 'button', onClick: () => this.$emit('click') },
				this.$slots.default?.(),
			)
		},
	},
}))

const LEAD = 'lead-7'
const QUOTE = { id: 'q-9', number: 'OFF-2026-0009', title: 'Nieuw dak' }

let Signing
let Reminder

beforeAll(async () => {
	globalThis.t = (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m))
	Signing = (await import('../../src/modals/SendQuoteForSigningModal.vue')).default
	Reminder = (await import('../../src/modals/SendQuoteReminderModal.vue')).default
})

beforeEach(() => {
	Object.values(quotes).forEach((fn) => fn.mockReset())
	acceptance.fetchWaitingQuote.mockReset()
	bus.emit.mockReset()
	acceptance.fetchWaitingQuote.mockResolvedValue(QUOTE)
	quotes.fetchQuoteRecipient.mockResolvedValue({
		email: 'kees@example.nl',
		name: 'Kees',
	})
})

/**
 * @param {object} component The modal.
 * @param {object} options props and route.
 * @return {object} The wrapper.
 */
function mountModal(component, { props = {}, path = `/leads/${LEAD}` } = {}) {
	return mount(component, {
		props,
		global: {
			mixins: [{ methods: { t: globalThis.t } }],
			mocks: { $route: { path, params: { id: LEAD } } },
		},
	})
}

/**
 * @param {number} status The HTTP status.
 * @param {string} message The server's message.
 * @return {Error} A failed axios request.
 */
function failure(status, message) {
	return Object.assign(new Error('x'), {
		response: { status, data: message ? { message } : {} },
	})
}

describe('waitingQuoteSendMixin: the lead', () => {
	it('reads the lead from the route on a lead page', async () => {
		mountModal(Reminder)
		await flushPromises()
		expect(acceptance.fetchWaitingQuote).toHaveBeenCalledWith(LEAD)
		expect(quotes.fetchQuoteRecipient).toHaveBeenCalledWith(LEAD)
	})

	it('prefers the leadId prop over the route', async () => {
		mountModal(Reminder, { props: { leadId: 'other' } })
		await flushPromises()
		expect(acceptance.fetchWaitingQuote).toHaveBeenCalledWith('other')
	})

	it('has no lead off a lead page', async () => {
		mountModal(Reminder, { path: '/clients/c-1' })
		await flushPromises()
		expect(acceptance.fetchWaitingQuote).toHaveBeenCalledWith('')
	})

	it('names the quote by its title when it has no number', async () => {
		acceptance.fetchWaitingQuote.mockResolvedValue({ id: 'q', title: 'Dak' })
		const w = mountModal(Reminder)
		await flushPromises()
		expect(w.vm.quoteNumber).toBe('Dak')
		expect(w.text()).toContain('quote Dak goes to Kees (kees@example.nl)')
	})

	it('says the quote could not be read when loading fails', async () => {
		acceptance.fetchWaitingQuote.mockRejectedValue(new Error('down'))
		const w = mountModal(Reminder)
		await flushPromises()
		expect(w.vm.loading).toBe(false)
		expect(w.text()).toContain('The quote could not be read.')
	})
})

describe.each([
	['SendQuoteReminderModal', () => Reminder, 'sendQuoteReminder', 'reminder-send'],
	[
		'SendQuoteForSigningModal',
		() => Signing,
		'sendQuoteForSigning',
		'signing-send',
	],
])('%s', (name, component, request, sendId) => {
	it('sends the waiting quote for the lead and refreshes the page', async () => {
		quotes[request].mockResolvedValue({
			number: QUOTE.number,
			recipient: { email: 'kees@example.nl' },
			signer: { email: 'kees@example.nl' },
			contactMomentId: 'cm-1',
		})
		const w = mountModal(component())
		await flushPromises()
		await w.vm.send()
		expect(quotes[request]).toHaveBeenCalledWith(LEAD, 'q-9')
		expect(bus.emit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(w.vm.result.number).toBe(QUOTE.number)
		expect(w.vm.sending).toBe(false)
		expect(w.vm.error).toBe('')
	})

	it('says the quote no longer waits on a 409, and does not refresh', async () => {
		quotes[request].mockRejectedValue(failure(409, 'gone'))
		const w = mountModal(component())
		await flushPromises()
		await w.vm.send()
		expect(w.vm.error).toBe(
			'This lead has no sent quote that waits for the client.',
		)
		expect(bus.emit).not.toHaveBeenCalled()
		expect(w.vm.sending).toBe(false)
	})

	it('sends from its send button', async () => {
		quotes[request].mockResolvedValue({
			number: QUOTE.number,
			recipient: { email: 'kees@example.nl' },
			signer: { email: 'kees@example.nl' },
			contactMomentId: 'cm-1',
		})
		const w = mountModal(component())
		await flushPromises()
		await w.find(`[data-testid="${sendId}"]`).trigger('click')
		await flushPromises()
		expect(quotes[request]).toHaveBeenCalledTimes(1)
	})
})

describe('the failure lines of each modal', () => {
	it.each([
		[422, 'No email on file', 'No email on file'],
		[503, 'Signing service down', 'Signing service down'],
		[422, '', 'The quote could not be sent for signing.'],
		[500, 'boom', 'The quote could not be sent for signing.'],
		[undefined, '', 'The quote could not be sent for signing.'],
	])(
		'signing: status %s with message "%s" shows "%s"',
		async (status, message, line) => {
			quotes.sendQuoteForSigning.mockRejectedValue(failure(status, message))
			const w = mountModal(Signing)
			await flushPromises()
			await w.vm.send()
			expect(w.vm.error).toBe(line)
		},
	)

	it.each([
		[
			422,
			'This lead has no contact or client with an email address. Add one, then send the reminder.',
		],
		[500, 'The reminder could not be sent.'],
		[503, 'The reminder could not be sent.'],
	])('reminder: status %s shows "%s"', async (status, line) => {
		quotes.sendQuoteReminder.mockRejectedValue(failure(status, 'server text'))
		const w = mountModal(Reminder)
		await flushPromises()
		await w.vm.send()
		expect(w.vm.error).toBe(line)
	})

	it('clears an earlier error when sending again', async () => {
		quotes.sendQuoteReminder
			.mockRejectedValueOnce(failure(500))
			.mockResolvedValueOnce({
				number: QUOTE.number,
				recipient: { email: 'kees@example.nl' },
				contactMomentId: 'cm-1',
			})
		const w = mountModal(Reminder)
		await flushPromises()
		await w.vm.send()
		expect(w.vm.error).not.toBe('')
		await w.vm.send()
		expect(w.vm.error).toBe('')
	})
})
