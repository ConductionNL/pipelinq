/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A draft quote sent to the client from the quote page ("Send to client",
 * the lifecycle's send) is sent and dated: its Sent on reads today and its
 * Expires on the day the admin's quote days (30 by default) later.
 *
 *   @e2e product-catalog-quoting::send-quote-to-client
 *
 * The lead, the quote and its line are made through OpenRegister's object API
 * and removed afterwards; the send is chosen on the page. The assignee
 * notification and the activity event the scenario also names have no quote
 * implementation yet (quote-sent-notification is uncovered for that reason).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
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

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []
/**
 * The id of an object as OpenRegister returns it.
 *
 * @param row The object.
 * @return Its id.
 */
function idOf(row: Record<string, unknown>): string {
	return String(
		row.id ?? (row['@self'] as Record<string, unknown>)?.id ?? row.uuid,
	)
}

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
	const id = idOf(await response.json())
	made.push({ schema, id })
	return id
}

/**
 * A lead on the instance's first pipeline.
 *
 * @param title The lead's title.
 * @return The lead's id.
 */
async function createLead(title: string): Promise<string> {
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	return create('lead', { title, status: 'open', pipeline: idOf(pipeline) })
}

/**
 * Open the quote page and wait for its Lines list.
 *
 * @param page The page.
 * @param quoteId The quote.
 * @return The Lines section.
 */
async function openQuote(page: Page, quoteId: string): Promise<Locator> {
	await gotoAppRoute(page, `/quotes/${quoteId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	const main = page.locator('main')
	await expect(main.getByRole('heading', { name: 'Lines' })).toBeVisible({
		timeout: 60_000,
	})
	return main
}

/**
 * A draft quote with one line on a fresh lead, its line total rolled up.
 *
 * @param title The quote's title.
 * @return The quote's id.
 */
async function quoteWithLine(title: string): Promise<string> {
	const leadId = await createLead(`E2E-QLIFE-${title}`)
	const id = await create('salesQuote', { title, lead: leadId, vatRate: 21 })
	await create('salesQuoteLine', {
		quote: id,
		kind: 'own',
		description: `Regel ${title}`,
		quantity: 1,
		unitPrice: 100,
	})
	await expect
		.poll(
			async () => {
				const response = await api.get(`${OR}/salesQuote/${id}`)
				return Number((await response.json()).lineCount ?? 0)
			},
			{ timeout: 15_000 },
		)
		.toBe(1)
	return id
}

/**
 * The quote page reads the quote in a status: the pill in the header and the
 * Status list's "you are here".
 *
 * @param main The page's main area.
 * @param label The status as the page names it.
 */
async function expectStatus(main: Locator, label: string): Promise<void> {
	await expect(
		main
			.locator('.cn-detail-page__header, header, [class*="header"]')
			.getByText(label, { exact: true })
			.first(),
	).toBeVisible({ timeout: 30_000 })
	const status = main.getByRole('list', { name: 'Quote status' })
	await expect(
		status
			.getByRole('listitem')
			.filter({ hasText: label })
			.filter({ hasText: 'you are here' }),
	).toBeVisible({ timeout: 30_000 })
}

/**
 * The quote as stored.
 *
 * @param id The quote.
 * @return Its data.
 */
async function quoteOf(id: string): Promise<Record<string, unknown>> {
	const response = await api.get(`${OR}/salesQuote/${id}`)
	expect(response.ok()).toBeTruthy()
	return response.json()
}

/**
 * A day as Y-m-d, counted from a Y-m-d day.
 *
 * @param day The day.
 * @param days Days to add.
 * @return The new day.
 */
function addDays(day: string, days: number): string {
	const date = new Date(`${day}T00:00:00Z`)
	date.setUTCDate(date.getUTCDate() + days)
	return date.toISOString().slice(0, 10)
}

/**
 * The page's text for a Y-m-d day: the quote page prints a date in the
 * browser's locale, so accept the ways that day can be written.
 *
 * @param day The day.
 * @return A pattern matching it.
 */
function dayPattern(day: string): RegExp {
	const date = new Date(`${day}T12:00:00Z`)
	const forms = new Set<string>([day])
	for (const options of [
		{ dateStyle: 'medium' },
		{ dateStyle: 'long' },
		{ dateStyle: 'short' },
		{},
	] as Intl.DateTimeFormatOptions[]) {
		for (const locale of ['en-US', 'en-GB', 'nl-NL']) {
			forms.add(
				date.toLocaleDateString(locale, { ...options, timeZone: 'UTC' }),
			)
		}
	}
	return new RegExp(
		[...forms]
			.map((form) => form.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&'))
			.join('|'),
	)
}

test.describe('sending a quote to the client', () => {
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

	test('"Send to client" sends a draft and dates it: sent today, expiring 30 days later', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const id = await quoteWithLine(`E2E send ${RUN}`)
		let main = await openQuote(page, id)
		await expectStatus(main, 'Draft')
		await expect(
			main.getByText('Not yet sent', { exact: false }).first(),
		).toBeVisible({ timeout: 30_000 })

		await page.getByRole('button', { name: 'Send to client' }).click()
		const confirm = page.getByRole('dialog').last()
		await expect(confirm).toBeVisible({ timeout: 15_000 })
		await confirm
			.getByRole('button', {
				name: /^(Send to client|Confirm|OK|Yes|Continue)$/,
			})
			.click()
		await expect
			.poll(async () => (await quoteOf(id)).status, { timeout: 30_000 })
			.toBe('sent')

		// The stored quote is dated: sent today (the server's day), expiring 30 days on.
		const quote = await quoteOf(id)
		const sentAt = String(quote.sentAt ?? '').slice(0, 10)
		const today = new Date().toISOString().slice(0, 10)
		expect(
			[today, addDays(today, -1), addDays(today, 1)],
			`sentAt ${sentAt} is the day of sending`,
		).toContain(sentAt)
		expect(String(quote.expiresAt ?? '').slice(0, 10)).toBe(addDays(sentAt, 30))

		// The quote page shows both dates and no longer reads "Not yet sent".
		main = await openQuote(page, id)
		await expectStatus(main, 'Sent')
		await expect(main.getByText('Not yet sent', { exact: false })).toHaveCount(0)
		await expect(main.getByText(dayPattern(sentAt)).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			main.getByText(dayPattern(addDays(sentAt, 30))).first(),
		).toBeVisible({ timeout: 30_000 })
	})
})
