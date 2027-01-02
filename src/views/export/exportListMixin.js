/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the export destinations and export runs lists share: the row whose
 * action is running, the tab strip over the BI export lists, and the Refresh
 * spinner around the list fetch (`refresh` comes from `useListView`).
 *
 * @spec openspec/specs/bi-export-board/spec.md#requirement-the-bi-export-lists-share-one-tab-strip
 */

import { openRowTarget, useListView } from '@conduction/nextcloud-vue'
import { inject } from 'vue'
import { useObjectStore } from '../../store/modules/object.js'
import { exportPageTabs } from './exportPageTabs.js'

/**
 * The list view of one export schema, wired to the sidebar and the object
 * store. Call it from a list page's `setup()`.
 *
 * @param {string} schema The schema slug of the list.
 * @param {object} [options] Extra `useListView` options, such as `defaultSort`.
 * @return {object} What `useListView` returns.
 * @spec openspec/specs/bi-export-board/spec.md#requirement-the-bi-export-lists-share-one-tab-strip
 */
export function exportListView(schema, options = {}) {
	const sidebarState = inject('sidebarState', null)
	const objectStore = useObjectStore()
	return useListView(schema, { sidebarState, objectStore, ...options })
}

export default {
	data() {
		return {
			busyId: null,
			refreshing: false,
		}
	},

	computed: {
		/**
		 * The props of the list page that both export lists bind the same way:
		 * the schema and its objects, paging, sorting and columns.
		 *
		 * @return {object}
		 * @spec openspec/specs/bi-export-board/spec.md#requirement-the-bi-export-lists-share-one-tab-strip
		 */
		listBindings() {
			return {
				schema: this.schema,
				objects: this.objects,
				pagination: this.pagination,
				loading: this.loading,
				refreshing: this.refreshing,
				sortKey: this.sortKey,
				sortOrder: this.sortOrder,
				includeColumns: this.visibleColumns,
			}
		},

		/**
		 * The list page events that both export lists handle the same way:
		 * refresh, sort and paging (`onSort` and `onPageChange` come from
		 * `useListView`).
		 *
		 * @return {object} The event name to handler map for `v-on`.
		 * @spec exclude list page event wiring shared by the export lists; no requirement covers it
		 */
		listListeners() {
			return {
				refresh: this.onRefresh,
				sort: this.onSort,
				pageChanged: this.onPageChange,
			}
		},

		/**
		 * The tab strip over the BI export lists (board PqBiExport).
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/bi-export-board/spec.md#requirement-the-bi-export-lists-share-one-tab-strip
		 */
		pageTabs() {
			return exportPageTabs(t)
		},
	},

	methods: {
		/**
		 * Open a row's detail route; a modified or middle click opens a new tab.
		 *
		 * @param {string} routeName The detail route's name.
		 * @param {object} row The clicked row.
		 * @param {MouseEvent} [event] The row click.
		 * @spec exclude row navigation wiring shared by the export lists; no requirement covers it
		 */
		openRowRoute(routeName, row, event) {
			openRowTarget(event, { name: routeName, params: { id: row.id } }, this.$router)
		},

		/**
		 * Run a row action with the row marked busy until it settles.
		 *
		 * @param {object} row The row the action runs on.
		 * @param {() => Promise<void>} action Async function doing the work.
		 * @return {Promise<void>}
		 * @spec exclude busy-row bookkeeping shared by the export lists; no requirement covers it
		 */
		async runRowAction(row, action) {
			this.busyId = row.id
			try {
				await action()
			} finally {
				this.busyId = null
			}
		},

		/**
		 * Refresh handler for the Actions-menu Refresh item. Drives the
		 * CnIndexPage `:refreshing` spinner around the underlying fetch.
		 *
		 * @spec exclude presentational refresh-button spinner wiring — no business logic
		 */
		async onRefresh() {
			this.refreshing = true
			try {
				await this.refresh()
			} finally {
				this.refreshing = false
			}
		},
	},
}
