/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A link such as /apps/pipelinq/leads?new=1 opens the page's own create dialog.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

/**
 * Whether the address asks for the create dialog.
 *
 * @param {object} route The current route.
 * @return {boolean} True for `?new=1`.
 */
export function wantsCreate(route) {
	return String(route?.query?.new ?? '') === '1'
}

/**
 * Open the create dialog of an index page when the address asks for it, then
 * take `new` out of the address, so a reload or Back does not open it again.
 * Without the right to create nothing opens and the list shows as normal.
 *
 * @param {object} options The route, the router, the index page and the right to create.
 * @param {object} options.route The current route.
 * @param {object} options.router The router, used to drop `new` from the address.
 * @param {object} options.index The index page, which has `openFormDialog(item)`.
 * @param {boolean} [options.canCreate] Whether the user may create; defaults to true.
 * @return {boolean} Whether the dialog was opened.
 */
export function openCreateFromLink({ route, router, index, canCreate = true }) {
	if (!wantsCreate(route)) {
		return false
	}
	const { new: _drop, ...query } = route.query
	router?.replace?.({ path: route.path, query }).catch?.(() => {})

	if (canCreate !== true || typeof index?.openFormDialog !== 'function') {
		return false
	}
	index.openFormDialog(null)
	return true
}
