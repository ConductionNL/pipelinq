/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A refund's audit trail records who did what and when (pos-refund-return
 * REQ-REF-013). Driven through the OpenRegister API, so it needs no browser
 * build: a refund is created as pending and then rejected with a reason, and
 * its audit trail holds one create and one update entry, each with the user
 * and an ISO 8601 time. Objects it makes are deleted afterwards.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { ...ADMIN, send: 'always' },
		extraHTTPHeaders: HEADERS,
	})
})

test.afterAll(async () => {
	for (const { schema, id } of made.reverse()) {
		await api.delete(`${OR}/${schema}/${id}`)
	}
	await api.dispose()
})

// @e2e openspec/specs/pos-refund-return/spec.md#scenario-32-view-refund-audit-trail
test('a refund that is created and rejected has an audit entry for each step, with user and time', async () => {
	const transaction = await create('posTransaction', {
		cashier: ADMIN.username,
		status: 'draft',
	})
	const reason = await create('refundReason', {
		code: `E2E-${RUN}`,
		label: 'Damaged on arrival',
	})
	const refund = await create('posRefund', {
		originalTransaction: transaction,
		cashier: ADMIN.username,
		status: 'pending',
		refundReason: reason,
	})

	const rejected = await api.patch(`${OR}/posRefund/${refund}`, {
		data: { status: 'rejected', rejectionReason: 'Not bought here' },
	})
	expect(rejected.ok(), `rejecting: ${rejected.status()}`).toBeTruthy()
	expect((await rejected.json()).status).toBe('rejected')

	const trail = await api.get(`${OR}/posRefund/${refund}/audit-trails`)
	expect(trail.ok()).toBeTruthy()
	const body = await trail.json()
	const entries: Array<Record<string, unknown>> = Array.isArray(body)
		? body
		: body.results

	const actions = entries.map((entry) => entry.action).sort()
	expect(actions).toEqual(['create', 'update'])
	for (const entry of entries) {
		expect(entry.user).toBe(ADMIN.username)
		expect(String(entry.created)).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/)
	}
})
