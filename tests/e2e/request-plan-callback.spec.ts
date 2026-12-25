/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A callback planned from a request (board PqTicket, Tasks tab): the Add
 * dialog opens with the request and its client already chosen, so the agent
 * only fills in what the callback is about; the task is kept linked to both
 * and listed on the request's Tasks tab.
 *
 *   @e2e callback-management::create-callback-linked-to-client-and-request
 *
 * The client and the request are made for the run and removed afterwards.
 * crmTask is an archival schema, so OpenRegister refuses to delete the task
 * (403 SCHEMA_ARCHIVAL_IMMUTABLE): the clean-up tries, and the retention job
 * removes it later.
 *
 * @spec openspec/specs/callback-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Make one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema.
 * @param data The object.
 * @return The new object's id.
 */
async function make(schema: string, data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OBJECTS}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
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
})

test.afterAll(async () => {
	for (const { schema, id } of made.reverse()) {
		await api.delete(`${OBJECTS}/${schema}/${id}`)
	}
	await api.dispose()
})

test('a callback planned from a request is linked to the request and its client', async ({
	page,
}) => {
	const client = await make('client', {
		name: `Jansen Bouw ${RUN}`,
		type: 'organization',
		contactsUid: `e2e-rpc-${RUN}`,
	})
	const ticket = await make('ticket', {
		title: `Vraag over de vergunning ${RUN}`,
		ticketType: 'request',
		status: 'new',
		client,
	})

	await gotoAppRoute(page, `/tickets/${ticket}`)
	const tab = page.getByRole('tab', { name: /^(Tasks|Taken)\b/ })
	await expect(tab).toBeVisible({ timeout: 20000 })
	await tab.click()
	const panel = page.getByRole('tabpanel', { name: /^(Tasks|Taken)/ })
	await expect(panel).toContainText(
		/No callbacks or follow-ups yet|Nog geen terugbelverzoeken/,
		{ timeout: 20000 },
	)
	await panel
		.getByRole('button', { name: /^(Add|Toevoegen)/ })
		.first()
		.click()

	// The dialog has the request and its client chosen; the agent adds the subject.
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 20000 })
	await expect(dialog).toContainText(`Vraag over de vergunning ${RUN}`, {
		timeout: 20000,
	})
	await expect(dialog).toContainText(`Jansen Bouw ${RUN}`)
	const subject = `Terugbellen over de vergunning ${RUN}`
	await dialog
		.getByLabel(/^(Subject|Onderwerp)/)
		.first()
		.fill(subject)
	await dialog
		.getByRole('button', { name: /^(Create|Aanmaken|Save|Opslaan)$/ })
		.last()
		.click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })

	// Kept as a callback request linked to both.
	const found = await api.get(
		`${OBJECTS}/crmTask?subject=${encodeURIComponent(subject)}&_limit=5`,
	)
	const task = ((await found.json()).results ?? []).find(
		(row: any) => row.subject === subject,
	)
	expect(task, 'the callback is kept').toBeTruthy()
	made.push({
		schema: 'crmTask',
		id: String(task.id ?? task['@self']?.id ?? task.uuid),
	})
	expect(task.requestId).toBe(ticket)
	expect(task.clientId).toBe(client)
	expect(task.type).toBe('callbackRequest')

	// And listed on the request's Tasks tab, which counts it once the page is read again.
	await expect(panel.getByText(subject)).toBeVisible({ timeout: 20000 })
	await page.reload()
	await expect(page.getByRole('tab', { name: /^(Tasks|Taken)\s*1$/ })).toBeVisible(
		{ timeout: 20000 },
	)
})
