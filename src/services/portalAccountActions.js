/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Give a register object's person a portal account through portaliq
 * (client-portal-account). Generic: it takes an object, the portal it
 * belongs to and an address; nothing here names a client kind.
 *
 * Staff never see a password: portaliq mails the person a link to set
 * their own, and the answer carries only the state.
 *
 * Imports nothing: the HTTP verbs, URL generator and translator are handed
 * in, so tests/vitest/portalAccountActions.spec.js runs it without a DOM.
 *
 * @spec openspec/changes/client-portal-account/specs/client-detail/spec.md#requirement-a-clerk-gives-a-contact-a-portal-account-from-the-client-page-req-cpa-002
 */

const FOR_OBJECT = '/apps/portaliq/api/accounts/for-object'
const RESEND = '/apps/portaliq/api/accounts/for-object/resend'

/**
 * The sentence for a refusal, by portaliq's error word.
 */
export const REFUSALS = {
	forbidden:
		'You may not create portal accounts. Ask an administrator for this right.',
	mail_not_sent:
		'The invitation could not be sent, so no account was made. Try again.',
	unknown_portal: "This client's portal does not exist or is not published.",
	mode_not_offered:
		"This client's portal does not offer sign-in with a Nextcloud account.",
	conflict: 'Another account already holds this address. Nothing was changed.',
	unknown_object: 'This contact could not be read.',
	already_active: 'This person already signed in, so no new invitation was sent.',
}

/**
 * A trimmed string.
 *
 * @param {unknown} value The value.
 * @return {string}
 */
function text(value) {
	return String(value ?? '').trim()
}

/**
 * The state a row shows: none, invited or active.
 *
 * @param {object|null} answer The availability answer.
 * @return {'none'|'invited'|'active'}
 */
export function accountState(answer) {
	const state = text(answer?.state)
	return state === 'invited' || state === 'active' ? state : 'none'
}

/**
 * The calls behind the contact row action.
 *
 * @param {object} deps Collaborators.
 * @param {(url: string, config?: object) => Promise<object>} deps.get GETs; rejects with `{response}` on non-2xx.
 * @param {(url: string, body: object) => Promise<object>} deps.post POSTs JSON; rejects with `{response}` on non-2xx.
 * @param {(path: string) => string} deps.generateUrl Nextcloud's URL generator.
 * @param {(text: string, vars?: object) => string} deps.translate Translator.
 * @return {{availability: Function, create: Function, resend: Function}}
 */
export function createPortalAccountActions({ get, post, generateUrl, translate }) {
	/**
	 * The sentence for a failed call.
	 *
	 * @param {object} error The rejection.
	 * @return {string}
	 */
	function refusal(error) {
		const status = error?.response?.status ?? 0
		const code =
			status === 403 ? 'forbidden' : text(error?.response?.data?.error)
		return translate(
			REFUSALS[code] || 'The change could not be saved. Try again.',
		)
	}

	return {
		/**
		 * Whether the button is drawn for this portal and address, and the
		 * account's state. Unavailable on any failure: no button is safer.
		 *
		 * @param {string} portal The client's portal slug.
		 * @param {string} email The contact's address, or ''.
		 * @return {Promise<{available: boolean, state: string}>}
		 */
		async availability(portal, email = '') {
			const slug = text(portal)
			if (slug === '') {
				return { available: false, state: 'none' }
			}
			try {
				const response = await get(generateUrl(FOR_OBJECT), {
					params: { portal: slug, email: text(email) },
				})
				const data = response?.data || {}
				return {
					available: data.available === true,
					state: accountState(data),
				}
			} catch {
				return { available: false, state: 'none' }
			}
		},

		/**
		 * Create the account for a register object's person.
		 *
		 * @param {object} args The ask.
		 * @param {object} args.object The contact `{id, register, schema, email, client}`.
		 * @param {string} args.portal The client's portal slug.
		 * @return {Promise<{ok: boolean, message: string, state?: string}>}
		 */
		async create({ object, portal }) {
			const email = text(object?.email).toLowerCase()
			if (email === '') {
				return {
					ok: false,
					message: translate('This contact has no e-mail address.'),
				}
			}
			if (text(portal) === '') {
				return {
					ok: false,
					message: translate('This client has no portal.'),
				}
			}
			try {
				const response = await post(generateUrl(FOR_OBJECT), {
					register: text(object?.register) || 'pipelinq',
					schema: text(object?.schema) || 'contact',
					objectId: text(object?.id),
					portal: text(portal),
					email,
					// pipelinq contributes a client's tickets, contracts and environment to this audience.
					audience: 'client',
					claimFields: { clientId: 'client', contactId: 'id' },
				})
				return {
					ok: true,
					state:
						accountState(response?.data) === 'none'
							? 'invited'
							: accountState(response?.data),
					message: translate(
						'Invitation sent to {email}. They set their own password from the link.',
						{ email },
					),
				}
			} catch (error) {
				return { ok: false, message: refusal(error) }
			}
		},

		/**
		 * Send the invitation again, with a new link.
		 *
		 * @param {string} portal The client's portal slug.
		 * @param {string} email The contact's address.
		 * @return {Promise<{ok: boolean, message: string}>}
		 */
		async resend(portal, email) {
			const address = text(email).toLowerCase()
			try {
				await post(generateUrl(RESEND), {
					portal: text(portal),
					email: address,
				})
				return {
					ok: true,
					message: translate('Invitation sent again to {email}.', {
						email: address,
					}),
				}
			} catch (error) {
				return { ok: false, message: refusal(error) }
			}
		},
	}
}
