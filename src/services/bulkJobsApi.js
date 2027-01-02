// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// Client for OpenRegister's bulk job endpoints the Bulk changes page uses:
// list the caller's jobs, ask for the reversal of one (a preview, nothing
// written) and commit a job. OpenRegister checks who may do what.
//
// @spec openspec/changes/clients-bulk-edit-and-undo/specs/client-bulk-changes/spec.md

import { generateUrl } from '@nextcloud/router'

/**
 * Call an OpenRegister bulk job endpoint.
 *
 * @param {string} path The path below /apps/openregister/api/bulk-jobs.
 * @param {string} method The HTTP method.
 * @param {object} [body] The JSON body, when there is one.
 * @return {Promise<object>} The JSON answer.
 * @throws {Error} With the refusal reason or error when the call fails.
 */
async function request(path, method, body = undefined) {
	const response = await fetch(
		generateUrl(`/apps/openregister/api/bulk-jobs${path}`),
		{
			method,
			headers: {
				'Content-Type': 'application/json',
				requesttoken: OC.requestToken,
			},
			body: body === undefined ? undefined : JSON.stringify(body),
		},
	)
	const data = await response.json().catch(() => ({}))
	if (!response.ok) {
		throw new Error(data.reason || data.error || 'Bulk change request failed')
	}
	return data
}

export const bulkJobsApi = {
	/**
	 * The caller's own jobs.
	 *
	 * @return {Promise<Array<object>>}
	 */
	async list() {
		return (await request('?limit=100', 'GET')).results || []
	},

	/**
	 * Ask for the reversal of a job: a new job, previewed, not yet written.
	 *
	 * @param {number} id The job id.
	 * @return {Promise<object>} The reversal job.
	 */
	reverse(id) {
		return request(`/${id}/reverse`, 'POST')
	},

	/**
	 * Commit a previewed job.
	 *
	 * OpenRegister refuses to commit a reversal without a written reason
	 * (`justification-required`); the Undo dialog passes one.
	 *
	 * @param {number} id The job id.
	 * @param {string|null} [justification] The reason recorded with the commit.
	 * @return {Promise<object>}
	 * @spec openspec/changes/clients-bulk-edit-and-undo/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	commit(id, justification = null) {
		return request(
			`/${id}/commit`,
			'POST',
			justification ? { justification } : undefined,
		)
	},
}
