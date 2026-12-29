/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The refund page shows the totals the server booked on the refund
 * (pos-refund-return, "Refund totals show what the server booked"). A refund
 * is stored through the OpenRegister API with 10.33 excl. VAT and 2.17 VAT and
 * no lines at all, so a page that recomputed the totals from the lines would
 * show nothing or zero. Its detail page must show the two stored amounts in
 * the Refund totals card. Objects it makes are deleted afterwards.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'
import { gotoAppRoute } from '../helpers/pipelinq.ts'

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

// @e2e pos-refund-return::a-booked-refund
test('the refund totals card shows the amounts the server stored, not ones worked out from the lines', async ({
	page,
}) => {
	const transaction = await create('posTransaction', {
		cashier: ADMIN.username,
		status: 'draft',
	})
	const reason = await create('refundReason', {
		code: `E2E-${RUN}`,
		label: 'Changed mind',
	})
	const refund = await create('posRefund', {
		reference: `RET-E2E-${RUN}`,
		originalTransaction: transaction,
		cashier: ADMIN.username,
		status: 'pending',
		refundReason: reason,
		refundAmount: 10.33,
		totalTax: 2.17,
		paymentMethod: 'cash',
	})

	await gotoAppRoute(page, `/pos/refunds/${refund}`)

	const card = page
		.locator('[data-testid="cn-facts-widget"]')
		.filter({ hasText: 'Excl. VAT' })
		.first()
	await expect(card).toBeVisible({ timeout: 20000 })
	await expect(card).toContainText('€10.33')
	await expect(card).toContainText('€2.17')
	await expect(card).toContainText('Cash')
})
