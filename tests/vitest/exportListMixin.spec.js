/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What both export lists bind to their list page: the schema and its objects,
 * paging, sorting and the visible columns, read from the list view.
 *
 * @spec openspec/specs/bi-export-board/spec.md#requirement-the-bi-export-lists-share-one-tab-strip
 */

import { describe, expect, it, vi } from 'vitest'

const openRowTarget = vi.fn()

vi.mock('@conduction/nextcloud-vue', () => ({
	openRowTarget: (...args) => openRowTarget(...args),
	useListView: vi.fn(),
}))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: vi.fn() }))

const { default: exportListMixin } =
	await import('../../src/views/export/exportListMixin.js')

describe('exportListMixin listBindings', () => {
	it('binds the list view state of the page, with the visible columns as includeColumns', () => {
		const list = {
			schema: { slug: 'exportRun' },
			objects: [{ id: 1 }],
			pagination: { page: 2 },
			loading: true,
			refreshing: false,
			sortKey: 'startedAt',
			sortOrder: 'desc',
			visibleColumns: ['status'],
		}

		expect(exportListMixin.computed.listBindings.call(list)).toEqual({
			schema: list.schema,
			objects: list.objects,
			pagination: list.pagination,
			loading: true,
			refreshing: false,
			sortKey: 'startedAt',
			sortOrder: 'desc',
			includeColumns: ['status'],
		})
	})
})

describe('exportListMixin listListeners', () => {
	it('hands refresh, sort and paging to the handlers of the page', () => {
		const list = {
			onRefresh: vi.fn(),
			onSort: vi.fn(),
			onPageChange: vi.fn(),
		}

		const listeners = exportListMixin.computed.listListeners.call(list)

		expect(Object.keys(listeners).sort()).toEqual(['pageChanged', 'refresh', 'sort'])
		expect(listeners.refresh).toBe(list.onRefresh)
		expect(listeners.sort).toBe(list.onSort)
		expect(listeners.pageChanged).toBe(list.onPageChange)
	})
})

describe('exportListMixin openRowRoute', () => {
	it('opens the detail route of the clicked row through the router', () => {
		const $router = {}
		const event = { button: 1 }

		exportListMixin.methods.openRowRoute.call({ $router }, 'ExportRunDetail', { id: 'r-7' }, event)

		expect(openRowTarget).toHaveBeenCalledWith(
			event,
			{ name: 'ExportRunDetail', params: { id: 'r-7' } },
			$router,
		)
	})
})

describe('exportListMixin runRowAction', () => {
	it('marks the row busy while the action runs and clears it afterwards', async () => {
		const list = { busyId: null }
		let seenDuring = null

		await exportListMixin.methods.runRowAction.call(list, { id: 'r-1' }, async () => {
			seenDuring = list.busyId
		})

		expect(seenDuring).toBe('r-1')
		expect(list.busyId).toBeNull()
	})

	it('clears the busy row when the action throws', async () => {
		const list = { busyId: null }

		await expect(
			exportListMixin.methods.runRowAction.call(list, { id: 'r-2' }, async () => {
				throw new Error('boom')
			}),
		).rejects.toThrow('boom')

		expect(list.busyId).toBeNull()
	})
})
