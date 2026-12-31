// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Contacts per channel" report section mounted: what it shows while it
 * loads, when there is no data, when the read fails, and the chart it draws
 * (one line per channel, busiest first, in the channel's own colour).
 *
 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-channel-analytics
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick } from 'vue'

const http = vi.hoisted(() => ({ get: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: defineComponent({
		name: 'NcLoadingIcon',
		render: () => h('span', { class: 'loading' }),
	}),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnChartWidget: defineComponent({
		name: 'CnChartWidget',
		props: ['type', 'series', 'categories', 'colors', 'height'],
		render: () => h('div', { class: 'chart' }),
	}),
}))

function interpolate(text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (m, k) => String(vars[k] ?? m))
}
globalThis.t = (app, text, vars) => interpolate(text, vars)
const translate = { mixins: [{ methods: { t: globalThis.t } }] }

const { default: ChannelTrendSection } =
	await import('../../src/components/rapportage/ChannelTrendSection.vue')

beforeEach(() => {
	http.get.mockReset()
})

/**
 * @param {object} options Mount options: props and provided workspace.
 * @return {Promise<object>} The mounted section, after its read.
 */
async function section({ props = {}, workspace } = {}) {
	const provide = workspace ? { cnSectionContext: { workspace } } : {}
	const wrapper = mount(ChannelTrendSection, {
		props,
		global: { ...translate, provide },
	})
	await flushPromises()
	return wrapper
}

const trend = {
	email: { '2026-12-01': 1, '2026-12-02': 2 },
	telefoon: { '2026-12-02': 5, '2026-12-03': 4 },
}

describe('ChannelTrendSection', () => {
	it('shows the loading icon while the report is read', async () => {
		http.get.mockReturnValue(new Promise(() => {}))
		const wrapper = mount(ChannelTrendSection, { global: translate })
		await nextTick()

		expect(wrapper.find('.loading').exists()).toBe(true)
		expect(wrapper.findComponent({ name: 'CnChartWidget' }).exists()).toBe(false)
	})

	it('draws one line per channel on shared periods, busiest first, in each channel colour', async () => {
		http.get.mockResolvedValue({ data: { trend } })
		const wrapper = await section()
		const chart = wrapper.findComponent({ name: 'CnChartWidget' })

		expect(chart.props('type')).toBe('line')
		expect(chart.props('categories')).toEqual([
			'2026-12-01',
			'2026-12-02',
			'2026-12-03',
		])
		expect(chart.props('series')).toEqual([
			{ channel: 'telefoon', name: 'Phone', data: [0, 5, 4] },
			{ channel: 'email', name: 'Email', data: [1, 2, 0] },
		])
		expect(chart.props('colors')).toEqual(['#4c84db', '#f5a623'])
	})

	it('names no-data and not the chart when the report has no trend', async () => {
		http.get.mockResolvedValue({ data: {} })
		const wrapper = await section()

		expect(wrapper.text()).toContain('No data available for the selected period')
		expect(wrapper.findComponent({ name: 'CnChartWidget' }).exists()).toBe(false)
	})

	it('shows the same empty answer when the read fails', async () => {
		http.get.mockRejectedValue(new Error('offline'))
		const wrapper = await section()

		expect(wrapper.text()).toContain('No data available for the selected period')
		expect(wrapper.find('.loading').exists()).toBe(false)
	})

	it('reads the channels report for the period and granularity of its props', async () => {
		http.get.mockResolvedValue({ data: { trend } })
		await section({ props: { period: 'week', granularity: 'weekly' } })

		expect(http.get).toHaveBeenCalledWith(
			'/apps/pipelinq/api/rapportage/channels',
			{
				params: { period: 'week', granularity: 'weekly' },
			},
		)
	})

	it('falls back to the workspace settings when the props are empty, and to month and daily after that', async () => {
		http.get.mockResolvedValue({ data: { trend } })
		await section({
			props: { period: '', granularity: '' },
			workspace: { period: 'today', granularity: 'monthly' },
		})
		await section({ props: { period: '', granularity: '' } })

		expect(http.get.mock.calls.map(([, config]) => config.params)).toEqual([
			{ period: 'today', granularity: 'monthly' },
			{ period: 'month', granularity: 'daily' },
		])
	})

	it('reads again when the granularity changes', async () => {
		http.get.mockResolvedValue({ data: { trend } })
		const wrapper = await section()

		await wrapper.setProps({ granularity: 'weekly' })
		await flushPromises()

		expect(http.get).toHaveBeenCalledTimes(2)
		expect(http.get.mock.calls[1][1].params.granularity).toBe('weekly')
	})

	it('keeps a channel the app does not know under its own code and in grey', async () => {
		http.get.mockResolvedValue({ data: { trend: { fax: { '2026-12-01': 3 } } } })
		const chart = (await section()).findComponent({ name: 'CnChartWidget' })

		expect(chart.props('series')).toEqual([
			{ channel: 'fax', name: 'fax', data: [3] },
		])
		expect(chart.props('colors')).toEqual(['#95a5a6'])
	})
})
