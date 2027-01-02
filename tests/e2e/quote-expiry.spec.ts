/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Quote expiry. Two quotes are sent from their page: one whose expiry date has
 * already passed and one that expires in two days. The periodic check (the
 * QuoteExpiryJob background job, driven here through web cron) moves the first
 * to "Expired", which its page then shows, and the assignee's notifications
 * read "Quote <number> has expired" and "Quote <number> expires in 2 days".
 *
 *   @e2e product-catalog-quoting::auto-expire-overdue-quotes
 *   @e2e product-catalog-quoting::quote-expiry-warning
 *   @e2e product-catalog-quoting::dashboard-integration
 *
 * The operational dashboard's "Quotes awaiting response" tile counts the sent
 * quotes that expire within seven days: a quote sent with five days left adds
 * one, a quote with twenty days left does not.
 *
 * The leads, quotes and lines are made through the OpenRegister API as the
 * administrator and removed afterwards; sending happens on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-auto-expire-overdue-quotes
 */

import type { APIRequestContext, Page } from '@playwright/test'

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
 * A day relative to today as YYYY-MM-DD.
 *
 * @param offset Days from today.
 * @return The date.
 */
function day(offset: number): string {
	const date = new Date()
	date.setDate(date.getDate() + offset)
	const pad = (n: number) => String(n).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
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
 * A draft quote with one line, its expiry date set, sent from its page.
 *
 * @param page The page.
 * @param pipeline The pipeline for the lead.
 * @param name A label.
 * @param expiresAt The expiry date.
 * @return The quote id and number.
 */
async function sentQuote(
	page: Page,
	pipeline: string,
	name: string,
	expiresAt: string,
): Promise<{ id: string; number: string }> {
	const leadId = await create('lead', {
		title: `E2E-QEXP-${name}-${RUN}`,
		status: 'open',
		pipeline,
		assignee: ADMIN.username,
	})
	const id = await create('salesQuote', {
		title: `E2E expiry ${name} ${RUN}`,
		lead: leadId,
		assignee: ADMIN.username,
		vatRate: 21,
		expiresAt,
	})
	await create('salesQuoteLine', {
		quote: id,
		kind: 'own',
		description: `Regel ${name} ${RUN}`,
		quantity: 1,
		unitPrice: 100,
	})
	await expect
		.poll(async () => Number((await quoteOf(id)).lineCount ?? 0), {
			timeout: 15_000,
		})
		.toBe(1)
	const number = String((await quoteOf(id)).number ?? '')
	expect(number, 'the quote has a number').not.toBe('')

	await openQuote(page, id)
	await page.getByRole('button', { name: 'Send to client' }).click()
	const confirm = page.getByRole('dialog').last()
	await expect(confirm).toBeVisible({ timeout: 15_000 })
	await confirm
		.getByRole('button', { name: /^(Send to client|Confirm|OK|Yes|Continue)$/ })
		.click()
	await expect
		.poll(async () => (await quoteOf(id)).status, { timeout: 30_000 })
		.toBe('sent')
	expect(
		(await quoteOf(id)).expiresAt,
		'sending keeps the chosen expiry date',
	).toContain(expiresAt)
	return { id, number }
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

test.describe('quote expiry', () => {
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

	test('an overdue sent quote expires and a quote about to expire warns its assignee', async ({
		page,
	}) => {
		test.setTimeout(420_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const first = ((await pipelines.json()).results ?? [])[0]
		expect(first, 'the instance has a pipeline to put the lead on').toBeTruthy()
		const pipeline = String(first.id ?? first['@self']?.id)

		const overdue = await sentQuote(page, pipeline, 'overdue', day(-2))
		const soon = await sentQuote(page, pipeline, 'soon', day(2))

		// The check is a background job; web cron runs one queued job per call,
		// so keep calling it until the overdue quote has moved.
		let driving = true
		const driver = (async () => {
			while (driving) {
				await api.get('/cron.php').catch(() => undefined)
			}
		})()
		try {
			await expect
				.poll(async () => (await quoteOf(overdue.id)).status, {
					timeout: 300_000,
					intervals: [3_000],
				})
				.toBe('expired')
		} finally {
			driving = false
			await driver
		}
		expect(
			(await quoteOf(soon.id)).status,
			'a quote that still holds stays sent',
		).toBe('sent')

		// The quote page shows it expired.
		await openQuote(page, overdue.id)
		await expect(
			page.locator('main').getByText('Expired', { exact: true }).first(),
		).toBeVisible({ timeout: 30_000 })

		// The assignee hears about both.
		await expectNotification(page, `Quote ${overdue.number} has expired`)
		await expectNotification(page, `Quote ${soon.number} expires in 2 days`)
	})

	test('the dashboard counts sent quotes that expire within seven days', async ({
		page,
	}) => {
		test.setTimeout(300_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const first = ((await pipelines.json()).results ?? [])[0]
		const pipeline = String(first.id ?? first['@self']?.id)

		/**
		 * The number on the dashboard's tile.
		 *
		 * @return The count shown.
		 */
		async function tile(): Promise<number> {
			await gotoAppRoute(page, '/operational')
			await dismissWalkthrough(page)
			await dismissSupportDialog(page)
			const card = page
				.locator('.grid-stack-item, [data-widget-id], section, article')
				.filter({ hasText: 'sent quotes that expire within 7 days' })
				.last()
			await expect(card).toBeVisible({ timeout: 60_000 })
			await expect(card).toContainText(/\d/, { timeout: 30_000 })
			const text = (await card.innerText())
				.replace('sent quotes that expire within 7 days', '')
				.replace(/7 days/g, '')
			return Number((text.match(/\d+/) ?? ['NaN'])[0])
		}

		const before = await tile()
		expect(Number.isNaN(before), 'the tile shows a number').toBe(false)
		await sentQuote(page, pipeline, 'later', day(20))
		await sentQuote(page, pipeline, 'week', day(5))
		await expect
			.poll(tile, { timeout: 60_000, intervals: [3_000] })
			.toBe(before + 1)
	})
})
