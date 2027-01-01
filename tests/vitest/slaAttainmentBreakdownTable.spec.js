// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The SLA attainment breakdown table: one row per group with its totals and
 * attainment, the group's own heading, an error when the read fails, and a
 * new read when the bucket or the grouping changes.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-attainment-reporting
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const lib = vi.hoisted(() => ({ fetchEndpointSource: vi.fn() }))

vi.mock('@conduction/nextcloud-vue', () => lib)
vi.mock('@nextcloud/event-bus', () => ({ subscribe: vi.fn(), unsubscribe: vi.fn() }))
vi.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: { name: 'NcLoadingIcon', template: '<span class="loading" />' },
	NcNoteCard: { name: 'NcNoteCard', template: '<div class="note"><slot /></div>' },
}))

let Section

beforeAll(async () => {
	Section = (
		await import('../../src/components/sla/SlaAttainmentBreakdownSection.vue')
	).default
})

beforeEach(() => {
	lib.fetchEndpointSource.mockReset()
})

const global = {
	mixins: [
		{
			methods: {
				t: (app, text, vars = {}) =>
					text.replace(/\{(\w+)\}/g, (m, k) => String(vars[k] ?? m)),
			},
		},
	],
}

const payload = {
	details: {
		byGroup: [
			{
				groupKey: 'gold',
				groupName: 'Gold support',
				total: 40,
				met: 38,
				breached: 2,
				attainment: 0.95,
			},
			{
				groupKey: 'basic',
				groupName: 'Basic support',
				total: 10,
				met: 5,
				breached: 5,
				attainment: 0.5,
			},
		],
	},
}

describe('SlaAttainmentBreakdownSection table', () => {
	it('draws one row per group with its totals and attainment as a percentage', async () => {
		lib.fetchEndpointSource.mockResolvedValue(payload)
		const wrapper = mount(Section, { global })
		await flushPromises()

		expect(wrapper.find('h3').text()).toBe('Breakdown by Policy')
		const rows = wrapper
			.findAll('tbody tr')
			.map((row) => row.findAll('td').map((cell) => cell.text()))
		expect(rows).toEqual([
			['Gold support', '40', '38', '2', '95.0%'],
			['Basic support', '10', '5', '5', '50.0%'],
		])
		expect(wrapper.findAll('thead th').map((cell) => cell.text())).toEqual([
			'Policy',
			'Total',
			'Met',
			'Breached',
			'Attainment',
		])
	})

	it('names the grouping in the heading and the first column, and a missing attainment reads 0.0%', async () => {
		lib.fetchEndpointSource.mockResolvedValue({
			details: {
				byGroup: [
					{
						groupKey: 'x',
						groupName: 'Team A',
						total: 0,
						met: 0,
						breached: 0,
					},
				],
			},
		})
		const wrapper = mount(Section, { global, props: { groupBy: 'team' } })
		await flushPromises()

		expect(wrapper.find('h3').text()).toBe('Breakdown by Team')
		expect(wrapper.find('thead th').text()).toBe('Team')
		expect(wrapper.find('tbody td.num:last-child').text()).toBe('0.0%')
	})

	it('draws no table when there are no groups', async () => {
		lib.fetchEndpointSource.mockResolvedValue({ details: { byGroup: [] } })
		const wrapper = mount(Section, { global })
		await flushPromises()

		expect(wrapper.find('table').exists()).toBe(false)
		expect(wrapper.find('.note').exists()).toBe(false)
	})

	it('shows an error and no table when the read fails', async () => {
		lib.fetchEndpointSource.mockRejectedValue(new Error('offline'))
		const wrapper = mount(Section, { global })
		await flushPromises()

		expect(wrapper.find('.note').text()).toBe(
			'Failed to load SLA attainment. Please try again.',
		)
		expect(wrapper.find('table').exists()).toBe(false)
		expect(wrapper.find('.loading').exists()).toBe(false)
	})

	it('reads again for a new bucket or grouping, and falls back to the page workspace', async () => {
		lib.fetchEndpointSource.mockResolvedValue(payload)
		const wrapper = mount(Section, { global })
		await flushPromises()

		await wrapper.setProps({ bucket: 'week' })
		await flushPromises()
		await wrapper.setProps({ groupBy: 'tier' })
		await flushPromises()

		const params = lib.fetchEndpointSource.mock.calls.map(
			([source]) => source.params,
		)
		expect(params).toEqual([
			{ bucket: 'month', groupBy: 'policy' },
			{ bucket: 'week', groupBy: 'policy' },
			{ bucket: 'week', groupBy: 'tier' },
		])

		const inherited = mount(Section, {
			global: {
				...global,
				provide: {
					cnSectionContext: {
						workspace: { bucket: 'quarter', groupBy: 'customer' },
					},
				},
			},
			props: { bucket: '', groupBy: '' },
		})
		await flushPromises()
		expect(lib.fetchEndpointSource.mock.calls.at(-1)[0].params).toEqual({
			bucket: 'quarter',
			groupBy: 'customer',
		})
		expect(inherited.find('h3').text()).toBe('Breakdown by Customer')
	})
})
