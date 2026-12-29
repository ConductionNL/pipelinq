/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote's status changes are recorded: a draft is sent with "Send to client"
 * and then rejected from the More menu, and the quote page's History lists
 * Created, Sent and Rejected, newest first, each with the user who made the
 * change and when, so the step before each entry is the status it left.
 *
 *   @e2e product-catalog-quoting::audit-trail-for-status-changes
 *
 * The lead, the quote and its line are made through OpenRegister's object API
 * and removed afterwards; both transitions are made on the page.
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
 * The quote's stored status.
 *
 * @param id The quote.
 * @return Its status.
 */
async function statusOf(id: string): Promise<unknown> {
	const response = await api.get(`${OR}/salesQuote/${id}`)
	expect(response.ok()).toBeTruthy()
	return (await response.json()).status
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
 * Choose an item of the page's More menu and confirm it when asked.
 *
 * @param page The page.
 * @param item The menu item's name.
 */
async function chooseFromMore(page: Page, item: string): Promise<void> {
	await page.getByRole('button', { name: 'More' }).click()
	await page.getByRole('menuitem', { name: item, exact: true }).click()
	const dialog = page.getByRole('dialog').last()
	if (await dialog.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await dialog
			.getByRole('button', {
				name: new RegExp(`^(${item}|Confirm|OK|Yes|Continue)$`),
			})
			.last()
			.click()
	}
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

test.describe('the history of a quote', () => {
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

	test('sending and rejecting a quote on the page puts both changes in its History with user and time', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const id = await quoteWithLine(`E2E history ${RUN}`)
		await openQuote(page, id)

		await page.getByRole('button', { name: 'Send to client' }).click()
		const confirm = page.getByRole('dialog').last()
		await expect(confirm).toBeVisible({ timeout: 15_000 })
		await confirm
			.getByRole('button', {
				name: /^(Send to client|Confirm|OK|Yes|Continue)$/,
			})
			.click()
		await expect.poll(() => statusOf(id), { timeout: 30_000 }).toBe('sent')
		await openQuote(page, id)
		await chooseFromMore(page, 'Reject')
		await expect.poll(() => statusOf(id), { timeout: 30_000 }).toBe('rejected')

		const main = await openQuote(page, id)
		await expectStatus(main, 'Rejected')
		const user = ADMIN.username
		await expect(
			page.getByRole('heading', { name: 'History', exact: true }),
		).toBeVisible({ timeout: 30_000 })
		const history = page
			.getByRole('list')
			.filter({
				has: page
					.getByRole('listitem')
					.filter({ hasText: `Created by ${user}` }),
			})
			.last()
		const stamp = new RegExp(`[A-Z][a-z]{2} \\d{1,2} \\d{1,2}:\\d{2} · ${user}`)
		const entries = history.getByRole('listitem')
		await expect(entries.filter({ hasText: /^Rejected/ })).toHaveText(stamp)
		await expect(entries.filter({ hasText: /^Sent/ })).toHaveText(stamp)
		await expect(entries.filter({ hasText: `Created by ${user}` })).toBeVisible()
		// Newest first: the rejection follows the sending, which follows the creation.
		const texts = await entries.allInnerTexts()
		const at = (label: RegExp): number =>
			texts.findIndex((text) => label.test(text))
		expect(at(/^Rejected/), texts.join(' | ')).toBeGreaterThanOrEqual(0)
		expect(at(/^Rejected/)).toBeLessThan(at(/^Sent/))
		expect(at(/^Sent/)).toBeLessThan(at(/^Created by/))
	})
})
