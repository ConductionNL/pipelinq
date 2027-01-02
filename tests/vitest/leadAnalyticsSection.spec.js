// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lead analytics section of the rapportage page: one render of the
 * report engine's lead-pipeline template shared by its four widgets, the empty defaults each widget
 * gets, the date range the win/loss widget sends back, and the error toast
 * of a failed fetch.
 *
 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-kpi-dashboard
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const axiosMock = vi.hoisted(() => ({ post: vi.fn() }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn() }))

/**
 * A widget stub that keeps its `data` prop and can emit a range change.
 *
 * @param {string} name The widget name.
 * @return {object} A module with the stub as default export.
 */
function widget(name) {
	return {
		default: {
			name,
			props: ['data'],
			emits: ['rangeChange'],
			render: () => h('div', { class: name }),
		},
	}
}

vi.mock('@nextcloud/axios', () => ({ default: axiosMock }))
vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: {
		name: 'NcLoadingIcon',
		render: () => h('div', { class: 'loading-stub' }),
	},
}))
vi.mock('../../src/views/rapportage/LeadAgingWidget.vue', () =>
	widget('LeadAgingWidget'),
)
vi.mock('../../src/views/rapportage/PipelineFunnelWidget.vue', () =>
	widget('PipelineFunnelWidget'),
)
vi.mock('../../src/views/rapportage/SourcePerformanceWidget.vue', () =>
	widget('SourcePerformanceWidget'),
)
vi.mock('../../src/views/rapportage/WinLossWidget.vue', () =>
	widget('WinLossWidget'),
)

globalThis.t = (app, text) => text
const mountOptions = { global: { mocks: { t: globalThis.t } } }

const { default: LeadAnalyticsSection } =
	await import('../../src/components/rapportage/LeadAnalyticsSection.vue')

const { leadPipelineRequest, toLeadAnalytics } =
	await import('../../src/components/rapportage/leadPipelineReport.js')

const URL = '/index.php/apps/openregister/api/reports/generate'

/**
 * The `data` prop each widget received.
 *
 * @param {import('@vue/test-utils').VueWrapper} wrapper The section.
 * @return {object} Widget name to data.
 */
function widgetData(wrapper) {
	const out = {}
	for (const name of [
		'PipelineFunnelWidget',
		'SourcePerformanceWidget',
		'LeadAgingWidget',
		'WinLossWidget',
	]) {
		out[name] = wrapper.findComponent({ name }).props('data')
	}
	return out
}

beforeEach(() => {
	axiosMock.post.mockReset()
	dialogs.showError.mockReset()
})

describe('LeadAnalyticsSection', () => {
	it('shows a loader during the single stats fetch', async () => {
		let resolve
		axiosMock.post.mockReturnValueOnce(
			new Promise((r) => {
				resolve = r
			}),
		)
		const wrapper = mount(LeadAnalyticsSection, mountOptions)
		await wrapper.vm.$nextTick()

		expect(wrapper.find('.loading-stub').exists()).toBe(true)
		expect(axiosMock.post).toHaveBeenCalledTimes(1)
		expect(axiosMock.post).toHaveBeenCalledWith(URL, leadPipelineRequest())

		resolve({ data: {} })
		await flushPromises()
		expect(wrapper.find('.loading-stub').exists()).toBe(false)
		expect(wrapper.findAll('h3').map((h3) => h3.text())).toEqual([
			'Pipeline funnel',
			'Source performance',
			'Lead aging',
			'Win/loss',
		])
	})

	it('hands each widget its slice of the engine report', async () => {
		const document = {
			sections: [
				{ key: 'stageValues', table: { rows: [['new', 3, 900, 270]] } },
				{ key: 'sourcePerformance', table: { rows: [['web', 4, 1, 25, 500]] } },
				{ key: 'agingBuckets', groups: [{ value: 2 }, { value: 1 }, { value: 0 }, { value: 4 }] },
				{ key: 'wonCount', metric: { value: 2 } },
				{ key: 'lostCount', metric: { value: 1 } },
			],
		}
		const stats = toLeadAnalytics(document)
		axiosMock.post.mockResolvedValueOnce({ data: document })
		const wrapper = mount(LeadAnalyticsSection, mountOptions)
		await flushPromises()

		expect(widgetData(wrapper)).toEqual({
			PipelineFunnelWidget: stats.stageValues,
			SourcePerformanceWidget: stats.sourcePerformance,
			LeadAgingWidget: stats.agingBuckets,
			WinLossWidget: stats.winLoss,
		})
	})

	it('gives the widgets empty figures for no body', async () => {
		axiosMock.post.mockResolvedValueOnce({})
		const wrapper = mount(LeadAnalyticsSection, mountOptions)
		await flushPromises()

		const empty = toLeadAnalytics({})
		expect(wrapper.vm.stats).toEqual(empty)
		expect(widgetData(wrapper)).toEqual({
			PipelineFunnelWidget: [],
			SourcePerformanceWidget: [],
			LeadAgingWidget: empty.agingBuckets,
			WinLossWidget: empty.winLoss,
		})
	})

	it('refetches with the range the win/loss widget picks', async () => {
		axiosMock.post.mockResolvedValue({ data: {} })
		const wrapper = mount(LeadAnalyticsSection, mountOptions)
		await flushPromises()

		wrapper
			.findComponent({ name: 'WinLossWidget' })
			.vm.$emit('rangeChange', { from: '2026-01-01', to: '2026-03-31' })
		await flushPromises()

		expect(wrapper.vm.dateRange).toEqual({
			from: '2026-01-01',
			to: '2026-03-31',
		})
		expect(axiosMock.post).toHaveBeenLastCalledWith(
			URL,
			leadPipelineRequest({ from: '2026-01-01', to: '2026-03-31' }),
		)
	})

	it('sends only the ends of the range that are set, and all time for a cleared range', async () => {
		axiosMock.post.mockResolvedValue({ data: {} })
		const wrapper = mount(LeadAnalyticsSection, mountOptions)
		await flushPromises()

		wrapper.vm.onRangeChange({ from: '2026-02-01' })
		await flushPromises()
		expect(axiosMock.post).toHaveBeenLastCalledWith(
			URL,
			leadPipelineRequest({ from: '2026-02-01' }),
		)

		wrapper.vm.onRangeChange({ to: '2026-02-28' })
		await flushPromises()
		expect(axiosMock.post).toHaveBeenLastCalledWith(
			URL,
			leadPipelineRequest({ to: '2026-02-28' }),
		)

		wrapper.vm.onRangeChange(null)
		await flushPromises()
		expect(axiosMock.post).toHaveBeenLastCalledWith(URL, leadPipelineRequest())
	})

	it('toasts the failure and clears the stats', async () => {
		axiosMock.post.mockResolvedValueOnce({ data: { stageValues: [1] } })
		const wrapper = mount(LeadAnalyticsSection, mountOptions)
		await flushPromises()
		axiosMock.post.mockRejectedValueOnce(new Error('500'))

		wrapper.vm.onRangeChange(null)
		await flushPromises()

		expect(dialogs.showError).toHaveBeenCalledWith(
			'Failed to load lead analytics. Please try again.',
		)
		expect(wrapper.vm.stats).toEqual({})
		expect(wrapper.vm.loading).toBe(false)
	})
})
