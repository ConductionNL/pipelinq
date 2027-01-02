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

vi.mock('@conduction/nextcloud-vue', () => ({ useListView: vi.fn() }))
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
