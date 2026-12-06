/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * "Assign to me" for a ticket row on the Queue.
 *
 * The Queue is every open ticket nobody has picked up. Taking one sets its
 * assignee to you, which moves it off the Queue and onto your My Work, and
 * then opens it, because the next thing you do with a ticket you picked up
 * is work on it. It runs the ticket schema's declared `assign-to-me` action,
 * which TicketDetail offers in its header through `actionsFrom`.
 *
 * @spec openspec/specs/my-work/spec.md
 */

/**
 * The OpenRegister route that runs the ticket schema's declared
 * `assign-to-me` action (object-actions-declared-and-run). OpenRegister takes
 * the uid from the session and only writes while the ticket has no assignee.
 *
 * @param {object} item The ticket row, with its `@self` register and schema.
 * @return {string|null} The app-relative path, or null without an id, register or schema.
 *
 * @spec openspec/specs/my-work/spec.md
 */
export function assignToMePath(item) {
	const id = item?.id || item?.['@self']?.id
	const register = item?.['@self']?.register
	const schema = item?.['@self']?.schema
	if (!id || !register || !schema) {
		return null
	}
	return `/apps/openregister/api/objects/${encodeURIComponent(register)}/${encodeURIComponent(schema)}/${encodeURIComponent(id)}/actions/assign-to-me`
}

/**
 * Registry handlers for ticket actions, keyed by the manifest handler name.
 *
 * @param {object} deps Injected so the module stays testable without a DOM.
 * @param {(path: string) => string} deps.generateUrl Nextcloud's URL builder.
 * @param {{post: (url: string) => Promise<object>}} deps.http An axios-like client.
 * @param {{push: (location: object) => unknown}} deps.router The app router.
 * @param {(msg: string) => void} deps.showSuccess Success toast.
 * @param {(msg: string) => void} deps.showError Error toast.
 * @param {(app: string, text: string) => string} deps.translate The `t()` function.
 * @return {Record<string, (scope: {item?: object}) => Promise<boolean>>} The handlers.
 *
 * @spec openspec/specs/my-work/spec.md
 */
export function createTicketHandlers({
	generateUrl,
	http,
	router,
	showSuccess,
	showError,
	translate,
}) {
	return {
		assignTicketToMe: async (scope = {}) => {
			const id = scope?.item?.id || scope?.item?.['@self']?.id
			const path = assignToMePath(scope?.item)
			if (!id || !path) {
				return false
			}
			try {
				await http.post(generateUrl(path), { inputs: {} })
			} catch (error) {
				showError(
					error?.response?.data?.error
						|| error?.response?.data?.message
						|| translate(
							'pipelinq',
							'Could not assign this ticket to you.',
						),
				)
				return false
			}
			showSuccess(
				translate('pipelinq', 'Assigned to you. It is on your My Work now.'),
			)
			router.push({ name: 'TicketDetail', params: { id } })
			return true
		},
	}
}
