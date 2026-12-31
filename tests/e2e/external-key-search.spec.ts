/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A lead and a ticket imported from another tool keep that tool's key in
 * `externalKey`. Searching the lead list or the ticket list for the key finds
 * the record, and a key nobody carries leaves nothing.
 *
 * One lead and one ticket are made for the run through the API, each with a
 * key of its own, and removed afterwards, so every assertion names a row the
 * run knows. The titles do not contain the key: a hit can only come from the
 * externalKey property.
 *
 *   @e2e crm-setup-set::a-user-finds-a-lead-by-its-old-key
 *
 * @spec openspec/specs/crm-setup-set/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute, openIndexSearch } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

const LEAD_KEY = `SALES${RUN}-12`
const TICKET_KEY = `DESK${RUN}-7`
const LEAD_TITLE = `Imported lead ${RUN}`
const TICKET_TITLE = `Imported ticket ${RUN}`

let api: APIRequestContext
const made: Array<[string, string]> = []

function idOf(body: Record<string, unknown>): string {
	const self = (body['@self'] ?? {}) as Record<string, unknown>
	return String(body.id ?? self.id ?? body.uuid)
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
			'OCS-APIREQUEST': 'true',
			Accept: 'application/json',
		},
	})

	const pipelines = await api.get(`${OBJECTS}/pipeline?_limit=50`)
	expect(pipelines.ok(), `listing pipelines: ${pipelines.status()}`).toBeTruthy()
	const pipelineList = (await pipelines.json()).results ?? []
	expect(pipelineList.length, 'a lead needs a pipeline').toBeGreaterThan(0)
	const pipeline = idOf(pipelineList[0])

	const lead = await api.post(`${OBJECTS}/lead`, {
		data: {
			title: LEAD_TITLE,
			pipeline,
			status: 'open',
			priority: 'normal',
			externalSystem: 'tracker',
			externalKey: LEAD_KEY,
		},
	})
	expect(
		lead.ok(),
		`creating the lead: ${lead.status()} ${(await lead.text()).slice(0, 300)}`,
	).toBeTruthy()
	made.push(['lead', idOf(await lead.json())])

	const ticket = await api.post(`${OBJECTS}/ticket`, {
		data: {
			title: TICKET_TITLE,
			ticketType: 'request',
			status: 'new',
			priority: 'normal',
			externalSystem: 'tracker',
			externalKey: TICKET_KEY,
		},
	})
	expect(
		ticket.ok(),
		`creating the ticket: ${ticket.status()} ${(await ticket.text()).slice(0, 300)}`,
	).toBeTruthy()
	made.push(['ticket', idOf(await ticket.json())])
})

test.afterAll(async () => {
	for (const [schema, id] of made) {
		await api.delete(`${OBJECTS}/${schema}/${id}`)
	}
	await api.dispose()
})

test('searching the lead list for an external key finds the lead', async ({
	page,
}) => {
	test.slow()
	await gotoAppRoute(page, '/leads')
	const rows = page.locator('#content-vue table tbody tr')
	const search = await openIndexSearch(page)

	await search.fill(LEAD_KEY)
	await expect(rows.filter({ hasText: LEAD_TITLE })).toHaveCount(1, {
		timeout: 20000,
	})

	await search.fill(`NOKEY${RUN}-1`)
	await expect(rows.filter({ hasText: LEAD_TITLE })).toHaveCount(0, {
		timeout: 20000,
	})
})

test('searching the ticket list for an external key finds the ticket', async ({
	page,
}) => {
	test.slow()
	await gotoAppRoute(page, '/tickets')
	const rows = page.locator('#content-vue table tbody tr')
	const search = await openIndexSearch(page)

	await search.fill(TICKET_KEY)
	await expect(rows.filter({ hasText: TICKET_TITLE })).toHaveCount(1, {
		timeout: 20000,
	})

	await search.fill(`NOKEY${RUN}-1`)
	await expect(rows.filter({ hasText: TICKET_TITLE })).toHaveCount(0, {
		timeout: 20000,
	})
})
