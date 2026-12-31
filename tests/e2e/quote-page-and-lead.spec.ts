/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote as the user meets it: its own page (the quote card and its
 * history), the Quotes tab of its lead, the lead's actions without filinq and
 * Nextcloud's unified search.
 *
 *   @e2e product-catalog-quoting::a-draft-quote
 *   @e2e product-catalog-quoting::quote-navigation-from-lead
 *   @e2e product-catalog-quoting::filinq-absent
 *   @e2e product-catalog-quoting::search-by-quote-number
 *
 * Every lead and quote is made through OpenRegister's object API and removed
 * afterwards; the steps the scenarios describe (open, edit, send, click,
 * search) go through the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-the-quote-page-shows-every-field-of-the-quote-card-and-a-history-in-words
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-list-and-overview-views-enterprise
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-search-and-integration-enterprise
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	gotoAppRoute,
	openActionsOverflow,
	openDetailTab,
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
 * @return The new object.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<Record<string, unknown>> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return { ...body, id }
}

/**
 * A lead on the instance's first pipeline: a lead requires one.
 *
 * @param title The lead's title.
 * @return The lead's id.
 */
async function lead(title: string): Promise<string> {
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	expect(
		pipelines.ok(),
		`reading the pipelines: ${pipelines.status()}`,
	).toBeTruthy()
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	const made = await create('lead', {
		title,
		status: 'open',
		pipeline: String(pipeline.id ?? pipeline['@self']?.id),
	})
	return String(made.id)
}

/**
 * The quote card on the quote page: the data widget titled "Quote".
 *
 * @param page The page.
 * @return The card.
 */
function quoteCard(page: Page): Locator {
	return page.locator('main').getByRole('region', { name: 'Quote', exact: true })
}

/**
 * The History card on the quote page.
 *
 * @param page The page.
 * @return The card.
 */
function historyCard(page: Page): Locator {
	return page
		.locator('main')
		.getByRole('complementary', { name: 'Details' })
		.getByRole('list')
		.filter({
			has: page.getByText(/^Created by /),
		})
}

test.describe('the quote on its page, its lead and in search', () => {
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

	test('a draft quote shows the eight fields of its card and a history in words', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const leadId = await lead(`E2E-QPAGE-${RUN}`)
		const quote = await create('salesQuote', {
			title: `E2E page ${RUN}`,
			lead: leadId,
			vatRate: 21,
		})
		await create('salesQuoteLine', {
			quote: quote.id,
			kind: 'own',
			description: `Adviesuur ${RUN}`,
			quantity: 1,
			unitPrice: 100,
		})

		// The card fits its fields to the height of its cell and folds the
		// rest under "Show all N fields" when they do not fit (CnObjectDataWidget
		// fit mode). The board draws the quote page at 1440 x 900; at
		// Playwright's default 1280 x 720 the last row is folded.
		await page.setViewportSize({ width: 1440, height: 900 })
		await gotoAppRoute(page, `/quotes/${quote.id}`)
		const card = quoteCard(page)
		await expect(card).toBeVisible({ timeout: 60_000 })
		// All eight fields, without a "Show all fields" fold.
		for (const label of [
			'Lead',
			'Client',
			'Contact',
			'Title',
			'Sent on',
			'Expires on',
			'Assigned to',
			'Payment term',
		]) {
			await expect(
				card.getByText(label, { exact: true }).first(),
				`the quote card shows ${label}`,
			).toBeVisible()
		}
		await expect(
			page
				.locator('main')
				.getByRole('button', { name: /^Show all \d+ fields$/ }),
		).toHaveCount(0)
		await expect(card.getByText(`E2E-QPAGE-${RUN}`)).toBeVisible()
		await expect(card.getByText('Not yet sent')).toBeVisible()

		const history = historyCard(page)
		await expect(history.getByText('Created by admin')).toBeVisible({
			timeout: 30_000,
		})

		// A change reads "Updated": one more Updated row than before it.
		const updated = (scope: Locator): Locator =>
			scope
				.getByRole('listitem')
				.filter({ has: page.getByText('Updated', { exact: true }) })
		const before = await updated(history).count()
		const changed = await api.put(`${OR}/salesQuote/${quote.id}`, {
			data: { ...quote, title: `E2E page ${RUN} v2`, '@self': undefined },
		})
		expect(changed.ok(), `changing the title: ${changed.status()}`).toBeTruthy()
		await page.reload()
		await expect(updated(historyCard(page))).toHaveCount(before + 1, {
			timeout: 60_000,
		})

		// Send to client: the status change reads as "Sent".
		const send = page
			.locator('#content-vue')
			.getByRole('button', { name: 'Send to client' })
			.first()
		await expect(send).toBeVisible({ timeout: 30_000 })
		await send.click()
		const confirm = page
			.getByRole('dialog')
			.filter({ hasText: /Send to client|sure|Confirm/i })
			.last()
		if (await confirm.isVisible({ timeout: 5_000 }).catch(() => false)) {
			await confirm
				.getByRole('button', {
					name: /^(Confirm|Send to client|Yes|OK|Continue)$/,
				})
				.last()
				.click()
		}
		await expect
			.poll(
				async () => {
					const response = await api.get(`${OR}/salesQuote/${quote.id}`)
					return (await response.json()).status
				},
				{ timeout: 30_000 },
			)
			.toBe('sent')
		await page.reload()
		await expect(
			historyCard(page).getByText('Sent', { exact: true }).first(),
		).toBeVisible({ timeout: 60_000 })
		await expect(historyCard(page).getByText('Created by admin')).toBeVisible()
	})

	test("a quote on the lead's Quotes tab opens the quote page", async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const leadId = await lead(`E2E-QNAV-${RUN}`)
		const first = await create('salesQuote', {
			title: `E2E nav one ${RUN}`,
			lead: leadId,
		})
		const second = await create('salesQuote', {
			title: `E2E nav two ${RUN}`,
			lead: leadId,
		})

		await gotoAppRoute(page, `/leads/${leadId}`)
		await openDetailTab(page, /^Quotes/, 60_000)
		const panel = page.getByRole('tabpanel').getByTestId('cn-object-list-table')
		await expect(panel.getByText(String(first.number))).toBeVisible({
			timeout: 30_000,
		})
		await expect(panel.getByText(String(second.number))).toBeVisible()

		await panel.getByText(`E2E nav two ${RUN}`).click()
		await expect(page).toHaveURL(new RegExp(`/quotes/${second.id}`), {
			timeout: 30_000,
		})
		await expect(
			page
				.locator('main')
				.getByRole('heading', {
					name: new RegExp(`${second.number}.*E2E nav two ${RUN}`),
				})
				.first(),
		).toBeVisible({ timeout: 60_000 })
	})

	test('without filinq the lead offers no Send quote', async ({ page }) => {
		test.setTimeout(120_000)
		const templates = await api.get(
			'/index.php/apps/pipelinq/api/letters/templates',
		)
		const available =
			templates.ok() && (await templates.json()).available === true
		test.skip(
			available,
			'filinq renders quotes on this instance; this scenario is about an instance without it',
		)

		const leadId = await lead(`E2E-QNOFILINQ-${RUN}`)
		await gotoAppRoute(page, `/leads/${leadId}`)
		await expect(
			page
				.locator('main')
				.getByRole('heading', { name: `E2E-QNOFILINQ-${RUN}` })
				.first(),
		).toBeVisible({ timeout: 60_000 })
		await openActionsOverflow(page)
		// The menu is open and holds the lead's other actions ...
		await expect(
			page.getByRole('menuitem', { name: 'Log a visit' }).first(),
		).toBeVisible({ timeout: 10_000 })
		// ... but not Send quote, on the menu or in the head.
		await expect(page.getByRole('menuitem', { name: 'Send quote' })).toHaveCount(
			0,
		)
		await expect(
			page.locator('#content-vue').getByRole('button', { name: 'Send quote' }),
		).toHaveCount(0)
	})

	test('unified search finds the quotes by part of their number', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const leadId = await lead(`E2E-QSEARCH-${RUN}`)
		const one = await create('salesQuote', {
			title: `E2E search one ${RUN}`,
			lead: leadId,
		})
		const two = await create('salesQuote', {
			title: `E2E search two ${RUN}`,
			lead: leadId,
		})
		const a = String(one.number)
		const b = String(two.number)
		expect(a, 'the quote got a number').toMatch(/\d/)
		// The longest start both numbers share, e.g. "OFF-2026-004" for 0041 and 0042.
		let partial = ''
		while (
			partial.length < Math.min(a.length, b.length)
			&& a[partial.length] === b[partial.length]
		) {
			partial += a[partial.length]
		}
		expect(partial.length, 'the two numbers share a start').toBeGreaterThan(3)
		expect(partial).not.toBe(a)

		await gotoAppRoute(page, '/')
		await page
			.getByRole('button', {
				name: /Search apps, files|Unified search|^Search$/,
			})
			.first()
			.click()
		const results = page.getByRole('dialog', { name: 'Unified search' })
		const box = results.getByRole('textbox').first()
		await expect(box).toBeVisible({ timeout: 15_000 })
		await box.fill(partial)
		await expect(results.getByText(`E2E search one ${RUN}`)).toBeVisible({
			timeout: 60_000,
		})
		await expect(results.getByText(`E2E search two ${RUN}`)).toBeVisible()
		await expect(results.getByText(new RegExp(`Quote — ${a}`))).toBeVisible()
		await expect(results.getByText(new RegExp(`Quote — ${b}`))).toBeVisible()
	})
})
