/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contact-centre agent panel shows who is on the line and their open items.
 *
 * Calls reach pipelinq through the call mirror, which only the background
 * service account reads and writes. This spec seeds the mirror the way the
 * mirror itself writes it: as a service account it creates for the run and
 * assigns for the run (the previous assignment is put back afterwards). The
 * signed-in user (admin) is the agent the calls ring for.
 *
 * Covers, from openspec/specs/kcc-agent-panel:
 *   "The panel shows the caller and their open items" (@e2e include)
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const ACCOUNT = '/index.php/apps/pipelinq/api/background/service-account'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const SERVICE = { username: `e2e-pqbg-${RUN}`, password: `E2e-Pq-bg-${RUN}-7!x` }
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
// The caller's number as a person types it on the client, and as the telephony source sends it.
// Unique per run, so no other record on the instance has it.
const DIGITS = String(Date.now()).slice(-8)
const KNOWN = {
	typed: `06 ${DIGITS.slice(0, 4)} ${DIGITS.slice(4)}`,
	e164: `+316${DIGITS}`,
}
const UNKNOWN = '+31786129910'

/**
 * The id of an OpenRegister answer.
 *
 * @param body The answer.
 * @return The id.
 */
function idOf(body: Record<string, unknown>): string {
	const self = body['@self'] as Record<string, unknown> | undefined
	return String(body.id ?? self?.id ?? body.uuid)
}

test.describe('the agent panel', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	let admin: APIRequestContext
	let service: APIRequestContext
	let previousAccount = ''
	const mirrored: string[] = []
	const created: Array<{ schema: string; id: string }> = []
	const knownCall = `e2e-${RUN}-known`
	const unknownCall = `e2e-${RUN}-unknown`
	const ticketTitle = `E2E agent panel ${RUN}`

	test.beforeAll(async () => {
		admin = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: OCS,
		})

		const user = await admin.post('/ocs/v2.php/cloud/users', {
			form: { userid: SERVICE.username, password: SERVICE.password },
		})
		expect(
			user.ok(),
			`creating the service user: ${user.status()} ${(await user.text()).slice(0, 300)}`,
		).toBeTruthy()
		previousAccount = String(
			(await (await admin.get(ACCOUNT)).json()).userId ?? '',
		)
		const assigned = await admin.put(ACCOUNT, {
			data: { userId: SERVICE.username },
		})
		expect(
			assigned.ok(),
			`assigning the service account: ${(await assigned.text()).slice(0, 300)}`,
		).toBeTruthy()
		expect((await assigned.json()).usable).toBe(true)

		const client = await admin.post(`${OBJECTS}/client`, {
			data: {
				name: `E2E Caller ${RUN}`,
				type: 'person',
				phone: KNOWN.typed,
				contactsUid: `e2e-panel-${RUN}`,
			},
		})
		expect(
			client.ok(),
			`seeding the client: ${(await client.text()).slice(0, 300)}`,
		).toBeTruthy()
		const clientId = idOf(await client.json())
		created.push({ schema: 'client', id: clientId })
		const ticket = await admin.post(`${OBJECTS}/ticket`, {
			data: {
				title: ticketTitle,
				status: 'new',
				ticketType: 'request',
				client: clientId,
				channel: 'telefoon',
			},
		})
		expect(
			ticket.ok(),
			`seeding the ticket: ${(await ticket.text()).slice(0, 300)}`,
		).toBeTruthy()
		created.push({ schema: 'ticket', id: idOf(await ticket.json()) })

		service = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: SERVICE,
			extraHTTPHeaders: OCS,
		})
		const now = Date.now()
		for (const [callId, number, ago] of [
			[knownCall, KNOWN.e164, 20_000],
			[unknownCall, UNKNOWN, 5_000],
		] as const) {
			const at = new Date(now - ago).toISOString()
			const row = await service.post(`${OBJECTS}/mirroredCall`, {
				data: {
					callId,
					kind: 'ringing',
					sourceId: 'e2e',
					callerNumber: number,
					agentId: ADMIN.username,
					at,
					mirroredAt: at,
				},
			})
			expect(
				row.ok(),
				`seeding the mirrored call: ${row.status()} ${(await row.text()).slice(0, 300)}`,
			).toBeTruthy()
			mirrored.push(idOf(await row.json()))
		}
	})

	test.afterAll(async () => {
		for (const id of mirrored) {
			await service?.delete(`${OBJECTS}/mirroredCall/${id}`)
		}
		for (const { schema, id } of created.reverse()) {
			await admin.delete(`${OBJECTS}/${schema}/${id}`)
		}
		if (previousAccount !== '') {
			await admin.put(ACCOUNT, { data: { userId: previousAccount } })
		}
		await admin.delete(`/ocs/v2.php/cloud/users/${SERVICE.username}`)
		await service?.dispose()
		await admin.dispose()
	})

	// @e2e kcc-agent-panel::a-known-pipelinq-clients-call-shows-their-open-tickets
	test("a known client's call shows the client and their open ticket, focused by ?callId=", async ({
		page,
	}) => {
		await gotoAppRoute(page, `/kcc/agent-panel?callId=${knownCall}`)

		await expect(page.locator(`[data-call="${knownCall}"]`)).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.locator('[data-test="caller-name"]')).toHaveText(
			`E2E Caller ${RUN}`,
		)
		const ticket = page.locator('[data-test="items"] li[data-kind="ticket"]', {
			hasText: ticketTitle,
		})
		await expect(ticket).toBeVisible()
		await expect(ticket.locator('a')).toHaveAttribute(
			'href',
			new RegExp(`/apps/pipelinq/tickets/${created[1].id}$`),
		)
	})

	// @e2e kcc-agent-panel::an-unknown-caller-shows-an-honest-empty-state
	test('without ?callId= the newest call shows, an unknown caller with an empty items area', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/kcc/agent-panel')

		await expect(page.locator(`[data-call="${unknownCall}"]`)).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.locator('[data-test="caller-name"]')).toHaveText(
			'Unknown caller',
		)
		await expect(page.locator('[data-test="items"]')).toHaveCount(0)
		await expect(page.locator('[data-test="no-items"]')).toBeVisible()
		await expect(page.getByRole('alert')).toHaveCount(0)
	})
})
