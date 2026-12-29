// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The three channel/agent sections of the rapportage page, rendered: what
 * each fetches, how it turns the answer into rows, its empty state after an
 * empty or failed fetch, the SLA traffic light, the CSV export link, and the
 * sortable agent table with its team summary.
 *
 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-kpi-dashboard
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const axiosMock = vi.hoisted(() => ({ get: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: axiosMock }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
const dialogsMock = vi.hoisted(() => ({ showError: vi.fn() }))
vi.mock('@nextcloud/dialogs', () => dialogsMock)
const csvExportMock = vi.hoisted(() => ({ downloadBlob: vi.fn() }))
vi.mock('../../src/services/csvExport.js', () => csvExportMock)
vi.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: {
		name: 'NcLoadingIcon',
		render: () => h('div', { class: 'loading-stub' }),
	},
	NcButton: {
		name: 'NcButton',
		props: ['variant'],
		emits: ['click'],
		setup:
			(props, { slots, emit }) =>
			() =>
				h('button', { onClick: () => emit('click') }, slots.default?.()),
	},
}))

globalThis.t = (app, text, vars = {}) =>
	String(text).replace(/\{(\w+)\}/g, (whole, key) => String(vars[key] ?? whole))
function mountOptions(props = {}) {
	return {
		props,
		global: { mocks: { t: globalThis.t } },
	}
}

const { default: ChannelComparisonSection } =
	await import('../../src/components/rapportage/ChannelComparisonSection.vue')
const { default: ChannelDistributionSection } =
	await import('../../src/components/rapportage/ChannelDistributionSection.vue')
const { default: AgentPerformanceSection } =
	await import('../../src/components/rapportage/AgentPerformanceSection.vue')

const CHANNELS = '/index.php/apps/pipelinq/api/rapportage/channels'
const SLA = '/index.php/apps/pipelinq/api/rapportage/sla'
const AGENTS = '/index.php/apps/pipelinq/api/rapportage/agents'
const EXPORT = '/index.php/apps/pipelinq/api/rapportage/export'

/**
 * Answer each GET by URL.
 *
 * @param {object} byUrl URL to response body, or an Error to reject with.
 * @return {void}
 */
function serve(byUrl) {
	axiosMock.get.mockImplementation((url) => {
		const body = byUrl[url]
		return body instanceof Error
			? Promise.reject(body)
			: Promise.resolve({ data: body ?? {} })
	})
}

beforeEach(() => {
	axiosMock.get.mockReset()
	dialogsMock.showError.mockReset()
	csvExportMock.downloadBlob.mockReset()
})

describe('ChannelComparisonSection', () => {
	it('asks the channels report for the period', async () => {
		serve({ [CHANNELS]: { perChannel: {} } })
		mount(
			ChannelComparisonSection,
			mountOptions({ period: 'week', granularity: 'hourly' }),
		)
		await flushPromises()

		expect(axiosMock.get).toHaveBeenCalledWith(CHANNELS, {
			params: { period: 'week' },
		})
		expect(axiosMock.get).not.toHaveBeenCalledWith(SLA)
	})

	it('renders the measured figures per channel, busiest first, with the change against the period before', async () => {
		serve({
			[CHANNELS]: {
				perChannel: {
					fax: {
						total: 3,
						share: 10,
						fcrRate: 0,
						avgHandlingTime: '1:00',
						avgHandlingSeconds: 60,
						slaCompliance: 100,
						slaStatus: 'green',
						previous: null,
					},
					telefoon: {
						total: 27,
						share: 90,
						fcrRate: 70,
						avgHandlingTime: '4:30',
						avgHandlingSeconds: 270,
						slaCompliance: 81.5,
						slaStatus: 'red',
						previous: {
							total: 30,
							share: 80,
							fcrRate: 60,
							avgHandlingSeconds: 300,
							slaCompliance: 90,
						},
					},
				},
			},
		})
		const wrapper = mount(ChannelComparisonSection, mountOptions())
		await flushPromises()

		const rows = wrapper
			.findAll('tbody tr')
			.map((tr) => tr.findAll('td').map((td) => td.text()))
		expect(rows).toEqual([
			[
				'Phone',
				'27 ▼ 10%',
				'4:30 ▼ 0:30',
				'70% ▲ 10%',
				'81.5% ▼ 8%',
				'90%, was 80%',
			],
			['fax', '3', '1:00', '0%', '100%', '10%'],
		])
		const sla = wrapper
			.findAll('tbody tr')
			.map((tr) => tr.findAll('td')[4].classes())
		expect(sla[0]).toContain('channel-comparison__sla--red')
		expect(sla[1]).toContain('channel-comparison__sla--green')
		expect(wrapper.findAll('tbody tr')[0].classes()).toContain(
			'channel-comparison__row--shifted',
		)
		expect(
			wrapper.find('.channel-comparison__dot').attributes('style'),
		).toContain('background: rgb(76, 132, 219)')
		expect(wrapper.vm.channelRows[1].color).toBe('#95a5a6')
	})

	it('sorts on a column header, and again the other way', async () => {
		serve({
			[CHANNELS]: {
				perChannel: {
					telefoon: {
						total: 27,
						share: 90,
						fcrRate: 70,
						slaCompliance: 80,
					},
					email: { total: 3, share: 10, fcrRate: 90, slaCompliance: 95 },
				},
			},
		})
		const wrapper = mount(ChannelComparisonSection, mountOptions())
		await flushPromises()

		await wrapper.find('[data-testid="channel-sort-fcrRate"]').trigger('click')
		expect(
			wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid')),
		).toEqual(['channel-row-email', 'channel-row-telefoon'])
		await wrapper.find('[data-testid="channel-sort-fcrRate"]').trigger('click')
		expect(
			wrapper.findAll('tbody tr').map((tr) => tr.attributes('data-testid')),
		).toEqual(['channel-row-telefoon', 'channel-row-email'])
	})

	it('treats a missing perChannel as no channels', async () => {
		serve({ [CHANNELS]: {} })
		const wrapper = mount(ChannelComparisonSection, mountOptions())
		await flushPromises()

		expect(wrapper.find('.channel-comparison__empty').text()).toBe(
			'No data available for the selected period',
		)
		expect(wrapper.find('table').exists()).toBe(false)
	})

	it('shows the empty state when the fetch fails, and stops loading', async () => {
		serve({ [CHANNELS]: new Error('500') })
		const wrapper = mount(ChannelComparisonSection, mountOptions())
		await wrapper.vm.$nextTick()
		expect(wrapper.find('.loading-stub').exists()).toBe(true)
		await flushPromises()

		expect(wrapper.vm.loading).toBe(false)
		expect(wrapper.vm.channelRows).toEqual([])
		expect(wrapper.find('.channel-comparison__empty').exists()).toBe(true)
	})
})

describe('ChannelDistributionSection', () => {
	it('renders each channel with its share of the total, rounded', async () => {
		serve({ [CHANNELS]: { distribution: { telefoon: 2, email: 1 } } })
		const wrapper = mount(
			ChannelDistributionSection,
			mountOptions({ period: 'week' }),
		)
		await flushPromises()

		expect(axiosMock.get).toHaveBeenCalledWith(CHANNELS, {
			params: { period: 'week' },
		})
		const bars = wrapper.findAll('.channel-distribution__bar')
		expect(
			bars.map((b) => b.find('.channel-distribution__label').text()),
		).toEqual(['Phone', 'Email'])
		expect(
			bars.map((b) => b.find('.channel-distribution__count').text()),
		).toEqual(['2 (67%)', '1 (33%)'])
		expect(
			bars[0].find('.channel-distribution__fill').attributes('style'),
		).toContain('width: 67%')
	})

	it('shows zero percent rather than dividing by zero when every count is zero', async () => {
		serve({ [CHANNELS]: { distribution: { telefoon: 0 } } })
		const wrapper = mount(ChannelDistributionSection, mountOptions())
		await flushPromises()

		expect(wrapper.find('.channel-distribution__count').text()).toBe('0 (0%)')
	})

	it.each([
		['an empty answer', {}],
		['a failed fetch', new Error('500')],
	])('shows the empty message after %s', async (_label, body) => {
		serve({ [CHANNELS]: body })
		const wrapper = mount(ChannelDistributionSection, mountOptions())
		await flushPromises()

		expect(wrapper.vm.loading).toBe(false)
		expect(wrapper.find('.channel-distribution__empty').text()).toBe(
			'No contact moments registered for this period',
		)
	})

	it('fetches the CSV export for its period and hands the file to the browser', async () => {
		const file = new Blob(['Section;Item;Metric;Value'])
		axiosMock.get.mockImplementation((url) =>
			Promise.resolve(
				url === EXPORT
					? {
							data: file,
							headers: {
								'content-disposition':
									'attachment; filename="rapportage-2026-11-09-2026-11-16.csv"',
							},
						}
					: { data: {} },
			),
		)
		const wrapper = mount(
			ChannelDistributionSection,
			mountOptions({ period: 'week' }),
		)
		await flushPromises()

		await wrapper.find('button').trigger('click')
		await flushPromises()

		expect(axiosMock.get).toHaveBeenCalledWith(EXPORT, {
			params: { period: 'week' },
			responseType: 'blob',
		})
		expect(csvExportMock.downloadBlob).toHaveBeenCalledWith(
			'rapportage-2026-11-09-2026-11-16.csv',
			file,
		)
		expect(dialogsMock.showError).not.toHaveBeenCalled()
	})

	it('says so when the export is refused, and downloads nothing', async () => {
		axiosMock.get.mockImplementation((url) =>
			url === EXPORT
				? Promise.reject(new Error('412'))
				: Promise.resolve({ data: {} }),
		)
		const wrapper = mount(ChannelDistributionSection, mountOptions())
		await flushPromises()

		await wrapper.find('button').trigger('click')
		await flushPromises()

		expect(csvExportMock.downloadBlob).not.toHaveBeenCalled()
		expect(dialogsMock.showError).toHaveBeenCalledWith(
			'The report could not be exported.',
		)
	})
})

describe('AgentPerformanceSection', () => {
	const agents = {
		alice: { count: 5, fcrRate: 80, avgHandlingTime: '3:10' },
		bob: { count: 9, fcrRate: 50 },
		carol: { count: 0, fcrRate: 100 },
		dave: { fcrRate: 70 },
		erin: { count: 2, avgHandlingTime: '1:05' },
	}

	/**
	 * The agent ids in table order.
	 *
	 * @param {object} wrapper The section.
	 * @return {string[]}
	 */
	const order = (wrapper) =>
		wrapper.findAll('tbody tr').map((tr) => tr.find('td').text())

	it('lists agents with at least one contact, busiest first, with defaults filled in', async () => {
		serve({ [AGENTS]: { agents } })
		const wrapper = mount(
			AgentPerformanceSection,
			mountOptions({ period: 'month' }),
		)
		await flushPromises()

		expect(axiosMock.get).toHaveBeenCalledWith(AGENTS, {
			params: { period: 'month' },
		})
		expect(
			wrapper
				.findAll('tbody tr')
				.map((tr) => tr.findAll('td').map((td) => td.text())),
		).toEqual([
			['bob', '9', '0:00', '50%'],
			['alice', '5', '3:10', '80%'],
			['erin', '2', '1:05', '0%'],
		])
	})

	it('summarises the team: total contacts and the rounded mean FCR', async () => {
		serve({ [AGENTS]: { agents } })
		const wrapper = mount(AgentPerformanceSection, mountOptions())
		await flushPromises()

		expect(
			wrapper
				.findAll('.agent-performance__summary-value')
				.map((v) => v.text()),
		).toEqual(['16', '43%'])
	})

	it('re-sorts on a header click and flips direction on a second click', async () => {
		serve({ [AGENTS]: { agents } })
		const wrapper = mount(AgentPerformanceSection, mountOptions())
		await flushPromises()
		const header = (label) =>
			wrapper
				.findAll('th')
				.find(
					(th) =>
						th.find('button').text().replace(/[▲▼]/g, '').trim()
						=== label,
				)
		const click = (label) => header(label).find('button').trigger('click')

		await click('Agent')
		expect(order(wrapper)).toEqual(['erin', 'bob', 'alice'])
		expect(header('Agent').classes()).toContain('sort-active')

		await click('Agent')
		expect(order(wrapper)).toEqual(['alice', 'bob', 'erin'])

		await click('FCR Rate')
		expect(order(wrapper)).toEqual(['alice', 'bob', 'erin'])
		await click('FCR Rate')
		expect(order(wrapper)).toEqual(['erin', 'bob', 'alice'])

		await click('Avg Time')
		expect(order(wrapper)).toEqual(['alice', 'erin', 'bob'])
		expect(header('Contacts').classes()).not.toContain('sort-active')
	})

	it('lets the keyboard sort the table and announces the sort', async () => {
		serve({ [AGENTS]: { agents } })
		const wrapper = mount(AgentPerformanceSection, mountOptions())
		await flushPromises()
		const sortState = () =>
			wrapper.findAll('th').map((th) => th.attributes('aria-sort') ?? null)

		// Each header holds a real button, so Tab reaches it and Enter or Space activates it.
		const buttons = wrapper.findAll('th button')
		expect(buttons).toHaveLength(4)
		for (const button of buttons) {
			expect(button.attributes('type')).toBe('button')
		}

		// Sorted by contacts, busiest first: only that header carries a state.
		expect(sortState()).toEqual([null, 'descending', null, null])

		await buttons[0].trigger('click')
		expect(sortState()).toEqual(['descending', null, null, null])
		await buttons[0].trigger('click')
		expect(sortState()).toEqual(['ascending', null, null, null])
	})

	it('shows the active column with an arrow, and none on the others', async () => {
		serve({ [AGENTS]: { agents } })
		const wrapper = mount(AgentPerformanceSection, mountOptions())
		await flushPromises()

		const arrows = wrapper.findAll('.agent-performance__arrow')
		expect(arrows).toHaveLength(1)
		expect(arrows[0].text()).toBe('▼')
		expect(arrows[0].attributes('aria-hidden')).toBe('true')
		expect(
			wrapper.findAll('th')[1].find('.agent-performance__arrow').exists(),
		).toBe(true)

		await wrapper.findAll('th button')[1].trigger('click')
		expect(wrapper.find('.agent-performance__arrow').text()).toBe('▲')
	})

	it.each([
		['no agents key', {}],
		['a failed fetch', new Error('500')],
	])('shows the empty message after %s', async (_label, body) => {
		serve({ [AGENTS]: body })
		const wrapper = mount(AgentPerformanceSection, mountOptions())
		await flushPromises()

		expect(wrapper.vm.loading).toBe(false)
		expect(wrapper.find('.agent-performance__empty').text()).toBe(
			'No agent data available',
		)
		expect(wrapper.vm.teamStats).toEqual({ totalContacts: 0, avgFcr: 0 })
	})
})
