// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The incoming-call card is the caller the screen pop never had. These tests
 * start where a real call starts for the browser, the answer of
 * `GET /api/cti/incoming-call`, and follow it to the lookup, the chooser, the
 * new-contact form and the record that opens.
 *
 * THE FAILURE THIS GUARDS is the one the spec recorded for months: modals with
 * tests of their own and no page that mounts them. So the last block reads
 * App.vue, the only place the card is mounted, and the first block proves the
 * card stays silent on an install without telephony.
 *
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md
 */

import { getLanguage } from '@nextcloud/l10n'
import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const api = vi.hoisted(() => ({
	incomingCall: vi.fn(),
	screenPop: vi.fn(),
	customerSummary: vi.fn(),
	submitDisposition: vi.fn(),
	escalationQueues: vi.fn(),
}))
const store = vi.hoisted(() => ({
	liveLastEventAt: 0,
	subscribe: vi.fn(),
	unsubscribe: vi.fn(),
	fetchObject: vi.fn(),
	saveObject: vi.fn(),
}))
const dialogs = vi.hoisted(() => ({ showError: vi.fn() }))
const initialState = vi.hoisted(() => ({ loadState: vi.fn() }))

vi.mock('../../src/services/ctiApi.js', () => api)
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => store }))
vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('@nextcloud/initial-state', () => initialState)
vi.mock('@nextcloud/vue', () => {
	const shell = (name, tag) => ({
		name,
		inheritAttrs: true,
		render() {
			return h(tag, [
				this.$slots.icon?.(),
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	})
	return {
		NcButton: shell('NcButton', 'button'),
		NcCheckboxRadioSwitch: shell('NcCheckboxRadioSwitch', 'label'),
		NcDialog: shell('NcDialog', 'div'),
		NcSelect: shell('NcSelect', 'div'),
		NcLoadingIcon: shell('NcLoadingIcon', 'span'),
		NcTextArea: shell('NcTextArea', 'textarea'),
		NcTextField: shell('NcTextField', 'input'),
	}
})

vi.mock('@conduction/nextcloud-vue', () => {
	const shell = (name, tag) => ({
		name,
		inheritAttrs: true,
		props: ['name', 'eyebrow', 'subtitle', 'width', 'text', 'type'],
		render() {
			return h(
				tag,
				{
					'data-name': this.name,
					'data-eyebrow': this.eyebrow,
					'data-subtitle': this.subtitle,
					'data-text': this.text,
				},
				[this.$slots.default?.(), this.$slots.actions?.()],
			)
		},
	})
	return {
		CnDialog: shell('CnDialog', 'div'),
		CnNoteCard: shell('CnNoteCard', 'div'),
	}
})

globalThis.n = (_app, one, many, count) =>
	(count === 1 ? one : many).replace('%n', String(count))

globalThis.t = (_app, text, vars = {}) =>
	text.replace(/\{(\w+)\}/g, (_all, key) => vars[key] ?? `{${key}}`)

const {
	default: IncomingCallCard,
	POLL_MS,
	factsFrom,
} = await import('../../src/components/IncomingCallCard.vue')
const { default: ScreenPopModal } =
	await import('../../src/modals/ScreenPopModal.vue')
const { default: NewContactIntakeModal } =
	await import('../../src/modals/NewContactIntakeModal.vue')
const { default: CtiDispositionModal } =
	await import('../../src/modals/CtiDispositionModal.vue')

const CALL = {
	id: 'call-1',
	fromNumber: '+31612345678',
	queueName: 'Vergunningen',
	extension: '2',
	startedAt: '2026-10-12T14:00:00Z',
	answeredAt: '',
}
const SANNE = { id: 'client-sanne', name: 'Sanne de Vries', _matchType: 'client' }
const HENK = { id: 'contact-henk', name: 'Henk de Vries', _matchType: 'contact' }

let push

/**
 * Mount the card and let its first request settle.
 *
 * @return {Promise<object>} The wrapper.
 */
async function card() {
	push = vi.fn()
	const wrapper = mount(IncomingCallCard, {
		global: {
			mocks: {
				t: globalThis.t,
				$router: {
					push,
					resolve: ({ params }) => ({
						href: `/apps/pipelinq/tickets/${params.id}`,
					}),
				},
			},
		},
	})
	await flushPromises()
	await vi.advanceTimersByTimeAsync(0)
	await flushPromises()
	return wrapper
}

/**
 * The element with a test id, or a non-existing wrapper.
 *
 * @param {object} wrapper The mounted card.
 * @param {string} id The data-testid.
 * @return {object} The element wrapper.
 */
function part(wrapper, id) {
	return wrapper.find(`[data-testid="${id}"]`)
}

beforeEach(() => {
	vi.useFakeTimers()
	vi.setSystemTime(new Date('2026-10-12T14:00:08Z'))
	api.incomingCall.mockReset()
	api.screenPop.mockReset()
	api.customerSummary.mockReset().mockResolvedValue(null)
	store.subscribe.mockReset().mockResolvedValue('handle-1')
	store.unsubscribe.mockReset()
	store.fetchObject
		.mockReset()
		.mockResolvedValue({ id: 'call-1', title: 'CTI inbound call' })
	store.saveObject
		.mockReset()
		.mockImplementation(async (_type, data) => ({ id: 'saved-1', ...data }))
	dialogs.showError.mockReset()
	initialState.loadState
		.mockReset()
		.mockImplementation((_app, _key, fallback) => fallback)
})

afterEach(() => {
	vi.useRealTimers()
})

describe('an install without telephony', () => {
	it('shows nothing, looks nobody up and does not ask again', async () => {
		api.incomingCall.mockResolvedValue({
			enabled: false,
			delayMs: 0,
			call: null,
		})

		const wrapper = await card()
		await vi.advanceTimersByTimeAsync(POLL_MS * 3)

		expect(wrapper.html()).toBe('<!--v-if-->')
		expect(api.incomingCall).toHaveBeenCalledTimes(1)
		expect(api.screenPop).not.toHaveBeenCalled()
		expect(store.subscribe).not.toHaveBeenCalled()
	})

	it('asks nothing when the page says no screen pop can be on', async () => {
		initialState.loadState.mockImplementation((app, key, fallback) =>
			app === 'pipelinq' && key === 'settings'
				? { config: {}, screenPopPossible: false }
				: fallback,
		)

		const wrapper = await card()
		await vi.advanceTimersByTimeAsync(POLL_MS * 3)

		expect(wrapper.html()).toBe('<!--v-if-->')
		expect(api.incomingCall).not.toHaveBeenCalled()
		expect(store.subscribe).not.toHaveBeenCalled()
	})

	it('still asks when the page says a screen pop can be on', async () => {
		initialState.loadState.mockImplementation((app, key, fallback) =>
			key === 'settings' ? { config: {}, screenPopPossible: true } : fallback,
		)
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: null })

		await card()

		expect(api.incomingCall).toHaveBeenCalledTimes(1)
	})

	it('stays silent when the server refuses or fails', async () => {
		api.incomingCall.mockRejectedValue(
			new Error('Request failed with status code 403'),
		)

		const wrapper = await card()
		await vi.advanceTimersByTimeAsync(POLL_MS * 3)

		expect(wrapper.html()).toBe('<!--v-if-->')
		expect(api.incomingCall).toHaveBeenCalledTimes(1)
		expect(dialogs.showError).not.toHaveBeenCalled()
	})
})

describe('telephony is on and nobody is calling', () => {
	it('shows no card, and keeps watching', async () => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: null })

		const wrapper = await card()

		expect(part(wrapper, 'incoming-call-card').exists()).toBe(false)
		expect(api.screenPop).not.toHaveBeenCalled()
		expect(store.subscribe).toHaveBeenCalledWith('ticket')

		await vi.advanceTimersByTimeAsync(POLL_MS)
		expect(api.incomingCall).toHaveBeenCalledTimes(2)
	})

	it('releases its watch when it is removed', async () => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: null })

		const wrapper = await card()
		wrapper.unmount()
		await vi.advanceTimersByTimeAsync(POLL_MS * 2)

		expect(store.unsubscribe).toHaveBeenCalledWith('handle-1')
		expect(api.incomingCall).toHaveBeenCalledTimes(1)
	})
})

describe('a call with one match', () => {
	beforeEach(() => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({
			action: 'navigate',
			matches: [SANNE],
			e164: '+31612345678',
			rawNumber: '06 12 34 56 78',
		})
	})

	it('looks the caller up by the number of the call, once', async () => {
		const wrapper = await card()
		await vi.advanceTimersByTimeAsync(POLL_MS)
		await flushPromises()

		expect(api.screenPop).toHaveBeenCalledTimes(1)
		expect(api.screenPop).toHaveBeenCalledWith('+31612345678')
		expect(part(wrapper, 'incoming-call-line').text()).toBe(
			'06 12 34 56 78 · queue Vergunningen · line 2',
		)
		expect(part(wrapper, 'incoming-call-match').text()).toContain(
			'Sanne de Vries',
		)
		expect(part(wrapper, 'incoming-call-match').text()).toContain('SV')
	})

	it('counts the seconds since the call started', async () => {
		const wrapper = await card()
		expect(part(wrapper, 'incoming-call-timer').text()).toBe('0:08')

		await vi.advanceTimersByTimeAsync(2000)
		expect(part(wrapper, 'incoming-call-timer').text()).toBe('0:10')
	})

	it('opens the client and links the call to them', async () => {
		const wrapper = await card()

		await part(wrapper, 'incoming-call-open').trigger('click')
		await flushPromises()

		expect(store.fetchObject).toHaveBeenCalledWith('ticket', 'call-1')
		expect(store.saveObject).toHaveBeenCalledWith('ticket', {
			id: 'call-1',
			title: 'CTI inbound call',
			client: 'client-sanne',
		})
		expect(push).toHaveBeenCalledWith({
			name: 'ClientDetail',
			params: { id: 'client-sanne' },
		})
		expect(part(wrapper, 'incoming-call-card').exists()).toBe(false)
	})

	it('opens the client of a mirrored call and writes no ticket', async () => {
		// A call from the call mirror (kcc-agent-panel 1b) has no contact
		// moment in Pipelinq: its id is a mirror row, never a ticket.
		api.incomingCall.mockResolvedValue({
			enabled: true,
			delayMs: 0,
			call: { ...CALL, id: 'mirror-row-1', source: 'mirror', queueName: '' },
		})
		const wrapper = await card()
		expect(api.screenPop).toHaveBeenCalledWith('+31612345678')

		await part(wrapper, 'incoming-call-open').trigger('click')
		await flushPromises()

		expect(store.fetchObject).not.toHaveBeenCalled()
		expect(store.saveObject).not.toHaveBeenCalled()
		expect(push).toHaveBeenCalledWith({
			name: 'ClientDetail',
			params: { id: 'client-sanne' },
		})
	})

	it('still opens the client when the link cannot be written', async () => {
		store.saveObject.mockRejectedValue(new Error('403'))
		const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
		const wrapper = await card()

		await part(wrapper, 'incoming-call-open').trigger('click')
		await flushPromises()

		expect(push).toHaveBeenCalledWith({
			name: 'ClientDetail',
			params: { id: 'client-sanne' },
		})
		warn.mockRestore()
	})

	it('offers a new contact when the agent says it is not this client', async () => {
		const wrapper = await card()

		await part(wrapper, 'incoming-call-reject').trigger('click')

		expect(part(wrapper, 'incoming-call-match').exists()).toBe(false)
		expect(part(wrapper, 'incoming-call-none').exists()).toBe(true)
		expect(part(wrapper, 'incoming-call-new').exists()).toBe(true)
		expect(push).not.toHaveBeenCalled()
	})

	it('stays closed for this call and shows the next one', async () => {
		const wrapper = await card()

		await part(wrapper, 'incoming-call-close').trigger('click')
		await vi.advanceTimersByTimeAsync(POLL_MS)
		await flushPromises()
		expect(part(wrapper, 'incoming-call-card').exists()).toBe(false)

		api.incomingCall.mockResolvedValue({
			enabled: true,
			delayMs: 0,
			call: { ...CALL, id: 'call-2', fromNumber: '+31786123341' },
		})
		await vi.advanceTimersByTimeAsync(POLL_MS)
		await flushPromises()
		// The card shows after the screen-pop delay, which is a timer even at 0 ms.
		await vi.advanceTimersByTimeAsync(10)

		expect(part(wrapper, 'incoming-call-card').exists()).toBe(true)
		expect(api.screenPop).toHaveBeenLastCalledWith('+31786123341')
	})

	it('goes away when the call ends', async () => {
		const wrapper = await card()
		expect(part(wrapper, 'incoming-call-card').exists()).toBe(true)

		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: null })
		store.liveLastEventAt = 1
		await wrapper.vm.refresh()
		await flushPromises()

		expect(part(wrapper, 'incoming-call-card').exists()).toBe(false)
	})

	it('waits for the configured delay before it shows', async () => {
		api.incomingCall.mockResolvedValue({
			enabled: true,
			delayMs: 2000,
			call: CALL,
		})

		const wrapper = await card()
		expect(part(wrapper, 'incoming-call-card').exists()).toBe(false)
		expect(api.screenPop).toHaveBeenCalledWith('+31612345678')

		await vi.advanceTimersByTimeAsync(2000)
		expect(part(wrapper, 'incoming-call-card').exists()).toBe(true)
	})
})

describe('the three facts under one match (task 2.3)', () => {
	const SUMMARY = {
		clientId: 'client-sanne',
		openTicketCount: 5,
		openTicketsByType: { request: 2, complaint: 1, melding: 0, interaction: 2 },
		lastActivityAt: '2026-10-01T09:30:00Z',
		awaitingCustomerCount: 1,
	}

	/**
	 * Answer a call whose number matches the given records.
	 *
	 * @param {Array<object>} matches The matches of the screen pop.
	 * @param {string} action The screen pop's action.
	 */
	function callMatching(matches, action = 'navigate') {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({
			action,
			matches,
			e164: '+31612345678',
			rawNumber: '06 12 34 56 78',
		})
	}

	it('shows the open work, the day of the last contact and what waits for the client', async () => {
		callMatching([SANNE])
		api.customerSummary.mockResolvedValue(SUMMARY)

		const wrapper = await card()

		expect(api.customerSummary).toHaveBeenCalledTimes(1)
		expect(api.customerSummary).toHaveBeenCalledWith('client-sanne')
		expect(part(wrapper, 'incoming-call-fact-open').text()).toBe(
			'2 requests, 1 complaint',
		)
		expect(part(wrapper, 'incoming-call-fact-last').text()).toBe(
			new Date('2026-10-01T09:30:00Z').toLocaleDateString(getLanguage(), {
				day: 'numeric',
				month: 'short',
			}),
		)
		expect(part(wrapper, 'incoming-call-fact-waiting').text()).toBe('1 ticket')
		expect(part(wrapper, 'incoming-call-facts').text()).toContain('Last contact')
	})

	it('says there was no contact yet when the client has no activity', async () => {
		callMatching([SANNE])
		api.customerSummary.mockResolvedValue({ ...SUMMARY, lastActivityAt: null })

		const wrapper = await card()

		expect(part(wrapper, 'incoming-call-fact-last').text()).toBe(
			'No contact yet',
		)
	})

	it('reads the summary of the client a matched contact belongs to', async () => {
		callMatching([{ ...HENK, client: 'client-bakkerij' }])
		api.customerSummary.mockResolvedValue(SUMMARY)

		const wrapper = await card()

		expect(api.customerSummary).toHaveBeenCalledWith('client-bakkerij')
		expect(part(wrapper, 'incoming-call-facts').exists()).toBe(true)
	})

	it('shows no facts for a contact without a client, and asks nothing', async () => {
		callMatching([HENK])

		const wrapper = await card()

		expect(api.customerSummary).not.toHaveBeenCalled()
		expect(part(wrapper, 'incoming-call-match').text()).toContain(
			'Henk de Vries',
		)
		expect(part(wrapper, 'incoming-call-facts').exists()).toBe(false)
	})

	it('still names the caller when the summary is refused', async () => {
		callMatching([SANNE])
		api.customerSummary.mockRejectedValue(
			new Error('Request failed with status code 403'),
		)

		const wrapper = await card()

		expect(part(wrapper, 'incoming-call-match').text()).toContain(
			'Sanne de Vries',
		)
		expect(part(wrapper, 'incoming-call-facts').exists()).toBe(false)
		expect(dialogs.showError).not.toHaveBeenCalled()
	})

	it('reads no summary for several matches', async () => {
		callMatching([SANNE, HENK], 'chooser')

		await card()

		expect(api.customerSummary).not.toHaveBeenCalled()
	})

	it('drops the facts with the match when the agent says it is not this client', async () => {
		callMatching([SANNE])
		api.customerSummary.mockResolvedValue(SUMMARY)
		const wrapper = await card()

		await part(wrapper, 'incoming-call-reject').trigger('click')

		expect(part(wrapper, 'incoming-call-facts').exists()).toBe(false)
	})

	it('counts no contact moments as open work and reads missing counts as zero', () => {
		expect(
			factsFrom({ openTicketsByType: { interaction: 4, request: '2' } }),
		).toEqual({
			open: 2,
			byType: { request: 2, complaint: 0, melding: 0 },
			lastContactAt: '',
			waiting: 0,
		})
		expect(factsFrom(null)).toBe(null)
		expect(factsFrom({})).toEqual({
			open: 0,
			byType: { request: 0, complaint: 0, melding: 0 },
			lastContactAt: '',
			waiting: 0,
		})
	})

	it('writes the number grouped and the initials from letters, as board PqIncomingCall', async () => {
		callMatching([
			{ id: 'client-anna', name: '[Demo] Anna Jansen', _matchType: 'client' },
		])
		api.screenPop.mockResolvedValue({
			action: 'navigate',
			matches: [
				{
					id: 'client-anna',
					name: '[Demo] Anna Jansen',
					_matchType: 'client',
				},
			],
			e164: '+31612345678',
			rawNumber: '0612345678',
		})

		const wrapper = await card()

		expect(part(wrapper, 'incoming-call-line').text()).toMatch(
			/^06 12 34 56 78 · /,
		)
		expect(wrapper.find('.incoming-call__initials').text()).toBe('AJ')
	})

	it('says nothing is open and nothing waits in words, not as zeros', async () => {
		callMatching([SANNE])
		api.customerSummary.mockResolvedValue({
			...SUMMARY,
			openTicketsByType: {
				request: 0,
				complaint: 0,
				melding: 0,
				interaction: 3,
			},
			awaitingCustomerCount: 0,
		})

		const wrapper = await card()

		expect(part(wrapper, 'incoming-call-fact-open').text()).toBe('Nothing open')
		expect(part(wrapper, 'incoming-call-fact-waiting').text()).toBe('Nothing')
	})

	it('names the year of a last contact only when it is not this year', async () => {
		callMatching([SANNE])
		api.customerSummary.mockResolvedValue({
			...SUMMARY,
			lastActivityAt: '2025-03-04T10:00:00Z',
		})

		const wrapper = await card()

		expect(part(wrapper, 'incoming-call-fact-last').text()).toBe(
			new Date('2025-03-04T10:00:00Z').toLocaleDateString(getLanguage(), {
				day: 'numeric',
				month: 'short',
				year: 'numeric',
			}),
		)
	})
})

describe('a call with several matches', () => {
	beforeEach(() => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({
			action: 'chooser',
			matches: [SANNE, HENK],
			e164: '+31612345678',
			rawNumber: '0612345678',
		})
	})

	it('mounts the screen pop with the matches when the agent chooses', async () => {
		const wrapper = await card()
		expect(part(wrapper, 'incoming-call-many').text()).toBe(
			'Found on the number, 2 contacts',
		)
		expect(wrapper.findComponent(ScreenPopModal).exists()).toBe(false)

		await part(wrapper, 'incoming-call-choose').trigger('click')

		const modal = wrapper.findComponent(ScreenPopModal)
		expect(modal.exists()).toBe(true)
		expect(modal.props('matches')).toEqual([SANNE, HENK])
		expect(modal.props('e164')).toBe('+31612345678')
	})

	it('opens the contact the agent selects and links the call', async () => {
		const wrapper = await card()
		await part(wrapper, 'incoming-call-choose').trigger('click')

		wrapper.findComponent(ScreenPopModal).vm.$emit('select', HENK)
		await flushPromises()

		expect(store.saveObject).toHaveBeenCalledWith(
			'ticket',
			expect.objectContaining({ id: 'call-1', contact: 'contact-henk' }),
		)
		expect(push).toHaveBeenCalledWith({
			name: 'ContactDetail',
			params: { id: 'contact-henk' },
		})
		expect(wrapper.findComponent(ScreenPopModal).exists()).toBe(false)
	})

	it('goes from the screen pop to the new-contact form', async () => {
		const wrapper = await card()
		await part(wrapper, 'incoming-call-choose').trigger('click')

		wrapper.findComponent(ScreenPopModal).vm.$emit('intake')
		await flushPromises()

		expect(wrapper.findComponent(ScreenPopModal).exists()).toBe(false)
		expect(wrapper.findComponent(NewContactIntakeModal).props('e164')).toBe(
			'+31612345678',
		)
	})
})

describe('a call from an unknown number', () => {
	beforeEach(() => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({
			action: 'intake',
			matches: [],
			e164: '+31612345678',
			rawNumber: '',
		})
	})

	it('stores the new contact, links the call with the notes and opens them', async () => {
		const wrapper = await card()
		expect(part(wrapper, 'incoming-call-none').exists()).toBe(true)

		await part(wrapper, 'incoming-call-new').trigger('click')
		expect(wrapper.findComponent(NewContactIntakeModal).props('e164')).toBe(
			'+31612345678',
		)
		wrapper.findComponent(NewContactIntakeModal).vm.$emit('submit', {
			name: ' Ellen Visser ',
			phone: '+31612345678',
			email: '',
			organisation: 'Buurtvereniging Oost',
			notes: 'Vraagt naar de subsidie',
		})
		await flushPromises()

		expect(store.saveObject).toHaveBeenNthCalledWith(1, 'contact', {
			name: 'Ellen Visser',
			phone: '+31612345678',
		})
		expect(store.saveObject).toHaveBeenNthCalledWith(
			2,
			'ticket',
			expect.objectContaining({
				id: 'call-1',
				contact: 'saved-1',
				notes: 'Buurtvereniging Oost\nVraagt naar de subsidie',
			}),
		)
		expect(push).toHaveBeenCalledWith({
			name: 'ContactDetail',
			params: { id: 'saved-1' },
		})
	})

	it('keeps the form open and says so when the contact is not saved', async () => {
		store.saveObject.mockResolvedValue(null)
		const wrapper = await card()
		await part(wrapper, 'incoming-call-new').trigger('click')

		wrapper.findComponent(NewContactIntakeModal).vm.$emit('submit', {
			name: 'Ellen Visser',
			phone: '+31612345678',
			email: 'ellen@example.org',
		})
		await flushPromises()

		expect(store.saveObject).toHaveBeenCalledWith('contact', {
			name: 'Ellen Visser',
			phone: '+31612345678',
			email: 'ellen@example.org',
		})
		expect(dialogs.showError).toHaveBeenCalledTimes(1)
		expect(wrapper.findComponent(NewContactIntakeModal).exists()).toBe(true)
		expect(push).not.toHaveBeenCalled()
	})

	it('reads a failed lookup as no client found', async () => {
		api.screenPop.mockRejectedValue(new Error('500'))

		const wrapper = await card()

		expect(part(wrapper, 'incoming-call-none').exists()).toBe(true)
		expect(part(wrapper, 'incoming-call-line').text()).toContain(
			'06 12 34 56 78',
		)
	})
})

describe('a previewed call (callPreview in the address)', () => {
	afterEach(() => {
		window.history.replaceState({}, '', '/')
	})

	it('shows the card for the number without asking for a live call, and writes nothing', async () => {
		window.history.replaceState({}, '', '/?callPreview=0786123341')
		api.screenPop.mockResolvedValue({ action: 'intake', matches: [] })

		const wrapper = await card()

		expect(api.incomingCall).not.toHaveBeenCalled()
		expect(api.screenPop).toHaveBeenCalledWith('0786123341')
		expect(part(wrapper, 'incoming-call-card').exists()).toBe(true)
		expect(part(wrapper, 'incoming-call-none').exists()).toBe(true)
		expect(store.saveObject).not.toHaveBeenCalled()
	})

	it('opens the chooser or the new-contact form when the address asks for it', async () => {
		window.history.replaceState(
			{},
			'',
			'/?callPreview=0786123341&callPreviewOpen=chooser',
		)
		api.screenPop.mockResolvedValue({
			action: 'chooser',
			matches: [SANNE, HENK],
		})
		const chooser = await card()
		expect(chooser.findComponent(ScreenPopModal).exists()).toBe(true)

		window.history.replaceState(
			{},
			'',
			'/?callPreview=0786123341&callPreviewOpen=intake',
		)
		api.screenPop.mockResolvedValue({ action: 'intake', matches: [] })
		const intake = await card()
		expect(intake.findComponent(NewContactIntakeModal).exists()).toBe(true)
	})

	// Board PqCallOutcome: "Escalatiewachtrij (optioneel)" lists the queues.
	// @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-agent-chooses-the-escalation-queue-at-wrap-up
	it('hands the wrap-up the escalation queues to choose from', async () => {
		window.history.replaceState(
			{},
			'',
			'/?callPreview=0786123341&callPreviewOpen=disposition',
		)
		api.screenPop.mockResolvedValue({ action: 'open', matches: [SANNE] })
		api.escalationQueues
			.mockReset()
			.mockResolvedValue([
				{ id: 'vergunningen', label: 'Vergunningen, tweede lijn' },
			])

		const wrapper = await card()
		await flushPromises()

		expect(
			wrapper.findComponent(CtiDispositionModal).props('queueOptions'),
		).toEqual([{ value: 'vergunningen', label: 'Vergunningen, tweede lijn' }])
	})
})

describe('the app shell', () => {
	const shell = readFileSync(resolve(__dirname, '../../src/App.vue'), 'utf8')

	it('mounts the incoming-call card, which is its only mount', () => {
		expect(shell).toContain(
			"import IncomingCallCard from './components/IncomingCallCard.vue'",
		)
		expect(shell).toMatch(/components:\s*\{[^}]*\bIncomingCallCard\b[^}]*\}/)
		expect(shell.split('<script>')[0]).toMatch(/<IncomingCallCard\s*\/>/)
	})

	it('the card is what mounts the screen pop and asks for the lookup', () => {
		const source = readFileSync(
			resolve(__dirname, '../../src/components/IncomingCallCard.vue'),
			'utf8',
		)
		expect(source.split('<script>')[0]).toContain('<ScreenPopModal')
		expect(source.split('<script>')[0]).toContain('<NewContactIntakeModal')
		expect(source).toMatch(/await screenPop\(call\.fromNumber\)/)
	})
})

describe('the wrap-up after the call (board PqCallOutcome)', () => {
	afterEach(() => {
		window.history.replaceState({}, '', '/')
	})

	it('opens when a call the agent handled ends, and records the outcome on its contact moment', async () => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({ action: 'navigate', matches: [SANNE] })
		api.submitDisposition.mockReset().mockResolvedValue({})
		const wrapper = await card()
		await part(wrapper, 'incoming-call-open').trigger('click')
		await flushPromises()

		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: null })
		await wrapper.vm.refresh()
		await flushPromises()

		const wrapUp = wrapper.findComponent(CtiDispositionModal)
		expect(wrapUp.exists()).toBe(true)
		expect(wrapUp.props('clientName')).toBe('Sanne de Vries')
		expect(wrapUp.props('number')).toBe('+31612345678')
		expect(wrapUp.props('recordedHref')).toBe('/apps/pipelinq/tickets/call-1')

		wrapUp.vm.$emit('submit', {
			subject: 'Podium',
			outcome: 'resolved',
			notes: '',
			queue: '',
		})
		await flushPromises()
		expect(api.submitDisposition).toHaveBeenCalledWith('call-1', {
			subject: 'Podium',
			outcome: 'resolved',
			notes: '',
			queue: '',
		})
		expect(wrapper.findComponent(CtiDispositionModal).exists()).toBe(false)
	})

	it('does not open for a call the agent never took up', async () => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({ action: 'navigate', matches: [SANNE] })
		const wrapper = await card()
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: null })
		await wrapper.vm.refresh()
		await flushPromises()
		expect(wrapper.findComponent(CtiDispositionModal).exists()).toBe(false)
	})

	it('can be previewed from the address, and a previewed wrap-up writes nothing', async () => {
		window.history.replaceState(
			{},
			'',
			'/?callPreview=0641228790&callPreviewOpen=disposition',
		)
		api.screenPop.mockResolvedValue({
			action: 'navigate',
			matches: [SANNE],
			rawNumber: '06 41 22 87 90',
		})
		api.submitDisposition.mockReset()
		const wrapper = await card()
		const wrapUp = wrapper.findComponent(CtiDispositionModal)
		expect(wrapUp.exists()).toBe(true)
		wrapUp.vm.$emit('submit', {
			subject: 'x',
			outcome: 'resolved',
			notes: '',
			queue: '',
		})
		await flushPromises()
		expect(api.submitDisposition).not.toHaveBeenCalled()
		expect(wrapper.findComponent(CtiDispositionModal).exists()).toBe(false)
	})
})

describe('the new-contact form and the wrap-up as drawn', () => {
	it('names the call, its number as read and its queue over the new-contact form', async () => {
		const { readablePhone } = await import('../../src/utils/readablePhone.js')
		expect(readablePhone('0641228790')).toBe('06 41 22 87 90')
		expect(readablePhone('+31641228790')).toBe('06 41 22 87 90')
		expect(readablePhone('0786123341')).toBe('078 612 33 41')
		expect(readablePhone('12345')).toBe('12345')
		const form = mount(NewContactIntakeModal, {
			props: { prefillPhone: '0641228790', queueName: 'Vergunningen' },
			global: { mocks: { t: globalThis.t } },
		})
		expect(form.find('[data-name]').attributes('data-eyebrow')).toBe(
			'Incoming call · queue Vergunningen',
		)
		expect(form.find('[data-name]').attributes('data-subtitle')).toBe(
			'Incoming call · 06 41 22 87 90 · queue Vergunningen',
		)
		expect(form.vm.form.phone).toBe('06 41 22 87 90')
	})

	it('says how long the call took in words', async () => {
		const { callLength } =
			await import('../../src/modals/CtiDispositionModal.vue')
		expect(callLength(252)).toBe('4 minutes 12 seconds')
		expect(callLength(9)).toBe('9 seconds')
		expect(callLength(-1)).toBe('')
	})
})

describe('the card when a step fails or is left', () => {
	afterEach(() => {
		window.history.replaceState({}, '', '/')
	})

	it('closes the screen pop and the new-contact form without opening anything', async () => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({
			action: 'chooser',
			matches: [SANNE, HENK],
		})
		const wrapper = await card()

		await part(wrapper, 'incoming-call-choose').trigger('click')
		await wrapper.findComponent(ScreenPopModal).vm.$emit('close')
		expect(wrapper.findComponent(ScreenPopModal).exists()).toBe(false)

		await part(wrapper, 'incoming-call-choose').trigger('click')
		wrapper.findComponent(ScreenPopModal).vm.$emit('intake')
		await flushPromises()
		await wrapper.findComponent(NewContactIntakeModal).vm.$emit('close')
		expect(wrapper.findComponent(NewContactIntakeModal).exists()).toBe(false)

		expect(part(wrapper, 'incoming-call-card').exists()).toBe(true)
		expect(store.saveObject).not.toHaveBeenCalled()
		expect(push).not.toHaveBeenCalled()
	})

	it('says a wrap-up was not saved and keeps it open, and closes it when asked', async () => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({ action: 'navigate', matches: [SANNE] })
		api.submitDisposition.mockReset().mockRejectedValue(new Error('500'))
		const wrapper = await card()
		await part(wrapper, 'incoming-call-open').trigger('click')
		await flushPromises()
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: null })
		await wrapper.vm.refresh()
		await flushPromises()

		wrapper.findComponent(CtiDispositionModal).vm.$emit('submit', {
			subject: 'x',
			outcome: 'resolved',
			notes: '',
			queue: '',
		})
		await flushPromises()

		expect(dialogs.showError).toHaveBeenCalledWith(
			'The call outcome is not saved. Try again.',
		)
		expect(wrapper.findComponent(CtiDispositionModal).exists()).toBe(true)
		expect(wrapper.findComponent(CtiDispositionModal).props('saving')).toBe(
			false,
		)

		await wrapper.findComponent(CtiDispositionModal).vm.$emit('close')
		expect(wrapper.findComponent(CtiDispositionModal).exists()).toBe(false)
	})

	it('leaves the queue choice out when the queues cannot be read', async () => {
		window.history.replaceState(
			{},
			'',
			'/?callPreview=0786123341&callPreviewOpen=disposition',
		)
		api.screenPop.mockResolvedValue({ action: 'open', matches: [SANNE] })
		api.escalationQueues.mockReset().mockRejectedValue(new Error('403'))

		const wrapper = await card()
		await flushPromises()

		expect(api.escalationQueues).toHaveBeenCalledTimes(1)
		expect(wrapper.findComponent(CtiDispositionModal).exists()).toBe(true)
		expect(
			wrapper.findComponent(CtiDispositionModal).props('queueOptions'),
		).toEqual([])
	})

	it('reads a contact store that fails as a contact not saved', async () => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({ action: 'intake', matches: [] })
		store.saveObject.mockRejectedValue(new Error('500'))
		const wrapper = await card()
		await part(wrapper, 'incoming-call-new').trigger('click')

		wrapper.findComponent(NewContactIntakeModal).vm.$emit('submit', {
			name: 'Ellen Visser',
			phone: '+31612345678',
			email: '',
		})
		await flushPromises()

		expect(dialogs.showError).toHaveBeenCalledWith(
			'The contact is not saved. Try again.',
		)
		expect(wrapper.findComponent(NewContactIntakeModal).exists()).toBe(true)
		expect(push).not.toHaveBeenCalled()
	})

	it('opens the client when the call record is gone, writing nothing to it', async () => {
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: CALL })
		api.screenPop.mockResolvedValue({ action: 'navigate', matches: [SANNE] })
		store.fetchObject.mockResolvedValue(null)
		const wrapper = await card()

		await part(wrapper, 'incoming-call-open').trigger('click')
		await flushPromises()

		expect(store.fetchObject).toHaveBeenCalledWith('ticket', 'call-1')
		expect(store.saveObject).not.toHaveBeenCalled()
		expect(push).toHaveBeenCalledWith({
			name: 'ClientDetail',
			params: { id: 'client-sanne' },
		})
	})

	it('only polls on a store without live updates', async () => {
		const subscribe = store.subscribe
		store.subscribe = undefined
		try {
			api.incomingCall.mockResolvedValue({
				enabled: true,
				delayMs: 0,
				call: null,
			})
			await card()
			await vi.advanceTimersByTimeAsync(POLL_MS)

			expect(api.incomingCall).toHaveBeenCalledTimes(2)
		} finally {
			store.subscribe = subscribe
		}
	})

	it('releases a live watch that arrives after the card is gone', async () => {
		let resolveHandle
		store.subscribe.mockReturnValue(
			new Promise((resolve) => {
				resolveHandle = resolve
			}),
		)
		api.incomingCall.mockResolvedValue({ enabled: true, delayMs: 0, call: null })
		const wrapper = await card()

		wrapper.unmount()
		resolveHandle('late-handle')
		await flushPromises()

		expect(store.unsubscribe).toHaveBeenCalledWith('late-handle')
		expect(store.unsubscribe).toHaveBeenCalledTimes(1)
	})
})
