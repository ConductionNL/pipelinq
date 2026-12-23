/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Send reminder on a lead (board zuidwaard/PqLead, "Herinnering sturen"):
 * the dialog names the lead's sent quote and who it goes to, sending mails
 * the client and logs an outbound contact moment "Reminder for quote <n>"
 * on the email channel, and the quote itself is not changed. When the lead's
 * only quote is accepted, the dialog says nothing waits and there is no send.
 *
 *   @e2e product-catalog-quoting::remind-the-client
 *   @e2e product-catalog-quoting::nothing-waits
 *
 * The client, contact, lead and quotes are made through the OpenRegister API
 * and removed afterwards. With MAILPIT_URL set the mail itself is read back
 * too; without it the mail is proven by the dialog and the logged moment.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	clickHeaderAction,
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const EMAIL = `e2e-reminder-${RUN}@example.org`
const NUMBER = `OFF-E2E-${RUN.toUpperCase()}`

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
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

/**
 * Run a lifecycle transition on an object (a quote is created as a draft).
 *
 * @param id The object.
 * @param action The transition, e.g. send or accept.
 */
async function transition(id: string, action: string): Promise<void> {
	const response = await api.post(
		`/index.php/apps/openregister/api/objects/${id}/transition`,
		{ data: { action } },
	)
	expect(
		response.ok(),
		`${action} on the quote: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
}

/**
 * Read one object.
 *
 * @param schema The pipelinq schema slug.
 * @param id The id.
 * @return The object.
 */
async function read(schema: string, id: string): Promise<Record<string, unknown>> {
	const response = await api.get(`${OR}/${schema}/${id}`)
	expect(response.ok(), `reading the ${schema}: ${response.status()}`).toBeTruthy()
	return await response.json()
}

/**
 * The lead's contact moments on the email channel.
 *
 * @param leadId The lead.
 * @return The rows.
 */
async function emailMoments(
	leadId: string,
): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/ticket`, {
		params: { lead: leadId, channel: 'email', _limit: '20' },
	})
	expect(
		response.ok(),
		`reading the contact moments: ${response.status()}`,
	).toBeTruthy()
	return ((await response.json()).results ?? []) as Array<Record<string, unknown>>
}

/**
 * A pipeline to put the test lead on: a lead requires one.
 *
 * @return The pipeline id.
 */
async function anyPipeline(): Promise<string> {
	const response = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	expect(response.ok(), `reading the pipelines: ${response.status()}`).toBeTruthy()
	const pipeline = ((await response.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	return String(pipeline.id ?? pipeline['@self']?.id)
}

/**
 * A client with a contact and an open lead, all with the run's address.
 *
 * @param label What tells this lead apart.
 * @return The lead, client and contact ids.
 */
async function leadWithContact(
	label: string,
): Promise<{ leadId: string; clientId: string; contactId: string }> {
	const clientId = await create('client', {
		name: `E2E Reminder client ${label} ${RUN}`,
		type: 'person',
		contactsUid: `e2e-rem-${label}-${RUN}`,
		email: EMAIL,
	})
	const contactId = await create('contact', {
		name: `Ahmed Benali ${RUN}`,
		email: EMAIL,
		client: clientId,
		contactsUid: `e2e-rem-${label}-${RUN}-c`,
	})
	const leadId = await create('lead', {
		title: `E2E-REM-${RUN} ${label}`,
		client: clientId,
		contact: contactId,
		status: 'open',
		pipeline: await anyPipeline(),
	})
	return { leadId, clientId, contactId }
}

/**
 * Open the lead and its Send reminder dialog.
 *
 * @param page The page.
 * @param leadId The lead.
 */
async function openReminder(page: Page, leadId: string) {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'Send reminder')
	const dialog = page.getByTestId('reminder-dialog')
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	return dialog
}

test.describe('a reminder about a sent quote', () => {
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

	test('the client gets a reminder and the lead logs it; the quote stays as it was', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const { leadId, clientId, contactId } = await leadWithContact('waits')
		const sentAt = new Date(Date.now() - 7 * 86_400_000).toISOString()
		const quoteId = await create('salesQuote', {
			title: `E2E reminder quote ${RUN}`,
			lead: leadId,
			client: clientId,
			contact: contactId,
			number: NUMBER,
			sentAt,
			expiresAt: new Date(Date.now() + 23 * 86_400_000)
				.toISOString()
				.slice(0, 10),
			version: 1,
		})
		await transition(quoteId, 'send')
		const before = await read('salesQuote', quoteId)
		expect(before.status, 'the quote could be stored as sent').toBe('sent')

		const dialog = await openReminder(page, leadId)
		await expect(dialog.getByTestId('reminder-recipient')).toContainText(
			`A reminder about quote ${NUMBER} goes to`,
		)
		await expect(dialog.getByTestId('reminder-recipient')).toContainText(EMAIL)
		await dialog.getByTestId('reminder-send').click()

		await expect(dialog.getByTestId('reminder-done')).toContainText(
			`A reminder about quote ${NUMBER} was sent to ${EMAIL}.`,
			{ timeout: 60_000 },
		)
		await expect(
			dialog.getByText('it could not be logged as a contact moment'),
		).toHaveCount(0)

		const moment = (await emailMoments(leadId)).find(
			(row) => row.title === `Reminder for quote ${NUMBER}`,
		)
		expect(
			moment,
			`an outbound contact moment "Reminder for quote ${NUMBER}" on the lead`,
		).toBeTruthy()
		expect(moment?.direction).toBe('outbound')
		made.push({
			schema: 'ticket',
			id: String(
				moment?.id ?? (moment?.['@self'] as Record<string, unknown>)?.id,
			),
		})

		// The reminder does not touch the quote or use up a number.
		const after = await read('salesQuote', quoteId)
		expect(after.status).toBe('sent')
		expect(after.number).toBe(NUMBER)
		expect(after.sentAt).toBe(before.sentAt)

		const mailpit = (process.env.MAILPIT_URL ?? '').replace(/\/+$/, '')
		if (mailpit !== '') {
			const search = await api.get(`${mailpit}/api/v1/search`, {
				params: { query: `to:"${EMAIL}"` },
			})
			const subjects = ((await search.json()).messages ?? []).map(
				(m: Record<string, unknown>) => String(m.Subject ?? ''),
			)
			expect(subjects).toContain(`Reminder: quote ${NUMBER}`)
		}

		await dialog
			.getByRole('button', { name: 'Close', exact: true })
			.last()
			.click()
		await page.reload()
		await expect(
			page.getByText(`Reminder for quote ${NUMBER}`).first(),
		).toBeVisible({ timeout: 30_000 })
	})

	test('with only an accepted quote the dialog says nothing waits and sends nothing', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const { leadId, clientId, contactId } = await leadWithContact('accepted')
		const quoteId = await create('salesQuote', {
			title: `E2E accepted quote ${RUN}`,
			lead: leadId,
			client: clientId,
			contact: contactId,
			number: `${NUMBER}-A`,
			sentAt: new Date(Date.now() - 14 * 86_400_000).toISOString(),
			version: 1,
		})
		await transition(quoteId, 'send')
		await transition(quoteId, 'accept')
		expect(
			(await read('salesQuote', quoteId)).status,
			'the quote is accepted',
		).toBe('accepted')

		const dialog = await openReminder(page, leadId)
		await expect(dialog.getByTestId('reminder-no-quote')).toHaveText(
			'This lead has no sent quote that waits for the client.',
		)
		await expect(dialog.getByTestId('reminder-send')).toHaveCount(0)
		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toHaveCount(0)

		expect(
			(await emailMoments(leadId)).filter((row) =>
				String(row.title ?? '').startsWith('Reminder for quote'),
			),
		).toHaveLength(0)
	})
})
