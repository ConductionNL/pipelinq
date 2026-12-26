/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Quote notifications and activity. A salesperson sends a quote on a lead the
 * administrator is assigned to: the administrator's notifications read
 * "Quote <number> sent for <lead>" and his Activity stream shows the same.
 * The administrator then accepts the quote, which is assigned to the
 * salesperson: her notifications read "Quote <number> accepted for <lead>".
 * The Activity settings list a "Quotes" category with its own mail and push
 * toggles (mail off by default).
 *
 *   @e2e product-catalog-quoting::quote-sent-notification
 *   @e2e product-catalog-quoting::quote-accepted-notification
 *   @e2e product-catalog-quoting::activity-setting-for-quotes
 *
 * The lead, the quote and its line are made through the OpenRegister API as
 * the administrator and removed afterwards; send and accept happen on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-notifications-and-activity-enterprise
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { login } from './helpers/auth.ts'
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
const SALES_USER = process.env.E2E_SALES_USER || 'e2e-sales'
const SALES_PASS = process.env.E2E_SALES_PASS || 'e2e-Sales-pass-2026'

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
 * A browser page signed in as the salesperson.
 *
 * @param browser The browser.
 * @return The page.
 */
async function salesPage(browser: Browser): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await login(page, SALES_USER, SALES_PASS)
	return page
}

/**
 * The quote's stored data.
 *
 * @param id The quote.
 * @return The quote.
 */
async function quoteOf(id: string): Promise<Record<string, unknown>> {
	const response = await api.get(`${OR}/salesQuote/${id}`)
	expect(response.ok()).toBeTruthy()
	return response.json()
}

/**
 * Open a quote page.
 *
 * @param page The page.
 * @param id The quote.
 */
async function openQuote(page: Page, id: string): Promise<void> {
	await gotoAppRoute(page, `/quotes/${id}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await expect(
		page.locator('main').getByRole('heading', { name: 'Lines' }),
	).toBeVisible({ timeout: 60_000 })
}

/**
 * Open the header's notifications and expect one that reads the text.
 *
 * @param page The page.
 * @param text The notification's text.
 */
async function expectNotification(page: Page, text: string): Promise<void> {
	await expect
		.poll(
			async () => {
				await page.reload()
				await page
					.getByRole('button', { name: /Notifications/ })
					.first()
					.click()
				const found = await page
					.getByText(text, { exact: false })
					.first()
					.isVisible({ timeout: 5_000 })
					.catch(() => false)
				await page.keyboard.press('Escape')
				return found
			},
			{ timeout: 60_000, intervals: [2_000, 5_000] },
		)
		.toBe(true)
}

test.describe('quote notifications and activity', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		// OCS answers 102 for an account or group that already exists.
		await api.post('/ocs/v2.php/cloud/users?format=json', {
			form: {
				userid: SALES_USER,
				password: SALES_PASS,
				displayName: SALES_USER,
			},
		})
		await api.post('/ocs/v2.php/cloud/groups?format=json', {
			form: { groupid: 'sales' },
		})
		const joined = await api.post(
			`/ocs/v2.php/cloud/users/${encodeURIComponent(SALES_USER)}/groups?format=json`,
			{ form: { groupid: 'sales' } },
		)
		expect(
			joined.ok(),
			`add ${SALES_USER} to sales: ${await joined.text()}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test("sending notifies the lead's assignee, accepting notifies the quote's assignee, both in the activity stream", async ({
		browser,
		page,
	}) => {
		test.setTimeout(300_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		const leadTitle = `E2E-QNOTE-${RUN}`
		const leadId = await create('lead', {
			title: leadTitle,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
			assignee: ADMIN.username,
		})
		const quoteId = await create('salesQuote', {
			title: `E2E notify ${RUN}`,
			lead: leadId,
			assignee: SALES_USER,
			vatRate: 21,
		})
		await create('salesQuoteLine', {
			quote: quoteId,
			kind: 'own',
			description: `Regel ${RUN}`,
			quantity: 1,
			unitPrice: 100,
		})
		await expect
			.poll(async () => Number((await quoteOf(quoteId)).lineCount ?? 0), {
				timeout: 15_000,
			})
			.toBe(1)
		const number = String((await quoteOf(quoteId)).number ?? '')
		expect(number, 'the quote has a number').not.toBe('')

		// The salesperson sends it.
		const sales = await salesPage(browser)
		await openQuote(sales, quoteId)
		await sales.getByRole('button', { name: 'Send to client' }).click()
		const confirm = sales.getByRole('dialog').last()
		await expect(confirm).toBeVisible({ timeout: 15_000 })
		await confirm
			.getByRole('button', {
				name: /^(Send to client|Confirm|OK|Yes|Continue)$/,
			})
			.click()
		await expect
			.poll(async () => (await quoteOf(quoteId)).status, { timeout: 30_000 })
			.toBe('sent')

		// The administrator, the lead's assignee, is told, in notifications and activity.
		await gotoAppRoute(page, '/')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await expectNotification(page, `Quote ${number} sent for ${leadTitle}`)
		// The Activity app's page does not render behind php -S here, so its feed is read.
		await expect
			.poll(
				async () => {
					const feed = await api.get(
						'/ocs/v2.php/apps/activity/api/v2/activity/all',
						{ params: { format: 'json', limit: '50' } },
					)
					return ((await feed.json()).ocs?.data ?? []).map(
						(item: Record<string, unknown>) =>
							String(item.subject ?? ''),
					)
				},
				{ timeout: 30_000 },
			)
			.toContain(`Quote ${number} sent for ${leadTitle}`)

		// The administrator accepts it; the salesperson, the quote's assignee, is told.
		await openQuote(page, quoteId)
		await page.getByRole('button', { name: 'More' }).click()
		await page.getByRole('menuitem', { name: 'Accept', exact: true }).click()
		const accept = page.getByRole('dialog').last()
		if (await accept.isVisible({ timeout: 3_000 }).catch(() => false)) {
			await accept
				.getByRole('button', { name: /^(Accept|Confirm|OK|Yes|Continue)$/ })
				.last()
				.click()
		}
		await expect
			.poll(async () => (await quoteOf(quoteId)).status, { timeout: 30_000 })
			.toBe('accepted')
		await gotoAppRoute(sales, '/')
		await expectNotification(sales, `Quote ${number} accepted for ${leadTitle}`)

		// The Activity settings carry a Quotes category of its own.
		await page.goto(`${BASE_URL}/index.php/settings/user/notifications`)
		const row = page
			.getByRole('row')
			.filter({ hasText: /^\s*Quotes/ })
			.first()
		await expect(row).toBeVisible({ timeout: 60_000 })
		// Its own toggles, apart from the other categories: mail (off until the
		// user turns it on) and push. Nextcloud's Activity always shows the stream.
		await expect(page.locator('#pipelinq_quotes_email')).toBeEnabled()
		await expect(page.locator('#pipelinq_quotes_email')).not.toBeChecked()
		await expect(page.locator('#pipelinq_quotes_notification')).toBeEnabled()
		await sales.context().close()
	})
})
