// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lead list of the deals overview and my leads widgets: the rows, loading
 * flag and empty text reach the headerless table with the list columns, a
 * row click opens that lead, and the footer links to all leads.
 *
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-32
 */

import { mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const openRowTarget = vi.hoisted(() => vi.fn())

vi.mock('@conduction/nextcloud-vue', () => ({
	openRowTarget,
	CnDataTable: {
		name: 'CnDataTable',
		props: {
			rows: Array,
			columns: Array,
			loading: Boolean,
			hideHeader: Boolean,
			borderless: Boolean,
			emptyText: String,
		},
		emits: ['rowClick'],
		render() {
			return h('div', this.$slots.footer?.())
		},
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => '/index.php' + path,
}))

globalThis.t = (_app, text) => text
const global = { mocks: { t: globalThis.t } }

let LeadListTable
beforeAll(async () => {
	LeadListTable = (await import('../../src/views/widgets/LeadListTable.vue'))
		.default
}, 60000)

describe('LeadListTable', () => {
	it('passes its rows to the headerless list table', () => {
		const rows = [{ id: 'l1', mainText: 'Ovens', subText: 'New' }]
		const wrapper = mount(LeadListTable, {
			props: { rows, loading: true, emptyText: 'Nothing' },
			global,
		})
		expect(wrapper.findComponent({ name: 'CnDataTable' }).props()).toEqual({
			rows,
			columns: [
				{ key: 'mainText', cellClass: 'cn-cell--strong' },
				{ key: 'subText', cellClass: 'cn-cell--muted cn-cell--end' },
			],
			loading: true,
			hideHeader: true,
			borderless: true,
			emptyText: 'Nothing',
		})
		expect(wrapper.find('a').attributes('href')).toBe(
			'/index.php/apps/pipelinq/leads',
		)
	})

	it('opens the clicked lead', () => {
		const wrapper = mount(LeadListTable, { global })
		const event = { ctrlKey: true }
		wrapper
			.findComponent({ name: 'CnDataTable' })
			.vm.$emit('rowClick', { id: 'l7' }, event)
		expect(openRowTarget).toHaveBeenCalledWith(
			event,
			'/index.php/apps/pipelinq/leads/l7',
		)
	})
})
