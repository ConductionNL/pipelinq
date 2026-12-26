/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The summary strip on top of a client's page: open matters across every kind
 * of ticket, new requests, the terms that passed or are at risk, the value
 * of the open leads and the date of the last activity.
 *
 *   @e2e customer-360::summary-counts-open-matters-across-ticket-types
 *   @e2e customer-360::summary-reports-sla-status
 *   @e2e customer-360::client-360-shows-the-unified-summary-panel
 *
 * The client, its tickets and its leads are made through OpenRegister's
 * object API, with the status changes a ticket goes through, and removed
 * afterwards; the strip is read in the browser. Deadlines are set relative
 * to the moment the test runs.
 *
 * @spec openspec/specs/customer-360/spec.md#requirement-consolidated-customer-360-summary
 * @spec openspec/specs/customer-360/spec.md#requirement-customer-360-renders-from-the-declarative-client-360-page
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const HOUR = 3_600_000
const LABELS = [
	'Open matters',
	'New requests',
	'Term passed',
	'Term at risk',
	'Open leads',
	'Last activity',
]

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

/**
 * A client.
 *
 * @param name The name, after the run prefix.
 * @return The client's id.
 */
async function client(name: string): Promise<string> {
	return await create('client', {
		name: `${RUN} ${name}`,
		type: 'organization',
		contactsUid: `e2e-csp-${RUN}-${made.length}`,
	})
}

/**
 * A ticket of a client, taken through the statuses a ticket goes through to
 * reach the one asked for (a new ticket always starts in `new`).
 *
 * @param clientId The client.
 * @param ticketType request, complaint or interaction.
 * @param status The status it ends in.
 * @param extra More fields, such as a deadline.
 * @return Nothing.
 */
async function ticket(
	clientId: string,
	ticketType: string,
	status: 'new' | 'in_progress' | 'resolved',
	extra: Record<string, unknown> = {},
): Promise<void> {
	const data = {
		title: `${RUN} ${ticketType} ${made.length}`,
		ticketType,
		status: 'new',
		client: clientId,
		...extra,
	}
	const id = await create('ticket', data)
	for (const step of status === 'new'
		? []
		: status === 'in_progress'
			? ['in_progress']
			: ['in_progress', 'resolved']) {
		const moved = await api.put(`${OR}/ticket/${id}`, {
			data: { ...data, status: step },
		})
		expect(
			moved.ok(),
			`moving a ticket to ${step}: ${moved.status()} ${(await moved.text()).slice(0, 200)}`,
		).toBeTruthy()
	}
}

/**
 * Open a client's page and wait for its summary strip.
 *
 * @param page The page.
 * @param id The client.
 * @return Nothing.
 */
async function openClient(page: Page, id: string): Promise<void> {
	await gotoAppRoute(page, `/clients/${id}`)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 60_000 })
	await expect(stat(page, 'Open matters')).toBeVisible({ timeout: 60_000 })
}

/**
 * One tile of the summary strip.
 *
 * @param page The page.
 * @param label The tile's label.
 * @return The tile.
 */
function stat(page: Page, label: string): Locator {
	return page
		.locator('.cn-stat-widget')
		.filter({ has: page.locator('.cn-stat-widget__label', { hasText: label }) })
		.first()
}

/**
 * The value a tile shows.
 *
 * @param page The page.
 * @param label The tile's label.
 * @return The value element.
 */
function value(page: Page, label: string): Locator {
	return stat(page, label).locator('.cn-stat-widget__value')
}

test.describe('the summary strip on a client page', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('open matters count requests, complaints and contact moments, and leave out what is resolved', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const id = await client('Acme B.V.')
		await ticket(id, 'request', 'new')
		await ticket(id, 'request', 'in_progress')
		await ticket(id, 'complaint', 'new')
		await ticket(id, 'interaction', 'new')
		await ticket(id, 'request', 'resolved')

		await openClient(page, id)

		await expect(value(page, 'Open matters')).toHaveText('4', {
			timeout: 30_000,
		})
		// Only the request that is still new is a new request.
		await expect(value(page, 'New requests')).toHaveText('1')
	})

	test('terms that passed or are within a day are counted apart, and resolved tickets are left out', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const id = await client('Stichting Groen')
		const at = (hours: number): string =>
			new Date(Date.now() + hours * HOUR).toISOString()
		await ticket(id, 'request', 'new', { slaDeadline: at(-48) })
		await ticket(id, 'complaint', 'in_progress', { slaDeadline: at(-2) })
		await ticket(id, 'request', 'new', { slaDeadline: at(6) })
		await ticket(id, 'request', 'new', { slaDeadline: at(24 * 5) })
		await ticket(id, 'request', 'resolved', { slaDeadline: at(-72) })

		await openClient(page, id)

		await expect(value(page, 'Term passed')).toHaveText('2', { timeout: 30_000 })
		await expect(value(page, 'Term at risk')).toHaveText('1')
		await expect(value(page, 'Open matters')).toHaveText('4')
	})

	test('the strip adds up the open leads and shows the date of the last activity', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const id = await client('Gemeente Utrecht')
		const pipelines = await (await api.get(`${OR}/pipeline?_limit=1`)).json()
		const pipeline = pipelines.results[0]
		const stage = String(pipeline.stages[0].name ?? pipeline.stages[0].title)
		await create('lead', {
			title: `${RUN} Eerste deal`,
			client: id,
			pipeline: pipeline.id,
			stage,
			value: 7000,
		})
		await create('lead', {
			title: `${RUN} Tweede deal`,
			client: id,
			pipeline: pipeline.id,
			stage,
			value: 5000,
		})
		await create('ticket', {
			title: `${RUN} Gesprek`,
			ticketType: 'interaction',
			status: 'new',
			client: id,
			channel: 'phone',
			direction: 'inbound',
			occurredAt: '2026-11-05T10:00:00Z',
		})

		await openClient(page, id)

		await expect(value(page, 'Open leads')).toHaveText('€12,000', {
			timeout: 30_000,
		})
		await expect(value(page, 'Last activity')).toHaveText('Nov 5')
	})

	test('a client with nothing linked shows every tile of the strip with a zero', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await client('Nieuw Bedrijf B.V.')

		await openClient(page, id)

		for (const label of LABELS) {
			await expect(stat(page, label), `the "${label}" tile`).toBeVisible()
		}
		await expect(value(page, 'Open matters')).toHaveText('0')
		await expect(value(page, 'New requests')).toHaveText('0')
		await expect(value(page, 'Term passed')).toHaveText('0')
		await expect(value(page, 'Term at risk')).toHaveText('0')
		await expect(value(page, 'Open leads')).toHaveText('€0')
	})
})
