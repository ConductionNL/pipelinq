/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Whether a list draws its portal-account row action (client-portal-account).
 * A row action marked `gate: "portal-account"` shows only when the list's
 * parent object names a portal and portaliq answers that this clerk may give
 * accounts on it. No portal, no portaliq or no right: no action.
 *
 * Imports nothing, so tests/vitest/portalAccountGate.spec.js runs it plain.
 *
 * @spec openspec/changes/client-portal-account/specs/client-detail/spec.md#requirement-a-clerk-gives-a-contact-a-portal-account-from-the-client-page-req-cpa-002
 */

/** The row-action marker. */
export const PORTAL_ACCOUNT_GATE = 'portal-account'

/**
 * A portal slug, or '' for an empty value or a manifest token the page could
 * not resolve (a row action fills only `@row.*` tokens).
 *
 * @param {unknown} value The value.
 * @return {string}
 */
export function portalSlug(value) {
	const slug = typeof value === 'string' ? value.trim() : ''
	return slug.startsWith('@') ? '' : slug
}

/**
 * The declared row actions this list draws.
 *
 * @param {Array<object>} declared The `content.rowActions`.
 * @param {boolean} portalAccountOpen Whether portaliq answered available.
 * @return {Array<object>}
 */
export function gatedRowActions(declared, portalAccountOpen) {
	return (Array.isArray(declared) ? declared : []).filter(
		(action) =>
			action?.gate !== PORTAL_ACCOUNT_GATE || portalAccountOpen === true,
	)
}

/**
 * Whether any declared row action waits on the portal-account gate.
 *
 * @param {Array<object>} declared The `content.rowActions`.
 * @return {boolean}
 */
export function hasPortalAccountGate(declared) {
	return (
		gatedRowActions(declared, false).length
		!== (Array.isArray(declared) ? declared.length : 0)
	)
}

/**
 * The portal a client names, or '' when it names none or cannot be read.
 *
 * @param {object} deps Collaborators.
 * @param {(url: string) => Promise<object>} deps.get GETs; rejects on non-2xx.
 * @param {(path: string) => string} deps.generateUrl Nextcloud's URL generator.
 * @param {string} clientId The client's id.
 * @return {Promise<string>}
 */
export async function clientPortal({ get, generateUrl }, clientId) {
	if (typeof clientId !== 'string' || clientId === '') {
		return ''
	}
	try {
		const response = await get(
			generateUrl(
				`/apps/openregister/api/objects/pipelinq/client/${encodeURIComponent(clientId)}`,
			),
		)
		return portalSlug(response?.data?.portal)
	} catch {
		return ''
	}
}

/**
 * Ask whether the parent object's portal is open to this clerk.
 *
 * @param {object} deps Collaborators.
 * @param {(url: string) => Promise<object>} deps.get GETs; rejects on non-2xx.
 * @param {(path: string) => string} deps.generateUrl Nextcloud's URL generator.
 * @param {{availability: Function}} deps.actions The portal-account calls.
 * @param {string} parentId The parent client's id.
 * @return {Promise<boolean>}
 */
export async function portalAccountOpen({ get, generateUrl, actions }, parentId) {
	const slug = await clientPortal({ get, generateUrl }, parentId)
	if (slug === '') {
		return false
	}
	const answer = await actions.availability(slug)
	return answer?.available === true
}
