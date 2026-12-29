/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote's lifecycle as the quote page offers it: a draft is sent with
 * "Send to client", and a sent quote's More menu offers Accept, Reject and
 * Expire; choosing one moves the quote there, the status pill and the Status
 * list follow, and History names the change.
 *
 *   @e2e product-catalog-quoting::valid-status-transitions
 *   @e2e product-catalog-quoting::decline-quote
 *
 * The lead, the quotes and their lines are made through OpenRegister's object
 * API and removed afterwards; every transition is chosen on the page.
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
 * Run a lifecycle transition on an object (a quote is created as a draft).
 *
 * @param id The object.
 * @param action The transition, e.g. send.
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

test.describe('the quote lifecycle on the quote page', () => {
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

	test('a draft is sent, and a sent quote is accepted or marked expired from the More menu', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const accepted = await quoteWithLine(`E2E accept ${RUN}`)
		await openQuote(page, accepted)

		// Draft -> sent: the header's Send to client.
		await page.getByRole('button', { name: 'Send to client' }).click()
		const confirm = page.getByRole('dialog').last()
		await expect(confirm).toBeVisible({ timeout: 15_000 })
		await confirm
			.getByRole('button', {
				name: /^(Send to client|Confirm|OK|Yes|Continue)$/,
			})
			.click()
		await expect.poll(() => statusOf(accepted), { timeout: 30_000 }).toBe('sent')
		let main = await openQuote(page, accepted)
		await expectStatus(main, 'Sent')

		// A sent quote offers the three ways on; no Send any more.
		await page.getByRole('button', { name: 'More' }).click()
		for (const item of ['Accept', 'Reject', 'Expire']) {
			await expect(
				page.getByRole('menuitem', { name: item, exact: true }),
			).toBeVisible()
		}
		await page.keyboard.press('Escape')
		await expect(
			page.getByRole('button', { name: 'Send to client' }),
		).toHaveCount(0)

		// Sent -> accepted.
		await chooseFromMore(page, 'Accept')
		await expect
			.poll(() => statusOf(accepted), { timeout: 30_000 })
			.toBe('accepted')
		main = await openQuote(page, accepted)
		await expectStatus(main, 'Accepted')
		await expect(
			main.getByText('Accepted', { exact: true }).last(),
		).toBeVisible()

		// Sent -> expired, on a second quote.
		const expired = await quoteWithLine(`E2E expire ${RUN}`)
		await transition(expired, 'send')
		main = await openQuote(page, expired)
		await expectStatus(main, 'Sent')
		await chooseFromMore(page, 'Expire')
		await expect
			.poll(() => statusOf(expired), { timeout: 30_000 })
			.toBe('expired')
		main = await openQuote(page, expired)
		await expectStatus(main, 'Expired')
	})

	test('Reject on a sent quote turns it down: Rejected in the header and the Status list, and in History', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const id = await quoteWithLine(`E2E reject ${RUN}`)
		await transition(id, 'send')
		let main = await openQuote(page, id)
		await expectStatus(main, 'Sent')

		await chooseFromMore(page, 'Reject')
		await expect.poll(() => statusOf(id), { timeout: 30_000 }).toBe('rejected')
		main = await openQuote(page, id)
		await expectStatus(main, 'Rejected')
		// History lists the change in words, newest first.
		await expect(main.getByRole('heading', { name: 'History' })).toBeVisible()
		await expect(
			main
				.getByRole('listitem')
				.filter({ has: page.locator('strong', { hasText: /^Rejected$/ }) })
				.first(),
		).toBeVisible({ timeout: 30_000 })
		// A rejected quote is final: none of the sent quote's ways on are left.
		await page.getByRole('button', { name: 'More' }).click()
		for (const item of ['Accept', 'Reject', 'Expire']) {
			await expect(
				page.getByRole('menuitem', { name: item, exact: true }),
			).toHaveCount(0)
		}
		await page.keyboard.press('Escape')
	})
})
