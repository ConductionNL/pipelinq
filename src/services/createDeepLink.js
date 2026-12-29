/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A link such as /apps/pipelinq/leads?new=1 opens the page's own create dialog.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

/**
 * A copy of the query without `new`.
 *
 * @param {object} query The route's query.
 * @return {object} The other parameters.
 *
 * @spec openspec/specs/lead-management/spec.md
 */
function withoutNew(query) {
	const rest = { ...query }
	delete rest.new
	return rest
}

/**
 * Whether the address asks for the create dialog.
 *
 * @param {object} route The current route.
 * @return {boolean} True for `?new=1`.
 *
 * @spec openspec/specs/lead-management/spec.md
 */
export function wantsCreate(route) {
	return String(route?.query?.new ?? '') === '1'
}

/**
 * Open the create dialog of an index page when the address asks for it, then
 * take `new` out of the address, so a reload or Back does not open it again.
 * The helper takes a `canCreate` flag for a future right check; today nothing
 * passes one, and OpenRegister refuses the save of a user who may not create.
 *
 * @param {object} options The route, the router, the index page and the right to create.
 * @param {object} options.route The current route.
 * @param {object} options.router The router, used to drop `new` from the address.
 * @param {object} options.index The index page, which has `openFormDialog(item)`.
 * @param {boolean} [options.canCreate] Whether the user may create; defaults to true.
 * @return {boolean} Whether the dialog was opened.
 *
 * @spec openspec/specs/lead-management/spec.md
 */
export function openCreateFromLink({ route, router, index, canCreate = true }) {
	if (!wantsCreate(route)) {
		return false
	}
	dropNewFromAddress(route, router)

	return canCreate === true && openDialog(index)
}

/**
 * Take `new` out of the address, ignoring a navigation that is refused.
 *
 * @param {object} route The current route.
 * @param {object} router The router.
 * @return {void}
 *
 * @spec openspec/specs/lead-management/spec.md
 */
function dropNewFromAddress(route, router) {
	router?.replace?.({ path: route.path, query: withoutNew(route.query) }).catch?.(() => {})
}

/**
 * Open the index page's create dialog when it has one.
 *
 * @param {object} index The index page, which has `openFormDialog(item)`.
 * @return {boolean} Whether the dialog was opened.
 *
 * @spec openspec/specs/lead-management/spec.md
 */
function openDialog(index) {
	if (typeof index?.openFormDialog !== 'function') {
		return false
	}
	index.openFormDialog(null)
	return true
}

/**
 * Where a manifest index page with a create modal sends `?new=1`: the library's
 * index page already opens its create dialog for `?action=create` (and drops it
 * from the address afterwards), so the link is rewritten to that form.
 *
 * @param {object} to The route being entered.
 * @param {object|undefined} page The manifest page of that route, if any.
 * @return {object|null} The location to go to instead, or null to carry on.
 *
 * @spec openspec/specs/ticket-list/spec.md
 */
export function createLinkRedirect(to, page) {
	if (!wantsCreate(to) || !page?.config?.createModal || to.query.action) {
		return null
	}
	const query = withoutNew(to.query)
	return { path: to.path, query: { ...query, action: 'create' }, replace: true }
}
