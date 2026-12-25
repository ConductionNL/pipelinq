// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The agent panel page (board PqIncomingCall, section "Gesprekspaneel"):
 * who is on the line and their open items, from the answer of
 * `GET /api/kcc/agent-panel`. The tests start at that answer, the way the
 * page starts for the browser.
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const axios = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: axios }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_all, key) => vars[key] ?? `{${key}}`),
}))
vi.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: {
		name: 'NcLoadingIcon',
		render: () => h('span', { class: 'loading' }),
	},
}))

const { default: KccAgentPanel, PANEL_POLL_MS } =
	await import('../../src/views/kcc/KccAgentPanel.vue')
const { callerOf, elsewhereUrl, panelItems } =
	await import('../../src/services/agentPanelApi.js')

/** router-link as a plain anchor carrying its route, so the test reads where it goes. */
const RouterLink = {
	name: 'RouterLink',
	props: ['to'],
	render() {
		return h(
			'a',
			{ 'data-to': JSON.stringify(this.to) },
			this.$slots.default?.(),
		)
	},
}

/**
 * Mount the panel with this route query.
 *
 * @param {object} query The route query.
 * @return {object} The wrapper.
 */
function mountPanel(query = {}) {
	return mount(KccAgentPanel, {
		global: { components: { RouterLink }, mocks: { $route: { query } } },
	})
}

const SANNE = {
	callId: '42',
	fromNumber: '+31612345678',
	callerName: '',
	startedAt: '2026-12-04T01:00:00Z',
	answeredAt: '',
	openCases: [{ reference: 'ZAAK-2026-0001', source: 'dossiq' }],
	elsewhere: [
		{
			app: 'dossiq',
			register: 'zaken',
			schema: 'requester',
			id: 'req-1',
			name: 'S. de Vries',
		},
	],
	inPipelinq: [
		{
			type: 'client',
			id: 'client-sanne',
			name: 'Sanne de Vries',
			openTickets: [
				{
					id: 't-1',
					title: 'Vraag over vergunning straatfeest',
					status: 'new',
				},
			],
		},
	],
}

const UNKNOWN = {
	callId: '43',
	fromNumber: '+31786129910',
	callerName: '',
	startedAt: '2026-12-04T01:01:00Z',
	answeredAt: '',
	openCases: [],
	elsewhere: [],
	inPipelinq: [],
}

beforeEach(() => {
	vi.useFakeTimers()
	axios.get.mockReset()
})

afterEach(() => {
	vi.useRealTimers()
})

describe('the agent panel page', () => {
	it('shows a known client with their open ticket, the case reference and the match elsewhere', async () => {
		axios.get.mockResolvedValue({
			data: { enabled: true, calls: [SANNE], call: SANNE },
		})
		const wrapper = mountPanel()
		await flushPromises()

		const name = wrapper.get('[data-test="caller-name"]')
		expect(name.text()).toBe('Sanne de Vries')
		expect(JSON.parse(name.attributes('data-to'))).toEqual({
			name: 'ClientDetail',
			params: { id: 'client-sanne' },
		})
		expect(wrapper.get('[data-test="caller-line"]').text()).toBe(
			'Client · +31612345678',
		)

		const items = wrapper.findAll('[data-test="items"] li')
		expect(items.map((item) => item.attributes('data-kind'))).toEqual([
			'ticket',
			'case',
			'elsewhere',
		])
		expect(items[0].text()).toContain('Vraag over vergunning straatfeest')
		expect(JSON.parse(items[0].get('a').attributes('data-to'))).toEqual({
			name: 'TicketDetail',
			params: { id: 't-1' },
		})
		expect(items[1].text()).toContain('ZAAK-2026-0001')
		expect(items[1].text()).toContain('dossiq')
		expect(items[1].find('a').exists()).toBe(false)
		expect(items[2].get('a').attributes('href')).toContain(
			'/apps/openregister/objects/zaken/requester/req-1',
		)
		expect(items[2].text()).toContain('S. de Vries')
	})

	it('shows an unknown caller with an honest empty items state', async () => {
		axios.get.mockResolvedValue({
			data: { enabled: true, calls: [UNKNOWN], call: UNKNOWN },
		})
		const wrapper = mountPanel()
		await flushPromises()

		expect(wrapper.get('[data-test="caller-name"]').text()).toBe(
			'Unknown caller',
		)
		expect(wrapper.find('[data-test="items"]').exists()).toBe(false)
		expect(wrapper.get('[data-test="no-items"]').text()).toBe(
			'No open items for this caller.',
		)
		expect(wrapper.find('[role="alert"]').exists()).toBe(false)
	})

	it('says several records have the number instead of picking one, and lists all their tickets', async () => {
		const two = {
			...SANNE,
			inPipelinq: [
				...SANNE.inPipelinq,
				{
					type: 'contact',
					id: 'ct-1',
					name: 'Sanne V.',
					openTickets: [
						{ id: 't-2', title: 'Tweede vraag', status: 'new' },
					],
				},
			],
		}
		axios.get.mockResolvedValue({
			data: { enabled: true, calls: [two], call: two },
		})
		const wrapper = mountPanel()
		await flushPromises()

		expect(wrapper.get('[data-test="caller-name"]').text()).toBe(
			'Several clients or contacts have this number',
		)
		expect(wrapper.get('[data-test="caller-line"]').text()).toBe('+31612345678')
		expect(wrapper.findAll('[data-kind="ticket"]')).toHaveLength(2)
	})

	it('asks for the call named by ?callId= and shows that one', async () => {
		axios.get.mockResolvedValue({
			data: { enabled: true, calls: [UNKNOWN, SANNE], call: SANNE },
		})
		const wrapper = mountPanel({ callId: '42' })
		await flushPromises()

		expect(axios.get.mock.calls[0][1]).toEqual({ params: { callId: '42' } })
		expect(wrapper.get('[data-call]').attributes('data-call')).toBe('42')
	})

	it('shows a new call without a reload', async () => {
		axios.get.mockResolvedValueOnce({
			data: { enabled: true, calls: [], call: null },
		})
		const wrapper = mountPanel()
		await flushPromises()
		expect(wrapper.find('[data-test="panel-no-call"]').exists()).toBe(true)
		expect(axios.get.mock.calls[0][1]).toEqual({ params: {} })

		axios.get.mockResolvedValue({
			data: { enabled: true, calls: [SANNE], call: SANNE },
		})
		await vi.advanceTimersByTimeAsync(PANEL_POLL_MS)
		await flushPromises()

		expect(wrapper.find('[data-test="panel-no-call"]').exists()).toBe(false)
		expect(wrapper.get('[data-test="caller-name"]').text()).toBe(
			'Sanne de Vries',
		)
		wrapper.unmount()
	})

	it('says so when calls are not mirrored, and reports a first failed load', async () => {
		axios.get.mockResolvedValueOnce({
			data: { enabled: false, calls: [], call: null },
		})
		const off = mountPanel()
		await flushPromises()
		expect(off.find('[data-test="panel-off"]').exists()).toBe(true)

		axios.get.mockRejectedValueOnce(new Error('500'))
		const failed = mountPanel()
		await flushPromises()
		expect(failed.get('[role="alert"]').text()).toBe(
			'The call panel could not be loaded.',
		)
	})
})

describe('the panel helpers', () => {
	it('names the caller from the telephony source first, else the one pipelinq match, else nobody', () => {
		expect(callerOf({ ...SANNE, callerName: 'S. de Vries' }).name).toBe(
			'S. de Vries',
		)
		expect(callerOf(SANNE)).toEqual({
			name: 'Sanne de Vries',
			type: 'client',
			to: { name: 'ClientDetail', params: { id: 'client-sanne' } },
			several: false,
		})
		const two = {
			...SANNE,
			inPipelinq: [
				SANNE.inPipelinq[0],
				{ type: 'contact', id: 'ct-1', name: 'Sanne V.', openTickets: [] },
			],
		}
		expect(callerOf(two)).toEqual({
			name: '',
			type: '',
			to: null,
			several: true,
		})
		expect(callerOf(null)).toBeNull()
	})

	it('opens a matched contact on its contact page and keeps its type beside a resolved name', () => {
		const contact = {
			...SANNE,
			callerName: 'S. de Vries',
			inPipelinq: [{ type: 'contact', id: 'ct-1', name: '', openTickets: [] }],
		}
		expect(callerOf(contact)).toEqual({
			name: 'S. de Vries',
			type: 'contact',
			to: { name: 'ContactDetail', params: { id: 'ct-1' } },
			several: false,
		})
		expect(callerOf({ ...contact, callerName: '' })).toBeNull()
	})

	it('drops items that cannot be shown and links elsewhere only where the row lives', () => {
		expect(
			panelItems({
				inPipelinq: [{ openTickets: [{ title: 'no id' }] }],
				openCases: [{ source: 'x' }],
				elsewhere: [{ app: 'dossiq' }],
			}),
		).toEqual([])
		expect(elsewhereUrl({ app: 'dossiq', id: 'r1' })).toBe('')
		expect(panelItems(null)).toEqual([])
	})

	it('keeps a resolved name without a record when no single record matches', () => {
		const none = { callerName: 'S. de Vries' }
		const expected = { name: 'S. de Vries', type: '', to: null, several: false }
		expect(callerOf(none)).toEqual(expected)
		expect(callerOf({ ...none, inPipelinq: [] })).toEqual(expected)
		expect(
			callerOf({
				...none,
				inPipelinq: [
					{ type: 'client', id: 'a', name: 'A' },
					{ type: 'contact', id: 'b', name: 'B' },
				],
			}),
		).toEqual(expected)
	})

	it('needs a register, a schema and an id for the OpenRegister link', () => {
		const full = { register: 'r', schema: 's', id: 'i' }
		expect(elsewhereUrl(full)).toContain('/apps/openregister/objects/r/s/i')
		expect(elsewhereUrl({ ...full, url: ['/apps/x/y'] })).toContain(
			'/apps/openregister/objects/r/s/i',
		)
		for (const key of ['register', 'schema', 'id']) {
			expect(elsewhereUrl({ ...full, [key]: '' })).toBe('')
		}
		expect(elsewhereUrl(null)).toBe('')
	})

	it("opens the owning app's own page for a match elsewhere when OpenRegister answered one", () => {
		expect(
			elsewhereUrl({
				app: 'dossiq',
				register: 'dossiq',
				schema: 'brpPerson',
				id: 'r1',
				url: '/apps/dossiq/contacts/r1',
			}),
		).toContain('/apps/dossiq/contacts/r1')
		expect(
			elsewhereUrl({
				app: 'dossiq',
				register: 'dossiq',
				schema: 'brpPerson',
				id: 'r1',
				url: '//evil.example/x',
			}),
		).toContain('/apps/openregister/objects/dossiq/brpPerson/r1')
		expect(
			elsewhereUrl({
				app: 'dossiq',
				register: 'dossiq',
				schema: 'brpPerson',
				id: 'r1',
				url: '/apps/dossiq/people/{bsn}',
			}),
		).toContain('/apps/openregister/objects/dossiq/brpPerson/r1')
	})

	it('is a manifest page at the documented route, with a registered component', () => {
		const fragment = JSON.parse(
			readFileSync(
				resolve(__dirname, '../../src/manifest.d/85-kcc-agent-panel.json'),
				'utf8',
			),
		)
		expect(fragment.pages[0]).toMatchObject({
			id: 'KccAgentPanel',
			route: '/kcc/agent-panel',
			type: 'custom',
			component: 'KccAgentPanelView',
		})
		expect(
			readFileSync(resolve(__dirname, '../../src/registry.js'), 'utf8'),
		).toContain('KccAgentPanelView: {')
	})
})
