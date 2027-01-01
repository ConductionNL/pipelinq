/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A link such as /apps/pipelinq/leads?new=1 or /tickets?new=1 opens the page's own create dialog.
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
